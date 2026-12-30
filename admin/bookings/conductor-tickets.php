<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('bookings.view');

$pageTitle = 'Conductor Issued Tickets (80mm POS)';
$buses = BusModel::allBuses(false);
$busId = !empty($_GET['bus_id']) ? (int)$_GET['bus_id'] : 0;
$dateFrom = $_GET['from'] ?? date('Y-m-d');
$dateTo = $_GET['to'] ?? date('Y-m-d');

$where = ['ct.travel_date BETWEEN ? AND ?'];
$params = [$dateFrom, $dateTo];
if ($busId > 0) {
    $where[] = 'ct.bus_id = ?';
    $params[] = $busId;
}
$whereSql = implode(' AND ', $where);

$sumStmt = db()->prepare(
    "SELECT COUNT(*) AS cnt, COALESCE(SUM(pax_full + pax_half), 0) AS pax, COALESCE(SUM(total_fare), 0) AS total
     FROM conductor_tickets ct WHERE $whereSql"
);
$sumStmt->execute($params);
$sum = $sumStmt->fetch() ?: ['cnt' => 0, 'pax' => 0, 'total' => 0];

$stmt = db()->prepare(
    "SELECT ct.*, b.bus_code, b.registration_no
     FROM conductor_tickets ct
     JOIN buses b ON b.id = ct.bus_id
     WHERE $whereSql
     ORDER BY ct.id DESC"
);
$stmt->execute($params);
$tickets = $stmt->fetchAll();

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="erp-panel mb-4">
    <div class="erp-panel-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= e($dateFrom) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= e($dateTo) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Bus</label>
                <select name="bus_id" class="form-select form-select-sm">
                    <option value="">All Buses</option>
                    <?php foreach ($buses as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= $busId === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fa-solid fa-filter me-1"></i>Filter</button>
                <a href="<?= e(url('conductor/ticket-issue.php')) ?>" class="btn btn-warning btn-sm fw-bold"><i class="fa-solid fa-plus me-1"></i>Issue Ticket</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="kpi-card"><div class="kpi-label">Tickets Issued</div><div class="kpi-value"><?= (int)$sum['cnt'] ?></div></div></div>
    <div class="col-md-4"><div class="kpi-card accent-green"><div class="kpi-label">Total Passengers</div><div class="kpi-value"><?= (int)$sum['pax'] ?></div></div></div>
    <div class="col-md-4"><div class="kpi-card accent-gold"><div class="kpi-label">Total Ticket Collection</div><div class="kpi-value">LKR <?= e(format_money($sum['total'])) ?></div></div></div>
</div>

<div class="erp-panel">
    <div class="erp-panel-header">
        <h6><i class="fa-solid fa-receipt text-warning me-2"></i>Issued Conductor Thermal Tickets</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Issued At</th>
                    <th>Bus</th>
                    <th>Conductor</th>
                    <th>Route</th>
                    <th class="text-center">Pax</th>
                    <th class="text-end">Total (LKR)</th>
                    <th>Payment</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tickets as $t): ?>
                    <tr>
                        <td class="fw-bold">#<?= e($t['ticket_ref']) ?></td>
                        <td class="small text-nowrap"><?= e($t['issued_at']) ?></td>
                        <td><strong><?= e($t['bus_code']) ?></strong><div class="small text-muted"><?= e($t['registration_no']) ?></div></td>
                        <td class="small"><?= e($t['conductor_name']) ?></td>
                        <td class="small"><strong><?= e($t['boarding_en']) ?> → <?= e($t['destination_en']) ?></strong></td>
                        <td class="text-center fw-bold"><?= (int)$t['pax_full'] + (int)$t['pax_half'] ?></td>
                        <td class="text-end tabular-nums fw-bold text-primary"><?= e(format_money($t['total_fare'])) ?></td>
                        <td><span class="badge bg-<?= $t['payment_status']==='paid'?'success':'secondary' ?>"><?= e(strtoupper($t['payment_method'])) ?></span></td>
                        <td class="text-end">
                            <a href="<?= e(url('conductor/ticket-print.php?ref=' . urlencode($t['ticket_ref']))) ?>" target="_blank" class="btn btn-sm btn-outline-dark"><i class="fa-solid fa-print me-1"></i>80mm</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$tickets): ?>
                    <tr><td colspan="9" class="text-center py-4 text-muted small">No conductor tickets issued for the selected filter.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
