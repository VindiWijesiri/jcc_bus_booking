<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('finance.view');

$pageTitle = 'Staff Salary & Advances';
$staffList = db()->query("SELECT * FROM staff WHERE employment_status='active' ORDER BY full_name ASC")->fetchAll();
$month = $_GET['month'] ?? date('Y-m');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('employees.manage')) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'generate_month') {
            $genMonth = preg_match('/^\d{4}-\d{2}$/', $_POST['salary_month'] ?? '') ? $_POST['salary_month'] : date('Y-m');
            $created = 0;
            foreach ($staffList as $st) {
                if ((float)$st['basic_salary'] <= 0) continue;
                $chk = db()->prepare('SELECT id FROM salaries WHERE staff_id=? AND salary_month=?');
                $chk->execute([(int)$st['id'], $genMonth]);
                if ($chk->fetch()) continue;
                $net = (float)$st['basic_salary'];
                db()->prepare('INSERT INTO salaries (staff_id, salary_month, basic_salary, net_salary, status) VALUES (?,?,?,?,?)')
                    ->execute([(int)$st['id'], $genMonth, $net, $net, 'pending']);
                $created++;
            }
            audit_log('generate_salaries', 'salaries', null, null, ['month' => $genMonth, 'created' => $created]);
            set_flash('success', "Generated $created salary record(s) for $genMonth.");
            redirect('admin/finance/salaries.php?month=' . urlencode($genMonth));
        }

        if ($action === 'give_advance') {
            $staffId = (int)($_POST['staff_id'] ?? 0);
            $amount = parse_money($_POST['amount'] ?? 0);
            if ($amount <= 0) throw new RuntimeException('Advance amount must be positive.');
            $date = trim($_POST['advance_date'] ?? date('Y-m-d'));
            $reason = trim($_POST['reason'] ?? '');
            db()->prepare('INSERT INTO staff_advances (staff_id, advance_date, amount, reason, created_by) VALUES (?,?,?,?,?)')
                ->execute([$staffId, $date, $amount, $reason ?: null, current_user()['id']]);
            $advId = (int)db()->lastInsertId();
            // Advance is cash outflow now; deducting it from salary later reduces cash payable to avoid double counting!
            FinanceModel::recordCashTx('cash_expense', 'out', $amount, $date, "Salary advance (Staff #$staffId)", null, 'staff_advances', $advId);
            audit_log('staff_advance', 'salaries', $advId, null, ['staff_id' => $staffId, 'amount' => $amount]);
            set_flash('success', 'Salary advance recorded (' . format_money($amount, true) . ').');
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
                    $newNet = max(0, (float)$sal['basic_salary'] + (float)$sal['allowances'] - $newAdvDed - (float)$sal['other_deductions']);
                    $pdo->prepare('UPDATE salaries SET advance_deduction=?, net_salary=? WHERE id=?')->execute([$newAdvDed, $newNet, $salId]);
                    // Apply repayment to oldest outstanding advance (prevents double counting cash!)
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
                    $newStatus = ($newPaid >= (float)$sal['net_salary']) ? 'paid' : 'partial';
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

$sStmt = db()->prepare('SELECT s.*, st.employee_code, st.full_name, st.position FROM salaries s INNER JOIN staff st ON st.id = s.staff_id WHERE s.salary_month = ? ORDER BY st.full_name ASC');
$sStmt->execute([$month]);
$salaries = $sStmt->fetchAll();

$advances = db()->query("SELECT a.*, st.full_name, st.employee_code FROM staff_advances a INNER JOIN staff st ON st.id = a.staff_id WHERE a.status IN ('outstanding','partial') ORDER BY a.advance_date DESC")->fetchAll();
$pendingTotal = array_sum(array_map(static fn($r) => max(0, (float)$r['net_salary'] - (float)$r['paid_amount']), $salaries));
$advTotal = array_sum(array_map(static fn($r) => max(0, (float)$r['amount'] - (float)$r['repaid_amount']), $advances));

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-md-6"><div class="kpi-card accent-amber"><div class="kpi-label">Outstanding Salary (<?= e($month) ?>)</div><div class="kpi-value">LKR <?= e(format_money($pendingTotal)) ?></div></div></div>
    <div class="col-md-6"><div class="kpi-card accent-red"><div class="kpi-label">Outstanding Staff Advances</div><div class="kpi-value">LKR <?= e(format_money($advTotal)) ?></div></div></div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex gap-2 align-items-center">
        <input type="month" name="month" class="form-control form-control-sm" value="<?= e($month) ?>" onchange="this.form.submit()">
    </form>
    <?php if (has_permission('employees.manage')): ?>
        <div class="d-flex gap-2">
            <form method="post" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="generate_month">
                <input type="hidden" name="salary_month" value="<?= e($month) ?>">
                <button class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Generate <?= e($month) ?></button>
            </form>
            <button class="btn btn-warning btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#advModal"><i class="fa-solid fa-hand-holding-dollar me-1"></i>Issue Advance</button>
        </div>
    <?php endif; ?>
</div>

<div class="erp-panel mb-4">
    <div class="erp-panel-header"><h6>Monthly Payroll — <?= e($month) ?></h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Employee</th><th class="text-end">Basic</th><th class="text-end">Adv. Deducted</th><th class="text-end">Net Payable</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($salaries as $r):
                    $bal = max(0, (float)$r['net_salary'] - (float)$r['paid_amount']);
                ?>
                    <tr>
                        <td><div class="fw-bold"><?= e($r['full_name']) ?> <?php if ($r['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></div><div class="small text-muted"><?= e($r['employee_code']) ?> &bull; <?= e($r['position']) ?></div></td>
                        <td class="text-end tabular-nums"><?= e(format_money($r['basic_salary'])) ?></td>
                        <td class="text-end tabular-nums text-warning"><?= e(format_money($r['advance_deduction'])) ?></td>
                        <td class="text-end tabular-nums fw-bold"><?= e(format_money($r['net_salary'])) ?></td>
                        <td class="text-end tabular-nums text-success"><?= e(format_money($r['paid_amount'])) ?></td>
                        <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($bal)) ?></td>
                        <td><span class="badge bg-<?= $r['status']==='paid'?'success':($r['status']==='partial'?'info':'warning text-dark') ?>"><?= e(strtoupper($r['status'])) ?></span></td>
                        <td>
                            <?php if (has_permission('employees.manage') && $bal > 0): ?>
                                <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#paySalModal" data-id="<?= (int)$r['id'] ?>" data-name="<?= e($r['full_name']) ?>" data-bal="<?= e(number_format($bal,2,'.','')) ?>">Pay</button>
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

<div class="erp-panel">
    <div class="erp-panel-header"><h6>Outstanding Staff Advances</h6></div>
    <div class="table-responsive">
        <table class="table table-erp mb-0">
            <thead><tr><th>Employee</th><th>Date</th><th class="text-end">Issued</th><th class="text-end">Repaid</th><th class="text-end">Remaining</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($advances as $av): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($av['full_name']) ?></td>
                        <td><?= e(format_date($av['advance_date'])) ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($av['amount'])) ?></td>
                        <td class="text-end tabular-nums text-success"><?= e(format_money($av['repaid_amount'])) ?></td>
                        <td class="text-end tabular-nums text-danger fw-bold"><?= e(format_money((float)$av['amount'] - (float)$av['repaid_amount'])) ?></td>
                        <td><span class="badge bg-warning text-dark"><?= e(strtoupper($av['status'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$advances): ?><tr><td colspan="6" class="text-center py-3 text-muted">No outstanding staff advances.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Advance Modal -->
<div class="modal fade" id="advModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="give_advance">
    <div class="modal-header"><h5 class="modal-title fw-bold">Issue Staff Advance</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label small fw-semibold">Staff Member *</label><select name="staff_id" class="form-select" required><?php foreach ($staffList as $st): ?><option value="<?= (int)$st['id'] ?>"><?= e($st['full_name'] . ' (' . $st['position'] . ')') ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Date *</label><input type="date" name="advance_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Amount (LKR) *</label><input type="text" name="amount" class="form-control money-input" required></div>
        <div class="col-12"><label class="form-label small fw-semibold">Reason</label><input type="text" name="reason" class="form-control"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-warning fw-bold" type="submit">Issue Advance</button></div>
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
$extraScripts = "<script>document.getElementById('paySalModal')?.addEventListener('show.bs.modal', e => { const b = e.relatedTarget; document.getElementById('psId').value = b.dataset.id; document.getElementById('psName').textContent = b.dataset.name; document.getElementById('psAmount').value = JCCMoney.format(b.dataset.bal); });</script>";
require dirname(__DIR__) . '/includes/footer.php';
?>
