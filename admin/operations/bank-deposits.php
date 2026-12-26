<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('finance.view');

$pageTitle = 'Bank Deposits (Transfers Only)';
$banks = db()->query('SELECT * FROM bank_accounts WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
$buses = BusModel::allBuses(false);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('finance.manage')) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_deposit') {
            $amount = parse_money($_POST['amount'] ?? 0);
            if ($amount <= 0) {
                throw new RuntimeException('Deposit amount must be greater than zero.');
            }
            $date = trim($_POST['deposit_date'] ?? date('Y-m-d'));
            $bankId = (int)($_POST['bank_account_id'] ?? 1);
            $busId = !empty($_POST['bus_id']) ? (int)$_POST['bus_id'] : null;
            $slip = trim($_POST['slip_number'] ?? '');
            $refNote = trim($_POST['reference_note'] ?? '');
            $notes = trim($_POST['notes'] ?? '');
            $attachment = handle_upload('attachment', 'receipts');
            $ref = generate_ref('DEP');

            db()->prepare(
                'INSERT INTO bank_deposits (deposit_ref, deposit_date, bank_account_id, amount, slip_number, bus_id, reference_note, attachment_path, notes, created_by, is_demo)
                 VALUES (?,?,?,?,?,?,?,?,?,?,0)'
            )->execute([$ref, $date, $bankId, $amount, $slip ?: null, $busId, $refNote ?: null, $attachment, $notes ?: null, current_user()['id']]);
            $depId = (int)db()->lastInsertId();

            // Record in Cash Book as OUTFLOW TRANSFER (NEVER as new income!)
            FinanceModel::recordCashTx('bank_deposit', 'out', $amount, $date, "Bank deposit transfer $ref (Slip: $slip)", $busId, 'bank_deposits', $depId);
            audit_log('create_bank_deposit', 'bank_deposits', $depId, null, ['ref' => $ref, 'amount' => $amount]);
            set_flash('success', "Bank deposit $ref recorded as cash transfer (NOT counted as income).");
            redirect('admin/operations/bank-deposits.php');
        }
        if ($action === 'verify') {
            $id = (int)($_POST['deposit_id'] ?? 0);
            $status = in_array($_POST['status'] ?? 'verified', ['verified','discrepancy','pending'], true) ? $_POST['status'] : 'verified';
            db()->prepare('UPDATE bank_deposits SET reconciliation_status=?, verified_by=?, verified_at=NOW() WHERE id=?')
                ->execute([$status, current_user()['id'], $id]);
            audit_log('verify_deposit', 'bank_deposits', $id, null, ['status' => $status]);
            set_flash('success', 'Reconciliation status updated.');
            redirect('admin/operations/bank-deposits.php');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$totalDeposits = (float)db()->query('SELECT COALESCE(SUM(amount),0) FROM bank_deposits')->fetchColumn();
$todayDeposits = (float)db()->query('SELECT COALESCE(SUM(amount),0) FROM bank_deposits WHERE deposit_date = CURDATE()')->fetchColumn();
$monthDeposits = (float)db()->query("SELECT COALESCE(SUM(amount),0) FROM bank_deposits WHERE DATE_FORMAT(deposit_date,'%Y-%m') = DATE_FORMAT(CURDATE(),'%Y-%m')")->fetchColumn();
$unbankedCash = (float)db()->query("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END),0) FROM cash_transactions")->fetchColumn();

$bankWise = db()->query(
    'SELECT ba.bank_name, ba.account_number, COALESCE(SUM(bd.amount),0) AS total
     FROM bank_accounts ba LEFT JOIN bank_deposits bd ON bd.bank_account_id = ba.id
     GROUP BY ba.id, ba.bank_name, ba.account_number'
)->fetchAll();

$deposits = db()->query(
    'SELECT bd.*, ba.bank_name, ba.account_number, b.bus_code
     FROM bank_deposits bd
     INNER JOIN bank_accounts ba ON ba.id = bd.bank_account_id
     LEFT JOIN buses b ON b.id = bd.bus_id
     ORDER BY bd.deposit_date DESC, bd.id DESC LIMIT 100'
)->fetchAll();

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="alert alert-info small mb-3">
    <i class="fa-solid fa-circle-info me-2"></i><strong>Accounting Policy:</strong> Bank deposits are <strong>transfers of existing company cash</strong> into your bank account. They are <strong>NOT new revenue</strong> and are never added to income totals.
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="kpi-card accent-gold"><div class="kpi-label">Total Deposits</div><div class="kpi-value">LKR <?= e(format_money($totalDeposits)) ?></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="kpi-card"><div class="kpi-label">Today's Deposits</div><div class="kpi-value">LKR <?= e(format_money($todayDeposits)) ?></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="kpi-card accent-navy"><div class="kpi-label">Monthly Deposits</div><div class="kpi-value">LKR <?= e(format_money($monthDeposits)) ?></div></div></div>
    <div class="col-sm-6 col-xl-3"><div class="kpi-card accent-green"><div class="kpi-label">Unbanked Cash in Hand</div><div class="kpi-value">LKR <?= e(format_money($unbankedCash)) ?></div></div></div>
</div>

<div class="d-flex justify-content-end mb-3">
    <?php if (has_permission('finance.manage')): ?>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#depModal"><i class="fa-solid fa-plus me-1"></i>Record Bank Deposit</button>
    <?php endif; ?>
</div>

<div class="erp-panel">
    <div class="erp-panel-header"><h6>Bank Deposit Ledger &amp; Reconciliation</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Ref / Date</th><th>Bank Account</th><th>Slip No</th><th>Bus</th><th class="text-end">Amount (LKR)</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($deposits as $d): ?>
                    <tr>
                        <td><div class="fw-bold"><?= e($d['deposit_ref']) ?> <?php if ($d['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></div><div class="small text-muted"><?= e(format_date($d['deposit_date'])) ?></div></td>
                        <td><div class="fw-semibold"><?= e($d['bank_name']) ?></div><div class="small text-muted"><?= e($d['account_number']) ?></div></td>
                        <td><?= e($d['slip_number'] ?: '—') ?></td>
                        <td><?= e($d['bus_code'] ?: 'General') ?></td>
                        <td class="text-end tabular-nums fw-bold text-primary"><?= e(format_money($d['amount'])) ?></td>
                        <td><span class="badge bg-<?= $d['reconciliation_status']==='verified'?'success':($d['reconciliation_status']==='discrepancy'?'danger':'warning text-dark') ?>"><?= e(strtoupper($d['reconciliation_status'])) ?></span></td>
                        <td class="text-nowrap">
                            <?php if ($d['attachment_path']): ?><a href="<?= e(url($d['attachment_path'])) ?>" target="_blank" class="btn btn-sm btn-light border"><i class="fa-solid fa-paperclip"></i></a><?php endif; ?>
                            <?php if (has_permission('finance.manage') && $d['reconciliation_status'] !== 'verified'): ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="verify">
                                    <input type="hidden" name="deposit_id" value="<?= (int)$d['id'] ?>">
                                    <button name="status" value="verified" class="btn btn-sm btn-success" title="Verify Deposit"><i class="fa-solid fa-check-double"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="depModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_deposit">
            <div class="modal-header bg-light"><h5 class="modal-title fw-bold">Record Bank Deposit</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">Deposit Date *</label><input type="date" name="deposit_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Deposit Amount (LKR) *</label><input type="text" name="amount" class="form-control money-input" required placeholder="0.00"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Bank Account *</label><select name="bank_account_id" class="form-select" required><?php foreach ($banks as $bk): ?><option value="<?= (int)$bk['id'] ?>"><?= e($bk['bank_name'] . ' – ' . $bk['account_number']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Slip Number</label><input type="text" name="slip_number" class="form-control"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Related Bus</label><select name="bus_id" class="form-select"><option value="">General / Multiple</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
                <div class="col-12"><label class="form-label small fw-semibold">Reference</label><input type="text" name="reference_note" class="form-control"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Deposit Slip Attachment</label><input type="file" name="attachment" class="form-control" accept=".jpg,.jpeg,.png,.pdf"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold">Save Deposit</button></div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
