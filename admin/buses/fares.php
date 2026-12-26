<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('buses.view');

$pageTitle = 'Fare Stage Management';
$buses = BusModel::allBuses(false);
$busId = isset($_GET['bus_id']) ? (int)$_GET['bus_id'] : (int)($buses[0]['id'] ?? 1);
$bus = BusModel::findBus($busId);
$routes = db()->prepare('SELECT * FROM routes WHERE bus_id = ? ORDER BY id ASC');
$routes->execute([$busId]);
$busRoutes = $routes->fetchAll();
$routeId = isset($_GET['route_id']) ? (int)$_GET['route_id'] : (int)($busRoutes[0]['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('buses.manage')) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_stage') {
            $fare = parse_money($_POST['fare_amount'] ?? 0);
            $bId = (int)$_POST['bus_id'];
            $rId = (int)$_POST['route_id'];
            $order = (int)($_POST['stage_order'] ?? 0);
            if ($order <= 0) {
                $order = (int)db()->query("SELECT COALESCE(MAX(stage_order),0)+1 FROM fare_stages WHERE bus_id=$bId AND route_id=$rId")->fetchColumn();
            }
            db()->prepare('INSERT INTO fare_stages (bus_id, route_id, stage_order, stop_name_en, stop_name_si, fare_amount) VALUES (?,?,?,?,?,?)')
                ->execute([$bId, $rId, $order, trim($_POST['stop_name_en']), trim($_POST['stop_name_si']) ?: null, $fare]);
            audit_log('add_fare_stage', 'fare_stages', db()->lastInsertId(), null, ['bus' => $bId, 'stop' => $_POST['stop_name_en'], 'fare' => $fare]);
            set_flash('success', 'Fare stage added.');
            redirect("admin/buses/fares.php?bus_id=$bId&route_id=$rId");
        }
        if ($action === 'update_fare') {
            $stageId = (int)$_POST['stage_id'];
            $newFare = parse_money($_POST['fare_amount'] ?? 0);
            $st = db()->prepare('SELECT * FROM fare_stages WHERE id=? LIMIT 1');
            $st->execute([$stageId]);
            $old = $st->fetch();
            if ($old) {
                db()->prepare('UPDATE fare_stages SET fare_amount=?, stop_name_en=?, stop_name_si=? WHERE id=?')
                    ->execute([$newFare, trim($_POST['stop_name_en']), trim($_POST['stop_name_si']) ?: null, $stageId]);
                db()->prepare('INSERT INTO fare_history (fare_stage_id, bus_id, route_id, stop_name_en, old_fare, new_fare, changed_by, reason) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$stageId, $old['bus_id'], $old['route_id'], $old['stop_name_en'], $old['fare_amount'], $newFare, current_user()['id'], trim($_POST['reason'] ?? 'Admin update')]);
                audit_log('update_fare', 'fare_stages', $stageId, ['fare' => $old['fare_amount']], ['fare' => $newFare]);
                set_flash('success', 'Fare stage updated and logged in fare history.');
            }
            redirect("admin/buses/fares.php?bus_id=$busId&route_id=$routeId");
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$stages = ($bus && $routeId) ? BusModel::fareStages($busId, $routeId) : [];
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2">
        <?php foreach ($buses as $b): ?>
            <a href="?bus_id=<?= (int)$b['id'] ?>" class="btn btn-sm <?= (int)$b['id']===$busId?'btn-primary':'btn-outline-primary' ?>">
                <?= e($b['bus_code']) ?> (<?= e($b['registration_no']) ?>)
            </a>
        <?php endforeach; ?>
    </div>
    <?php if (has_permission('buses.manage') && $routeId): ?>
        <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#stageModal"><i class="fa-solid fa-plus me-1"></i>Add Fare Stage</button>
    <?php endif; ?>
</div>

<?php if ($bus): ?>
<div class="erp-panel">
    <div class="erp-panel-header">
        <h6><?= e($bus['service_name']) ?> — <?= count($stages) ?> Fare Stage(s)</h6>
        <span class="badge bg-light text-dark border">Formula: Destination − Boarding</span>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>#</th><th>English Stop Name</th><th>Sinhala Stop Name</th><th class="text-end">Fare Amount (LKR)</th><th>Edit</th></tr></thead>
            <tbody>
                <?php foreach ($stages as $s): ?>
                    <tr>
                        <td class="fw-bold"><?= (int)$s['stage_order'] ?></td>
                        <td class="fw-semibold"><?= e($s['stop_name_en']) ?></td>
                        <td><?= e($s['stop_name_si'] ?? '—') ?></td>
                        <td class="text-end tabular-nums fw-bold text-primary"><?= e(format_money($s['fare_amount'])) ?></td>
                        <td>
                            <?php if (has_permission('buses.manage')): ?>
                                <button class="btn btn-sm btn-light border" data-bs-toggle="modal" data-bs-target="#editStageModal"
                                        data-id="<?= (int)$s['id'] ?>" data-en="<?= e($s['stop_name_en']) ?>" data-si="<?= e($s['stop_name_si'] ?? '') ?>" data-fare="<?= e(number_format((float)$s['fare_amount'],2,'.','')) ?>">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$stages): ?><tr><td colspan="5" class="text-center py-4 text-muted">No official fare stages entered yet for this bus. Add approved fares above once ready.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="modal fade" id="stageModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_stage"><input type="hidden" name="bus_id" value="<?= $busId ?>"><input type="hidden" name="route_id" value="<?= $routeId ?>">
    <div class="modal-header"><h5 class="modal-title fw-bold">Add Fare Stage</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-3"><label class="form-label small fw-semibold">Stage #</label><input type="number" name="stage_order" class="form-control" placeholder="Auto"></div>
        <div class="col-md-9"><label class="form-label small fw-semibold">Stop Name (English) *</label><input type="text" name="stop_name_en" class="form-control" required></div>
        <div class="col-md-7"><label class="form-label small fw-semibold">Stop Name (Sinhala)</label><input type="text" name="stop_name_si" class="form-control"></div>
        <div class="col-md-5"><label class="form-label small fw-semibold">Fare (LKR) *</label><input type="text" name="fare_amount" class="form-control money-input" required placeholder="0.00"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success fw-bold" type="submit">Add Stage</button></div>
</form></div></div>

<div class="modal fade" id="editStageModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="update_fare"><input type="hidden" name="stage_id" id="esId">
    <div class="modal-header"><h5 class="modal-title fw-bold">Edit Fare Stage</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label small fw-semibold">Stop Name (English) *</label><input type="text" name="stop_name_en" id="esEn" class="form-control" required></div>
        <div class="col-12"><label class="form-label small fw-semibold">Stop Name (Sinhala)</label><input type="text" name="stop_name_si" id="esSi" class="form-control"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Fare Amount (LKR) *</label><input type="text" name="fare_amount" id="esFare" class="form-control money-input" required></div>
        <div class="col-12"><label class="form-label small fw-semibold">Reason for Change</label><input type="text" name="reason" class="form-control" value="Official fare revision"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save &amp; Log</button></div>
</form></div></div>
<?php
$extraScripts = "<script>document.getElementById('editStageModal')?.addEventListener('show.bs.modal', e => { const b = e.relatedTarget; document.getElementById('esId').value = b.dataset.id; document.getElementById('esEn').value = b.dataset.en; document.getElementById('esSi').value = b.dataset.si; document.getElementById('esFare').value = JCCMoney.format(b.dataset.fare); });</script>";
require dirname(__DIR__) . '/includes/footer.php';
?>
