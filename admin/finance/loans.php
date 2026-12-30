<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/loan_service.php';
require_permission('finance.view');

$pageTitle = 'Loans & Installments';
$canManage = has_permission('finance.manage');
loan_ensure_schema();
$buses = BusModel::allBuses(false);
$accounts = db()->query('SELECT id, bank_name, account_name, account_number FROM bank_accounts WHERE is_active = 1 ORDER BY bank_name, account_name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_loan') {
            $id = loan_save($_POST);
            set_flash('success', 'Loan recorded. Installment figures were calculated from the interest method.');
            redirect('admin/finance/loan.php?id=' . $id);
        }
        if ($action === 'pay_installment') {
            loan_record_payment($_POST);
            set_flash('success', 'Installment saved. The balance, remaining count, and ledger were updated.');
            $back = (int)($_POST['loan_id'] ?? 0);
            redirect($back ? 'admin/finance/loan.php?id=' . $back : 'admin/finance/loans.php');
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        set_flash('danger', $e->getMessage());
    }
}

loan_refresh_statuses();
$raw = db()->query(
    'SELECT l.*, b.bus_code, ba.bank_name, ba.account_name
     FROM loans l
     LEFT JOIN buses b ON b.id = l.bus_id
     LEFT JOIN bank_accounts ba ON ba.id = l.bank_account_id
     ORDER BY FIELD(l.status, "overdue", "active", "settled", "defaulted"), l.next_due_date ASC, l.id DESC'
)->fetchAll();
$loans = [];
foreach ($raw as $loan) {
    $loan['figures'] = loan_figures($loan, loan_payments((int)$loan['id']));
    $loans[] = $loan;
}
$summary = loan_summary($loans);

require dirname(__DIR__) . '/includes/header.php';
$money = static fn($n) => 'LKR ' . format_money($n);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h5 class="mb-0 fw-bold">Loan Management</h5>
        <div class="small text-muted">Interest, installments, and balances update from the payment history.</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/loan-export.php?format=csv')) ?>">CSV</a>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/loan-export.php?format=pdf')) ?>" target="_blank">PDF</a>
        <?php if ($canManage): ?>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#loanModal"><i class="fa-solid fa-plus me-1"></i>New loan</button>
        <?php endif; ?>
    </div>
</div>

<div class="row g-2 mb-4">
    <?php
    $cards = [
        ['Active loans', $summary['active'], false],
        ['Original amount', $money($summary['principal']), false],
        ['Total interest', $money($summary['interest']), false],
        ['Total repayment', $money($summary['repayment']), false],
        ['Installments paid', $summary['paid_count'], false],
        ['Installments left', $summary['remaining_count'], false],
        ['Amount paid', $money($summary['amount_paid']), false],
        ['Outstanding', $money($summary['outstanding']), true],
        ['Monthly commitment', $money($summary['monthly_commit']), false],
        ['Due within 10 days', $summary['upcoming'], false],
        ['Overdue', $summary['overdue'], true],
        ['Fully settled', $summary['settled'], false],
    ];
    foreach ($cards as [$label, $value, $alert]): ?>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="kpi-card <?= $alert ? 'accent-red' : 'accent-gold' ?> h-100">
                <div class="kpi-label"><?= e($label) ?></div>
                <div class="kpi-value fs-6"><?= e((string)$value) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="erp-panel mb-4">
    <div class="erp-panel-header"><h6>Loan accounts</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Reference / provider</th>
                    <th>From account</th>
                    <th class="text-end">Loan</th>
                    <th class="text-end">Installment</th>
                    <th class="text-end">Paid</th>
                    <th class="text-end">Outstanding</th>
                    <th>Next due</th>
                    <th>Left</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($loans as $l): $f = $l['figures']; ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?= e($l['loan_code']) ?><?php if ($l['is_demo']): ?> <span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></div>
                            <div class="small text-muted"><?= e($l['lender']) ?> · <?= e(ucfirst($l['provider_type'] ?? 'bank')) ?> · <?= e(ucfirst($l['interest_type'] ?? 'fixed')) ?> <?= e($l['interest_rate']) ?>%</div>
                        </td>
                        <td class="small"><?= e($l['bank_name'] ? $l['bank_name'] . ' · ' . $l['account_name'] : '—') ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($f['principal'])) ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($f['installment'])) ?></td>
                        <td class="text-end tabular-nums"><?= (int)$f['paid_count'] ?> / <?= (int)$f['term'] ?></td>
                        <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($f['outstanding'])) ?></td>
                        <td><?= e($f['next_due'] ? format_date($f['next_due']) : '—') ?></td>
                        <td><?= (int)$f['months_left'] ?> mo</td>
                        <td><span class="badge bg-<?= $l['status']==='settled'?'success':($l['status']==='overdue'?'danger':'primary') ?>"><?= e(strtoupper($l['status'])) ?></span></td>
                        <td class="text-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/finance/loan.php?id=' . (int)$l['id'])) ?>">Open</a>
                            <?php if ($canManage && $l['status'] !== 'settled'): ?>
                                <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#instModal"
                                    data-id="<?= (int)$l['id'] ?>" data-code="<?= e($l['loan_code']) ?>"
                                    data-no="<?= (int)$f['paid_count'] + 1 ?>"
                                    data-principal="<?= e(number_format(loan_next_split($l, $f)['principal'], 2, '.', '')) ?>"
                                    data-interest="<?= e(number_format(loan_next_split($l, $f)['interest'], 2, '.', '')) ?>">Pay</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$loans): ?><tr><td colspan="10" class="text-center py-4 text-muted">No loans recorded yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="loanModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_loan">
    <div class="modal-header"><h5 class="modal-title fw-bold">New loan account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">From account</label>
            <select name="bank_account_id" class="form-select"><option value="">Not linked to a bank account</option><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['bank_name'] . ' · ' . $a['account_name'] . ' · ' . $a['account_number']) ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Loan reference</label><input name="loan_code" class="form-control" placeholder="Leave blank to generate"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Provider type *</label>
            <select name="provider_type" class="form-select"><option value="bank">Bank</option><option value="institution">Financial institution</option><option value="individual">Individual</option><option value="other">Other</option></select>
        </div>
        <div class="col-md-8"><label class="form-label small fw-semibold">Loan provider *</label><input name="lender" class="form-control" required></div>
        <div class="col-md-8"><label class="form-label small fw-semibold">Purpose *</label><input name="purpose" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Related bus</label><select name="bus_id" class="form-select"><option value="">General</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Loan amount (LKR) *</label><input name="principal_amount" class="form-control money-input" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Interest rate % *</label><input type="number" step="0.01" min="0" name="interest_rate" class="form-control" value="0" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Interest type *</label>
            <select name="interest_type" class="form-select"><option value="fixed">Fixed</option><option value="reducing">Reducing balance</option></select>
        </div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Start date *</label><input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">End date</label><input type="date" name="end_date" class="form-control"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Payment day</label><input type="number" min="1" max="31" name="payment_day" class="form-control" placeholder="1–31"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Frequency *</label>
            <select name="payment_frequency" class="form-select"><option value="monthly">Monthly</option><option value="weekly">Weekly</option><option value="other">Other</option><option value="quarterly">Quarterly</option><option value="yearly">Yearly</option></select>
        </div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Number of installments</label><input type="number" min="1" name="term_count" class="form-control" placeholder="From the dates if blank"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Installment amount</label><input name="installment_amount" class="form-control money-input" placeholder="Calculated if blank"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">First due date</label><input type="date" name="next_due_date" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Outstanding principal</label><input name="remaining_principal" class="form-control money-input" placeholder="Same as loan amount"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Installments already paid</label><input type="number" min="0" name="opening_installments_paid" class="form-control" value="0"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Amount already paid</label><input name="opening_amount_paid" class="form-control money-input" value="0"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Remarks</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save loan</button></div>
</form></div></div>

<div class="modal fade" id="instModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" enctype="multipart/form-data" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="pay_installment"><input type="hidden" name="loan_id" id="instLoanId">
    <div class="modal-header"><h5 class="modal-title fw-bold">Record installment <span id="instLoanCode"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Payment date *</label><input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Installment number *</label><input type="number" min="1" name="installment_no" id="instNo" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Method *</label><select name="payment_method" class="form-select"><option value="bank">Bank</option><option value="cash">Cash</option><option value="cheque">Cheque</option></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Principal (LKR) *</label><input name="principal_portion" id="instPrincipal" class="form-control money-input" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Interest (LKR) *</label><input name="interest_portion" id="instInterest" class="form-control money-input" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Paid from account</label>
            <select name="paid_from_account" class="form-select"><option value="">Cash — no bank account</option><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['bank_name'] . ' · ' . $a['account_number']) ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Transaction reference</label><input name="reference" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Receipt / bank slip</label><input type="file" name="receipt" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Remarks</label><input name="notes" class="form-control"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success fw-bold" type="submit">Save payment</button></div>
</form></div></div>
<?php endif; ?>
<?php
$extraScripts = <<<'JS'
<script>
document.getElementById('instModal')?.addEventListener('show.bs.modal', function (e) {
    var t = e.relatedTarget;
    if (!t) return;
    document.getElementById('instLoanId').value = t.dataset.id || '';
    document.getElementById('instLoanCode').textContent = t.dataset.code || '';
    document.getElementById('instNo').value = t.dataset.no || '';
    document.getElementById('instPrincipal').value = t.dataset.principal || '';
    document.getElementById('instInterest').value = t.dataset.interest || '';
});
</script>
JS;
require dirname(__DIR__) . '/includes/footer.php';
