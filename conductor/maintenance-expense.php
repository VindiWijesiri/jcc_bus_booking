<?php
/**
 * JCC.LK - Mobile-First Offline POS Non-Operating / Maintenance Expense Entry
 * Shares exact offline-first IndexedDB sync engine & API with ERP Admin.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_permission('conductor.portal');

$me = current_user();
$isSuper = is_super_admin();
if ($isSuper) {
    $myBuses = BusModel::allBuses(false);
} else {
    $stmt = db()->prepare(
        'SELECT b.* FROM buses b
         INNER JOIN conductor_bus_assignments cba ON cba.bus_id = b.id
         WHERE cba.user_id = ?
         ORDER BY b.id ASC'
    );
    $stmt->execute([(int)$me['id']]);
    $myBuses = $stmt->fetchAll();
}
$selectedBusId = isset($_GET['bus_id']) ? (int)$_GET['bus_id'] : (int)($myBuses[0]['id'] ?? 0);
$banks = MaintenanceExpenseModel::bankBalances();
$trips = MaintenanceExpenseModel::eligibleTrips(40);
$itemPhotoRequired = MaintenanceExpenseModel::isItemPhotoRequired();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title>Maintenance Expense POS – JCC Express</title>
    <script>(function(){try{var t=localStorage.getItem('jcc_theme')||'light';document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}})();</script>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/images/favicon-32.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/theme-dark.css?v=5')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/popup.css?v=1')) ?>" rel="stylesheet">
    <style>
        body { background:#F1F5F9; font-family:'Inter',sans-serif; }
        .pos-hdr { background:linear-gradient(135deg,#071528,#0B1F3A 65%,#1D4ED8); color:#fff; border-bottom:3px solid #D4A017; }
        .pos-card { background:#fff; border:1px solid #E2E8F0; border-radius:16px; box-shadow:0 4px 16px rgba(11,31,58,.06); }
        html[data-theme="dark"] .pos-card { background:#0E131D !important; border-color:#1F2937 !important; color:#E5E7EB !important; }
    </style>
</head>
<body>
<header class="pos-hdr py-3 sticky-top shadow-sm">
    <div class="container d-flex justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <a href="<?= e(url('conductor/index.php?bus_id=' . $selectedBusId)) ?>" class="btn btn-sm btn-outline-light"><i class="fa-solid fa-arrow-left"></i></a>
            <div>
                <div class="fw-bold lh-1"><i class="fa-solid fa-screwdriver-wrench text-warning me-1"></i>Non-Op / Maint. Expense</div>
                <div class="small text-warning" style="font-size:.7rem">Offline-First Sync &bull; <?= e($me['full_name']) ?></div>
            </div>
        </div>
        <span class="badge rounded-pill bg-success px-2 py-2" id="posNetBadge"><i class="fa-solid fa-wifi me-1"></i>Online</span>
    </div>
</header>

<main class="container py-3" style="max-width:720px">
    <div id="posQueueBox" class="pos-card p-3 mb-3 border-warning d-none">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <strong class="small"><i class="fa-solid fa-cloud-arrow-up text-warning me-1"></i>Pending Offline Queue (<span id="posQCount">0</span>)</strong>
            <button type="button" class="btn btn-sm btn-warning fw-bold" id="posRetryAll">Sync All</button>
        </div>
        <div id="posQList" class="small"></div>
    </div>

    <form id="posMaintForm" class="pos-card p-3">
        <div class="row g-3">
            <div class="col-6">
                <label class="form-label small fw-bold">Vehicle *</label>
                <select name="bus_id" id="pmBus" class="form-select" required>
                    <?php foreach ($myBuses as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= $selectedBusId===(int)$b['id']?'selected':'' ?>><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6">
                <label class="form-label small fw-bold">Sub-Category *</label>
                <select name="sub_category" class="form-select" required>
                    <?php foreach (MaintenanceExpenseModel::SUB_CATEGORIES as $sc): ?>
                        <option value="<?= e($sc) ?>"><?= e($sc) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6">
                <label class="form-label small fw-bold">Amount (LKR) *</label>
                <input type="text" name="amount" class="form-control form-control-lg fw-bold money-input" placeholder="0.00" required inputmode="decimal">
            </div>
            <div class="col-3">
                <label class="form-label small fw-bold">Date *</label>
                <input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-3">
                <label class="form-label small fw-bold">Time *</label>
                <input type="time" name="expense_time" class="form-control" value="<?= date('H:i') ?>" required>
            </div>
            <div class="col-12">
                <label class="form-label small fw-bold">Funding Source (Mandatory) *</label>
                <select name="funding_source" id="pmFund" class="form-select fw-bold" required>
                    <option value="">— Select Funding Source —</option>
                    <?php foreach (MaintenanceExpenseModel::FUNDING_SOURCES as $fk => $fl): ?>
                        <option value="<?= e($fk) ?>"><?= e($fl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 d-none pm-cond" data-for="bank_account">
                <label class="form-label small fw-bold">Bank Account *</label>
                <select name="bank_account_id" class="form-select">
                    <option value="">— Select Bank —</option>
                    <?php foreach ($banks as $ba): ?><option value="<?= (int)$ba['id'] ?>"><?= e($ba['bank_name'] . ' – ' . $ba['account_number']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 d-none pm-cond" data-for="previous_trip_revenue">
                <label class="form-label small fw-bold">Previous Trip Batch *</label>
                <select name="linked_operation_id" class="form-select">
                    <option value="">— Choose Trip —</option>
                    <?php foreach ($trips as $tr): ?><option value="<?= (int)$tr['id'] ?>"><?= e($tr['operation_ref'] . ' | ' . $tr['operation_date'] . ' | ' . $tr['bus_code'] . ' (Cash: ' . format_money($tr['cash_remaining']) . ')') ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 d-none pm-cond" data-for="cheque">
                <div class="p-2 border border-dark rounded-3 bg-light row g-2">
                    <div class="col-6"><label class="form-label small fw-bold">Cheque # *</label><input type="text" name="cheque_number" class="form-control form-control-sm"></div>
                    <div class="col-6"><label class="form-label small fw-bold">Issue Date *</label><input type="date" name="cheque_issue_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-6"><label class="form-label small fw-bold">Payee *</label><input type="text" name="cheque_payee" class="form-control form-control-sm"></div>
                    <div class="col-6"><label class="form-label small fw-bold">Bank / Branch *</label><input type="text" name="cheque_bank_branch" class="form-control form-control-sm"></div>
                    <div class="col-5"><label class="form-label small fw-bold">Status *</label><select name="cheque_status" class="form-select form-select-sm"><option value="issued">Issued</option><option value="pending">Pending</option><option value="cleared">Cleared</option></select></div>
                    <div class="col-7"><label class="form-label small fw-bold text-danger">Cheque Photo *</label><input type="file" id="pmChqPhoto" class="form-control form-control-sm" accept="image/*" capture="environment"></div>
                </div>
            </div>
            <div class="col-12">
                <label class="form-label small fw-bold">Supplier / Garage / Payee</label>
                <input type="text" name="supplier_payee" class="form-control" placeholder="Shop or garage name">
            </div>
            <div class="col-12">
                <label class="form-label small fw-bold">Work Done / Notes</label>
                <textarea name="description" class="form-control" rows="2" placeholder="Describe spare parts or repair"></textarea>
            </div>
            <div class="col-6">
                <label class="form-label small fw-bold">Item Photo <?= $itemPhotoRequired ? '<span class="text-danger">*</span>' : '(Opt.)' ?></label>
                <input type="file" id="pmItemPhoto" class="form-control form-control-sm" accept="image/*" capture="environment">
            </div>
            <div class="col-6">
                <label class="form-label small fw-bold">Bill / Invoice Photo</label>
                <input type="file" id="pmBillPhoto" class="form-control form-control-sm" accept="image/*" capture="environment">
            </div>
            <div class="col-12 small text-muted border-top pt-2">
                Issued: <strong>Jayathissa Lanka Ent.</strong> &bull; Auth: <strong>N.A.P.C.M. Jayathissa</strong> &bull; Terminal: <code id="pmTerm">auto</code>
            </div>
            <div class="col-12">
                <button type="submit" id="pmSaveBtn" class="btn btn-primary btn-lg w-100 fw-bold"><i class="fa-solid fa-cloud-arrow-up me-1"></i>Save &amp; Sync Expense</button>
            </div>
        </div>
    </form>
</main>
<script src="<?= e(url('assets/js/main.js')) ?>"></script>
<script src="<?= e(url('assets/js/popup.js?v=1')) ?>"></script>
<script src="<?= e(url('assets/js/maint-offline-sync.js?v=1')) ?>"></script>
<script>
(function(){
    const API = <?= json_encode(url('api/maintenance-expense-sync.php')) ?>;
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const ITEM_REQ = <?= $itemPhotoRequired ? 'true' : 'false' ?>;
    const term = JCCMaintSync.getTerminalId();
    document.getElementById('pmTerm').textContent = term;
    const updateNet = () => {
        const b = document.getElementById('posNetBadge');
        b.className = 'badge rounded-pill px-2 py-2 ' + (navigator.onLine ? 'bg-success' : 'bg-danger');
        b.innerHTML = navigator.onLine ? '<i class="fa-solid fa-wifi me-1"></i>Online' : '<i class="fa-solid fa-wifi-slash me-1"></i>Offline';
    };
    updateNet();
    window.addEventListener('online', () => { updateNet(); JCCMaintSync.syncAllPending(API, CSRF, renderQ); });
    window.addEventListener('offline', updateNet);
    document.getElementById('pmFund').addEventListener('change', function() {
        document.querySelectorAll('.pm-cond').forEach(el => el.classList.toggle('d-none', el.dataset.for !== this.value));
    });
    async function renderQ() {
        const items = await JCCMaintSync.getAllItems();
        document.getElementById('posQCount').textContent = items.length;
        document.getElementById('posQueueBox').classList.toggle('d-none', items.length === 0);
        document.getElementById('posQList').innerHTML = items.map(it =>
            '<div class="d-flex justify-content-between align-items-center border-top py-1">' +
            '<span><strong>' + (it.sub_category||'') + '</strong> — LKR ' + it.amount + ' <span class="badge bg-' + (it.sync_status==='failed'?'danger':'warning text-dark') + '">' + (it.sync_status||'pending').toUpperCase() + '</span></span>' +
            '<button type="button" class="btn btn-sm btn-outline-primary py-0" onclick="window._retryPos(\'' + it.client_tx_id + '\')">Retry</button></div>'
        ).join('');
    }
    window._retryPos = async (id) => {
        const r = await JCCMaintSync.syncOne(id, API, CSRF);
        alert(r.ok ? (r.message || 'Synced!') : ('Failed: ' + r.error));
        renderQ();
    };
    document.getElementById('posRetryAll').addEventListener('click', async () => {
        const r = await JCCMaintSync.syncAllPending(API, CSRF);
        alert('Synced: ' + r.synced + ', Failed: ' + r.failed);
        renderQ();
    });
    renderQ();
    document.getElementById('posMaintForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const fd = new FormData(this);
        const fs = fd.get('funding_source');
        const amt = String(fd.get('amount') || '').replace(/,/g, '').trim();
        if (!amt || parseFloat(amt) <= 0) { alert('Enter a valid amount.'); return; }
        if (!fs) { alert('Select a funding source.'); return; }
        const iF = document.getElementById('pmItemPhoto').files[0] || null;
        const bF = document.getElementById('pmBillPhoto').files[0] || null;
        const cF = document.getElementById('pmChqPhoto').files[0] || null;
        if (ITEM_REQ && !iF) { alert('Item Photo is mandatory.'); return; }
        if (fs === 'cheque' && !cF) { alert('Cheque Photo is mandatory.'); return; }
        const btn = document.getElementById('pmSaveBtn');
        btn.disabled = true;
        try {
            const obj = {
                client_tx_id: JCCMaintSync.genClientTxId(),
                bus_id: fd.get('bus_id'),
                vehicle_reg_label: document.getElementById('pmBus').selectedOptions[0]?.textContent || '',
                sub_category: fd.get('sub_category'),
                description: fd.get('description'),
                supplier_payee: fd.get('supplier_payee'),
                amount: amt,
                expense_date: fd.get('expense_date'),
                expense_time: fd.get('expense_time'),
                funding_source: fs,
                bank_account_id: fd.get('bank_account_id') || '',
                linked_operation_id: fd.get('linked_operation_id') || '',
                cheque_number: fd.get('cheque_number') || '',
                cheque_issue_date: fd.get('cheque_issue_date') || '',
                cheque_payee: fd.get('cheque_payee') || '',
                cheque_bank_branch: fd.get('cheque_bank_branch') || '',
                cheque_status: fd.get('cheque_status') || 'issued',
                item_photo_b64: await JCCMaintSync.fileToBase64(iF),
                bill_photo_b64: await JCCMaintSync.fileToBase64(bF),
                cheque_photo_b64: await JCCMaintSync.fileToBase64(cF),
                terminal_id: term,
                sync_status: 'pending',
                created_at: new Date().toISOString(),
            };
            await JCCMaintSync.putItem(obj);
            const r = await JCCMaintSync.syncOne(obj.client_tx_id, API, CSRF);
            alert(r.ok ? (r.message || 'Saved & Synced!') : ('Saved offline in queue: ' + (r.error || 'Waiting for internet')));
            if (r.ok) { this.reset(); document.querySelectorAll('.pm-cond').forEach(el => el.classList.add('d-none')); }
            renderQ();
        } finally {
            btn.disabled = false;
        }
    });
})();
</script>
</body>
</html>
