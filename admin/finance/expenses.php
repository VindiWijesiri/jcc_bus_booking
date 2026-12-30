<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('finance.view');

$pageTitle = 'Expense Management';
$categories = db()->query('SELECT * FROM expense_categories ORDER BY name ASC')->fetchAll();
$buses = BusModel::allBuses(false);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('finance.manage')) {
    require_csrf();
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'save') {
            $amount = parse_money($_POST['amount'] ?? 0);
            if ($amount <= 0) throw new RuntimeException('Expense amount must be greater than zero.');
            $date = trim($_POST['expense_date'] ?? date('Y-m-d'));
            $catId = (int)($_POST['category_id'] ?? 1);
            $busId = !empty($_POST['bus_id']) ? (int)$_POST['bus_id'] : null;
            $desc = trim($_POST['description'] ?? '');
            $vendor = trim($_POST['vendor'] ?? '');
            $method = in_array($_POST['payment_method'] ?? 'cash', ['cash','bank','cheque','card'], true) ? $_POST['payment_method'] : 'cash';
            $receipt = handle_upload('receipt', 'receipts');
            $ref = generate_ref('EXP');

            db()->prepare(
                'INSERT INTO expenses (expense_ref, expense_date, category_id, bus_id, description, amount, payment_method, vendor, receipt_path, status, created_by, is_demo)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,0)'
            )->execute([$ref, $date, $catId, $busId, $desc, $amount, $method, $vendor ?: null, $receipt, 'pending', current_user()['id']]);
            audit_log('create_expense', 'expenses', db()->lastInsertId(), null, ['ref' => $ref, 'amount' => $amount]);
            set_flash('success', "Expense $ref recorded and pending approval.");
            redirect('admin/finance/expenses.php');
        }
        if ($action === 'edit_expense') {
            $id = (int)($_POST['expense_id'] ?? 0);
            $curStmt = db()->prepare('SELECT * FROM expenses WHERE id=? LIMIT 1');
            $curStmt->execute([$id]);
            $cur = $curStmt->fetch();
            if (!$cur) throw new RuntimeException('Expense not found.');
            if ($cur['status'] === 'approved' && !is_super_admin()) {
                throw new RuntimeException('Only Super Admin can edit approved expenses.');
            }
            $amount = parse_money($_POST['amount'] ?? 0);
            if ($amount <= 0) throw new RuntimeException('Amount must be greater than zero.');
            $date = trim($_POST['expense_date'] ?? $cur['expense_date']);
            $catId = (int)($_POST['category_id'] ?? $cur['category_id']);
            $busId = !empty($_POST['bus_id']) ? (int)$_POST['bus_id'] : null;
            $desc = trim($_POST['description'] ?? '');
            $vendor = trim($_POST['vendor'] ?? '') ?: null;
            $method = in_array($_POST['payment_method'] ?? 'cash', ['cash','bank','cheque','card'], true) ? $_POST['payment_method'] : 'cash';
            $receipt = handle_upload('receipt', 'receipts') ?: $cur['receipt_path'];

            db()->prepare(
                'UPDATE expenses SET expense_date=?, category_id=?, bus_id=?, description=?, amount=?, payment_method=?, vendor=?, receipt_path=? WHERE id=?'
            )->execute([$date, $catId, $busId, $desc, $amount, $method, $vendor, $receipt, $id]);
            db()->prepare("UPDATE cash_transactions SET tx_date=?, amount=?, bus_id=? WHERE source_module='expenses' AND source_id=?")
                ->execute([$date, $amount, $busId, $id]);
            audit_log('edit_expense', 'expenses', $id, ['amount' => $cur['amount']], ['amount' => $amount, 'description' => $desc]);
            set_flash('success', "Expense {$cur['expense_ref']} updated.");
            redirect('admin/finance/expenses.php');
        }
        if ($action === 'delete_expense') {
            $id = (int)($_POST['expense_id'] ?? 0);
            $curStmt = db()->prepare('SELECT * FROM expenses WHERE id=? LIMIT 1');
            $curStmt->execute([$id]);
            $cur = $curStmt->fetch();
            if ($cur) {
                if ($cur['status'] === 'approved' && !is_super_admin()) {
                    throw new RuntimeException('Only Super Admin can delete approved expenses.');
                }
                db()->prepare("DELETE FROM cash_transactions WHERE source_module='expenses' AND source_id=?")->execute([$id]);
                db()->prepare('DELETE FROM expenses WHERE id=?')->execute([$id]);
                audit_log('delete_expense', 'expenses', $id, $cur, null);
                set_flash('success', "Expense {$cur['expense_ref']} deleted.");
            }
            redirect('admin/finance/expenses.php');
        }
        if ($action === 'approve' || $action === 'reject') {
            $id = (int)($_POST['expense_id'] ?? 0);
            $eStmt = db()->prepare('SELECT * FROM expenses WHERE id = ? LIMIT 1');
            $eStmt->execute([$id]);
            $exp = $eStmt->fetch();
            if ($exp) {
                $newSt = $action === 'approve' ? 'approved' : 'rejected';
                db()->prepare('UPDATE expenses SET status=?, approved_by=? WHERE id=?')->execute([$newSt, current_user()['id'], $id]);
                if ($newSt === 'approved' && $exp['payment_method'] === 'cash' && empty($exp['operation_id'])) {
                    FinanceModel::recordCashTx('cash_expense', 'out', (float)$exp['amount'], $exp['expense_date'], 'Expense: ' . $exp['description'], $exp['bus_id'] ? (int)$exp['bus_id'] : null, 'expenses', $id);
                }
                audit_log($action . '_expense', 'expenses', $id, ['status' => $exp['status']], ['status' => $newSt]);
                set_flash('success', "Expense {$exp['expense_ref']} marked $newSt.");
            }
            redirect('admin/finance/expenses.php');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$filterCat = !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null;
$filterBus = !empty($_GET['bus_id']) ? (int)$_GET['bus_id'] : null;
$sql = 'SELECT e.*, c.name AS category_name, b.bus_code FROM expenses e INNER JOIN expense_categories c ON c.id = e.category_id LEFT JOIN buses b ON b.id = e.bus_id WHERE 1=1';
$params = [];
if ($filterCat) { $sql .= ' AND e.category_id = ?'; $params[] = $filterCat; }
if ($filterBus) { $sql .= ' AND e.bus_id = ?'; $params[] = $filterBus; }
$sql .= ' ORDER BY e.expense_date DESC, e.id DESC LIMIT 150';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex flex-wrap gap-2">
        <select name="category_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All Categories</option>
            <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $filterCat===(int)$c['id']?'selected':'' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
        <select name="bus_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All Buses</option>
            <?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>" <?= $filterBus===(int)$b['id']?'selected':'' ?>><?= e($b['bus_code']) ?></option><?php endforeach; ?>
        </select>
    </form>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('admin/finance/vendors.php')) ?>" class="btn btn-outline-dark btn-sm"><i class="fa-solid fa-store me-1"></i>Vendors &amp; Mini Ledger</a>
        <a href="<?= e(url('admin/maintenance/non-operating.php')) ?>" class="btn btn-warning btn-sm fw-bold"><i class="fa-solid fa-screwdriver-wrench me-1"></i>Non-Op / Maint. Expense</a>
        <?php if (has_permission('finance.manage')): ?>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#expModal"><i class="fa-solid fa-plus me-1"></i>Add Expense</button>
        <?php endif; ?>
    </div>
</div>

<div class="erp-panel mb-3 border-warning">
    <div class="erp-panel-body py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2 small">
        <span><i class="fa-solid fa-screwdriver-wrench text-warning me-2"></i><strong>Non-Operating Day / Maintenance Expense Workflow:</strong> Record liner replacements, servicing &amp; spare parts with <strong>mandatory funding source</strong>, cheque/item/bill photos, offline sync queue &amp; supplier mini ledger tracking.</span>
        <a href="<?= e(url('admin/maintenance/non-operating.php')) ?>" class="btn btn-sm btn-outline-primary fw-semibold">Open Workflow <i class="fa-solid fa-arrow-right ms-1"></i></a>
    </div>
</div>

<div class="erp-panel">
    <div class="erp-panel-header"><h6>Expense Records</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Ref / Date</th><th>Category</th><th>Description</th><th>Bus</th><th>Method</th><th class="text-end">Amount (LKR)</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><div class="fw-bold"><?= e($r['expense_ref']) ?> <?php if ($r['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></div><div class="small text-muted"><?= e(format_date($r['expense_date'])) ?></div></td>
                        <td><span class="badge bg-light text-dark border"><?= e($r['category_name']) ?></span></td>
                        <td><?= e($r['description']) ?></td>
                        <td><?= e($r['bus_code'] ?: 'General') ?></td>
                        <td><?= e(strtoupper($r['payment_method'])) ?></td>
                        <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($r['amount'])) ?></td>
                        <td><span class="badge bg-<?= $r['status']==='approved'?'success':($r['status']==='rejected'?'danger':'warning text-dark') ?>"><?= e(strtoupper($r['status'])) ?></span></td>
                        <td class="text-nowrap">
                            <?php if ($r['receipt_path']): ?><a href="<?= e(url($r['receipt_path'])) ?>" target="_blank" class="btn btn-sm btn-light border" title="Receipt"><i class="fa-solid fa-paperclip"></i></a><?php endif; ?>
                            <?php if (has_permission('finance.manage')): ?>
                                <?php if ($r['status'] !== 'approved' || is_super_admin()): ?>
                                    <button type="button" class="btn btn-sm btn-outline-primary btn-edit-exp" title="Edit Expense"
                                        data-exp='<?= e(json_encode(['id'=>(int)$r['id'],'expense_ref'=>$r['expense_ref'],'expense_date'=>$r['expense_date'],'amount'=>(float)$r['amount'],'category_id'=>(int)$r['category_id'],'bus_id'=>(int)($r['bus_id']??0),'payment_method'=>$r['payment_method'],'vendor'=>$r['vendor']??'','description'=>$r['description']], JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'>
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                <?php endif; ?>
                                <?php if ($r['status']==='pending'): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="expense_id" value="<?= (int)$r['id'] ?>">
                                        <button name="action" value="approve" class="btn btn-sm btn-success" title="Approve"><i class="fa-solid fa-check"></i></button>
                                        <button name="action" value="reject" class="btn btn-sm btn-outline-danger" title="Reject"><i class="fa-solid fa-xmark"></i></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($r['status'] !== 'approved' || is_super_admin()): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_expense">
                                        <input type="hidden" name="expense_id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Expense" data-confirm="Delete expense <?= e($r['expense_ref']) ?>?"><i class="fa-solid fa-trash"></i></button>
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

<div class="modal fade" id="expModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" enctype="multipart/form-data" class="modal-content" id="expForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="expAction" value="save">
            <input type="hidden" name="expense_id" id="expId" value="">
            <div class="modal-header bg-light"><h5 class="modal-title fw-bold" id="expTitle">Add Expense</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">Date *</label><input type="date" name="expense_date" id="expDate" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Amount (LKR) *</label><input type="text" name="amount" id="expAmt" class="form-control money-input" required placeholder="0.00"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Category *</label><select name="category_id" id="expCat" class="form-select"><?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Bus</label><select name="bus_id" id="expBus" class="form-select"><option value="">General</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Payment Method</label><select name="payment_method" id="expMethod" class="form-select"><option value="cash">Cash</option><option value="bank">Bank Transfer</option><option value="cheque">Cheque</option><option value="card">Card</option></select></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Vendor</label><input type="text" name="vendor" id="expVendor" class="form-control"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Description *</label><input type="text" name="description" id="expDesc" class="form-control" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Receipt Attachment</label><input type="file" name="receipt" class="form-control" accept=".jpg,.jpeg,.png,.pdf"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold" id="expSaveBtn">Save Expense</button></div>
        </form>
    </div>
</div>
<script>
document.querySelector('[data-bs-target="#expModal"]')?.addEventListener('click', () => {
    document.getElementById('expForm').reset();
    document.getElementById('expAction').value = 'save';
    document.getElementById('expId').value = '';
    document.getElementById('expTitle').textContent = 'Add Expense';
    document.getElementById('expSaveBtn').textContent = 'Save Expense';
});
document.querySelectorAll('.btn-edit-exp').forEach(btn => btn.addEventListener('click', () => {
    const e = JSON.parse(btn.dataset.exp);
    document.getElementById('expAction').value = 'edit_expense';
    document.getElementById('expId').value = e.id;
    document.getElementById('expDate').value = e.expense_date;
    document.getElementById('expAmt').value = Number(e.amount||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
    document.getElementById('expCat').value = e.category_id;
    document.getElementById('expBus').value = e.bus_id || '';
    document.getElementById('expMethod').value = e.payment_method;
    document.getElementById('expVendor').value = e.vendor || '';
    document.getElementById('expDesc').value = e.description || '';
    document.getElementById('expTitle').textContent = 'Edit Expense — ' + e.expense_ref;
    document.getElementById('expSaveBtn').textContent = 'Save Changes';
    new bootstrap.Modal(document.getElementById('expModal')).show();
}));
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
