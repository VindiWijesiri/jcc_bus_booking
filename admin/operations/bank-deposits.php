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
        if ($action === 'edit_deposit') {
            $id = (int)($_POST['deposit_id'] ?? 0);
            $curStmt = db()->prepare('SELECT * FROM bank_deposits WHERE id=? LIMIT 1');
            $curStmt->execute([$id]);
            $cur = $curStmt->fetch();
            if (!$cur) throw new RuntimeException('Deposit record not found.');
            if ($cur['reconciliation_status'] === 'verified' && !is_super_admin()) {
                throw new RuntimeException('Only Super Admin can edit verified bank deposits.');
            }
            $amount = parse_money($_POST['amount'] ?? 0);
            if ($amount <= 0) throw new RuntimeException('Deposit amount must be greater than zero.');
            $date = trim($_POST['deposit_date'] ?? $cur['deposit_date']);
            $bankId = (int)($_POST['bank_account_id'] ?? $cur['bank_account_id']);
            $busId = !empty($_POST['bus_id']) ? (int)$_POST['bus_id'] : null;
            $slip = trim($_POST['slip_number'] ?? '') ?: null;
            $refNote = trim($_POST['reference_note'] ?? '') ?: null;
            $notes = trim($_POST['notes'] ?? '') ?: null;
            $att = handle_upload('attachment', 'receipts') ?: $cur['attachment_path'];

            db()->prepare(
                'UPDATE bank_deposits SET deposit_date=?, bank_account_id=?, amount=?, slip_number=?, bus_id=?, reference_note=?, attachment_path=?, notes=? WHERE id=?'
            )->execute([$date, $bankId, $amount, $slip, $busId, $refNote, $att, $notes, $id]);
            db()->prepare("UPDATE cash_transactions SET tx_date=?, amount=?, bus_id=? WHERE source_module='bank_deposits' AND source_id=? AND tx_type='bank_deposit'")
                ->execute([$date, $amount, $busId, $id]);
            audit_log('edit_bank_deposit', 'bank_deposits', $id, ['amount' => $cur['amount']], ['amount' => $amount, 'slip' => $slip]);
            set_flash('success', "Bank deposit {$cur['deposit_ref']} updated.");
            redirect('admin/operations/bank-deposits.php');
        }
        if ($action === 'delete_deposit') {
            $id = (int)($_POST['deposit_id'] ?? 0);
            $curStmt = db()->prepare('SELECT * FROM bank_deposits WHERE id=? LIMIT 1');
            $curStmt->execute([$id]);
            $cur = $curStmt->fetch();
            if ($cur) {
                if ($cur['reconciliation_status'] === 'verified' && !is_super_admin()) {
                    throw new RuntimeException('Only Super Admin can delete verified bank deposits.');
                }
                db()->prepare("DELETE FROM cash_transactions WHERE source_module='bank_deposits' AND source_id=?")->execute([$id]);
                db()->prepare('DELETE FROM bank_deposits WHERE id=?')->execute([$id]);
                audit_log('delete_bank_deposit', 'bank_deposits', $id, $cur, null);
                set_flash('success', "Bank deposit {$cur['deposit_ref']} deleted.");
            }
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
    'SELECT bd.*, ba.bank_name, ba.account_number, b.bus_code, o.operation_ref
     FROM bank_deposits bd
     INNER JOIN bank_accounts ba ON ba.id = bd.bank_account_id
     LEFT JOIN buses b ON b.id = bd.bus_id
     LEFT JOIN daily_operations o ON o.id = bd.operation_id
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

<div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
    <a href="<?= e(url('admin/finance/bank-accounts.php')) ?>" class="btn btn-outline-primary btn-sm fw-semibold"><i class="fa-solid fa-building-columns me-1"></i>Manage Bank Accounts</a>
    <?php if (has_permission('finance.manage')): ?>
        <button class="btn btn-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#depModal"><i class="fa-solid fa-plus me-1"></i>Record Bank Deposit</button>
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
                        <td>
                            <div class="fw-bold"><?= e($d['deposit_ref']) ?> <?php if ($d['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></div>
                            <div class="small text-muted"><?= e(format_date($d['deposit_date'])) ?><?php if (!empty($d['operation_ref'])): ?> &bull; <span class="badge bg-info-subtle text-dark" style="font-size:.66rem"><i class="fa-solid fa-rotate me-1"></i>Synced: <?= e($d['operation_ref']) ?></span><?php endif; ?></div>
                        </td>
                        <td><div class="fw-semibold"><?= e($d['bank_name']) ?></div><div class="small text-muted"><?= e($d['account_number']) ?></div></td>
                        <td><?= e($d['slip_number'] ?: '—') ?></td>
                        <td><?= e($d['bus_code'] ?: 'General') ?></td>
                        <td class="text-end tabular-nums fw-bold text-primary"><?= e(format_money($d['amount'])) ?></td>
                        <td><span class="badge bg-<?= $d['reconciliation_status']==='verified'?'success':($d['reconciliation_status']==='discrepancy'?'danger':'warning text-dark') ?>"><?= e(strtoupper($d['reconciliation_status'])) ?></span></td>
                        <td class="text-nowrap">
                            <?php if ($d['attachment_path']): ?><a href="<?= e(url($d['attachment_path'])) ?>" target="_blank" class="btn btn-sm btn-light border" title="View Slip"><i class="fa-solid fa-paperclip"></i></a><?php endif; ?>
                            <?php if (has_permission('finance.manage')): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-dep" title="Edit Deposit"
                                    data-dep='<?= e(json_encode(['id'=>(int)$d['id'],'deposit_ref'=>$d['deposit_ref'],'deposit_date'=>$d['deposit_date'],'amount'=>(float)$d['amount'],'bank_account_id'=>(int)$d['bank_account_id'],'bus_id'=>(int)($d['bus_id']??0),'slip_number'=>$d['slip_number']??'','reference_note'=>$d['reference_note']??'','notes'=>$d['notes']??''], JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'>
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <?php if ($d['reconciliation_status'] !== 'verified'): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="verify">
                                        <input type="hidden" name="deposit_id" value="<?= (int)$d['id'] ?>">
                                        <button name="status" value="verified" class="btn btn-sm btn-success" title="Verify Deposit"><i class="fa-solid fa-check-double"></i></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($d['reconciliation_status'] !== 'verified' || is_super_admin()): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_deposit">
                                        <input type="hidden" name="deposit_id" value="<?= (int)$d['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Deposit" data-confirm="Delete bank deposit <?= e($d['deposit_ref']) ?>?"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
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
        <form method="post" enctype="multipart/form-data" class="modal-content" id="depForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="depAction" value="add_deposit">
            <input type="hidden" name="deposit_id" id="depId" value="">
            <div class="modal-header bg-light"><h5 class="modal-title fw-bold" id="depTitle">Record Bank Deposit</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">Deposit Date *</label><input type="date" name="deposit_date" id="depDate" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Deposit Amount (LKR) *</label><input type="text" name="amount" id="depAmt" class="form-control money-input" required placeholder="0.00"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Bank Account *</label><select name="bank_account_id" id="depBank" class="form-select" required><?php foreach ($banks as $bk): ?><option value="<?= (int)$bk['id'] ?>"><?= e($bk['bank_name'] . ' – ' . $bk['account_number']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Slip Number</label><input type="text" name="slip_number" id="depSlip" class="form-control"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Related Bus</label><select name="bus_id" id="depBus" class="form-select"><option value="">General / Multiple</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
                <div class="col-12"><label class="form-label small fw-semibold">Reference</label><input type="text" name="reference_note" id="depRef" class="form-control"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Deposit Slip Attachment</label><input type="file" name="attachment" class="form-control" accept=".jpg,.jpeg,.png,.pdf"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Notes</label><textarea name="notes" id="depNotes" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold" id="depSaveBtn">Save Deposit</button></div>
        </form>
    </div>
</div>
<script>
document.querySelector('[data-bs-target="#depModal"]')?.addEventListener('click', () => {
    document.getElementById('depForm').reset();
    document.getElementById('depAction').value = 'add_deposit';
    document.getElementById('depId').value = '';
    document.getElementById('depTitle').textContent = 'Record Bank Deposit';
    document.getElementById('depSaveBtn').textContent = 'Save Deposit';
});
document.querySelectorAll('.btn-edit-dep').forEach(btn => btn.addEventListener('click', () => {
    const d = JSON.parse(btn.dataset.dep);
    document.getElementById('depAction').value = 'edit_deposit';
    document.getElementById('depId').value = d.id;
    document.getElementById('depDate').value = d.deposit_date;
    document.getElementById('depAmt').value = Number(d.amount||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
    document.getElementById('depBank').value = d.bank_account_id;
    document.getElementById('depBus').value = d.bus_id || '';
    document.getElementById('depSlip').value = d.slip_number || '';
    document.getElementById('depRef').value = d.reference_note || '';
    document.getElementById('depNotes').value = d.notes || '';
    document.getElementById('depTitle').textContent = 'Edit Bank Deposit — ' + d.deposit_ref;
    document.getElementById('depSaveBtn').textContent = 'Save Changes';
    new bootstrap.Modal(document.getElementById('depModal')).show();
}));
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
