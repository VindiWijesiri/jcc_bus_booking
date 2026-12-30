<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/loan_service.php';
require_permission('finance.view');

$canManage = has_permission('finance.manage');
loan_ensure_schema();
$id = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    require_csrf();
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'update_loan') {
            loan_save($_POST, (int)($_POST['loan_id'] ?? 0));
            set_flash('success', 'Loan details updated and recalculated.');
            redirect('admin/finance/loan.php?id=' . (int)$_POST['loan_id']);
        }
        if ($action === 'pay_installment') {
            loan_record_payment($_POST);
            set_flash('success', 'Installment saved. The balance, remaining count, and ledger were updated.');
            redirect('admin/finance/loan.php?id=' . (int)$_POST['loan_id']);
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        set_flash('danger', $e->getMessage());
    }
}

$stmt = db()->prepare(
    'SELECT l.*, b.bus_code, ba.bank_name, ba.account_name, ba.account_number
     FROM loans l
     LEFT JOIN buses b ON b.id = l.bus_id
     LEFT JOIN bank_accounts ba ON ba.id = l.bank_account_id
     WHERE l.id = ?'
);
$stmt->execute([$id]);
$loan = $stmt->fetch();
if (!$loan) {
    set_flash('danger', 'Loan not found.');
    redirect('admin/finance/loans.php');
}
$payments = loan_payments($id);
$fig = loan_figures($loan, $payments);
$split = loan_next_split($loan, $fig);
$schedule = loan_schedule($loan, $payments, $fig);
$accounts = db()->query('SELECT id, bank_name, account_name, account_number FROM bank_accounts WHERE is_active = 1 ORDER BY bank_name')->fetchAll();
$buses = BusModel::allBuses(false);
$audits = [];
try {
    $a = db()->prepare("SELECT action, created_at, new_value FROM audit_logs WHERE module = 'loans' AND record_id = ? ORDER BY id DESC LIMIT 20");
    $a->execute([(string)$id]);
    $audits = $a->fetchAll();
} catch (Throwable $e) {
    $audits = [];
}

$pageTitle = 'Loan ' . $loan['loan_code'];
require dirname(__DIR__) . '/includes/header.php';
$providers = ['bank' => 'Bank', 'institution' => 'Financial institution', 'individual' => 'Individual', 'other' => 'Other'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <a href="<?= e(url('admin/finance/loans.php')) ?>" class="small text-decoration-none">All loans</a>
        <h5 class="mb-0 fw-bold"><?= e($loan['loan_code']) ?> · <?= e($loan['lender']) ?></h5>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/loan-export.php?format=csv&id=' . $id)) ?>">CSV</a>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/finance/loan-export.php?format=pdf&id=' . $id)) ?>" target="_blank">PDF</a>
        <?php if ($canManage): ?>
            <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editLoan">Edit</button>
            <?php if ($loan['status'] !== 'settled'): ?>
                <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#payLoan">Record payment</button>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="erp-panel h-100">
            <div class="erp-panel-header"><h6>Loan account</h6></div>
            <div class="erp-panel-body">
                <div class="row g-3 small">
                    <div class="col-md-4"><div class="text-muted">Provider</div><div class="fw-semibold"><?= e($providers[$loan['provider_type']] ?? $loan['provider_type']) ?> · <?= e($loan['lender']) ?></div></div>
                    <div class="col-md-4"><div class="text-muted">From account</div><div class="fw-semibold"><?= e($loan['bank_name'] ? $loan['bank_name'] . ' · ' . $loan['account_number'] : 'Not linked') ?></div></div>
                    <div class="col-md-4"><div class="text-muted">Interest</div><div class="fw-semibold"><?= e(ucfirst($loan['interest_type'])) ?> · <?= e($loan['interest_rate']) ?>%</div></div>
                    <div class="col-md-4"><div class="text-muted">Start</div><div class="fw-semibold"><?= e(format_date($loan['start_date'])) ?></div></div>
                    <div class="col-md-4"><div class="text-muted">End / final settlement</div><div class="fw-semibold"><?= e(format_date($fig['final_date'])) ?></div></div>
                    <div class="col-md-4"><div class="text-muted">Frequency</div><div class="fw-semibold"><?= e(ucfirst($loan['payment_frequency'])) ?><?= $loan['payment_day'] ? ' · day ' . (int)$loan['payment_day'] : '' ?></div></div>
                    <div class="col-md-4"><div class="text-muted">Original duration</div><div class="fw-semibold"><?= (int)$fig['duration_months'] ?> months</div></div>
                    <div class="col-md-4"><div class="text-muted">Months completed</div><div class="fw-semibold"><?= (int)$fig['months_done'] ?></div></div>
                    <div class="col-md-4"><div class="text-muted">Months remaining</div><div class="fw-semibold"><?= (int)$fig['months_left'] ?></div></div>
                    <div class="col-md-4"><div class="text-muted">Next installment</div><div class="fw-semibold"><?= e($fig['next_due'] ? format_date($fig['next_due']) : '—') ?></div></div>
                    <div class="col-md-8"><div class="text-muted">Purpose / remarks</div><div class="fw-semibold"><?= e($loan['purpose']) ?><?= $loan['notes'] ? ' — ' . e($loan['notes']) : '' ?></div></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="erp-panel h-100">
            <div class="erp-panel-header"><h6>Repayment progress</h6></div>
            <div class="erp-panel-body">
                <div class="d-flex justify-content-between small mb-1"><span>Repaid</span><strong><?= e((string)$fig['progress']) ?>%</strong></div>
                <div class="progress mb-3" style="height:10px"><div class="progress-bar" style="width:<?= e((string)$fig['progress']) ?>%;background:#0B1F3A"></div></div>
                <div class="small d-flex justify-content-between"><span>Original loan</span><span>LKR <?= e(format_money($fig['principal'])) ?></span></div>
                <div class="small d-flex justify-content-between"><span>Total interest</span><span>LKR <?= e(format_money($fig['interest'])) ?></span></div>
                <div class="small d-flex justify-content-between"><span>Total repayment</span><span>LKR <?= e(format_money($fig['repayment'])) ?></span></div>
                <div class="small d-flex justify-content-between"><span>Installment</span><span>LKR <?= e(format_money($fig['installment'])) ?></span></div>
                <div class="small d-flex justify-content-between"><span>Paid / remaining</span><span><?= (int)$fig['paid_count'] ?> / <?= (int)$fig['remaining_count'] ?></span></div>
                <div class="small d-flex justify-content-between"><span>Amount paid</span><span>LKR <?= e(format_money($fig['amount_paid'])) ?></span></div>
                <div class="small d-flex justify-content-between fw-bold text-danger"><span>Outstanding</span><span>LKR <?= e(format_money($fig['outstanding'])) ?></span></div>
            </div>
        </div>
    </div>
</div>

<div class="erp-panel mb-4">
    <div class="erp-panel-header"><h6>Installment schedule</h6></div>
    <div class="table-responsive">
        <table class="table table-erp mb-0">
            <thead><tr><th>#</th><th>Due</th><th class="text-end">Principal</th><th class="text-end">Interest</th><th class="text-end">Amount</th><th>Status</th><th>Paid on</th><th>Receipt</th></tr></thead>
            <tbody>
                <?php foreach ($schedule as $row): ?>
                    <tr>
                        <td><?= (int)$row['no'] ?></td>
                        <td><?= e(format_date($row['due'])) ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($row['principal'])) ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($row['interest'])) ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($row['total'])) ?></td>
                        <td><span class="badge bg-<?= $row['state']==='paid'?'success':($row['state']==='overdue'?'danger':'secondary') ?>"><?= e(strtoupper($row['state'])) ?></span></td>
                        <td><?= e($row['payment'] ? format_date($row['payment']['payment_date']) : '—') ?></td>
                        <td><?php if (!empty($row['payment']['receipt_path'])): ?><a href="<?= e(url($row['payment']['receipt_path'])) ?>" target="_blank">View</a><?php else: ?>—<?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="erp-panel">
            <div class="erp-panel-header"><h6>Payment history</h6></div>
            <div class="table-responsive">
                <table class="table table-erp mb-0">
                    <thead><tr><th>#</th><th>Date</th><th>Method</th><th>Reference</th><th class="text-end">Principal</th><th class="text-end">Interest</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td><?= (int)$p['installment_no'] ?></td>
                                <td><?= e(format_date($p['payment_date'])) ?></td>
                                <td><?= e(strtoupper($p['payment_method'])) ?></td>
                                <td><?= e($p['reference'] ?: '—') ?></td>
                                <td class="text-end tabular-nums"><?= e(format_money($p['principal_portion'])) ?></td>
                                <td class="text-end tabular-nums"><?= e(format_money($p['interest_portion'])) ?></td>
                                <td class="text-end tabular-nums fw-bold"><?= e(format_money($p['total_paid'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$payments): ?><tr><td colspan="7" class="text-center py-3 text-muted">No payments recorded yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="erp-panel">
            <div class="erp-panel-header"><h6>Audit history</h6></div>
            <div class="erp-panel-body small">
                <?php if (!$audits): ?>
                    <div class="text-muted">No audit entries yet.</div>
                <?php endif; ?>
                <?php foreach ($audits as $log): ?>
                    <div class="d-flex justify-content-between border-bottom py-2">
                        <span class="fw-semibold"><?= e(str_replace('_', ' ', $log['action'])) ?></span>
                        <span class="text-muted"><?= e(format_date($log['created_at'])) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="editLoan" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="update_loan"><input type="hidden" name="loan_id" value="<?= $id ?>">
    <div class="modal-header"><h5 class="modal-title fw-bold">Edit loan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Reference *</label><input name="loan_code" class="form-control" value="<?= e($loan['loan_code']) ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">From account</label>
            <select name="bank_account_id" class="form-select"><option value="">Not linked</option><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (int)$loan['bank_account_id']===(int)$a['id']?'selected':'' ?>><?= e($a['bank_name'] . ' · ' . $a['account_number']) ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Provider type</label>
            <select name="provider_type" class="form-select"><?php foreach ($providers as $k => $label): ?><option value="<?= e($k) ?>" <?= ($loan['provider_type'] ?? '')===$k?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-md-8"><label class="form-label small fw-semibold">Provider *</label><input name="lender" class="form-control" value="<?= e($loan['lender']) ?>" required></div>
        <div class="col-md-8"><label class="form-label small fw-semibold">Purpose</label><input name="purpose" class="form-control" value="<?= e($loan['purpose']) ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Bus</label><select name="bus_id" class="form-select"><option value="">General</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>" <?= (int)$loan['bus_id']===(int)$b['id']?'selected':'' ?>><?= e($b['bus_code']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Amount</label><input name="principal_amount" class="form-control money-input" value="<?= e(number_format((float)$loan['principal_amount'], 2, '.', '')) ?>" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Rate %</label><input type="number" step="0.01" name="interest_rate" class="form-control" value="<?= e($loan['interest_rate']) ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Interest type</label>
            <select name="interest_type" class="form-select"><option value="fixed" <?= ($loan['interest_type'] ?? '')==='fixed'?'selected':'' ?>>Fixed</option><option value="reducing" <?= ($loan['interest_type'] ?? '')==='reducing'?'selected':'' ?>>Reducing balance</option></select>
        </div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Start</label><input type="date" name="start_date" class="form-control" value="<?= e($loan['start_date']) ?>" required></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">End</label><input type="date" name="end_date" class="form-control" value="<?= e($loan['end_date']) ?>"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Payment day</label><input type="number" min="1" max="31" name="payment_day" class="form-control" value="<?= e((string)$loan['payment_day']) ?>"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Frequency</label>
            <select name="payment_frequency" class="form-select"><?php foreach (['monthly','weekly','other','quarterly','yearly'] as $fq): ?><option value="<?= $fq ?>" <?= $loan['payment_frequency']===$fq?'selected':'' ?>><?= e(ucfirst($fq)) ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Installments</label><input type="number" min="1" name="term_count" class="form-control" value="<?= (int)$loan['term_count'] ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Installment amount</label><input name="installment_amount" class="form-control money-input" value="<?= e(number_format((float)$loan['installment_amount'], 2, '.', '')) ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Next due</label><input type="date" name="next_due_date" class="form-control" value="<?= e($loan['next_due_date']) ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Outstanding principal</label><input name="remaining_principal" class="form-control money-input" value="<?= e(number_format((float)$loan['remaining_principal'], 2, '.', '')) ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Opening installments paid</label><input type="number" min="0" name="opening_installments_paid" class="form-control" value="<?= (int)$loan['opening_installments_paid'] ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Opening amount paid</label><input name="opening_amount_paid" class="form-control money-input" value="<?= e(number_format((float)$loan['opening_amount_paid'], 2, '.', '')) ?>"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Remarks</label><textarea name="notes" class="form-control" rows="2"><?= e($loan['notes']) ?></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save changes</button></div>
</form></div></div>

<div class="modal fade" id="payLoan" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" enctype="multipart/form-data" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="pay_installment"><input type="hidden" name="loan_id" value="<?= $id ?>">
    <div class="modal-header"><h5 class="modal-title fw-bold">Record installment <?= (int)$fig['paid_count'] + 1 ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Payment date *</label><input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Installment number *</label><input type="number" min="1" name="installment_no" class="form-control" value="<?= (int)$fig['paid_count'] + 1 ?>" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Method *</label><select name="payment_method" class="form-select"><option value="bank">Bank</option><option value="cash">Cash</option><option value="cheque">Cheque</option></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Principal</label><input name="principal_portion" class="form-control money-input" value="<?= e(number_format($split['principal'], 2, '.', '')) ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Interest</label><input name="interest_portion" class="form-control money-input" value="<?= e(number_format($split['interest'], 2, '.', '')) ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Paid from account</label>
            <select name="paid_from_account" class="form-select"><option value="">Cash — no bank account</option><?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (int)$loan['bank_account_id']===(int)$a['id']?'selected':'' ?>><?= e($a['bank_name'] . ' · ' . $a['account_number']) ?></option><?php endforeach; ?></select>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Transaction reference</label><input name="reference" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Receipt / bank slip</label><input type="file" name="receipt" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Remarks</label><input name="notes" class="form-control"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success" type="submit">Save payment</button></div>
</form></div></div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
