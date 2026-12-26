<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('bookings.view');

$pageTitle = 'Special Hire Enquiries';
$staffList = db()->query("SELECT id, full_name FROM staff WHERE employment_status='active' ORDER BY full_name")->fetchAll();
$buses = BusModel::allBuses(false);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('bookings.manage')) {
    require_csrf();
    $id = (int)$_POST['enquiry_id'];
    $action = $_POST['action'] ?? 'quote';
    if ($action === 'quote') {
        $amt = parse_money($_POST['quoted_amount'] ?? 0);
        db()->prepare('UPDATE special_hire_enquiries SET assigned_staff_id=?, bus_id=?, quoted_amount=?, quotation_status=?, admin_notes=? WHERE id=?')
            ->execute([!empty($_POST['assigned_staff_id'])?(int)$_POST['assigned_staff_id']:null, !empty($_POST['bus_id'])?(int)$_POST['bus_id']:null, $amt > 0 ? $amt : null, $_POST['quotation_status'] ?? 'quoted', trim($_POST['admin_notes'] ?? '') ?: null, $id]);
        audit_log('update_special_hire', 'special_hire', $id, null, ['quoted' => $amt, 'status' => $_POST['quotation_status'] ?? 'quoted']);
        set_flash('success', 'Quotation updated.');
    } elseif ($action === 'convert') {
        $eq = db()->query("SELECT * FROM special_hire_enquiries WHERE id=$id")->fetch();
        if ($eq && !$eq['converted_operation_id']) {
            $opRef = generate_ref('OP');
            $busId = $eq['bus_id'] ?: 1;
            $inc = (float)($eq['quoted_amount'] ?? 0);
            db()->prepare("INSERT INTO daily_operations (operation_ref, operation_date, bus_id, trip_number, other_income, total_income, net_profit, cash_remaining, notes, status, submitted_by) VALUES (?,?,?,'Special Hire',?,?,?,?,?,'draft',?)")
                ->execute([$opRef, $eq['journey_date'], $busId, $inc, $inc, $inc, $inc, 'Converted from ' . $eq['enquiry_ref'], current_user()['id']]);
            $opId = (int)db()->lastInsertId();
            db()->prepare("UPDATE special_hire_enquiries SET quotation_status='converted', converted_operation_id=? WHERE id=?")->execute([$opId, $id]);
            set_flash('success', "Converted enquiry into draft operation $opRef.");
        }
    }
    redirect('admin/bookings/special-hire.php');
}

$rows = db()->query('SELECT e.*, st.full_name AS staff_name, b.bus_code FROM special_hire_enquiries e LEFT JOIN staff st ON st.id = e.assigned_staff_id LEFT JOIN buses b ON b.id = e.bus_id ORDER BY e.created_at DESC')->fetchAll();
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Special Bus Hire Enquiries &amp; Quotations</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Ref / Date</th><th>Customer</th><th>Journey</th><th>Pax</th><th class="text-end">Quote (LKR)</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><div class="fw-bold"><?= e($r['enquiry_ref']) ?></div><div class="small text-muted"><?= e(format_date($r['journey_date'])) ?></div></td>
                        <td class="small"><div class="fw-semibold"><?= e($r['customer_name']) ?></div><div><?= e($r['mobile']) ?></div></td>
                        <td class="small"><div><?= e($r['pickup_location']) ?> → <?= e($r['destination']) ?></div><div class="text-muted"><?= e($r['required_vehicle'] ?: '') ?></div></td>
                        <td><?= (int)$r['passenger_count'] ?></td>
                        <td class="text-end tabular-nums fw-bold"><?= $r['quoted_amount'] ? e(format_money($r['quoted_amount'])) : '—' ?></td>
                        <td><span class="badge bg-<?= $r['quotation_status']==='approved'||$r['quotation_status']==='converted'?'success':($r['quotation_status']==='rejected'?'danger':'warning text-dark') ?>"><?= e(strtoupper($r['quotation_status'])) ?></span></td>
                        <td class="text-nowrap">
                            <?php if (has_permission('bookings.manage')): ?>
                                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#qModal" data-id="<?= (int)$r['id'] ?>" data-ref="<?= e($r['enquiry_ref']) ?>" data-amt="<?= e($r['quoted_amount'] ?? '') ?>" data-st="<?= e($r['quotation_status']) ?>">Quote</button>
                                <?php if ($r['quotation_status']==='approved' && !$r['converted_operation_id']): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?><input type="hidden" name="action" value="convert"><input type="hidden" name="enquiry_id" value="<?= (int)$r['id'] ?>">
                                        <button class="btn btn-sm btn-success" data-confirm="Convert approved quotation to Daily Operation?">Convert</button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="7" class="text-center py-4 text-muted">No special hire enquiries received yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="qModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="quote"><input type="hidden" name="enquiry_id" id="qId">
    <div class="modal-header"><h5 class="modal-title fw-bold">Update Quotation: <span id="qRef"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Quoted Amount (LKR)</label><input type="text" name="quoted_amount" id="qAmt" class="form-control money-input"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Status</label><select name="quotation_status" id="qSt" class="form-select"><option value="new">New</option><option value="quoted">Quoted</option><option value="approved">Approved</option><option value="rejected">Rejected</option><option value="cancelled">Cancelled</option></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Assign Bus</label><select name="bus_id" class="form-select"><option value="">—</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Assign Staff</label><select name="assigned_staff_id" class="form-select"><option value="">—</option><?php foreach ($staffList as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['full_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label small fw-semibold">Admin Notes</label><textarea name="admin_notes" class="form-control" rows="2"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save Quotation</button></div>
</form></div></div>
<?php
$extraScripts = "<script>document.getElementById('qModal')?.addEventListener('show.bs.modal', e => { const b = e.relatedTarget; document.getElementById('qId').value = b.dataset.id; document.getElementById('qRef').textContent = b.dataset.ref; document.getElementById('qAmt').value = b.dataset.amt ? JCCMoney.format(b.dataset.amt) : ''; document.getElementById('qSt').value = b.dataset.st; });</script>";
require dirname(__DIR__) . '/includes/footer.php';
?>
