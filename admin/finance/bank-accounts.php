<?php
/**
 * JCC.LK - Bank Accounts Management
 * Add, edit, activate/deactivate, and review live balances across deposits & bank ledger.
 * Newly added active accounts appear automatically in Daily Operations, Bank Deposits,
 * Cheque Manager, Loans, and Non-Operating Maintenance modules.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('finance.view');

$pageTitle = 'Bank Accounts';
$pdo = db();
$canManage = has_permission('finance.manage') || is_super_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    require_csrf();
    $action = (string)($_POST['action'] ?? 'save');
    try {
        if ($action === 'toggle_active') {
            $id = (int)($_POST['account_id'] ?? 0);
            $st = $pdo->prepare('SELECT id, bank_name, account_number, is_active FROM bank_accounts WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $cur = $st->fetch();
            if (!$cur) throw new RuntimeException('Bank account not found.');
            $newAct = $cur['is_active'] ? 0 : 1;
            $pdo->prepare('UPDATE bank_accounts SET is_active = ? WHERE id = ?')->execute([$newAct, $id]);
            audit_log('toggle_bank_account', 'bank_accounts', $id, ['is_active' => $cur['is_active']], ['is_active' => $newAct]);
            set_flash('success', "{$cur['bank_name']} ({$cur['account_number']}) marked as " . ($newAct ? 'ACTIVE' : 'INACTIVE') . '.');
            redirect('admin/finance/bank-accounts.php');
        }

        if ($action === 'delete') {
            $id = (int)($_POST['account_id'] ?? 0);
            $st = $pdo->prepare('SELECT * FROM bank_accounts WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $cur = $st->fetch();
            if (!$cur) throw new RuntimeException('Bank account not found.');

            $deps = 0;
            foreach ([
                ['bank_deposits', 'bank_account_id'],
                ['bank_ledger_entries', 'bank_account_id'],
                ['cheque_payments', 'bank_account_id'],
                ['loans', 'bank_account_id'],
                ['maintenance_expenses', 'bank_account_id'],
            ] as [$tbl, $col]) {
                try {
                    $q = $pdo->prepare("SELECT COUNT(*) FROM `$tbl` WHERE `$col` = ?");
                    $q->execute([$id]);
                    $deps += (int)$q->fetchColumn();
                } catch (Throwable $e) {}
            }
            if ($deps > 0) {
                $pdo->prepare('UPDATE bank_accounts SET is_active = 0 WHERE id = ?')->execute([$id]);
                audit_log('deactivate_bank_account', 'bank_accounts', $id, $cur, ['is_active' => 0, 'linked_rows' => $deps]);
                set_flash('warning', "Account '{$cur['account_number']}' has $deps linked record(s) — marked as INACTIVE instead of deleting.");
            } else {
                $pdo->prepare('DELETE FROM bank_accounts WHERE id = ?')->execute([$id]);
                audit_log('delete_bank_account', 'bank_accounts', $id, $cur, null);
                set_flash('success', "Bank account '{$cur['bank_name']} ({$cur['account_number']})' deleted.");
            }
            redirect('admin/finance/bank-accounts.php');
        }

        // Add or Update bank account
        $id          = (int)($_POST['account_id'] ?? 0);
        $bankName    = mb_substr(trim((string)($_POST['bank_name'] ?? '')), 0, 120);
        $branch      = mb_substr(trim((string)($_POST['branch'] ?? '')), 0, 120) ?: null;
        $accountName = mb_substr(trim((string)($_POST['account_name'] ?? '')), 0, 150);
        $accountNo   = mb_substr(trim((string)($_POST['account_number'] ?? '')), 0, 60);
        $openBal     = parse_money($_POST['opening_balance'] ?? 0);
        $isActive    = isset($_POST['is_active']) ? 1 : 0;

        if ($bankName === '' || $accountName === '' || $accountNo === '') {
            throw new RuntimeException('Bank Name, Account Name, and Account Number are required.');
        }

        // Unique account number check
        $dupQ = $pdo->prepare('SELECT id FROM bank_accounts WHERE account_number = ? AND id <> ? LIMIT 1');
        $dupQ->execute([$accountNo, $id]);
        if ($dupQ->fetchColumn()) {
            throw new RuntimeException("Account number '$accountNo' already exists.");
        }

        if ($id > 0) {
            $curQ = $pdo->prepare('SELECT * FROM bank_accounts WHERE id = ? LIMIT 1');
            $curQ->execute([$id]);
            $cur = $curQ->fetch();
            if (!$cur) throw new RuntimeException('Bank account not found.');
            $pdo->prepare(
                'UPDATE bank_accounts SET bank_name=?, branch=?, account_name=?, account_number=?, opening_balance=?, is_active=? WHERE id=?'
            )->execute([$bankName, $branch, $accountName, $accountNo, $openBal, $isActive, $id]);
            audit_log('update_bank_account', 'bank_accounts', $id, $cur, ['bank_name' => $bankName, 'account_number' => $accountNo, 'opening_balance' => $openBal, 'is_active' => $isActive]);
            set_flash('success', "Bank account '$bankName – $accountNo' updated.");
        } else {
            $pdo->prepare(
                'INSERT INTO bank_accounts (bank_name, branch, account_name, account_number, opening_balance, is_active) VALUES (?,?,?,?,?,?)'
            )->execute([$bankName, $branch, $accountName, $accountNo, $openBal, $isActive]);
            $newId = (int)$pdo->lastInsertId();
            audit_log('create_bank_account', 'bank_accounts', $newId, null, ['bank_name' => $bankName, 'account_number' => $accountNo, 'opening_balance' => $openBal]);
            set_flash('success', "Bank account '$bankName – $accountNo' added! It is now available in Daily Ops, Bank Deposits, Cheques & Loans.");
        }
        redirect('admin/finance/bank-accounts.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$accounts = $pdo->query('SELECT * FROM bank_accounts ORDER BY is_active DESC, bank_name ASC, id ASC')->fetchAll();

// Safely compute deposits & ledger flows per account
$depMap = [];
try {
    foreach ($pdo->query('SELECT bank_account_id, COALESCE(SUM(amount),0) AS tot, COUNT(*) AS cnt FROM bank_deposits GROUP BY bank_account_id')->fetchAll() as $r) {
        $depMap[(int)$r['bank_account_id']] = ['tot' => (float)$r['tot'], 'cnt' => (int)$r['cnt']];
    }
} catch (Throwable $e) {}

$ledMap = [];
try {
    foreach ($pdo->query("SELECT bank_account_id, COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE 0 END),0) AS lin, COALESCE(SUM(CASE WHEN direction='out' THEN amount ELSE 0 END),0) AS lout, COUNT(*) AS cnt FROM bank_ledger_entries GROUP BY bank_account_id")->fetchAll() as $r) {
        $ledMap[(int)$r['bank_account_id']] = ['in' => (float)$r['lin'], 'out' => (float)$r['lout'], 'cnt' => (int)$r['cnt']];
    }
} catch (Throwable $e) {}

$kpiActive = 0; $kpiOpen = 0.0; $kpiDep = 0.0; $kpiOut = 0.0; $kpiBal = 0.0;
foreach ($accounts as &$a) {
    $aid = (int)$a['id'];
    $a['deposits'] = $depMap[$aid]['tot'] ?? 0.0;
    $a['dep_cnt']  = $depMap[$aid]['cnt'] ?? 0;
    $a['led_in']   = $ledMap[$aid]['in'] ?? 0.0;
    $a['led_out']  = $ledMap[$aid]['out'] ?? 0.0;
    $a['led_cnt']  = $ledMap[$aid]['cnt'] ?? 0;
    $a['est_bal']  = round((float)$a['opening_balance'] + $a['deposits'] + $a['led_in'] - $a['led_out'], 2);
    if ($a['is_active']) {
        $kpiActive++;
        $kpiOpen += (float)$a['opening_balance'];
        $kpiDep  += $a['deposits'];
        $kpiOut  += $a['led_out'];
        $kpiBal  += $a['est_bal'];
    }
}
unset($a);

$extraHead = '<style>
.jcc-ba-grad{background:linear-gradient(135deg,#00A8E8 0%,#1D4ED8 55%,#3730A3 100%);color:#fff!important;border:0;}
.jcc-ba-grad:hover{filter:brightness(1.08);color:#fff!important;}
</style>';

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="kpi-card"><div class="kpi-label">Active Accounts</div><div class="kpi-value fs-4"><?= $kpiActive ?> <span class="fs-6 fw-normal text-muted">/ <?= count($accounts) ?></span></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card"><div class="kpi-label">Opening Balance</div><div class="kpi-value fs-5">LKR <?= e(format_money($kpiOpen)) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card accent-green"><div class="kpi-label">Total Deposits</div><div class="kpi-value fs-5 text-success">LKR <?= e(format_money($kpiDep)) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card" style="border-top:3px solid #1D4ED8"><div class="kpi-label">Est. Combined Balance</div><div class="kpi-value fs-5" style="color:#1D4ED8">LKR <?= e(format_money($kpiBal)) ?></div><div class="small text-muted">Outflows: LKR <?= e(format_money($kpiOut)) ?></div></div></div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-muted">
        <i class="fa-solid fa-circle-info text-primary me-1"></i>Active accounts automatically appear in <strong>Daily Operations, Bank Deposits, Cheque Manager, Loans &amp; Non-Op Maintenance</strong>.
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('admin/operations/bank-deposits.php')) ?>" class="btn btn-outline-primary btn-sm fw-semibold"><i class="fa-solid fa-building-columns me-1"></i>Bank Deposits</a>
        <?php if ($canManage): ?>
            <button type="button" class="btn jcc-ba-grad btn-sm fw-bold" id="btnNewBank" data-bs-toggle="modal" data-bs-target="#bankModal"><i class="fa-solid fa-plus me-1"></i>Add Bank Account</button>
        <?php endif; ?>
    </div>
</div>

<div class="erp-panel">
    <div class="erp-panel-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0"><i class="fa-solid fa-building-columns me-2 text-primary"></i>Company Bank Accounts (<?= count($accounts) ?>)</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Bank / Branch</th>
                    <th>Account Name &amp; Number</th>
                    <th class="text-end">Opening (LKR)</th>
                    <th class="text-end">Deposits</th>
                    <th class="text-end">Ledger In / Out</th>
                    <th class="text-end">Est. Balance</th>
                    <th class="text-center">Status</th>
                    <?php if ($canManage): ?><th class="text-end">Actions</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$accounts): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted">No bank accounts added yet. Click <strong>+ Add Bank Account</strong> to get started.</td></tr>
                <?php endif; ?>
                <?php foreach ($accounts as $a):
                    $editData = [
                        'id'              => (int)$a['id'],
                        'bank_name'       => $a['bank_name'],
                        'branch'          => $a['branch'] ?? '',
                        'account_name'    => $a['account_name'],
                        'account_number'  => $a['account_number'],
                        'opening_balance' => (float)$a['opening_balance'],
                        'is_active'       => (int)$a['is_active'],
                    ];
                ?>
                    <tr class="<?= $a['is_active'] ? '' : 'opacity-75' ?>">
                        <td>
                            <div class="fw-bold"><?= e($a['bank_name']) ?></div>
                            <div class="small text-muted"><?= e($a['branch'] ?: 'Main Branch') ?></div>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($a['account_name']) ?></div>
                            <div class="small text-primary fw-semibold tabular-nums"><?= e($a['account_number']) ?></div>
                        </td>
                        <td class="text-end tabular-nums"><?= e(format_money($a['opening_balance'])) ?></td>
                        <td class="text-end tabular-nums text-success">
                            <?= e(format_money($a['deposits'])) ?>
                            <div class="text-muted" style="font-size:.66rem"><?= (int)$a['dep_cnt'] ?> deposit(s)</div>
                        </td>
                        <td class="text-end tabular-nums small">
                            <span class="text-success">+<?= e(format_money($a['led_in'])) ?></span><br>
                            <span class="text-danger">−<?= e(format_money($a['led_out'])) ?></span>
                        </td>
                        <td class="text-end tabular-nums fw-bold" style="color:<?= $a['est_bal'] >= 0 ? '#1D4ED8' : '#DC2626' ?>">LKR <?= e(format_money($a['est_bal'])) ?></td>
                        <td class="text-center">
                            <span class="badge bg-<?= $a['is_active'] ? 'success' : 'secondary' ?>"><?= $a['is_active'] ? 'ACTIVE' : 'INACTIVE' ?></span>
                        </td>
                        <?php if ($canManage): ?>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-bank" data-ba='<?= e(json_encode($editData, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="Edit Account"><i class="fa-solid fa-pen"></i></button>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="account_id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-<?= $a['is_active'] ? 'secondary' : 'success' ?>" title="<?= $a['is_active'] ? 'Deactivate' : 'Activate' ?>"><i class="fa-solid fa-<?= $a['is_active'] ? 'pause' : 'play' ?>"></i></button>
                                </form>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="account_id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Account" data-confirm="Delete bank account <?= e($a['bank_name'] . ' – ' . $a['account_number']) ?>? Accounts with linked records will be deactivated safely."><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="bankModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content" id="bankForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="account_id" id="baId" value="0">
            <div class="modal-header jcc-ba-grad">
                <h5 class="modal-title fw-bold mb-0" id="baTitle"><i class="fa-solid fa-building-columns me-2"></i>Add Bank Account</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-md-7">
                    <label class="form-label small fw-semibold">Bank Name *</label>
                    <input type="text" name="bank_name" id="baName" class="form-control" list="slBankList" required placeholder="e.g. Bank of Ceylon (BOC)">
                    <datalist id="slBankList">
                        <option value="Bank of Ceylon (BOC)">
                        <option value="People's Bank">
                        <option value="Commercial Bank">
                        <option value="Hatton National Bank (HNB)">
                        <option value="Sampath Bank">
                        <option value="Seylan Bank">
                        <option value="National Savings Bank (NSB)">
                        <option value="DFCC Bank">
                        <option value="NDB Bank">
                        <option value="Nations Trust Bank (NTB)">
                        <option value="Pan Asia Bank">
                        <option value="Amana Bank">
                        <option value="Cargills Bank">
                        <option value="Union Bank">
                    </datalist>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Branch</label>
                    <input type="text" name="branch" id="baBranch" class="form-control" placeholder="e.g. Dehiattakandiya">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Account Holder Name *</label>
                    <input type="text" name="account_name" id="baAccName" class="form-control" required value="<?= e(COMPANY_NAME) ?>">
                </div>
                <div class="col-md-7">
                    <label class="form-label small fw-semibold">Account Number *</label>
                    <input type="text" name="account_number" id="baAccNo" class="form-control" required placeholder="e.g. 001234567890">
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Opening Balance (LKR)</label>
                    <input type="text" name="opening_balance" id="baOpen" class="form-control money-input" value="0.00">
                </div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" id="baActive" value="1" checked>
                        <label class="form-check-label small fw-semibold" for="baActive">Active (available in dropdowns across ERP)</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn jcc-ba-grad fw-bold" id="baSaveBtn"><i class="fa-solid fa-save me-1"></i>Save Bank Account</button>
            </div>
        </form>
    </div>
</div>
<script>
document.getElementById('btnNewBank')?.addEventListener('click', () => {
    document.getElementById('bankForm').reset();
    document.getElementById('baId').value = '0';
    document.getElementById('baAccName').value = <?= json_encode(COMPANY_NAME) ?>;
    document.getElementById('baOpen').value = '0.00';
    document.getElementById('baActive').checked = true;
    document.getElementById('baTitle').innerHTML = '<i class="fa-solid fa-building-columns me-2"></i>Add Bank Account';
    document.getElementById('baSaveBtn').innerHTML = '<i class="fa-solid fa-save me-1"></i>Save Bank Account';
});
document.querySelectorAll('.btn-edit-bank').forEach(btn => btn.addEventListener('click', () => {
    const d = JSON.parse(btn.dataset.ba || '{}');
    document.getElementById('baId').value = d.id || 0;
    document.getElementById('baName').value = d.bank_name || '';
    document.getElementById('baBranch').value = d.branch || '';
    document.getElementById('baAccName').value = d.account_name || '';
    document.getElementById('baAccNo').value = d.account_number || '';
    document.getElementById('baOpen').value = Number(d.opening_balance || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('baActive').checked = !!d.is_active;
    document.getElementById('baTitle').innerHTML = '<i class="fa-solid fa-pen me-2"></i>Edit Bank Account';
    document.getElementById('baSaveBtn').innerHTML = '<i class="fa-solid fa-save me-1"></i>Save Changes';
    new bootstrap.Modal(document.getElementById('bankModal')).show();
}));
</script>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
