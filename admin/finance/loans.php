<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('finance.view');

$pageTitle = 'Loans & Installments';
$buses = BusModel::allBuses(false);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('finance.manage')) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_loan') {
            $principal = parse_money($_POST['principal_amount'] ?? 0);
            $installment = parse_money($_POST['installment_amount'] ?? 0);
            $rem = parse_money($_POST['remaining_principal'] ?? $principal);
            if ($principal <= 0) throw new RuntimeException('Principal must be positive.');
            $code = generate_ref('LN');
            db()->prepare(
                'INSERT INTO loans (loan_code, lender, purpose, bus_id, principal_amount, interest_rate, start_date, installment_amount, payment_frequency, next_due_date, remaining_principal, notes, is_demo)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0)'
            )->execute([
                $code, trim($_POST['lender'] ?? ''), trim($_POST['purpose'] ?? ''), !empty($_POST['bus_id'])?(int)$_POST['bus_id']:null,
                $principal, (float)($_POST['interest_rate'] ?? 0), trim($_POST['start_date'] ?? date('Y-m-d')),
                $installment, $_POST['payment_frequency'] ?? 'monthly', trim($_POST['next_due_date'] ?? '') ?: null, $rem, trim($_POST['notes'] ?? '') ?: null
            ]);
            audit_log('create_loan', 'loans', db()->lastInsertId(), null, ['code' => $code, 'principal' => $principal]);
            set_flash('success', "Loan $code recorded.");
            redirect('admin/finance/loans.php');
        }
        if ($action === 'pay_installment') {
            $loanId = (int)($_POST['loan_id'] ?? 0);
            $principalPortion = parse_money($_POST['principal_portion'] ?? 0);
            $interestPortion = parse_money($_POST['interest_portion'] ?? 0);
            $totalPaid = round($principalPortion + $interestPortion, 2);
            if ($totalPaid <= 0) throw new RuntimeException('Installment total must be positive.');
            $date = trim($_POST['payment_date'] ?? date('Y-m-d'));
            $method = in_array($_POST['payment_method'] ?? 'bank', ['cash','bank','cheque'], true) ? $_POST['payment_method'] : 'bank';

            $pdo = db();
            $pdo->beginTransaction();
            $lStmt = $pdo->prepare('SELECT * FROM loans WHERE id = ? FOR UPDATE');
            $lStmt->execute([$loanId]);
            $loan = $lStmt->fetch();
            if (!$loan) throw new RuntimeException('Loan not found.');

            $pdo->prepare('INSERT INTO loan_installments (loan_id, payment_date, total_paid, principal_portion, interest_portion, payment_method, reference, created_by) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$loanId, $date, $totalPaid, $principalPortion, $interestPortion, $method, trim($_POST['reference'] ?? '') ?: null, current_user()['id']]);
            $instId = (int)$pdo->lastInsertId();

            $newRem = max(0, round((float)$loan['remaining_principal'] - $principalPortion, 2));
            $newSt = $newRem <= 0 ? 'settled' : 'active';
            $pdo->prepare('UPDATE loans SET remaining_principal=?, status=? WHERE id=?')->execute([$newRem, $newSt, $loanId]);

            // Interest portion recorded separately as Loan Interest expense (NOT principal repayment!)
            if ($interestPortion > 0) {
                $intCatId = (int)$pdo->query("SELECT id FROM expense_categories WHERE slug='loan-interest' LIMIT 1")->fetchColumn() ?: 9;
                $pdo->prepare('INSERT INTO expenses (expense_ref, expense_date, category_id, bus_id, description, amount, payment_method, status, created_by) VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([generate_ref('INT'), $date, $intCatId, $loan['bus_id'], "Loan Interest – {$loan['loan_code']}", $interestPortion, $method, 'approved', current_user()['id']]);
            }
            if ($method === 'cash') {
                FinanceModel::recordCashTx('cash_expense', 'out', $totalPaid, $date, "Loan installment {$loan['loan_code']} (Principal: $principalPortion, Interest: $interestPortion)", $loan['bus_id'] ? (int)$loan['bus_id'] : null, 'loan_installments', $instId);
            }
            $pdo->commit();
            audit_log('pay_loan_installment', 'loans', $loanId, null, ['principal' => $principalPortion, 'interest' => $interestPortion]);
            set_flash('success', 'Installment recorded with principal & interest cleanly separated.');
            redirect('admin/finance/loans.php');
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        set_flash('danger', $e->getMessage());
    }
}

$loans = db()->query('SELECT l.*, b.bus_code FROM loans l LEFT JOIN buses b ON b.id = l.bus_id ORDER BY l.status ASC, l.next_due_date ASC')->fetchAll();
$outstandingTotal = (float)db()->query("SELECT COALESCE(SUM(remaining_principal),0) FROM loans WHERE status IN ('active','overdue')")->fetchColumn();
$history = db()->query('SELECT li.*, l.loan_code, l.lender FROM loan_installments li INNER JOIN loans l ON l.id = li.loan_id ORDER BY li.payment_date DESC, li.id DESC LIMIT 30')->fetchAll();

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-md-6"><div class="kpi-card accent-red"><div class="kpi-label">Total Outstanding Loan Principal</div><div class="kpi-value">LKR <?= e(format_money($outstandingTotal)) ?></div></div></div>
    <div class="col-md-6 d-flex align-items-center justify-content-md-end">
        <?php if (has_permission('finance.manage')): ?>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#loanModal"><i class="fa-solid fa-plus me-1"></i>Record New Loan</button>
        <?php endif; ?>
    </div>
</div>

<div class="erp-panel mb-4">
    <div class="erp-panel-header"><h6>Active &amp; Historical Loans</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Loan / Lender</th><th>Purpose</th><th class="text-end">Principal</th><th>Rate</th><th class="text-end">Remaining</th><th>Next Due</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($loans as $l): ?>
                    <tr>
                        <td><div class="fw-bold"><?= e($l['loan_code']) ?> <?php if ($l['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></div><div class="small text-muted"><?= e($l['lender']) ?></div></td>
                        <td><?= e($l['purpose']) ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($l['principal_amount'])) ?></td>
                        <td><?= e($l['interest_rate']) ?>%</td>
                        <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($l['remaining_principal'])) ?></td>
                        <td><?= e(format_date($l['next_due_date'])) ?></td>
                        <td><span class="badge bg-<?= $l['status']==='settled'?'success':($l['status']==='overdue'?'danger':'primary') ?>"><?= e(strtoupper($l['status'])) ?></span></td>
                        <td>
                            <?php if (has_permission('finance.manage') && $l['status'] !== 'settled'): ?>
                                <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#instModal" data-id="<?= (int)$l['id'] ?>" data-code="<?= e($l['loan_code']) ?>">Pay Inst.</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="erp-panel">
    <div class="erp-panel-header"><h6>Installment Repayment History (Principal vs Interest Separated)</h6></div>
    <div class="table-responsive">
        <table class="table table-erp mb-0">
            <thead><tr><th>Date</th><th>Loan</th><th>Method</th><th class="text-end">Principal</th><th class="text-end">Interest Exp.</th><th class="text-end">Total Paid</th></tr></thead>
            <tbody>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td><?= e(format_date($h['payment_date'])) ?></td>
                        <td><?= e($h['loan_code'] . ' – ' . $h['lender']) ?></td>
                        <td><?= e(strtoupper($h['payment_method'])) ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($h['principal_portion'])) ?></td>
                        <td class="text-end tabular-nums text-danger"><?= e(format_money($h['interest_portion'])) ?></td>
                        <td class="text-end tabular-nums fw-bold"><?= e(format_money($h['total_paid'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$history): ?><tr><td colspan="6" class="text-center py-3 text-muted">No installments recorded yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Loan Modal -->
<div class="modal fade" id="loanModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_loan">
    <div class="modal-header"><h5 class="modal-title fw-bold">Record Loan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Lender *</label><input type="text" name="lender" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Related Bus</label><select name="bus_id" class="form-select"><option value="">General</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label small fw-semibold">Purpose *</label><input type="text" name="purpose" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Principal Amount (LKR) *</label><input type="text" name="principal_amount" class="form-control money-input" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Remaining Principal (LKR)</label><input type="text" name="remaining_principal" class="form-control money-input" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Interest Rate (%)</label><input type="number" step="0.01" name="interest_rate" class="form-control" value="12"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Installment (LKR)</label><input type="text" name="installment_amount" class="form-control money-input"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Frequency</label><select name="payment_frequency" class="form-select"><option value="monthly">Monthly</option><option value="weekly">Weekly</option><option value="quarterly">Quarterly</option></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Start Date</label><input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Next Due Date</label><input type="date" name="next_due_date" class="form-control"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save Loan</button></div>
</form></div></div>

<!-- Installment Modal -->
<div class="modal fade" id="instModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="pay_installment"><input type="hidden" name="loan_id" id="instLoanId">
    <div class="modal-header"><h5 class="modal-title fw-bold">Record Installment: <span id="instLoanCode"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Payment Date *</label><input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Method</label><select name="payment_method" class="form-select"><option value="bank">Bank Transfer</option><option value="cash">Cash</option><option value="cheque">Cheque</option></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Principal Portion (LKR) *</label><input type="text" name="principal_portion" class="form-control money-input" required value="0"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Interest Portion (LKR) *</label><input type="text" name="interest_portion" class="form-control money-input" required value="0"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Reference</label><input type="text" name="reference" class="form-control"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success fw-bold" type="submit">Record Installment</button></div>
</form></div></div>
<?php
$extraScripts = "<script>document.getElementById('instModal')?.addEventListener('show.bs.modal', e => { document.getElementById('instLoanId').value = e.relatedTarget.dataset.id; document.getElementById('instLoanCode').textContent = e.relatedTarget.dataset.code; });</script>";
require dirname(__DIR__) . '/includes/footer.php';
?>
