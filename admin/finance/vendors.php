<?php
/**
 * JCC.LK - Vendors / Shops Directory & Individual Supplier Mini Ledger
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
if (!has_permission('finance.view') && !has_permission('maintenance.manage') && !is_super_admin()) {
    http_response_code(403);
    exit('Access denied.');
}

$canManage = has_permission('finance.manage') || has_permission('maintenance.manage') || is_super_admin();
$canFinance = has_permission('finance.manage') || is_super_admin();
$pageTitle = 'Vendors & Supplier Mini Ledger';

// Handle Add / Edit Vendor
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'delete_vendor' && !empty($_POST['vendor_id'])) {
            $vid = (int)$_POST['vendor_id'];
            $curStmt = db()->prepare('SELECT * FROM vendors WHERE id=? LIMIT 1');
            $curStmt->execute([$vid]);
            $cur = $curStmt->fetch();
            if ($cur) {
                $deps = (int)db()->query("SELECT COUNT(*) FROM supplier_payables WHERE vendor_id=$vid")->fetchColumn()
                    + (int)db()->query("SELECT COUNT(*) FROM cheque_payments WHERE vendor_id=$vid")->fetchColumn()
                    + (int)db()->query("SELECT COUNT(*) FROM maintenance_expenses WHERE vendor_id=$vid")->fetchColumn();
                if ($deps > 0) {
                    db()->prepare('UPDATE vendors SET is_active=0 WHERE id=?')->execute([$vid]);
                    audit_log('archive_vendor', 'vendors', $vid, ['active' => 1], ['active' => 0]);
                    set_flash('warning', "Vendor '{$cur['name']}' has linked transactions — deactivated instead of deleted.");
                } else {
                    db()->prepare('DELETE FROM vendors WHERE id=?')->execute([$vid]);
                    audit_log('delete_vendor', 'vendors', $vid, $cur, null);
                    set_flash('success', "Vendor '{$cur['name']}' deleted.");
                }
            }
            redirect('admin/finance/vendors.php');
        }
        if ($action === 'save_vendor') {
            $id = !empty($_POST['vendor_id']) ? (int)$_POST['vendor_id'] : 0;
            $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 160);
            $type = array_key_exists((string)($_POST['vendor_type'] ?? ''), VendorModel::TYPES) ? (string)$_POST['vendor_type'] : 'other';
            if ($name === '') {
                throw new RuntimeException('Vendor / Shop name is required.');
            }
            $contact = mb_substr(trim((string)($_POST['contact_person'] ?? '')), 0, 120) ?: null;
            $phone = mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 40) ?: null;
            $email = mb_substr(trim((string)($_POST['email'] ?? '')), 0, 150) ?: null;
            $address = mb_substr(trim((string)($_POST['address'] ?? '')), 0, 255) ?: null;
            $notes = trim((string)($_POST['notes'] ?? '')) ?: null;

            if ($id > 0) {
                db()->prepare(
                    'UPDATE vendors SET name=?, vendor_type=?, contact_person=?, phone=?, email=?, address=?, notes=? WHERE id=?'
                )->execute([$name, $type, $contact, $phone, $email, $address, $notes, $id]);
                audit_log('update_vendor', 'vendors', $id, null, ['name' => $name, 'type' => $type]);
                set_flash('success', "Vendor '$name' updated.");
                redirect('admin/finance/vendors.php?vendor_id=' . $id);
            } else {
                $code = 'VND-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
                db()->prepare(
                    'INSERT INTO vendors (vendor_code, name, vendor_type, contact_person, phone, email, address, notes, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?)'
                )->execute([$code, $name, $type, $contact, $phone, $email, $address, $notes, current_user()['id'] ?? null]);
                $newId = (int)db()->lastInsertId();
                audit_log('create_vendor', 'vendors', $newId, null, ['code' => $code, 'name' => $name, 'type' => $type]);
                set_flash('success', "Vendor '$name' ($code) added to directory.");
                redirect('admin/finance/vendors.php?vendor_id=' . $newId);
            }
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$selectedVendorId = !empty($_GET['vendor_id']) ? (int)$_GET['vendor_id'] : 0;
$filterType = trim((string)($_GET['type'] ?? ''));

if ($selectedVendorId > 0) {
    $ledger = VendorModel::getMiniLedger($selectedVendorId);
    if (!$ledger) {
        set_flash('danger', 'Vendor not found.');
        redirect('admin/finance/vendors.php');
    }
    $v = $ledger['vendor'];
    $pageTitle = 'Mini Ledger: ' . $v['name'];
    $banks = MaintenanceExpenseModel::bankBalances();
    require dirname(__DIR__) . '/includes/header.php';
    ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <a href="<?= e(url('admin/finance/vendors.php')) ?>" class="btn btn-sm btn-outline-secondary me-2"><i class="fa-solid fa-arrow-left me-1"></i>All Vendors</a>
            <span class="badge bg-primary"><?= e(VendorModel::TYPES[$v['vendor_type']] ?? $v['vendor_type']) ?></span>
            <span class="badge bg-light text-dark border ms-1"><?= e($v['vendor_code']) ?></span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('admin/reports/export-audit.php?type=vendor_ledger&vendor_id=' . (int)$v['id'] . '&format=csv')) ?>" class="btn btn-sm btn-success"><i class="fa-solid fa-file-csv me-1"></i>Export Mini Ledger CSV</a>
            <?php if ($canManage): ?>
                <button class="btn btn-sm btn-warning fw-bold" data-bs-toggle="modal" data-bs-target="#vendorModal"><i class="fa-solid fa-pen me-1"></i>Edit Vendor</button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Vendor Contact Info -->
    <div class="erp-panel mb-4">
        <div class="erp-panel-body py-3 d-flex flex-wrap justify-content-between gap-3 small">
            <div><strong class="fs-6 d-block"><?= e($v['name']) ?></strong><span class="text-muted"><?= e($v['address'] ?: 'No address recorded') ?></span></div>
            <div><strong>Contact:</strong> <?= e($v['contact_person'] ?: '—') ?><br><strong>Phone:</strong> <?= e($v['phone'] ?: '—') ?></div>
            <div><strong>Email:</strong> <?= e($v['email'] ?: '—') ?><br><strong>Notes:</strong> <?= e($v['notes'] ?: '—') ?></div>
        </div>
    </div>

    <!-- Mini Ledger KPIs -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="kpi-card"><div class="kpi-label">Total Credit Purchases</div><div class="kpi-value fs-5">LKR <?= e(format_money($ledger['total_credit'])) ?></div></div></div>
        <div class="col-6 col-lg-3"><div class="kpi-card accent-green"><div class="kpi-label">Total Paid Amount</div><div class="kpi-value fs-5">LKR <?= e(format_money($ledger['total_paid'])) ?></div></div></div>
        <div class="col-6 col-lg-3"><div class="kpi-card accent-red"><div class="kpi-label">Outstanding Credit / Due</div><div class="kpi-value fs-5">LKR <?= e(format_money($ledger['outstanding_due'])) ?></div></div></div>
        <div class="col-6 col-lg-3"><div class="kpi-card accent-gold"><div class="kpi-label">Pending Cheques</div><div class="kpi-value fs-5"><?= count($ledger['pending_cheques']) ?></div></div></div>
    </div>

    <!-- Pending Cheques & Cheque Payment History -->
    <div class="erp-panel mb-4">
        <div class="erp-panel-header"><h6><i class="fa-solid fa-money-check text-warning me-2"></i>Cheque Payment History &amp; Pending Cheques (<?= count($ledger['cheques']) ?>)</h6></div>
        <div class="table-responsive">
            <table class="table table-erp table-hover mb-0">
                <thead><tr><th>Cheque #</th><th>Issue Date</th><th>Bank / Branch</th><th>Expense Ref / Bus</th><th class="text-end">Amount (LKR)</th><th>Photo</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($ledger['cheques'] as $cp):
                        $cb = $cp['cheque_status']==='cleared' ? 'success' : ($cp['cheque_status']==='pending' ? 'warning text-dark' : 'primary');
                    ?>
                        <tr>
                            <td class="fw-bold">#<?= e($cp['cheque_number']) ?></td>
                            <td class="small"><?= e(format_date($cp['issue_date'])) ?></td>
                            <td class="small"><?= e($cp['bank_branch']) ?></td>
                            <td class="small"><strong><?= e($cp['expense_ref'] ?: '—') ?></strong> <span class="text-muted"><?= e($cp['registration_no'] ?: '') ?></span></td>
                            <td class="text-end tabular-nums fw-bold"><?= e(format_money($cp['amount'])) ?></td>
                            <td><?php if ($cp['cheque_photo_path']): ?><a href="<?= e(url($cp['cheque_photo_path'])) ?>" target="_blank" class="btn btn-sm btn-outline-dark"><i class="fa-solid fa-image"></i></a><?php endif; ?></td>
                            <td><span class="badge bg-<?= $cb ?>"><?= e(strtoupper($cp['cheque_status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$ledger['cheques']): ?><tr><td colspan="7" class="text-center text-muted py-3">No cheques issued to this vendor yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Credit Purchases / Supplier Payables -->
    <div class="erp-panel mb-4">
        <div class="erp-panel-header"><h6><i class="fa-solid fa-file-invoice-dollar text-danger me-2"></i>Credit Ledger &amp; Payables (<?= count($ledger['payables']) ?>)</h6></div>
        <div class="table-responsive">
            <table class="table table-erp table-hover mb-0">
                <thead><tr><th>Payable Ref</th><th>Expense Ref / Bus</th><th>Due Date</th><th class="text-end">Credit Amt</th><th class="text-end">Paid Amt</th><th class="text-end">Due Balance</th><th>Bills</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($ledger['payables'] as $sp):
                        $sb = $sp['status']==='settled'?'success':($sp['status']==='partial'?'warning text-dark':'danger');
                    ?>
                        <tr>
                            <td class="fw-bold"><?= e($sp['payable_ref']) ?></td>
                            <td class="small"><strong><?= e($sp['expense_ref'] ?: '—') ?></strong> <span class="text-muted"><?= e($sp['registration_no'] ?: '') ?></span></td>
                            <td class="small"><?= e($sp['due_date'] ? format_date($sp['due_date']) : '—') ?></td>
                            <td class="text-end tabular-nums"><?= e(format_money($sp['original_amount'])) ?></td>
                            <td class="text-end tabular-nums text-success"><?= e(format_money($sp['paid_amount'])) ?></td>
                            <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($sp['balance_amount'])) ?></td>
                            <td class="text-nowrap">
                                <?php if ($sp['bill_photo_path']): ?><a href="<?= e(url($sp['bill_photo_path'])) ?>" target="_blank" class="badge bg-light text-dark border text-decoration-none"><i class="fa-solid fa-file-invoice"></i> Bill</a><?php endif; ?>
                                <?php if ($sp['item_photo_path']): ?><a href="<?= e(url($sp['item_photo_path'])) ?>" target="_blank" class="badge bg-light text-dark border text-decoration-none"><i class="fa-solid fa-box"></i> Item</a><?php endif; ?>
                            </td>
                            <td><span class="badge bg-<?= $sb ?>"><?= e(strtoupper($sp['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$ledger['payables']): ?><tr><td colspan="8" class="text-center text-muted py-3">No credit purchases recorded for this vendor yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Fuel Records (incl. Auto-Synced from Daily Operations) -->
    <?php if (!empty($ledger['fuel_records'])): ?>
    <div class="erp-panel mb-4">
        <div class="erp-panel-header"><h6><i class="fa-solid fa-gas-pump text-primary me-2"></i>Fuel Purchases &amp; Daily Ops Synced History (<?= count($ledger['fuel_records']) ?>)</h6></div>
        <div class="table-responsive">
            <table class="table table-erp table-hover mb-0">
                <thead><tr><th>Date</th><th>Vehicle</th><th>Fuel Type</th><th class="text-end">Litres</th><th class="text-end">Total (LKR)</th><th class="text-end">Paid</th><th class="text-end">Balance Due</th><th>Method</th><th>Slip</th></tr></thead>
                <tbody>
                    <?php foreach ($ledger['fuel_records'] as $fr): ?>
                        <tr>
                            <td class="small"><?= e(format_date($fr['fuel_date'])) ?></td>
                            <td class="small"><strong><?= e($fr['bus_code'] ?: '—') ?></strong> <?= e($fr['registration_no'] ?: '') ?></td>
                            <td class="small"><?= e($fr['fuel_type'] ?? 'Diesel') ?></td>
                            <td class="text-end tabular-nums small"><?= e(number_format((float)$fr['litres'], 2)) ?> L</td>
                            <td class="text-end tabular-nums fw-bold"><?= e(format_money($fr['total_cost'])) ?></td>
                            <td class="text-end tabular-nums text-success"><?= e(format_money($fr['paid_amount'])) ?></td>
                            <td class="text-end tabular-nums fw-bold <?= (float)$fr['balance_due'] > 0 ? 'text-danger' : 'text-muted' ?>"><?= e(format_money($fr['balance_due'])) ?></td>
                            <td><span class="badge bg-light text-dark border text-uppercase" style="font-size:.66rem"><?= e($fr['payment_method']) ?></span></td>
                            <td><?php if (!empty($fr['receipt_path'])): ?><a href="<?= e(url($fr['receipt_path'])) ?>" target="_blank" class="badge bg-light text-dark border text-decoration-none"><i class="fa-solid fa-paperclip"></i> Slip</a><?php else: ?><span class="text-muted small">—</span><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Tyre & Dag Purchases Linked to Vendor -->
    <?php if (!empty($ledger['tyre_records']) || !empty($ledger['dag_records'])): ?>
    <div class="erp-panel mb-4">
        <div class="erp-panel-header"><h6><i class="fa-solid fa-circle-dot text-primary me-2"></i>Tyre &amp; Dag (Retread) Purchases (<?= count($ledger['tyre_records']) + count($ledger['dag_records']) ?>)</h6></div>
        <div class="table-responsive">
            <table class="table table-erp table-hover mb-0">
                <thead><tr><th>Date</th><th>Tyre ID / Type</th><th>Bus / Position</th><th class="text-end">Total Cost</th><th class="text-end">Paid</th><th class="text-end">Balance Due</th><th>Method</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($ledger['tyre_records'] as $tr):
                        $tCost = (float)($tr['cost'] ?? 0);
                        $tPaid = (float)($tr['paid_amount'] ?? 0);
                        $tDue  = max(0.0, $tCost - $tPaid);
                    ?>
                        <tr>
                            <td class="small"><?= e($tr['purchase_date'] ? format_date($tr['purchase_date']) : '—') ?></td>
                            <td class="small"><strong><?= e($tr['tyre_code']) ?></strong> <span class="badge bg-primary-subtle text-primary">NEW TYRE</span> <?= e($tr['brand'] ?? '') ?></td>
                            <td class="small"><strong><?= e($tr['bus_code'] ?: '—') ?></strong> <?= e($tr['position'] ?? '') ?></td>
                            <td class="text-end tabular-nums fw-bold"><?= e(format_money($tCost)) ?></td>
                            <td class="text-end tabular-nums text-success"><?= e(format_money($tPaid)) ?></td>
                            <td class="text-end tabular-nums fw-bold <?= $tDue > 0 ? 'text-danger' : 'text-muted' ?>"><?= e(format_money($tDue)) ?></td>
                            <td><span class="badge bg-light text-dark border text-uppercase" style="font-size:.66rem"><?= e($tr['payment_method'] ?? 'cash') ?></span></td>
                            <td><span class="badge bg-<?= $tDue <= 0.009 ? 'success' : ($tPaid > 0 ? 'warning text-dark' : 'danger') ?>"><?= e(strtoupper($tr['payment_status'] ?? ($tDue <= 0 ? 'paid' : 'partial'))) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ($ledger['dag_records'] as $dg): ?>
                        <tr>
                            <td class="small"><?= e($dg['handover_date'] ? format_date($dg['handover_date']) : '—') ?></td>
                            <td class="small"><strong><?= e($dg['tyre_code']) ?></strong> <span class="badge bg-info text-dark">DAG #<?= (int)$dg['dag_number'] ?></span></td>
                            <td class="small"><strong><?= e($dg['bus_code'] ?: '—') ?></strong> <?= e($dg['tread_pattern'] ?? '') ?></td>
                            <td class="text-end tabular-nums fw-bold"><?= e(format_money($dg['dag_cost'])) ?></td>
                            <td class="text-end tabular-nums text-success"><?= e(format_money($dg['paid_amount'])) ?></td>
                            <td class="text-end tabular-nums fw-bold <?= (float)$dg['balance_due'] > 0 ? 'text-danger' : 'text-muted' ?>"><?= e(format_money($dg['balance_due'])) ?></td>
                            <td><span class="badge bg-light text-dark border text-uppercase" style="font-size:.66rem"><?= e($dg['payment_method'] ?? 'cash') ?></span></td>
                            <td><span class="badge bg-<?= (float)$dg['balance_due'] <= 0.009 ? 'success' : 'warning text-dark' ?>"><?= e(strtoupper($dg['payment_status'] ?? 'partial')) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Garage & Repairs Linked to Vendor -->
    <?php if (!empty($ledger['garage_records'])): ?>
    <div class="erp-panel mb-4">
        <div class="erp-panel-header"><h6><i class="fa-solid fa-wrench text-primary me-2"></i>Garage &amp; Repairs Linked to Vendor (<?= count($ledger['garage_records']) ?>)</h6></div>
        <div class="table-responsive">
            <table class="table table-erp table-hover mb-0">
                <thead><tr><th>Date</th><th>Vehicle</th><th>Description</th><th class="text-end">Total Cost</th><th class="text-end">Paid</th><th class="text-end">Balance Due</th><th>Method</th></tr></thead>
                <tbody>
                    <?php foreach ($ledger['garage_records'] as $mr): ?>
                        <tr>
                            <td class="small"><?= e(!empty($mr['repair_date']) ? format_date($mr['repair_date']) : '—') ?></td>
                            <td class="small"><strong><?= e($mr['bus_code'] ?: '—') ?></strong> <?= e($mr['registration_no'] ?: '') ?></td>
                            <td class="small"><?= e($mr['description'] ?? '—') ?></td>
                            <td class="text-end tabular-nums fw-bold"><?= e(format_money($mr['cost'])) ?></td>
                            <td class="text-end tabular-nums text-success"><?= e(format_money($mr['paid_amount'])) ?></td>
                            <td class="text-end tabular-nums fw-bold <?= (float)$mr['balance_due'] > 0 ? 'text-danger' : 'text-muted' ?>"><?= e(format_money($mr['balance_due'])) ?></td>
                            <td><span class="badge bg-light text-dark border text-uppercase" style="font-size:.66rem"><?= e($mr['payment_method'] ?? 'cash') ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Previous Transactions & Bill Attachments -->
    <div class="erp-panel mb-4">
        <div class="erp-panel-header"><h6><i class="fa-solid fa-clock-rotate-left text-primary me-2"></i>Previous Maintenance Transactions &amp; Bills (<?= count($ledger['transactions']) ?>)</h6></div>
        <div class="table-responsive">
            <table class="table table-erp table-hover mb-0">
                <thead><tr><th>Date</th><th>Ref</th><th>Vehicle</th><th>Sub-Category / Work</th><th>Funding</th><th class="text-end">Amount (LKR)</th><th>Attachments</th></tr></thead>
                <tbody>
                    <?php foreach ($ledger['transactions'] as $tx): ?>
                        <tr>
                            <td class="small"><?= e(format_date($tx['expense_date'])) ?></td>
                            <td class="fw-bold small"><?= e($tx['expense_ref']) ?></td>
                            <td class="small"><strong><?= e($tx['bus_code']) ?></strong> <?= e($tx['vehicle_reg']) ?></td>
                            <td class="small"><strong><?= e($tx['sub_category']) ?></strong> <?= e($tx['description'] ?: '') ?></td>
                            <td class="small"><?= e(MaintenanceExpenseModel::FUNDING_SOURCES[$tx['funding_source']] ?? $tx['funding_source']) ?></td>
                            <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($tx['amount'])) ?></td>
                            <td class="text-nowrap">
                                <?php foreach ([['item_photo_path','Item'],['bill_photo_path','Bill'],['cheque_photo_path','Cheque']] as [$col,$lbl]):
                                    if (!empty($tx[$col])): ?>
                                        <a href="<?= e(url($tx[$col])) ?>" target="_blank" class="badge bg-light text-dark border text-decoration-none me-1"><?= $lbl ?></a>
                                    <?php endif; endforeach; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$ledger['transactions']): ?><tr><td colspan="7" class="text-center text-muted py-3">No maintenance transactions linked to this vendor yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Payment Settlement History -->
    <div class="erp-panel">
        <div class="erp-panel-header"><h6><i class="fa-solid fa-receipt text-success me-2"></i>Payment History (Audit Log)</h6></div>
        <div class="table-responsive">
            <table class="table table-erp table-sm mb-0">
                <thead><tr><th>Timestamp</th><th>User</th><th>Details</th></tr></thead>
                <tbody>
                    <?php foreach ($ledger['payment_history'] as $ph): $nv = json_decode((string)$ph['new_value'], true) ?: []; ?>
                        <tr>
                            <td class="small"><?= e($ph['created_at']) ?></td>
                            <td class="small fw-semibold"><?= e($ph['user_name']) ?></td>
                            <td class="small">Paid <strong>LKR <?= e(format_money($nv['paid'] ?? 0)) ?></strong> via <?= e(strtoupper((string)($nv['method'] ?? ''))) ?> — New Bal: LKR <?= e(format_money($nv['new_balance'] ?? 0)) ?> (<?= e(strtoupper((string)($nv['status'] ?? ''))) ?>)</td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$ledger['payment_history']): ?><tr><td colspan="3" class="text-center text-muted py-3">No settlement payments recorded yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Edit Vendor Modal -->
    <div class="modal fade" id="vendorModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
        <?= csrf_field() ?><input type="hidden" name="action" value="save_vendor"><input type="hidden" name="vendor_id" value="<?= (int)$v['id'] ?>">
        <div class="modal-header"><h5 class="modal-title fw-bold">Edit Vendor</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body row g-3">
            <div class="col-md-7"><label class="form-label small fw-bold">Shop / Vendor Name *</label><input type="text" name="name" class="form-control" value="<?= e($v['name']) ?>" required></div>
            <div class="col-md-5"><label class="form-label small fw-bold">Category *</label><select name="vendor_type" class="form-select"><?php foreach (VendorModel::TYPES as $tk => $tl): ?><option value="<?= e($tk) ?>" <?= $v['vendor_type']===$tk?'selected':'' ?>><?= e($tl) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-6"><label class="form-label small fw-bold">Contact Person</label><input type="text" name="contact_person" class="form-control" value="<?= e($v['contact_person']) ?>"></div>
            <div class="col-md-6"><label class="form-label small fw-bold">Phone</label><input type="text" name="phone" class="form-control" value="<?= e($v['phone']) ?>"></div>
            <div class="col-md-6"><label class="form-label small fw-bold">Email</label><input type="email" name="email" class="form-control" value="<?= e($v['email']) ?>"></div>
            <div class="col-md-6"><label class="form-label small fw-bold">Address</label><input type="text" name="address" class="form-control" value="<?= e($v['address']) ?>"></div>
            <div class="col-12"><label class="form-label small fw-bold">Notes</label><textarea name="notes" class="form-control" rows="2"><?= e($v['notes']) ?></textarea></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold">Save Changes</button></div>
    </form></div></div>
    <?php
    require dirname(__DIR__) . '/includes/footer.php';
    exit;
}

// Vendors Directory List View
$vendors = VendorModel::allWithLedger($filterType !== '' ? $filterType : null);
$totDueAll = array_sum(array_map(static fn($x) => (float)$x['outstanding_due'], $vendors));
$totCredAll = array_sum(array_map(static fn($x) => (float)$x['total_credit'], $vendors));
$totPaidAll = array_sum(array_map(static fn($x) => (float)$x['total_paid'], $vendors));
$totChqPend = array_sum(array_map(static fn($x) => (int)$x['cheque_pending'], $vendors));

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="kpi-card"><div class="kpi-label">Active Vendors</div><div class="kpi-value"><?= count($vendors) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card accent-gold"><div class="kpi-label">Total Credit</div><div class="kpi-value fs-5">LKR <?= e(format_money($totCredAll)) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card accent-green"><div class="kpi-label">Total Paid</div><div class="kpi-value fs-5">LKR <?= e(format_money($totPaidAll)) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card accent-red"><div class="kpi-label">Outstanding Due (Chq Pend: <?= $totChqPend ?>)</div><div class="kpi-value fs-5">LKR <?= e(format_money($totDueAll)) ?></div></div></div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-1">
        <a href="?" class="btn btn-sm rounded-pill <?= $filterType===''?'btn-dark':'btn-outline-dark' ?>">All</a>
        <?php foreach (VendorModel::TYPES as $tk => $tl): ?>
            <a href="?type=<?= e($tk) ?>" class="btn btn-sm rounded-pill <?= $filterType===$tk?'btn-primary':'btn-outline-primary' ?>"><?= e($tl) ?></a>
        <?php endforeach; ?>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('admin/reports/export-audit.php?type=supplier_credit_ledger&format=csv')) ?>" class="btn btn-sm btn-success"><i class="fa-solid fa-file-csv me-1"></i>Export Credit Ledger</a>
        <?php if ($canManage): ?>
            <button class="btn btn-sm btn-warning fw-bold" data-bs-toggle="modal" data-bs-target="#newVendorModal"><i class="fa-solid fa-plus me-1"></i>Add Vendor / Shop</button>
        <?php endif; ?>
    </div>
</div>

<div class="erp-panel">
    <div class="erp-panel-header"><h6>Vendors &amp; Shops Directory (Mini Ledger)</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Vendor / Shop</th>
                    <th>Category</th>
                    <th>Phone</th>
                    <th class="text-end">Total Credit</th>
                    <th class="text-end">Total Paid</th>
                    <th class="text-end">Outstanding Due</th>
                    <th class="text-center">Pending Chq</th>
                    <th class="text-end">Mini Ledger</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($vendors as $v): ?>
                    <tr>
                        <td><strong><?= e($v['name']) ?></strong><div class="small text-muted"><?= e($v['vendor_code']) ?><?= $v['contact_person'] ? ' • ' . e($v['contact_person']) : '' ?></div></td>
                        <td><span class="badge bg-light text-dark border"><?= e(VendorModel::TYPES[$v['vendor_type']] ?? $v['vendor_type']) ?></span></td>
                        <td class="small"><?= e($v['phone'] ?: '—') ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($v['total_credit'])) ?></td>
                        <td class="text-end tabular-nums text-success"><?= e(format_money($v['total_paid'])) ?></td>
                        <td class="text-end tabular-nums fw-bold text-<?= $v['outstanding_due']>0?'danger':'muted' ?>"><?= e(format_money($v['outstanding_due'])) ?></td>
                        <td class="text-center"><span class="badge bg-<?= $v['cheque_pending']>0?'warning text-dark':'light text-dark border' ?>"><?= (int)$v['cheque_pending'] ?></span></td>
                        <td class="text-end text-nowrap">
                            <a href="?vendor_id=<?= (int)$v['id'] ?>" class="btn btn-sm btn-outline-primary fw-semibold"><i class="fa-solid fa-book-open me-1"></i>Ledger</a>
                            <?php if ($canManage): ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="delete_vendor"><input type="hidden" name="vendor_id" value="<?= (int)$v['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete / Deactivate Vendor" data-confirm="Remove vendor <?= e($v['name']) ?>?"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$vendors): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted">No vendors added yet. Click <strong>Add Vendor / Shop</strong> above — or vendors are automatically created &amp; linked when you record a Credit / Loan or Cheque maintenance expense!</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="newVendorModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_vendor">
    <div class="modal-header"><h5 class="modal-title fw-bold">Add Vendor / Shop</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-7"><label class="form-label small fw-bold">Shop / Vendor Name *</label><input type="text" name="name" class="form-control" placeholder="e.g. Dehiattakandiya Auto Parts" required></div>
        <div class="col-md-5"><label class="form-label small fw-bold">Category *</label><select name="vendor_type" class="form-select"><?php foreach (VendorModel::TYPES as $tk => $tl): ?><option value="<?= e($tk) ?>"><?= e($tl) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label small fw-bold">Contact Person</label><input type="text" name="contact_person" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-bold">Phone</label><input type="text" name="phone" class="form-control" placeholder="07X XXX XXXX"></div>
        <div class="col-md-6"><label class="form-label small fw-bold">Email</label><input type="email" name="email" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-bold">Address</label><input type="text" name="address" class="form-control"></div>
        <div class="col-12"><label class="form-label small fw-bold">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold">Save Vendor</button></div>
</form></div></div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
