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
    <?php if (has_permission('finance.manage')): ?>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#expModal"><i class="fa-solid fa-plus me-1"></i>Add Expense</button>
    <?php endif; ?>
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
                            <?php if ($r['receipt_path']): ?><a href="<?= e(url($r['receipt_path'])) ?>" target="_blank" class="btn btn-sm btn-light border"><i class="fa-solid fa-paperclip"></i></a><?php endif; ?>
                            <?php if (has_permission('finance.manage') && $r['status']==='pending'): ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="expense_id" value="<?= (int)$r['id'] ?>">
                                    <button name="action" value="approve" class="btn btn-sm btn-success"><i class="fa-solid fa-check"></i></button>
                                    <button name="action" value="reject" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-xmark"></i></button>
                                </form>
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
        <form method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <div class="modal-header bg-light"><h5 class="modal-title fw-bold">Add Expense</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">Date *</label><input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Amount (LKR) *</label><input type="text" name="amount" class="form-control money-input" required placeholder="0.00"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Category *</label><select name="category_id" class="form-select"><?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Bus</label><select name="bus_id" class="form-select"><option value="">General</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Payment Method</label><select name="payment_method" class="form-select"><option value="cash">Cash</option><option value="bank">Bank Transfer</option><option value="cheque">Cheque</option><option value="card">Card</option></select></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Vendor</label><input type="text" name="vendor" class="form-control"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Description *</label><input type="text" name="description" class="form-control" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Receipt Attachment</label><input type="file" name="receipt" class="form-control" accept=".jpg,.jpeg,.png,.pdf"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold">Save Expense</button></div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
