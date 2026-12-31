<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('buses.view');

$pageTitle = 'Bus Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('buses.manage')) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_bus') {
            $photo = handle_upload('photo', 'fleet', ['jpg','jpeg','png','webp']);
            $cap = max(10, (int)($_POST['seat_capacity'] ?? 54));
            $layout = $_POST['seat_layout_type'] ?? '2x3_54';
            $code = strtoupper(trim($_POST['bus_code'] ?? generate_ref('BUS')));
            db()->prepare(
                'INSERT INTO buses (bus_code, service_name, registration_no, ntc_permit_no, vehicle_type, seat_capacity, seat_layout_type, main_route_label, is_ac, insurance_expiry, fitness_expiry, revenue_licence_expiry, permit_expiry, gps_device_id, status, photo_path, amenities, description)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                $code, trim($_POST['service_name'] ?? ''), trim($_POST['registration_no'] ?? ''),
                trim($_POST['ntc_permit_no'] ?? '') ?: null, trim($_POST['vehicle_type'] ?? ''),
                $cap, $layout, trim($_POST['main_route_label'] ?? ''), isset($_POST['is_ac']) ? 1 : 0,
                trim($_POST['insurance_expiry'] ?? '') ?: null, trim($_POST['fitness_expiry'] ?? '') ?: null,
                trim($_POST['revenue_licence_expiry'] ?? '') ?: null, trim($_POST['permit_expiry'] ?? '') ?: null,
                trim($_POST['gps_device_id'] ?? '') ?: null, $_POST['status'] ?? 'active', $photo,
                trim($_POST['amenities'] ?? '') ?: null, trim($_POST['description'] ?? '') ?: null
            ]);
            $newId = (int)db()->lastInsertId();
            BusModel::generateSeatsForBus($newId, $cap, $layout);
            audit_log('create_bus', 'buses', $newId, null, ['code' => $code, 'reg' => $_POST['registration_no'] ?? '']);
            try { DocumentHub::syncToDocumentsTable(db(), current_user()['id'] ?? null); } catch (Throwable $e) {}
            set_flash('success', "New bus $code registered with $cap auto-generated seats. Existing buses untouched.");
            redirect('admin/buses/index.php');
        }
        if ($action === 'update_status') {
            $busId = (int)($_POST['bus_id'] ?? 0);
            $newSt = in_array($_POST['status'] ?? 'active', ['active','coming_soon','maintenance','inactive'], true) ? $_POST['status'] : 'active';
            $gpsId = trim($_POST['gps_device_id'] ?? '');
            $newPhoto = handle_upload('photo', 'fleet', ['jpg','jpeg','png','webp']);
            if ($newPhoto) {
                db()->prepare('UPDATE buses SET status=?, gps_device_id=?, photo_path=? WHERE id=?')->execute([$newSt, $gpsId ?: null, $newPhoto, $busId]);
            } else {
                db()->prepare('UPDATE buses SET status=?, gps_device_id=? WHERE id=?')->execute([$newSt, $gpsId ?: null, $busId]);
            }
            audit_log('update_bus', 'buses', $busId, null, ['status' => $newSt, 'gps_device_id' => $gpsId, 'photo_updated' => (bool)$newPhoto]);
            try { DocumentHub::syncToDocumentsTable(db(), current_user()['id'] ?? null); } catch (Throwable $e) {}
            set_flash('success', 'Bus profile updated.' . ($newPhoto ? ' Photo replaced!' : ''));
            redirect('admin/buses/index.php');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$buses = BusModel::allBuses(false);
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">Every bus maintains an independent profile, route sequence, schedule, fare stages, bookings, and records.</p>
    <?php if (has_permission('buses.manage')): ?>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#busModal"><i class="fa-solid fa-plus me-1"></i>Register New Bus</button>
    <?php endif; ?>
</div>

<div class="row g-4">
    <?php foreach ($buses as $b): ?>
        <div class="col-lg-6">
            <div class="erp-panel h-100">
                <div class="erp-panel-header">
                    <div>
                        <span class="badge bg-primary me-1"><?= e($b['bus_code']) ?></span>
                        <strong><?= e($b['service_name']) ?></strong>
                    </div>
                    <span class="badge bg-<?= $b['status']==='active'?'success':($b['status']==='coming_soon'?'warning text-dark':($b['status']==='maintenance'?'danger':'secondary')) ?>"><?= e(strtoupper(str_replace('_',' ',$b['status']))) ?></span>
                </div>
                <div class="erp-panel-body">
                    <?php if (!empty($b['photo_path']) && is_file(ROOT_PATH . '/' . $b['photo_path'])): ?>
                        <img src="<?= e(url($b['photo_path'])) ?>" alt="<?= e($b['service_name']) ?>" class="w-100 rounded-3 mb-3 border" style="height:170px;object-fit:cover;object-position:center 45%">
                    <?php else: ?>
                        <div class="w-100 rounded-3 mb-3 border bg-light text-muted d-flex align-items-center justify-content-center small" style="height:110px">
                            <i class="fa-solid fa-image me-2"></i>No web photo uploaded yet (click Edit to upload JPG/PNG)
                        </div>
                    <?php endif; ?>
                    <div class="row g-2 small mb-3">
                        <div class="col-6"><span class="text-muted">Registration:</span><br><strong><?= e($b['registration_no']) ?></strong></div>
                        <div class="col-6"><span class="text-muted">NTC Permit:</span><br><strong><?= e($b['ntc_permit_no'] ?: '—') ?></strong></div>
                        <div class="col-6"><span class="text-muted">Vehicle Type:</span><br><strong><?= e($b['vehicle_type']) ?></strong></div>
                        <div class="col-6"><span class="text-muted">Capacity:</span><br><strong><?= (int)$b['seat_capacity'] ?> Seats <?= $b['is_ac']?'(Full A/C)':'' ?></strong></div>
                        <div class="col-12"><span class="text-muted">Main Route:</span><br><strong><?= e($b['main_route_label']) ?></strong></div>
                        <div class="col-6"><span class="text-muted">Driver:</span> <?= e($b['driver_name'] ?: 'Unassigned') ?></div>
                        <div class="col-6"><span class="text-muted">Conductor:</span> <?= e($b['conductor_name'] ?: 'Unassigned') ?></div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                        <a href="<?= e(url('admin/buses/fares.php?bus_id=' . (int)$b['id'])) ?>" class="btn btn-sm btn-outline-primary">Fare Stages</a>
                        <a href="<?= e(url('admin/buses/routes.php?bus_id=' . (int)$b['id'])) ?>" class="btn btn-sm btn-outline-dark">Routes &amp; Stops</a>
                        <a href="<?= e(url('admin/operations/index.php?bus_id=' . (int)$b['id'])) ?>" class="btn btn-sm btn-outline-success">Operations</a>
                        <?php if (has_permission('buses.manage')): ?>
                            <button class="btn btn-sm btn-light border ms-auto" data-bs-toggle="modal" data-bs-target="#editBusModal" data-id="<?= (int)$b['id'] ?>" data-status="<?= e($b['status']) ?>" data-gps="<?= e($b['gps_device_id'] ?? '') ?>"><i class="fa-solid fa-pen"></i> Status/GPS</button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Add Bus Modal -->
<div class="modal fade" id="busModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" enctype="multipart/form-data" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_bus">
    <div class="modal-header bg-light"><h5 class="modal-title fw-bold">Register New Bus</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Vehicle Number / Code *</label><input type="text" name="bus_code" class="form-control" placeholder="e.g. NC 7431" required></div>
        <div class="col-md-8"><label class="form-label small fw-semibold">Service Name *</label><input type="text" name="service_name" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Registration No *</label><input type="text" name="registration_no" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">NTC Permit No</label><input type="text" name="ntc_permit_no" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Vehicle Type *</label><input type="text" name="vehicle_type" class="form-control" value="Lanka Ashok Leyland DS" required></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Seat Capacity *</label><input type="number" name="seat_capacity" class="form-control" value="54" min="10" max="80" required></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Seat Layout</label><select name="seat_layout_type" class="form-select"><option value="2x3_54">2x3 Normal</option><option value="2x2_49">2x2 A/C Coach</option></select></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Status</label><select name="status" class="form-select"><option value="active">Active</option><option value="coming_soon">Coming Soon</option><option value="maintenance">Maintenance</option></select></div>
        <div class="col-md-3 d-flex align-items-end"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_ac" id="isAcCheck"><label class="form-check-label small" for="isAcCheck">Full A/C Coach</label></div></div>
        <div class="col-12"><label class="form-label small fw-semibold">Main Route Label *</label><input type="text" name="main_route_label" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">GPS Device ID (Optional)</label><input type="text" name="gps_device_id" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Bus Photo</label><input type="file" name="photo" class="form-control" accept=".jpg,.jpeg,.png,.webp"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Register Bus</button></div>
</form></div></div>

<!-- Edit Status/GPS/Photo Modal -->
<div class="modal fade" id="editBusModal" tabindex="-1"><div class="modal-dialog"><form method="post" enctype="multipart/form-data" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="update_status"><input type="hidden" name="bus_id" id="ebId">
    <div class="modal-header"><h5 class="modal-title fw-bold">Update Bus Status / GPS / Photo</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label small fw-semibold">Status</label><select name="status" id="ebStatus" class="form-select"><option value="active">Active</option><option value="coming_soon">Coming Soon</option><option value="maintenance">Maintenance</option><option value="inactive">Inactive</option></select></div>
        <div class="col-12"><label class="form-label small fw-semibold">GPS Device ID</label><input type="text" name="gps_device_id" id="ebGps" class="form-control" placeholder="Hardware tracker IMEI / ID"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Upload / Replace Bus Photo (JPG, PNG, WebP)</label><input type="file" name="photo" class="form-control" accept=".jpg,.jpeg,.png,.webp"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Update</button></div>
</form></div></div>
<?php
$extraScripts = "<script>document.getElementById('editBusModal')?.addEventListener('show.bs.modal', e => { const b = e.relatedTarget; document.getElementById('ebId').value = b.dataset.id; document.getElementById('ebStatus').value = b.dataset.status; document.getElementById('ebGps').value = b.dataset.gps; });</script>";
require dirname(__DIR__) . '/includes/footer.php';
?>
