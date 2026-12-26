<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('buses.view');

$pageTitle = 'Route & Timetable Management';
$buses = BusModel::allBuses(false);
$routes = BusModel::allRoutes(false);
$selectedRouteId = isset($_GET['route_id']) ? (int)$_GET['route_id'] : (int)($routes[0]['id'] ?? 0);
if (isset($_GET['bus_id']) && !isset($_GET['route_id'])) {
    foreach ($routes as $r) {
        if ((int)$r['bus_id'] === (int)$_GET['bus_id']) { $selectedRouteId = (int)$r['id']; break; }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('buses.manage')) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_route') {
            $code = strtoupper(trim($_POST['route_code'] ?? generate_ref('RT')));
            db()->prepare('INSERT INTO routes (bus_id, route_code, route_name, origin, destination, distance_km, is_active) VALUES (?,?,?,?,?,?,1)')
                ->execute([!empty($_POST['bus_id'])?(int)$_POST['bus_id']:null, $code, trim($_POST['route_name']), trim($_POST['origin']), trim($_POST['destination']), $_POST['distance_km']!==''?(float)$_POST['distance_km']:null]);
            $newRtId = (int)db()->lastInsertId();
            audit_log('create_route', 'routes', $newRtId, null, ['code' => $code]);
            set_flash('success', "Route $code created.");
            redirect('admin/buses/routes.php?route_id=' . $newRtId);
        }
        if ($action === 'add_stop') {
            $rtId = (int)$_POST['route_id'];
            $maxOrder = (int)db()->query("SELECT COALESCE(MAX(stop_order),0) FROM route_stops WHERE route_id = $rtId")->fetchColumn();
            db()->prepare('INSERT INTO route_stops (route_id, stop_order, stop_name_en, stop_name_si, is_timing_point) VALUES (?,?,?,?,?)')
                ->execute([$rtId, $maxOrder + 1, trim($_POST['stop_name_en']), trim($_POST['stop_name_si']) ?: null, isset($_POST['is_timing_point'])?1:0]);
            audit_log('add_stop', 'routes', $rtId, null, ['stop' => $_POST['stop_name_en']]);
            set_flash('success', 'Bus stop added.');
            redirect('admin/buses/routes.php?route_id=' . $rtId);
        }
        if ($action === 'delete_stop') {
            $stopId = (int)$_POST['stop_id'];
            $rtId = (int)$_POST['route_id'];
            db()->prepare('DELETE FROM route_stops WHERE id=? AND route_id=?')->execute([$stopId, $rtId]);
            set_flash('success', 'Stop removed.');
            redirect('admin/buses/routes.php?route_id=' . $rtId);
        }
        if ($action === 'toggle_route') {
            $rtId = (int)$_POST['route_id'];
            db()->prepare('UPDATE routes SET is_active = 1 - is_active WHERE id = ?')->execute([$rtId]);
            set_flash('success', 'Route active state toggled.');
            redirect('admin/buses/routes.php?route_id=' . $rtId);
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$stops = $selectedRouteId ? BusModel::routeStops($selectedRouteId) : [];
$schedules = $selectedRouteId ? array_filter(BusModel::busSchedules(null, false), static fn($s) => (int)$s['route_id'] === $selectedRouteId) : [];

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="erp-panel mb-3">
            <div class="erp-panel-header">
                <h6>Routes (<?= count($routes) ?>)</h6>
                <?php if (has_permission('buses.manage')): ?>
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#rtModal"><i class="fa-solid fa-plus"></i></button>
                <?php endif; ?>
            </div>
            <div class="list-group list-group-flush">
                <?php foreach ($routes as $rt): ?>
                    <a href="?route_id=<?= (int)$rt['id'] ?>" class="list-group-item list-group-item-action <?= (int)$rt['id']===$selectedRouteId?'active':'' ?>">
                        <div class="d-flex justify-content-between align-items-center">
                            <strong class="small"><?= e($rt['route_name']) ?></strong>
                            <span class="badge <?= (int)$rt['id']===$selectedRouteId?'bg-warning text-dark':'bg-light text-dark border' ?>"><?= (int)$rt['stop_count'] ?> stops</span>
                        </div>
                        <div style="font-size:0.75rem" class="opacity-75"><?= e($rt['bus_code'] ?: 'Unassigned') ?> &bull; <?= $rt['is_active']?'Active':'Inactive' ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <?php if ($selectedRouteId): ?>
            <div class="erp-panel mb-4">
                <div class="erp-panel-header">
                    <h6>Stop Sequence (Drag &amp; Drop to Reorder)</h6>
                    <?php if (has_permission('buses.manage')): ?>
                        <form method="post" class="d-inline">
                            <?= csrf_field() ?><input type="hidden" name="action" value="toggle_route"><input type="hidden" name="route_id" value="<?= $selectedRouteId ?>">
                            <button class="btn btn-sm btn-outline-secondary">Toggle Active</button>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="erp-panel-body">
                    <?php if (has_permission('buses.manage')): ?>
                        <form method="post" class="row g-2 mb-3">
                            <?= csrf_field() ?><input type="hidden" name="action" value="add_stop"><input type="hidden" name="route_id" value="<?= $selectedRouteId ?>">
                            <div class="col-md-5"><input type="text" name="stop_name_en" class="form-control form-control-sm" placeholder="Stop name (English)" required></div>
                            <div class="col-md-4"><input type="text" name="stop_name_si" class="form-control form-control-sm" placeholder="Sinhala name (optional)"></div>
                            <div class="col-md-3 d-flex gap-2 align-items-center">
                                <div class="form-check"><input class="form-check-input" type="checkbox" name="is_timing_point" id="tpChk"><label class="form-check-label small" for="tpChk">Timing</label></div>
                                <button class="btn btn-sm btn-primary ms-auto" type="submit">Add</button>
                            </div>
                        </form>
                    <?php endif; ?>

                    <div id="sortableStops">
                        <?php foreach ($stops as $st): ?>
                            <div class="draggable-item" data-id="<?= (int)$st['id'] ?>">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="fa-solid fa-grip-vertical text-muted"></i>
                                    <span class="badge bg-primary order-badge"><?= (int)$st['stop_order'] ?></span>
                                    <strong><?= e($st['stop_name_en']) ?></strong>
                                    <?php if ($st['stop_name_si']): ?><span class="text-muted small">(<?= e($st['stop_name_si']) ?>)</span><?php endif; ?>
                                    <?php if ($st['is_timing_point']): ?><span class="badge bg-warning text-dark">Timing Point</span><?php endif; ?>
                                </div>
                                <?php if (has_permission('buses.manage')): ?>
                                    <form method="post" class="d-inline" data-confirm="Delete this stop?">
                                        <?= csrf_field() ?><input type="hidden" name="action" value="delete_stop"><input type="hidden" name="route_id" value="<?= $selectedRouteId ?>"><input type="hidden" name="stop_id" value="<?= (int)$st['id'] ?>">
                                        <button class="btn btn-sm btn-outline-danger py-0 px-2"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="erp-panel">
                <div class="erp-panel-header"><h6>Schedules on This Route</h6></div>
                <div class="erp-panel-body">
                    <?php foreach ($schedules as $sc): ?>
                        <div class="border rounded p-3 mb-2 bg-light">
                            <div class="d-flex justify-content-between"><strong class="text-primary"><?= e($sc['schedule_name']) ?></strong><span><?= e(format_time($sc['departure_time'])) ?> → <?= e(format_time($sc['arrival_time'])) ?></span></div>
                            <div class="small text-muted mt-1"><?= count($sc['stop_times']) ?> timing point(s) &bull; <?= e($sc['operating_days']) ?></div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$schedules): ?><div class="text-muted small">No schedules configured yet for this route.</div><?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="rtModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_route">
    <div class="modal-header"><h5 class="modal-title fw-bold">Create New Route</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Route Code *</label><input type="text" name="route_code" class="form-control" required placeholder="RT-BUS05-..."></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Assigned Bus</label><select name="bus_id" class="form-select"><option value="">— Optional —</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label small fw-semibold">Route Name *</label><input type="text" name="route_name" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Origin *</label><input type="text" name="origin" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Destination *</label><input type="text" name="destination" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Distance (km)</label><input type="number" step="0.1" name="distance_km" class="form-control"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Create Route</button></div>
</form></div></div>
<?php
$reorderUrl = json_encode(url('api/reorder.php'));
$extraScripts = "<script>window.initSortableList(document.getElementById('sortableStops'), {$reorderUrl}, { type:'route_stops', route_id: {$selectedRouteId} });</script>";
require dirname(__DIR__) . '/includes/footer.php';
?>
