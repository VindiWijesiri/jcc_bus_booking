<?php
/**
 * JCC.LK - Staff Salary, Monthly Limits, Daily-Op Auto-Synced Advances & Overdue Balances
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('finance.view');

$pageTitle = 'Staff Salary & Advances';
$staffList = db()->query("SELECT * FROM staff WHERE employment_status='active' ORDER BY full_name ASC")->fetchAll();
$month = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month'])) ? $_GET['month'] : date('Y-m');
$canManage = has_permission('employees.manage') || is_super_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'generate_month') {
            $genMonth = preg_match('/^\d{4}-\d{2}$/', $_POST['salary_month'] ?? '') ? $_POST['salary_month'] : date('Y-m');
            $created = 0;
            foreach ($staffList as $st) {
                $limit = (float)($st['monthly_salary_limit'] ?? 0) > 0 ? (float)$st['monthly_salary_limit'] : (float)$st['basic_salary'];
                if ($limit <= 0 && (float)$st['basic_salary'] <= 0) continue;
                $chk = db()->prepare('SELECT id FROM salaries WHERE staff_id=? AND salary_month=?');
                $chk->execute([(int)$st['id'], $genMonth]);
                if ($chk->fetch()) continue;
                $base = (float)$st['basic_salary'] > 0 ? (float)$st['basic_salary'] : $limit;
                db()->prepare('INSERT INTO salaries (staff_id, salary_month, basic_salary, net_salary, status) VALUES (?,?,?,?,?)')
                    ->execute([(int)$st['id'], $genMonth, $base, $base, 'pending']);
                $created++;
            }
            audit_log('generate_salaries', 'salaries', null, null, ['month' => $genMonth, 'created' => $created]);
            set_flash('success', "Generated $created salary record(s) for $genMonth.");
            redirect('admin/finance/salaries.php?month=' . urlencode($genMonth));
        }

        if ($action === 'update_limit') {
            $sid = (int)($_POST['staff_id'] ?? 0);
            $newLimit = max(0.0, parse_money($_POST['monthly_salary_limit'] ?? 0));
            $newBasic = max(0.0, parse_money($_POST['basic_salary'] ?? 0));
            db()->prepare('UPDATE staff SET monthly_salary_limit=?, basic_salary=? WHERE id=?')
                ->execute([$newLimit, $newBasic, $sid]);
            audit_log('update_salary_limit', 'staff', $sid, null, ['monthly_salary_limit' => $newLimit, 'basic_salary' => $newBasic]);
            set_flash('success', 'Monthly salary limit & basic salary updated.');
            redirect('admin/finance/salaries.php?month=' . urlencode($month));
        }

        if ($action === 'give_advance') {
            $staffId = (int)($_POST['staff_id'] ?? 0);
            $amount = parse_money($_POST['amount'] ?? 0);
            if ($amount <= 0) throw new RuntimeException('Advance amount must be positive.');
            $date = trim($_POST['advance_date'] ?? date('Y-m-d'));
            $reason = trim($_POST['reason'] ?? '');
            $allowOverride = !empty($_POST['allow_over_limit']);

            // Check monthly salary limit
            $stQ = db()->prepare('SELECT full_name, basic_salary, monthly_salary_limit FROM staff WHERE id=? LIMIT 1');
            $stQ->execute([$staffId]);
            $stRow = $stQ->fetch();
            if (!$stRow) throw new RuntimeException('Staff member not found.');
            $effLimit = (float)($stRow['monthly_salary_limit'] ?? 0) > 0 ? (float)$stRow['monthly_salary_limit'] : (float)$stRow['basic_salary'];
            $ym = substr($date, 0, 7);
            $drawnQ = db()->prepare("SELECT COALESCE(SUM(amount - repaid_amount),0) FROM staff_advances WHERE staff_id=? AND DATE_FORMAT(advance_date,'%Y-%m')=?");
            $drawnQ->execute([$staffId, $ym]);
            $alreadyDrawn = (float)$drawnQ->fetchColumn();
            if ($effLimit > 0 && ($alreadyDrawn + $amount) > $effLimit && !$allowOverride) {
                $overBy = ($alreadyDrawn + $amount) - $effLimit;
                throw new RuntimeException("Exceeds {$stRow['full_name']}'s Monthly Salary Limit (LKR " . format_money($effLimit) . ") by LKR " . format_money($overBy) . ". Tick 'Allow Over-Limit (Credit/Overdue)' to issue anyway.");
            }

            db()->prepare(
                "INSERT INTO staff_advances (staff_id, source_type, advance_date, amount, reason, status, created_by)
                 VALUES (?, 'manual', ?, ?, ?, 'outstanding', ?)"
            )->execute([$staffId, $date, $amount, $reason ?: null, current_user()['id']]);
            $advId = (int)db()->lastInsertId();
            FinanceModel::recordCashTx('cash_expense', 'out', $amount, $date, "Salary advance ({$stRow['full_name']})", null, 'staff_advances', $advId);
            audit_log('staff_advance', 'staff_advances', $advId, null, [
                'staff_id' => $staffId, 'amount' => $amount, 'over_limit' => ($effLimit > 0 && ($alreadyDrawn + $amount) > $effLimit),
            ]);
            set_flash('success', 'Salary advance recorded (' . format_money($amount, true) . ').');
            redirect('admin/finance/salaries.php?month=' . urlencode($month));
        }

        if ($action === 'edit_advance') {
            $advId = (int)($_POST['advance_id'] ?? 0);
            $date = trim($_POST['advance_date'] ?? date('Y-m-d'));
            $amount = max(0.0, parse_money($_POST['amount'] ?? 0));
            $repaid = max(0.0, parse_money($_POST['repaid_amount'] ?? 0));
            $reason = trim($_POST['reason'] ?? '') ?: null;
            if ($amount <= 0) throw new RuntimeException('Advance amount must be greater than zero.');
            $newSt = $repaid >= $amount ? 'settled' : ($repaid > 0 ? 'partial' : 'outstanding');
            db()->prepare('UPDATE staff_advances SET advance_date=?, amount=?, repaid_amount=?, reason=?, status=? WHERE id=?')
                ->execute([$date, $amount, min($repaid, $amount), $reason, $newSt, $advId]);
            audit_log('edit_advance', 'staff_advances', $advId, null, ['amount' => $amount, 'repaid' => $repaid, 'status' => $newSt]);
            set_flash('success', 'Advance record updated.');
            redirect('admin/finance/salaries.php?month=' . urlencode($month));
        }

        if ($action === 'repay_advance') {
            $advId = (int)($_POST['advance_id'] ?? 0);
            $payAmt = parse_money($_POST['repay_amount'] ?? 0);
            $payDate = trim($_POST['repay_date'] ?? date('Y-m-d'));
            $method = in_array($_POST['repay_method'] ?? 'cash', ['cash','bank'], true) ? $_POST['repay_method'] : 'cash';
            if ($payAmt <= 0) throw new RuntimeException('Repayment amount must be greater than zero.');
            $avQ = db()->prepare('SELECT * FROM staff_advances WHERE id=? LIMIT 1');
            $avQ->execute([$advId]);
            $av = $avQ->fetch();
            if (!$av) throw new RuntimeException('Advance record not found.');
            $owed = max(0.0, (float)$av['amount'] - (float)$av['repaid_amount']);
            if ($payAmt > $owed + 0.01) throw new RuntimeException('Repayment exceeds remaining owed (LKR ' . format_money($owed) . ').');
            $newRepaid = min((float)$av['amount'], round((float)$av['repaid_amount'] + $payAmt, 2));
            $newSt = $newRepaid >= (float)$av['amount'] ? 'settled' : 'partial';
            db()->prepare('UPDATE staff_advances SET repaid_amount=?, status=? WHERE id=?')->execute([$newRepaid, $newSt, $advId]);
            db()->prepare('INSERT INTO advance_repayments (advance_id, repayment_date, amount, method, notes) VALUES (?,?,?,?,?)')
                ->execute([$advId, $payDate, $payAmt, $method, 'Direct advance repayment']);
            if ($method === 'cash') {
                FinanceModel::recordCashTx('cash_income', 'in', $payAmt, $payDate, "Advance repayment (Adv #$advId)", null, 'advance_repayments', (int)db()->lastInsertId());
            }
            audit_log('repay_advance', 'staff_advances', $advId, ['repaid' => $av['repaid_amount']], ['paid' => $payAmt, 'new_repaid' => $newRepaid, 'status' => $newSt]);
            set_flash('success', 'Advance repayment recorded (' . format_money($payAmt, true) . ').');
            redirect('admin/finance/salaries.php?month=' . urlencode($month));
        }

        if ($action === 'delete_advance') {
            $advId = (int)($_POST['advance_id'] ?? 0);
            $curStmt = db()->prepare('SELECT * FROM staff_advances WHERE id=? LIMIT 1');
            $curStmt->execute([$advId]);
            $cur = $curStmt->fetch();
            if ($cur) {
                db()->prepare('DELETE FROM advance_repayments WHERE advance_id=?')->execute([$advId]);
                db()->prepare("DELETE FROM cash_transactions WHERE source_module='staff_advances' AND source_id=?")->execute([$advId]);
                db()->prepare('DELETE FROM staff_advances WHERE id=?')->execute([$advId]);
                audit_log('delete_advance', 'staff_advances', $advId, $cur, null);
                set_flash('success', 'Advance record removed.');
            }
            redirect('admin/finance/salaries.php?month=' . urlencode($month));
        }

        if ($action === 'delete_salary') {
            $salId = (int)($_POST['salary_id'] ?? 0);
            $curStmt = db()->prepare('SELECT * FROM salaries WHERE id=? LIMIT 1');
            $curStmt->execute([$salId]);
            $cur = $curStmt->fetch();
            if ($cur) {
                if ($cur['status'] === 'paid' && !is_super_admin()) {
                    throw new RuntimeException('Only Super Admin can delete paid salary records.');
                }
                db()->prepare("DELETE FROM cash_transactions WHERE source_module='salary_payments' AND source_id IN (SELECT id FROM salary_payments WHERE salary_id=?)")->execute([$salId]);
                db()->prepare('DELETE FROM salary_payments WHERE salary_id=?')->execute([$salId]);
                db()->prepare('DELETE FROM salaries WHERE id=?')->execute([$salId]);
                audit_log('delete_salary', 'salaries', $salId, $cur, null);
                set_flash('success', 'Salary record removed.');
            }
            redirect('admin/finance/salaries.php?month=' . urlencode($month));
        }

        if ($action === 'edit_salary') {
            $salId = (int)($_POST['salary_id'] ?? 0);
            $basic = max(0.0, parse_money($_POST['basic_salary'] ?? 0));
            $allow = max(0.0, parse_money($_POST['allowances'] ?? 0));
            $advDed = max(0.0, parse_money($_POST['advance_deduction'] ?? 0));
            $otherDed = max(0.0, parse_money($_POST['other_deductions'] ?? 0));
            $paid = max(0.0, parse_money($_POST['paid_amount'] ?? 0));
            $notes = trim($_POST['notes'] ?? '') ?: null;
            $net = round($basic + $allow - $advDed - $otherDed, 2); // Can go negative if overdrawn/credit!
            $newSt = ($paid >= $net && $net >= 0) ? 'paid' : ($paid > 0 ? 'partial' : 'pending');
            db()->prepare(
                'UPDATE salaries SET basic_salary=?, allowances=?, advance_deduction=?, other_deductions=?, net_salary=?, paid_amount=?, status=?, notes=? WHERE id=?'
            )->execute([$basic, $allow, $advDed, $otherDed, $net, $paid, $newSt, $notes, $salId]);
            audit_log('edit_salary', 'salaries', $salId, null, ['basic' => $basic, 'net' => $net, 'paid' => $paid]);
            set_flash('success', 'Salary record updated.');
            redirect('admin/finance/salaries.php?month=' . urlencode($month));
        }

        if ($action === 'pay_salary') {
            $salId = (int)($_POST['salary_id'] ?? 0);
            $amount = parse_money($_POST['amount'] ?? 0);
            $advDeduct = parse_money($_POST['advance_deduction'] ?? 0);
            $method = in_array($_POST['payment_method'] ?? 'cash', ['cash','bank','cheque'], true) ? $_POST['payment_method'] : 'cash';
            $date = trim($_POST['payment_date'] ?? date('Y-m-d'));
            $ref = trim($_POST['reference'] ?? '');

            $sStmt = db()->prepare('SELECT * FROM salaries WHERE id=? LIMIT 1');
            $sStmt->execute([$salId]);
            $sal = $sStmt->fetch();
            if (!$sal) throw new RuntimeException('Salary record not found.');

            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($advDeduct > 0) {
                    $newAdvDed = (float)$sal['advance_deduction'] + $advDeduct;
                    $newNet = round((float)$sal['basic_salary'] + (float)$sal['allowances'] - $newAdvDed - (float)$sal['other_deductions'], 2);
                    $pdo->prepare('UPDATE salaries SET advance_deduction=?, net_salary=? WHERE id=?')->execute([$newAdvDed, $newNet, $salId]);
                    $advs = $pdo->prepare("SELECT * FROM staff_advances WHERE staff_id=? AND status IN ('outstanding','partial') ORDER BY advance_date ASC, id ASC");
                    $advs->execute([(int)$sal['staff_id']]);
                    $rem = $advDeduct;
                    foreach ($advs->fetchAll() as $av) {
                        if ($rem <= 0) break;
                        $owed = (float)$av['amount'] - (float)$av['repaid_amount'];
                        $apply = min($rem, $owed);
                        $newRepaid = (float)$av['repaid_amount'] + $apply;
                        $newSt = ($newRepaid >= (float)$av['amount']) ? 'settled' : 'partial';
                        $pdo->prepare('UPDATE staff_advances SET repaid_amount=?, status=? WHERE id=?')->execute([$newRepaid, $newSt, (int)$av['id']]);
                        $pdo->prepare('INSERT INTO advance_repayments (advance_id, salary_id, repayment_date, amount, method) VALUES (?,?,?,?,?)')
                            ->execute([(int)$av['id'], $salId, $date, $apply, 'salary_deduction']);
                        $rem -= $apply;
                    }
                    $sal['net_salary'] = $newNet;
                }
                if ($amount > 0) {
                    $pdo->prepare('INSERT INTO salary_payments (salary_id, payment_date, amount, payment_method, reference, created_by) VALUES (?,?,?,?,?,?)')
                        ->execute([$salId, $date, $amount, $method, $ref ?: null, current_user()['id']]);
                    $payId = (int)$pdo->lastInsertId();
                    if ($method === 'cash') {
                        FinanceModel::recordCashTx('cash_expense', 'out', $amount, $date, "Salary payout (Salary #$salId)", null, 'salary_payments', $payId);
                    }
                    $newPaid = (float)$sal['paid_amount'] + $amount;
                    $newStatus = ($newPaid >= max(0, (float)$sal['net_salary'])) ? 'paid' : 'partial';
                    $pdo->prepare('UPDATE salaries SET paid_amount=?, status=? WHERE id=?')->execute([$newPaid, $newStatus, $salId]);
                }
                $pdo->commit();
                audit_log('pay_salary', 'salaries', $salId, null, ['cash_paid' => $amount, 'advance_deducted' => $advDeduct]);
                set_flash('success', 'Salary payment updated cleanly (no double-counting with advances).');
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            redirect('admin/finance/salaries.php?month=' . urlencode($month));
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

// Compute per-staff monthly limits, advances issued (incl. daily ops auto-sync!), repaid, and Credit/Overdue!
$staffLimits = [];
$overLimitCnt = 0;
foreach ($staffList as $st) {
    $sid = (int)$st['id'];
    $effLimit = (float)($st['monthly_salary_limit'] ?? 0) > 0 ? (float)$st['monthly_salary_limit'] : (float)$st['basic_salary'];
    $mAdvQ = db()->prepare(
        "SELECT COALESCE(SUM(amount),0) AS issued,
                COALESCE(SUM(repaid_amount),0) AS repaid,
                COALESCE(SUM(CASE WHEN source_type != 'manual' THEN amount ELSE 0 END),0) AS from_ops
         FROM staff_advances
         WHERE staff_id = ? AND DATE_FORMAT(advance_date,'%Y-%m') = ?"
    );
    $mAdvQ->execute([$sid, $month]);
    $mAdv = $mAdvQ->fetch() ?: ['issued' => 0, 'repaid' => 0, 'from_ops' => 0];
    $outstanding = max(0.0, (float)$mAdv['issued'] - (float)$mAdv['repaid']);
    $remaining = $effLimit - $outstanding; // Negative = Credit / Overdue!
    if ($effLimit > 0 && $remaining < 0) $overLimitCnt++;
    $staffLimits[] = [
        'id'           => $sid,
        'code'         => $st['employee_code'],
        'name'         => $st['full_name'],
        'position'     => $st['position'],
        'salary_method'=> $st['salary_method'] ?? 'monthly',
        'basic_salary' => (float)$st['basic_salary'],
        'limit'        => $effLimit,
        'raw_limit'    => (float)($st['monthly_salary_limit'] ?? 0),
        'issued'       => (float)$mAdv['issued'],
        'from_ops'     => (float)$mAdv['from_ops'],
        'repaid'       => (float)$mAdv['repaid'],
        'outstanding'  => $outstanding,
        'remaining'    => $remaining,
    ];
}

$sStmt = db()->prepare('SELECT s.*, st.employee_code, st.full_name, st.position, st.salary_method FROM salaries s INNER JOIN staff st ON st.id = s.staff_id WHERE s.salary_month = ? ORDER BY st.full_name ASC');
$sStmt->execute([$month]);
$salaries = $sStmt->fetchAll();

$advances = db()->query(
    "SELECT a.*, st.full_name, st.employee_code, o.operation_ref
     FROM staff_advances a
     INNER JOIN staff st ON st.id = a.staff_id
     LEFT JOIN daily_operations o ON o.id = a.operation_id
     ORDER BY (a.status='settled') ASC, a.advance_date DESC, a.id DESC LIMIT 200"
)->fetchAll();

$pendingTotal = array_sum(array_map(static fn($r) => max(0, (float)$r['net_salary'] - (float)$r['paid_amount']), $salaries));
$advTotal = array_sum(array_map(static fn($r) => max(0, (float)$r['amount'] - (float)$r['repaid_amount']), $advances));

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="kpi-card accent-amber"><div class="kpi-label">Outstanding Salary (<?= e($month) ?>)</div><div class="kpi-value fs-5">LKR <?= e(format_money($pendingTotal)) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card accent-red"><div class="kpi-label">Outstanding Advances</div><div class="kpi-value fs-5">LKR <?= e(format_money($advTotal)) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card"><div class="kpi-label">Active Staff Limits</div><div class="kpi-value fs-5"><?= count($staffLimits) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card <?= $overLimitCnt>0?'accent-red':'accent-green' ?>"><div class="kpi-label">Over-Limit / Overdue</div><div class="kpi-value fs-5"><?= $overLimitCnt ?></div></div></div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex gap-2 align-items-center">
        <label class="small fw-semibold">Month:</label>
        <input type="month" name="month" class="form-control form-control-sm" value="<?= e($month) ?>" onchange="this.form.submit()">
    </form>
    <?php if ($canManage): ?>
        <div class="d-flex flex-wrap gap-2">
            <form method="post" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="generate_month">
                <input type="hidden" name="salary_month" value="<?= e($month) ?>">
                <button class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Generate <?= e($month) ?></button>
            </form>
            <button class="btn btn-warning btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#advModal"><i class="fa-solid fa-plus me-1"></i>Issue / Pay Advance</button>
        </div>
    <?php endif; ?>
</div>

<!-- Monthly Salary Limit & Advance Balance Overview (with Auto-Sync from Daily Ops) -->
<div class="erp-panel mb-4">
    <div class="erp-panel-header">
        <h6><i class="fa-solid fa-scale-balanced text-primary me-2"></i>Monthly Salary Limit &amp; Advance Balance — <?= e($month) ?></h6>
        <span class="badge bg-info-subtle text-dark border"><i class="fa-solid fa-rotate me-1"></i>Auto-synced with Daily Operations</span>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Staff Member</th>
                    <th class="text-end">Monthly Limit</th>
                    <th class="text-end">Issued (Daily Op)</th>
                    <th class="text-end">Repaid</th>
                    <th class="text-end">Remaining / Overdue</th>
                    <th>Status</th>
                    <?php if ($canManage): ?><th class="text-end">Edit</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($staffLimits as $sl):
                    $isOver = ($sl['limit'] > 0 && $sl['remaining'] < 0);
                    $isZero = ($sl['limit'] > 0 && abs($sl['remaining']) < 0.01);
                    $stBadge = $isOver ? 'danger' : ($isZero ? 'warning text-dark' : 'success');
                    $stLabel = $isOver ? ('OVERDUE / CREDIT: LKR ' . format_money(abs($sl['remaining']))) : ($isZero ? 'FULLY DRAWN' : 'BALANCE OK');
                ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?= e($sl['name']) ?></div>
                            <div class="small text-muted"><?= e($sl['code']) ?> &bull; <?= e($sl['position']) ?> <span class="badge bg-light text-dark border ms-1"><?= e(strtoupper($sl['salary_method'])) ?></span></div>
                        </td>
                        <td class="text-end tabular-nums fw-semibold">LKR <?= e(format_money($sl['limit'])) ?></td>
                        <td class="text-end tabular-nums">
                            <div><?= e(format_money($sl['issued'])) ?></div>
                            <?php if ($sl['from_ops'] > 0): ?><div class="small text-info" style="font-size:.7rem">Ops: <?= e(format_money($sl['from_ops'])) ?></div><?php endif; ?>
                        </td>
                        <td class="text-end tabular-nums text-success"><?= e(format_money($sl['repaid'])) ?></td>
                        <td class="text-end tabular-nums fw-bold text-<?= $isOver?'danger':'primary' ?>"><?= $isOver ? '-' : '' ?>LKR <?= e(format_money(abs($sl['remaining']))) ?></td>
                        <td><span class="badge bg-<?= $stBadge ?>" style="font-size:.68rem"><?= e($stLabel) ?></span></td>
                        <?php if ($canManage): ?>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-limit"
                                    data-id="<?= $sl['id'] ?>" data-name="<?= e($sl['name']) ?>"
                                    data-basic="<?= e(number_format($sl['basic_salary'],2,'.','')) ?>"
                                    data-limit="<?= e(number_format($sl['limit'],2,'.','')) ?>" title="Edit Monthly Salary Limit">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-warning btn-quick-adv" data-id="<?= $sl['id'] ?>" title="Issue Advance"><i class="fa-solid fa-plus"></i></button>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Monthly Payroll Table -->
<div class="erp-panel mb-4">
    <div class="erp-panel-header"><h6>Monthly Payroll — <?= e($month) ?></h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Employee</th><th class="text-end">Basic</th><th class="text-end">Adv. Ded.</th><th class="text-end">Net Payable</th><th class="text-end">Paid</th><th class="text-end">Balance / Credit</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($salaries as $r):
                    $bal = round((float)$r['net_salary'] - (float)$r['paid_amount'], 2);
                    $isCredit = $bal < 0;
                ?>
                    <tr>
                        <td><div class="fw-bold"><?= e($r['full_name']) ?></div><div class="small text-muted"><?= e($r['employee_code']) ?> &bull; <?= e($r['position']) ?></div></td>
                        <td class="text-end tabular-nums"><?= e(format_money($r['basic_salary'])) ?></td>
                        <td class="text-end tabular-nums text-warning"><?= e(format_money($r['advance_deduction'])) ?></td>
                        <td class="text-end tabular-nums fw-bold"><?= e(format_money($r['net_salary'])) ?></td>
                        <td class="text-end tabular-nums text-success"><?= e(format_money($r['paid_amount'])) ?></td>
                        <td class="text-end tabular-nums fw-bold text-<?= $isCredit?'danger':($bal>0?'warning':'success') ?>">
                            <?= $isCredit ? ('CREDIT: ' . e(format_money(abs($bal)))) : e(format_money($bal)) ?>
                        </td>
                        <td><span class="badge bg-<?= $r['status']==='paid'?'success':($r['status']==='partial'?'info':($isCredit?'danger':'warning text-dark')) ?>"><?= $isCredit ? 'OVERDRAWN' : e(strtoupper($r['status'])) ?></span></td>
                        <td class="text-nowrap">
                            <?php if ($canManage): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-sal"
                                    data-sal='<?= e(json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="Edit Salary"><i class="fa-solid fa-pen"></i></button>
                                <?php if ($bal > 0): ?>
                                    <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#paySalModal" data-id="<?= (int)$r['id'] ?>" data-name="<?= e($r['full_name']) ?>" data-bal="<?= e(number_format($bal,2,'.','')) ?>">Pay</button>
                                <?php endif; ?>
                                <?php if ($r['status'] !== 'paid' || is_super_admin()): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?><input type="hidden" name="action" value="delete_salary"><input type="hidden" name="salary_id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Salary" data-confirm="Delete salary record for <?= e($r['full_name']) ?>?"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                            <button class="btn btn-sm btn-light border" onclick="window.print()" title="Print Slip"><i class="fa-solid fa-print"></i></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$salaries): ?><tr><td colspan="8" class="text-center py-4 text-muted">No salary records for <?= e($month) ?>. Click Generate to create them.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Staff Advances History (Manual + Auto-Synced from Daily Operations) -->
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Staff Advances Ledger (Manual &amp; Daily Operations Sync)</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Employee</th><th>Date / Source</th><th>Reason</th><th class="text-end">Issued</th><th class="text-end">Repaid</th><th class="text-end">Remaining</th><th>Status</th><?php if ($canManage): ?><th class="text-end">Actions</th><?php endif; ?></tr></thead>
            <tbody>
                <?php foreach ($advances as $av):
                    $rem = max(0, (float)$av['amount'] - (float)$av['repaid_amount']);
                ?>
                    <tr>
                        <td class="fw-semibold"><?= e($av['full_name']) ?><div class="small text-muted"><?= e($av['employee_code']) ?></div></td>
                        <td class="small">
                            <?= e(format_date($av['advance_date'])) ?>
                            <?php if (!empty($av['operation_ref'])): ?>
                                <div><span class="badge bg-info-subtle text-dark" style="font-size:.66rem"><i class="fa-solid fa-rotate me-1"></i>Synced: <?= e($av['operation_ref']) ?></span></div>
                            <?php else: ?>
                                <div><span class="badge bg-light text-dark border" style="font-size:.66rem">Manual</span></div>
                            <?php endif; ?>
                        </td>
                        <td class="small text-muted"><?= e($av['reason'] ?: '—') ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($av['amount'])) ?></td>
                        <td class="text-end tabular-nums text-success"><?= e(format_money($av['repaid_amount'])) ?></td>
                        <td class="text-end tabular-nums text-<?= $rem>0?'danger':'muted' ?> fw-bold"><?= e(format_money($rem)) ?></td>
                        <td><span class="badge bg-<?= $av['status']==='settled'?'success':($av['status']==='partial'?'info text-dark':'warning text-dark') ?>"><?= e(strtoupper($av['status'])) ?></span></td>
                        <?php if ($canManage): ?>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-adv"
                                    data-adv='<?= e(json_encode($av, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="Edit Advance"><i class="fa-solid fa-pen"></i></button>
                                <?php if ($rem > 0): ?>
                                    <button type="button" class="btn btn-sm btn-success btn-repay-adv"
                                        data-id="<?= (int)$av['id'] ?>" data-name="<?= e($av['full_name']) ?>" data-rem="<?= e(number_format($rem,2,'.','')) ?>" title="Repay Advance">Repay</button>
                                <?php endif; ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="delete_advance"><input type="hidden" name="advance_id" value="<?= (int)$av['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Advance" data-confirm="Delete this advance record for <?= e($av['full_name']) ?>?"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$advances): ?><tr><td colspan="8" class="text-center py-3 text-muted">No staff advances recorded yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Issue Advance Modal -->
<div class="modal fade" id="advModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="give_advance">
    <div class="modal-header"><h5 class="modal-title fw-bold">Issue Staff Advance</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12">
            <label class="form-label small fw-semibold">Staff Member *</label>
            <select name="staff_id" id="advStaffSel" class="form-select" required>
                <?php foreach ($staffLimits as $sl): ?>
                    <option value="<?= $sl['id'] ?>" data-limit="<?= $sl['limit'] ?>" data-rem="<?= $sl['remaining'] ?>"><?= e($sl['name'] . ' (' . $sl['position'] . ') — Rem: LKR ' . format_money($sl['remaining'])) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="small mt-1" id="advLimitHint"></div>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Date *</label><input type="date" name="advance_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Amount (LKR) *</label><input type="text" name="amount" class="form-control money-input" required></div>
        <div class="col-12"><label class="form-label small fw-semibold">Reason</label><input type="text" name="reason" class="form-control"></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="allow_over_limit" value="1" id="chkOverride"><label class="form-check-label small" for="chkOverride">Allow Over-Limit (Mark as Credit / Overdue)</label></div></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-warning fw-bold" type="submit">Issue Advance</button></div>
</form></div></div>

<!-- Edit Monthly Salary Limit Modal -->
<div class="modal fade" id="limitModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="update_limit"><input type="hidden" name="staff_id" id="lmStaffId">
    <div class="modal-header"><h5 class="modal-title fw-bold">Edit Monthly Limit: <span id="lmName"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Basic Salary (LKR)</label><input type="text" name="basic_salary" id="lmBasic" class="form-control money-input" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Monthly Salary Limit (LKR)</label><input type="text" name="monthly_salary_limit" id="lmLimit" class="form-control money-input" required></div>
        <div class="col-12 small text-muted">Advances issued above this limit will be flagged as <strong>OVERDUE / CREDIT</strong>.</div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save Limit</button></div>
</form></div></div>

<!-- Edit Advance Modal -->
<div class="modal fade" id="editAdvModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="edit_advance"><input type="hidden" name="advance_id" id="eaId">
    <div class="modal-header"><h5 class="modal-title fw-bold">Edit Advance: <span id="eaName"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Date</label><input type="date" name="advance_date" id="eaDate" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Issued (LKR)</label><input type="text" name="amount" id="eaAmt" class="form-control money-input" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Repaid (LKR)</label><input type="text" name="repaid_amount" id="eaRepaid" class="form-control money-input" required></div>
        <div class="col-12"><label class="form-label small fw-semibold">Reason</label><input type="text" name="reason" id="eaReason" class="form-control"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save Changes</button></div>
</form></div></div>

<!-- Repay Advance Modal -->
<div class="modal fade" id="repayAdvModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="repay_advance"><input type="hidden" name="advance_id" id="raId">
    <div class="modal-header"><h5 class="modal-title fw-bold">Repay Advance: <span id="raName"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Date</label><input type="date" name="repay_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Amount (LKR)</label><input type="text" name="repay_amount" id="raAmt" class="form-control money-input" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Method</label><select name="repay_method" class="form-select"><option value="cash">Cash</option><option value="bank">Bank</option></select></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success fw-bold" type="submit">Record Repayment</button></div>
</form></div></div>

<!-- Edit Salary Modal -->
<div class="modal fade" id="editSalModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="edit_salary"><input type="hidden" name="salary_id" id="esId">
    <div class="modal-header"><h5 class="modal-title fw-bold">Edit Salary: <span id="esName"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Basic Salary</label><input type="text" name="basic_salary" id="esBasic" class="form-control money-input" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Allowances</label><input type="text" name="allowances" id="esAllow" class="form-control money-input"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Adv. Deduction</label><input type="text" name="advance_deduction" id="esAdv" class="form-control money-input"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Other Deduction</label><input type="text" name="other_deductions" id="esOth" class="form-control money-input"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Already Paid</label><input type="text" name="paid_amount" id="esPaid" class="form-control money-input"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Notes</label><textarea name="notes" id="esNotes" class="form-control" rows="2"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save Salary</button></div>
</form></div></div>

<!-- Pay Salary Modal -->
<div class="modal fade" id="paySalModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="pay_salary"><input type="hidden" name="salary_id" id="psId">
    <div class="modal-header"><h5 class="modal-title fw-bold">Pay Salary: <span id="psName"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Payment Date *</label><input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Method</label><select name="payment_method" class="form-select"><option value="cash">Cash</option><option value="bank">Bank Transfer</option><option value="cheque">Cheque</option></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Advance Deduction (LKR)</label><input type="text" name="advance_deduction" class="form-control money-input" value="0"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Net Cash Paid (LKR)</label><input type="text" name="amount" id="psAmount" class="form-control money-input" required></div>
        <div class="col-12"><label class="form-label small fw-semibold">Reference</label><input type="text" name="reference" class="form-control"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success fw-bold" type="submit">Record Payment</button></div>
</form></div></div>
<?php
$extraScripts = <<<'HTML'
<script>
const fmtM = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
document.getElementById('paySalModal')?.addEventListener('show.bs.modal', e => {
    const b = e.relatedTarget;
    document.getElementById('psId').value = b.dataset.id;
    document.getElementById('psName').textContent = b.dataset.name;
    document.getElementById('psAmount').value = fmtM(b.dataset.bal);
});
document.querySelectorAll('.btn-edit-limit').forEach(b => b.addEventListener('click', () => {
    document.getElementById('lmStaffId').value = b.dataset.id;
    document.getElementById('lmName').textContent = b.dataset.name;
    document.getElementById('lmBasic').value = fmtM(b.dataset.basic);
    document.getElementById('lmLimit').value = fmtM(b.dataset.limit);
    new bootstrap.Modal(document.getElementById('limitModal')).show();
}));
document.querySelectorAll('.btn-quick-adv').forEach(b => b.addEventListener('click', () => {
    document.getElementById('advStaffSel').value = b.dataset.id;
    document.getElementById('advStaffSel').dispatchEvent(new Event('change'));
    new bootstrap.Modal(document.getElementById('advModal')).show();
}));
document.getElementById('advStaffSel')?.addEventListener('change', function () {
    const opt = this.selectedOptions[0];
    const hint = document.getElementById('advLimitHint');
    if (!opt || !hint) return;
    const lim = parseFloat(opt.dataset.limit || 0);
    const rem = parseFloat(opt.dataset.rem || 0);
    hint.innerHTML = rem < 0
        ? '<span class="text-danger fw-bold">Already OVERDUE / CREDIT by LKR ' + fmtM(Math.abs(rem)) + ' (Limit: LKR ' + fmtM(lim) + ')</span>'
        : '<span class="text-muted">Monthly Limit: <strong>LKR ' + fmtM(lim) + '</strong> &bull; Remaining: <strong class="text-success">LKR ' + fmtM(rem) + '</strong></span>';
});
document.querySelectorAll('.btn-edit-adv').forEach(b => b.addEventListener('click', () => {
    const a = JSON.parse(b.dataset.adv);
    document.getElementById('eaId').value = a.id;
    document.getElementById('eaName').textContent = a.full_name;
    document.getElementById('eaDate').value = a.advance_date;
    document.getElementById('eaAmt').value = fmtM(a.amount);
    document.getElementById('eaRepaid').value = fmtM(a.repaid_amount);
    document.getElementById('eaReason').value = a.reason || '';
    new bootstrap.Modal(document.getElementById('editAdvModal')).show();
}));
document.querySelectorAll('.btn-repay-adv').forEach(b => b.addEventListener('click', () => {
    document.getElementById('raId').value = b.dataset.id;
    document.getElementById('raName').textContent = b.dataset.name;
    document.getElementById('raAmt').value = fmtM(b.dataset.rem);
    new bootstrap.Modal(document.getElementById('repayAdvModal')).show();
}));
document.querySelectorAll('.btn-edit-sal').forEach(b => b.addEventListener('click', () => {
    const s = JSON.parse(b.dataset.sal);
    document.getElementById('esId').value = s.id;
    document.getElementById('esName').textContent = s.full_name;
    document.getElementById('esBasic').value = fmtM(s.basic_salary);
    document.getElementById('esAllow').value = fmtM(s.allowances);
    document.getElementById('esAdv').value = fmtM(s.advance_deduction);
    document.getElementById('esOth').value = fmtM(s.other_deductions);
    document.getElementById('esPaid').value = fmtM(s.paid_amount);
    document.getElementById('esNotes').value = s.notes || '';
    new bootstrap.Modal(document.getElementById('editSalModal')).show();
}));
</script>
HTML;
require dirname(__DIR__) . '/includes/footer.php';
?>
