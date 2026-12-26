<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('maintenance.manage');

$pageTitle = 'Fuel Management';
$buses = BusModel::allBuses(false);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $litres = (float)($_POST['litres'] ?? 0);
        $unitPrice = parse_money($_POST['unit_price'] ?? 0);
        $totalCost = round($litres * $unitPrice, 2);
        if ($totalCost <= 0) throw new RuntimeException('Litres and Unit Price must produce a positive total cost.');
        $receipt = handle_upload('receipt', 'receipts');
        db()->prepare(
            'INSERT INTO fuel_records (bus_id, fuel_date, fuel_type, litres, unit_price, total_cost, odometer_km, fuel_station, receipt_path, notes, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            (int)$_POST['bus_id'], trim($_POST['fuel_date'] ?? date('Y-m-d')), $_POST['fuel_type'] ?? 'Auto Diesel',
            $litres, $unitPrice, $totalCost, $_POST['odometer_km'] !== '' ? (float)$_POST['odometer_km'] : null,
            trim($_POST['fuel_station'] ?? '') ?: null, $receipt, trim($_POST['notes'] ?? '') ?: null, current_user()['id']
        ]);
        audit_log('create_fuel', 'fuel', db()->lastInsertId(), null, ['litres' => $litres, 'total' => $totalCost]);
        set_flash('success', 'Fuel record saved (Total: ' . format_money($totalCost, true) . ').');
        redirect('admin/maintenance/fuel.php');
    } catch (Throwable $e) { set_flash('danger', $e->getMessage()); }
}

$rows = db()->query('SELECT f.*, b.bus_code, b.registration_no FROM fuel_records f INNER JOIN buses b ON b.id = f.bus_id ORDER BY f.fuel_date DESC, f.id DESC')->fetchAll();
$busTotals = db()->query('SELECT b.bus_code, COALESCE(SUM(f.litres),0) AS litres, COALESCE(SUM(f.total_cost),0) AS cost FROM buses b LEFT JOIN fuel_records f ON f.bus_id = b.id GROUP BY b.id, b.bus_code ORDER BY b.id ASC')->fetchAll();

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <?php foreach ($busTotals as $bt): ?>
        <div class="col-6 col-xl-3"><div class="kpi-card accent-amber"><div class="kpi-label"><?= e($bt['bus_code']) ?> Fuel</div><div class="kpi-value">LKR <?= e(format_money($bt['cost'])) ?></div><div class="small text-muted"><?= number_format((float)$bt['litres'], 2) ?> L total</div></div></div>
    <?php endforeach; ?>
</div>
<div class="d-flex justify-content-end mb-3"><button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#fuelModal"><i class="fa-solid fa-plus me-1"></i>Add Fuel Entry</button></div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Fuel Records</h6></div>
    <div class="table-responsive"><table class="table table-erp table-hover mb-0">
        <thead><tr><th>Date</th><th>Bus</th><th>Fuel Type</th><th class="text-end">Litres</th><th class="text-end">Unit Price</th><th class="text-end">Total Cost (LKR)</th><th>Station</th><th>Receipt</th></tr></thead>
        <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e(format_date($r['fuel_date'])) ?></td>
                    <td><strong><?= e($r['bus_code']) ?></strong></td>
                    <td><?= e($r['fuel_type']) ?></td>
                    <td class="text-end tabular-nums"><?= number_format((float)$r['litres'], 2) ?></td>
                    <td class="text-end tabular-nums"><?= e(format_money($r['unit_price'])) ?></td>
                    <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($r['total_cost'])) ?></td>
                    <td><?= e($r['fuel_station'] ?: '—') ?></td>
                    <td><?php if ($r['receipt_path']): ?><a href="<?= e(url($r['receipt_path'])) ?>" target="_blank" class="btn btn-sm btn-light border"><i class="fa-solid fa-paperclip"></i></a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="8" class="text-center py-4 text-muted">No fuel records yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<div class="modal fade" id="fuelModal" tabindex="-1"><div class="modal-dialog"><form method="post" enctype="multipart/form-data" class="modal-content">
    <?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title fw-bold">Add Fuel Record</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-semibold">Bus *</label><select name="bus_id" class="form-select"><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Fuel Date *</label><input type="date" name="fuel_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Fuel Type</label><select name="fuel_type" class="form-select"><option>Auto Diesel</option><option>Super Diesel</option><option>Petrol 92</option><option>Petrol 95</option></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Odometer (km)</label><input type="number" name="odometer_km" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Litres *</label><input type="number" step="0.01" name="litres" id="fLitres" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Unit Price (LKR) *</label><input type="text" name="unit_price" id="fPrice" class="form-control money-input" required></div>
        <div class="col-12"><div class="p-2 bg-light rounded border text-end small">Total Cost: <strong class="text-primary fs-6" id="fTotal">LKR 0.00</strong></div></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Fuel Station</label><input type="text" name="fuel_station" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Receipt</label><input type="file" name="receipt" class="form-control" accept=".jpg,.jpeg,.png,.pdf"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save Fuel</button></div>
</form></div></div>
<?php
$extraScripts = "<script>function cf(){ const l=parseFloat(document.getElementById('fLitres')?.value||0); const p=JCCMoney.parse(document.getElementById('fPrice')?.value||0); document.getElementById('fTotal').textContent='LKR '+JCCMoney.formatFixed(l*p); } document.getElementById('fLitres')?.addEventListener('input',cf); document.addEventListener('money:change',cf);</script>";
require dirname(__DIR__) . '/includes/footer.php';
?>
