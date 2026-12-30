<?php
/**
 * JCC.LK - Trip Quotations & Special Hire Management
 * Supports creating/editing quotations, Trip Date, Advance & Balance tracking,
 * Payment Method, Confirm / Cancel, Partial & Full Payment (auto-marks FULL PAYMENT SUCCESSFUL),
 * Dashboard sync, Convert to Daily Operation, and Delete.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('bookings.view');

$pageTitle = 'Trip Quotations & Special Hire';
$pdo = db();
$canManage = has_permission('bookings.manage') || is_super_admin();
$staffList = $pdo->query("SELECT id, full_name FROM staff WHERE employment_status='active' ORDER BY full_name")->fetchAll();
$buses = BusModel::allBuses(false);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    require_csrf();
    $action = $_POST['action'] ?? 'save';
    $id = (int)($_POST['enquiry_id'] ?? 0);
    try {
        if ($action === 'save') {
            $custName = trim($_POST['customer_name'] ?? '');
            $mobile = trim($_POST['mobile'] ?? '');
            $email = trim($_POST['email'] ?? '') ?: null;
            $jDate = trim($_POST['journey_date'] ?? date('Y-m-d'));
            $rDate = trim($_POST['return_date'] ?? '') ?: null;
            $pickup = trim($_POST['pickup_location'] ?? '');
            $dest = trim($_POST['destination'] ?? '');
            $pax = max(1, (int)($_POST['passenger_count'] ?? 1));
            $reqVeh = trim($_POST['required_vehicle'] ?? '') ?: null;
            $busId = !empty($_POST['bus_id']) ? (int)$_POST['bus_id'] : null;
            $staffId = !empty($_POST['assigned_staff_id']) ? (int)$_POST['assigned_staff_id'] : null;
            $notes = trim($_POST['admin_notes'] ?? '') ?: null;
            $desc = trim($_POST['journey_description'] ?? '') ?: null;

            $quoted = max(0.0, parse_money($_POST['quoted_amount'] ?? 0));
            $advance = max(0.0, parse_money($_POST['advance_amount'] ?? 0));
            $via = mb_substr(trim((string)($_POST['via_route'] ?? '')), 0, 150) ?: null;
            $purpose = mb_substr(trim((string)($_POST['purpose'] ?? '')), 0, 180) ?: null;
            $startM = ($_POST['start_meter_km'] ?? '') !== '' ? (float)$_POST['start_meter_km'] : null;
            $endM = ($_POST['end_meter_km'] ?? '') !== '' ? (float)$_POST['end_meter_km'] : null;
            $journeyKm = ($_POST['journey_total_km'] ?? '') !== '' ? (float)$_POST['journey_total_km']
                : (($startM !== null && $endM !== null && $endM >= $startM) ? ($endM - $startM) : null);
            $stdRate = ($_POST['standard_rate_km'] ?? '') !== '' ? parse_money($_POST['standard_rate_km']) : null;
            $spcRate = ($_POST['special_rate_km'] ?? '') !== '' ? parse_money($_POST['special_rate_km']) : null;
            $parkDays = max(0, (int)($_POST['parking_days'] ?? 0));
            $parkRate = max(0.0, parse_money($_POST['parking_rate'] ?? 0));

            $tollRoutes = $_POST['toll_route'] ?? [];
            $tollDates  = $_POST['toll_date'] ?? [];
            $tollAmts   = $_POST['toll_amount'] ?? [];
            $tolls = [];
            if (is_array($tollRoutes)) {
                foreach ($tollRoutes as $ti => $tr) {
                    $trClean = trim((string)$tr);
                    $taClean = parse_money($tollAmts[$ti] ?? 0);
                    if ($trClean !== '' && $taClean > 0) {
                        $tolls[] = ['route' => $trClean, 'date' => trim((string)($tollDates[$ti] ?? '')), 'amount' => $taClean];
                    }
                }
            }
            $tollJson = $tolls ? json_encode($tolls, JSON_UNESCAPED_UNICODE) : null;
            if ($quoted <= 0 && $journeyKm && $spcRate) {
                $tollSum = array_sum(array_column($tolls, 'amount'));
                $quoted = round(($journeyKm * $spcRate) + $tollSum + ($parkDays * $parkRate), 2);
            }
            $paid = max($advance, parse_money($_POST['paid_amount'] ?? $advance));
            if ($quoted > 0 && $paid > $quoted) $paid = $quoted;
            $balance = max(0.0, round($quoted - $paid, 2));
            $rawMethod = (string)($_POST['payment_method'] ?? 'cash');
            $payMethod = in_array($rawMethod, ['cash','bank','cheque','card'], true) ? $rawMethod : 'cash';
            $payRef = mb_substr(trim($_POST['payment_ref'] ?? ''), 0, 80) ?: null;

            $payStatus = ($quoted > 0 && $paid >= $quoted - 0.009) ? 'paid_full' : ($paid > 0 ? 'advance_paid' : 'unpaid');
            $rawStatus = (string)($_POST['quotation_status'] ?? 'quoted');
            $status = in_array($rawStatus, ['new','quoted','approved','confirmed','completed','rejected','converted','cancelled'], true) ? $rawStatus : 'quoted';
            if ($payStatus === 'paid_full' && !in_array($status, ['cancelled','converted'], true)) {
                $status = 'completed';
            }

            if ($custName === '' || $mobile === '' || $pickup === '' || $dest === '') {
                throw new RuntimeException('Customer name, mobile, pickup, and destination are required.');
            }

            if ($id > 0) {
                $pdo->prepare(
                    'UPDATE special_hire_enquiries
                     SET customer_name=?, mobile=?, email=?, journey_date=?, return_date=?, pickup_location=?, destination=?,
                         via_route=?, purpose=?, passenger_count=?, required_vehicle=?, bus_id=?, assigned_staff_id=?, journey_description=?,
                         start_meter_km=?, end_meter_km=?, journey_total_km=?, standard_rate_km=?, special_rate_km=?,
                         parking_days=?, parking_rate=?, expressway_json=?,
                         quoted_amount=?, advance_amount=?, paid_amount=?, balance_amount=?,
                         payment_method=?, payment_ref=?, payment_status=?, quotation_status=?, admin_notes=?,
                         confirmed_at=IF(?="confirmed" AND confirmed_at IS NULL, NOW(), confirmed_at),
                         completed_at=IF(?="completed" AND completed_at IS NULL, NOW(), completed_at)
                     WHERE id=?'
                )->execute([
                    $custName, $mobile, $email, $jDate, $rDate, $pickup, $dest,
                    $via, $purpose, $pax, $reqVeh, $busId, $staffId, $desc,
                    $startM, $endM, $journeyKm, $stdRate, $spcRate,
                    $parkDays, $parkRate, $tollJson,
                    $quoted > 0 ? $quoted : null, $advance, $paid, $balance,
                    $payMethod, $payRef, $payStatus, $status, $notes,
                    $status, $status, $id,
                ]);
                audit_log('update_quotation', 'special_hire', $id, null, ['quoted' => $quoted, 'paid' => $paid, 'status' => $status]);
                set_flash('success', $payStatus === 'paid_full' ? 'Quotation updated — FULL PAYMENT SUCCESSFUL!' : 'Trip quotation updated.');
            } else {
                $ref = generate_ref('QTE');
                $pdo->prepare(
                    'INSERT INTO special_hire_enquiries
                     (enquiry_ref, customer_name, mobile, email, journey_date, return_date, pickup_location, destination,
                      via_route, purpose, passenger_count, required_vehicle, bus_id, assigned_staff_id, journey_description,
                      start_meter_km, end_meter_km, journey_total_km, standard_rate_km, special_rate_km,
                      parking_days, parking_rate, expressway_json,
                      quoted_amount, advance_amount, paid_amount, balance_amount,
                      payment_method, payment_ref, payment_status, quotation_status, admin_notes,
                      confirmed_at, completed_at)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $ref, $custName, $mobile, $email, $jDate, $rDate, $pickup, $dest,
                    $via, $purpose, $pax, $reqVeh, $busId, $staffId, $desc,
                    $startM, $endM, $journeyKm, $stdRate, $spcRate,
                    $parkDays, $parkRate, $tollJson,
                    $quoted > 0 ? $quoted : null, $advance, $paid, $balance,
                    $payMethod, $payRef, $payStatus, $status, $notes,
                    $status === 'confirmed' ? date('Y-m-d H:i:s') : null,
                    $status === 'completed' ? date('Y-m-d H:i:s') : null,
                ]);
                $newId = (int)$pdo->lastInsertId();
                if ($paid > 0 && $payMethod === 'cash') {
                    FinanceModel::recordCashTx('cash_income', 'in', $paid, date('Y-m-d'), "Special Hire payment ($ref - $custName)", $busId, 'special_hire', $newId);
                }
                audit_log('create_quotation', 'special_hire', $newId, null, ['ref' => $ref, 'quoted' => $quoted, 'paid' => $paid, 'status' => $status]);
                set_flash('success', "Trip quotation $ref created" . ($payStatus === 'paid_full' ? ' — FULL PAYMENT SUCCESSFUL!' : '.'));
            }
            redirect('admin/bookings/special-hire.php');
        }

        if ($action === 'confirm' && $id > 0) {
            $pdo->prepare("UPDATE special_hire_enquiries SET quotation_status='confirmed', confirmed_at=NOW() WHERE id=?")->execute([$id]);
            audit_log('confirm_quotation', 'special_hire', $id, null, ['status' => 'confirmed']);
            set_flash('success', 'Trip quotation CONFIRMED — now visible on the Dashboard!');
            redirect('admin/bookings/special-hire.php');
        }

        if ($action === 'cancel' && $id > 0) {
            $pdo->prepare("UPDATE special_hire_enquiries SET quotation_status='cancelled' WHERE id=?")->execute([$id]);
            audit_log('cancel_quotation', 'special_hire', $id, null, ['status' => 'cancelled']);
            set_flash('warning', 'Trip quotation cancelled.');
            redirect('admin/bookings/special-hire.php');
        }

        if ($action === 'record_payment' && $id > 0) {
            $st = $pdo->prepare('SELECT * FROM special_hire_enquiries WHERE id=? LIMIT 1');
            $st->execute([$id]);
            $eq = $st->fetch();
            if (!$eq) throw new RuntimeException('Quotation not found.');
            $addPay = parse_money($_POST['pay_amount'] ?? 0);
            if ($addPay <= 0) throw new RuntimeException('Payment amount must be greater than zero.');
            $rawMethod = (string)($_POST['payment_method'] ?? $eq['payment_method'] ?? 'cash');
            $payMethod = in_array($rawMethod, ['cash','bank','cheque','card'], true) ? $rawMethod : 'cash';
            $payRef = mb_substr(trim($_POST['payment_ref'] ?? ''), 0, 80) ?: null;
            $quoted = (float)($eq['quoted_amount'] ?? 0);
            $newPaid = round((float)$eq['paid_amount'] + $addPay, 2);
            if ($quoted > 0 && $newPaid > $quoted) $newPaid = $quoted;
            $newBal = max(0.0, round($quoted - $newPaid, 2));
            $isFull = ($quoted > 0 && $newBal <= 0.009);
            $newPaySt = $isFull ? 'paid_full' : 'advance_paid';
            $newQSt = $isFull ? 'completed' : ($eq['quotation_status'] === 'new' || $eq['quotation_status'] === 'quoted' ? 'confirmed' : $eq['quotation_status']);

            $pdo->prepare(
                'UPDATE special_hire_enquiries
                 SET paid_amount=?, balance_amount=?, payment_method=?, payment_ref=COALESCE(?, payment_ref),
                     payment_status=?, quotation_status=?, completed_at=IF(?="paid_full", NOW(), completed_at)
                 WHERE id=?'
            )->execute([$newPaid, $newBal, $payMethod, $payRef, $newPaySt, $newQSt, $newPaySt, $id]);

            if ($payMethod === 'cash') {
                FinanceModel::recordCashTx('cash_income', 'in', $addPay, date('Y-m-d'), "Special Hire payment ({$eq['enquiry_ref']} - {$eq['customer_name']})", $eq['bus_id'] ? (int)$eq['bus_id'] : null, 'special_hire_pmt', (int)round(microtime(true) * 100) % 2000000000);
            }
            audit_log('payment_special_hire', 'special_hire', $id, ['paid' => $eq['paid_amount']], ['added' => $addPay, 'new_paid' => $newPaid, 'payment_status' => $newPaySt]);
            set_flash('success', $isFull ? "FULL PAYMENT SUCCESSFUL! Trip {$eq['enquiry_ref']} is fully paid (LKR " . format_money($newPaid) . ")." : "Advance/payment of LKR " . format_money($addPay) . " recorded. Remaining balance: LKR " . format_money($newBal) . ".");
            redirect('admin/bookings/special-hire.php');
        }

        if ($action === 'convert' && $id > 0) {
            $eq = $pdo->query("SELECT * FROM special_hire_enquiries WHERE id=$id")->fetch();
            if ($eq && !$eq['converted_operation_id']) {
                $opRef = generate_ref('OP');
                $busId = $eq['bus_id'] ?: 1;
                $inc = (float)($eq['quoted_amount'] ?? 0);
                $pdo->prepare("INSERT INTO daily_operations (operation_ref, operation_date, bus_id, trip_number, other_income, total_income, net_profit, cash_remaining, notes, status, submitted_by) VALUES (?,?,?,'Special Hire',?,?,?,?,?,'draft',?)")
                    ->execute([$opRef, $eq['journey_date'], $busId, $inc, $inc, $inc, $inc, 'Converted from ' . $eq['enquiry_ref'], current_user()['id']]);
                $opId = (int)$pdo->lastInsertId();
                $pdo->prepare("UPDATE special_hire_enquiries SET quotation_status='converted', converted_operation_id=? WHERE id=?")->execute([$opId, $id]);
                audit_log('convert_special_hire', 'special_hire', $id, null, ['operation_ref' => $opRef]);
                set_flash('success', "Converted quotation into draft operation $opRef.");
            }
            redirect('admin/bookings/special-hire.php');
        }

        if ($action === 'delete' && $id > 0) {
            $st = $pdo->prepare('SELECT * FROM special_hire_enquiries WHERE id=? LIMIT 1');
            $st->execute([$id]);
            $cur = $st->fetch();
            if ($cur) {
                $pdo->prepare('DELETE FROM special_hire_enquiries WHERE id=?')->execute([$id]);
                audit_log('delete_quotation', 'special_hire', $id, $cur, null);
                set_flash('success', "Quotation {$cur['enquiry_ref']} deleted.");
            }
            redirect('admin/bookings/special-hire.php');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$rows = $pdo->query('SELECT e.*, st.full_name AS staff_name, b.bus_code, b.registration_no FROM special_hire_enquiries e LEFT JOIN staff st ON st.id = e.assigned_staff_id LEFT JOIN buses b ON b.id = e.bus_id ORDER BY e.journey_date DESC, e.id DESC')->fetchAll();

$kTotal = count($rows);
$kConfirmed = count(array_filter($rows, static fn($r) => in_array($r['quotation_status'], ['confirmed','completed','converted'], true)));
$kQuoted = array_sum(array_map(static fn($r) => $r['quotation_status'] !== 'cancelled' ? (float)($r['quoted_amount'] ?? 0) : 0, $rows));
$kPaid = array_sum(array_map(static fn($r) => $r['quotation_status'] !== 'cancelled' ? (float)($r['paid_amount'] ?? 0) : 0, $rows));
$kBal = array_sum(array_map(static fn($r) => $r['quotation_status'] !== 'cancelled' ? (float)($r['balance_amount'] ?? 0) : 0, $rows));

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl"><div class="kpi-card"><div class="kpi-label">Total Quotations</div><div class="kpi-value fs-4"><?= $kTotal ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-green"><div class="kpi-label">Confirmed Trips</div><div class="kpi-value fs-4"><?= $kConfirmed ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-navy"><div class="kpi-label">Total Quoted</div><div class="kpi-value fs-6">LKR <?= e(format_money($kQuoted)) ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-green"><div class="kpi-label">Collected (Adv + Full)</div><div class="kpi-value fs-6">LKR <?= e(format_money($kPaid)) ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-gold"><div class="kpi-label">Balance Due</div><div class="kpi-value fs-6">LKR <?= e(format_money($kBal)) ?></div></div></div>
</div>

<div class="d-flex justify-content-end mb-3">
    <?php if ($canManage): ?>
        <button class="btn btn-primary btn-sm fw-bold" id="btnNewQte" data-bs-toggle="modal" data-bs-target="#qModal"><i class="fa-solid fa-plus me-1"></i>Add Trip Quotation</button>
    <?php endif; ?>
</div>

<div class="erp-panel">
    <div class="erp-panel-header"><h6>Trip Quotations &amp; Special Bus Hire Bookings</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Ref / Trip Date</th>
                    <th>Customer</th>
                    <th>Route / Vehicle</th>
                    <th class="text-end">Quoted</th>
                    <th class="text-end">Advance / Paid</th>
                    <th class="text-end">Balance</th>
                    <th>Payment / Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r):
                    $qs = $r['quotation_status'];
                    $ps = $r['payment_status'] ?? 'unpaid';
                    $qBadge = match ($qs) {
                        'completed','converted' => 'success',
                        'confirmed','approved'  => 'primary',
                        'cancelled','rejected'  => 'danger',
                        default                 => 'warning text-dark',
                    };
                    $pBadge = $ps === 'paid_full' ? 'success' : ($ps === 'advance_paid' ? 'info text-dark' : 'secondary');
                    $pLabel = $ps === 'paid_full' ? 'FULL PAYMENT SUCCESSFUL' : ($ps === 'advance_paid' ? 'ADVANCE PAID' : 'UNPAID');
                ?>
                    <tr>
                        <td class="text-nowrap">
                            <div class="fw-bold"><?= e($r['enquiry_ref']) ?></div>
                            <div class="small text-primary fw-semibold"><i class="fa-solid fa-calendar-day me-1"></i><?= e(format_date($r['journey_date'])) ?></div>
                        </td>
                        <td class="small"><div class="fw-semibold"><?= e($r['customer_name']) ?></div><div><?= e($r['mobile']) ?></div></td>
                        <td class="small"><div><?= e($r['pickup_location']) ?> → <?= e($r['destination']) ?></div><div class="text-muted"><?= e($r['bus_code'] ?: ($r['required_vehicle'] ?: '')) ?> • <?= (int)$r['passenger_count'] ?> Pax</div></td>
                        <td class="text-end tabular-nums fw-semibold"><?= $r['quoted_amount'] ? e(format_money($r['quoted_amount'])) : '—' ?></td>
                        <td class="text-end tabular-nums text-success fw-semibold"><?= e(format_money($r['paid_amount'] ?? 0)) ?><div class="small text-muted" style="font-size:.66rem"><?= e(strtoupper($r['payment_method'] ?? 'cash')) ?></div></td>
                        <td class="text-end tabular-nums fw-bold text-<?= (float)($r['balance_amount'] ?? 0) > 0 ? 'danger' : 'muted' ?>"><?= e(format_money($r['balance_amount'] ?? 0)) ?></td>
                        <td>
                            <div><span class="badge bg-<?= $qBadge ?>"><?= e(strtoupper($qs)) ?></span></div>
                            <div class="mt-1"><span class="badge bg-<?= $pBadge ?>" style="font-size:.62rem"><?= e($pLabel) ?></span></div>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if ($canManage): ?>
                                <?php if (!in_array($qs, ['confirmed','completed','converted','cancelled'], true)): ?>
                                    <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="confirm"><input type="hidden" name="enquiry_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-success" title="Confirm Trip"><i class="fa-solid fa-check"></i></button></form>
                                <?php endif; ?>
                                <?php if ($qs !== 'cancelled' && (float)($r['balance_amount'] ?? 0) > 0): ?>
                                    <button type="button" class="btn btn-sm btn-warning fw-bold btn-pay-qte" data-id="<?= (int)$r['id'] ?>" data-ref="<?= e($r['enquiry_ref']) ?>" data-bal="<?= e(number_format((float)$r['balance_amount'],2,'.','')) ?>" data-method="<?= e($r['payment_method'] ?? 'cash') ?>" title="Record Advance / Full Payment"><i class="fa-solid fa-money-bill-wave"></i></button>
                                <?php endif; ?>
                                <a href="<?= e(url('admin/bookings/quotation-pdf.php?id=' . (int)$r['id'])) ?>" target="_blank" class="btn btn-sm btn-dark" title="View / Print Quotation PDF"><i class="fa-solid fa-file-pdf"></i></a>
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-qte" data-r='<?= e(json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="Edit Quotation"><i class="fa-solid fa-pen"></i></button>
                                <?php if (!in_array($qs, ['cancelled','converted'], true)): ?>
                                    <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="enquiry_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-warning text-dark" title="Cancel Trip" data-confirm="Cancel trip quotation <?= e($r['enquiry_ref']) ?>?"><i class="fa-solid fa-ban"></i></button></form>
                                <?php endif; ?>
                                <?php if (in_array($qs, ['confirmed','completed','approved'], true) && !$r['converted_operation_id']): ?>
                                    <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="convert"><input type="hidden" name="enquiry_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-success" title="Convert to Daily Operation" data-confirm="Convert to Daily Operation?"><i class="fa-solid fa-right-left"></i></button></form>
                                <?php endif; ?>
                                <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="enquiry_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Delete" data-confirm="Delete quotation <?= e($r['enquiry_ref']) ?>?"><i class="fa-solid fa-trash"></i></button></form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="8" class="text-center py-4 text-muted">No trip quotations or special hire enquiries yet. Click <strong>+ Add Trip Quotation</strong> to create one.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add / Edit Quotation Modal -->
<div class="modal fade" id="qModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><form method="post" class="modal-content" id="qForm">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="enquiry_id" id="qId" value="">
    <div class="modal-header bg-light"><h5 class="modal-title fw-bold" id="qTitle">Add Trip Quotation</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-bold">Customer Name *</label><input type="text" name="customer_name" id="qCust" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-bold">Mobile Number *</label><input type="text" name="mobile" id="qMob" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Email</label><input type="email" name="email" id="qEmail" class="form-control"></div>

        <div class="col-md-3"><label class="form-label small fw-bold">Trip Date *</label><input type="date" name="journey_date" id="qDate" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Return Date</label><input type="date" name="return_date" id="qRDate" class="form-control"></div>
        <div class="col-md-3"><label class="form-label small fw-bold">Pickup Location *</label><input type="text" name="pickup_location" id="qPick" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label small fw-bold">Destination *</label><input type="text" name="destination" id="qDest" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Via Route</label><input type="text" name="via_route" id="qVia" class="form-control" placeholder="e.g. Negombo"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Purpose</label><input type="text" name="purpose" id="qPurp" class="form-control" placeholder="e.g. Wedding / Tour / Corporate"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Vehicle Label (PDF Heading)</label><input type="text" name="required_vehicle" id="qVehLbl" class="form-control" placeholder="e.g. 49 Seats Full Air Conditioned Bus"></div>

        <div class="col-12"><hr class="my-1"><div class="small fw-bold text-primary text-uppercase">Meter Readings, Rates &amp; Parking (Optional — Shown on PDF)</div></div>
        <div class="col-md-2"><label class="form-label small fw-semibold">Start Meter (km)</label><input type="number" step="1" name="start_meter_km" id="qSM" class="form-control form-control-sm"></div>
        <div class="col-md-2"><label class="form-label small fw-semibold">End Meter (km)</label><input type="number" step="1" name="end_meter_km" id="qEM" class="form-control form-control-sm"></div>
        <div class="col-md-2"><label class="form-label small fw-semibold">Journey Total km</label><input type="number" step="1" name="journey_total_km" id="qKM" class="form-control form-control-sm"></div>
        <div class="col-md-2"><label class="form-label small fw-semibold">Std. Rate / km</label><input type="text" name="standard_rate_km" id="qStdR" class="form-control form-control-sm money-input" placeholder="4,000.00"></div>
        <div class="col-md-2"><label class="form-label small fw-semibold">Special Rate / km</label><input type="text" name="special_rate_km" id="qSpcR" class="form-control form-control-sm money-input" placeholder="350.00"></div>
        <div class="col-md-1"><label class="form-label small fw-semibold">Park Days</label><input type="number" min="0" name="parking_days" id="qPkD" class="form-control form-control-sm" value="0"></div>
        <div class="col-md-1"><label class="form-label small fw-semibold">Park Rate</label><input type="text" name="parking_rate" id="qPkR" class="form-control form-control-sm money-input" value="0"></div>
        <div class="col-12">
            <div class="border rounded-3 p-2 bg-light">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-bold text-primary">Expressway / Highway Toll Receipts</span>
                    <button type="button" class="btn btn-sm btn-outline-primary py-0" id="btnAddToll"><i class="fa-solid fa-plus me-1"></i>Add Expressway Fee</button>
                </div>
                <div id="tollList" class="d-flex flex-column gap-1"></div>
            </div>
        </div>

        <div class="col-md-3"><label class="form-label small fw-semibold">Passengers</label><input type="number" min="1" name="passenger_count" id="qPax" class="form-control" value="40"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Assign Bus</label><select name="bus_id" id="qBus" class="form-select"><option value="">— Select —</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Assign Staff</label><select name="assigned_staff_id" id="qStaff" class="form-select"><option value="">— Select —</option><?php foreach ($staffList as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['full_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label small fw-bold">Status</label><select name="quotation_status" id="qSt" class="form-select"><option value="quoted">Quoted</option><option value="confirmed">Confirmed</option><option value="completed">Completed (Paid Full)</option><option value="new">New</option><option value="approved">Approved</option><option value="cancelled">Cancelled</option></select></div>

        <div class="col-12"><hr class="my-1"><div class="small fw-bold text-success text-uppercase">Quotation Pricing, Advance, Balance &amp; Payment Method</div></div>
        <div class="col-md-3"><label class="form-label small fw-bold">Quoted Total (LKR)</label><input type="text" name="quoted_amount" id="qAmt" class="form-control money-input fw-bold" value="0"></div>
        <div class="col-md-3"><label class="form-label small fw-bold">Advance Amount (LKR)</label><input type="text" name="advance_amount" id="qAdv" class="form-control money-input" value="0"></div>
        <div class="col-md-2"><label class="form-label small fw-bold">Total Paid (LKR)</label><input type="text" name="paid_amount" id="qPaid" class="form-control money-input" value="0"></div>
        <div class="col-md-2"><label class="form-label small fw-bold">Payment Method</label><select name="payment_method" id="qMethod" class="form-select"><option value="cash">Cash</option><option value="bank">Bank Transfer</option><option value="cheque">Cheque</option><option value="card">Card</option></select></div>
        <div class="col-md-2"><label class="form-label small fw-semibold">Ref / Slip #</label><input type="text" name="payment_ref" id="qRefNo" class="form-control"></div>
        <div class="col-12"><div class="p-2 bg-light border rounded text-end small">Remaining Balance: <strong class="text-danger fs-6" id="qBalPreview">LKR 0.00</strong></div></div>

        <div class="col-md-6"><label class="form-label small fw-semibold">Journey Description</label><textarea name="journey_description" id="qDesc" class="form-control" rows="2"></textarea></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Admin Notes</label><textarea name="admin_notes" id="qNotes" class="form-control" rows="2"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold px-4" type="submit">Save Quotation</button></div>
</form></div></div>

<!-- Record Advance / Full Payment Modal -->
<div class="modal fade" id="payQteModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="record_payment"><input type="hidden" name="enquiry_id" id="pqId">
    <div class="modal-header bg-warning bg-opacity-25"><h5 class="modal-title fw-bold">Record Payment — <span id="pqRef"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label small fw-bold">Payment Amount (LKR) *</label><input type="text" name="pay_amount" id="pqAmt" class="form-control money-input fw-bold" required></div>
        <div class="col-md-6"><label class="form-label small fw-bold">Payment Method</label><select name="payment_method" id="pqMethod" class="form-select"><option value="cash">Cash</option><option value="bank">Bank Transfer</option><option value="cheque">Cheque</option><option value="card">Card</option></select></div>
        <div class="col-12"><label class="form-label small fw-semibold">Reference / Slip / Cheque #</label><input type="text" name="payment_ref" class="form-control"></div>
        <div class="col-12 small text-muted">When remaining balance reaches <strong>LKR 0.00</strong>, status automatically updates to <strong>FULL PAYMENT SUCCESSFUL</strong>.</div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success fw-bold" type="submit">Confirm Payment</button></div>
</form></div></div>

<script>
(function(){
    const fm = v => Number(v||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
    function calcQBal() {
        const q = parseFloat(String(document.getElementById('qAmt').value||'0').replace(/,/g,'')) || 0;
        const a = parseFloat(String(document.getElementById('qAdv').value||'0').replace(/,/g,'')) || 0;
        const p = Math.max(a, parseFloat(String(document.getElementById('qPaid').value||'0').replace(/,/g,'')) || 0);
        const bal = Math.max(0, q - p);
        document.getElementById('qBalPreview').textContent = (q > 0 && bal <= 0) ? 'LKR 0.00 (FULL PAYMENT SUCCESSFUL)' : ('LKR ' + fm(bal));
    }
    ['qAmt','qAdv','qPaid'].forEach(id => document.getElementById(id)?.addEventListener('input', calcQBal));
    document.addEventListener('money:change', calcQBal);

    function addTollRow(route='', date='', amt='') {
        const row = document.createElement('div');
        row.className = 'row g-1 align-items-center';
        row.innerHTML = '<div class="col-md-5"><input type="text" name="toll_route[]" class="form-control form-control-sm" placeholder="e.g. Ja Ela → Gelanigama" value="'+route.replace(/"/g,'&quot;')+'"></div>' +
            '<div class="col-md-3"><input type="date" name="toll_date[]" class="form-control form-control-sm" value="'+date+'"></div>' +
            '<div class="col-md-3"><input type="text" name="toll_amount[]" class="form-control form-control-sm money-input" placeholder="Amount" value="'+amt+'"></div>' +
            '<div class="col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger py-0" onclick="this.closest(\'.row\').remove()"><i class="fa-solid fa-xmark"></i></button></div>';
        document.getElementById('tollList').appendChild(row);
    }
    document.getElementById('btnAddToll')?.addEventListener('click', () => addTollRow());
    ['qSM','qEM'].forEach(id => document.getElementById(id)?.addEventListener('input', () => {
        const s = parseFloat(document.getElementById('qSM').value || 0);
        const e = parseFloat(document.getElementById('qEM').value || 0);
        if (s > 0 && e >= s) document.getElementById('qKM').value = Math.round(e - s);
    }));

    document.getElementById('btnNewQte')?.addEventListener('click', () => {
        document.getElementById('qForm').reset(); document.getElementById('qId').value = '';
        document.getElementById('tollList').innerHTML = '';
        document.getElementById('qTitle').textContent = 'Add Trip Quotation';
        document.getElementById('qBalPreview').textContent = 'LKR 0.00';
    });
    document.querySelectorAll('.btn-edit-qte').forEach(btn => btn.addEventListener('click', () => {
        const r = JSON.parse(btn.dataset.r);
        document.getElementById('qId').value = r.id;
        document.getElementById('qCust').value = r.customer_name || '';
        document.getElementById('qMob').value = r.mobile || '';
        document.getElementById('qEmail').value = r.email || '';
        document.getElementById('qDate').value = r.journey_date || '';
        document.getElementById('qRDate').value = r.return_date || '';
        document.getElementById('qPick').value = r.pickup_location || '';
        document.getElementById('qDest').value = r.destination || '';
        document.getElementById('qVia').value = r.via_route || '';
        document.getElementById('qPurp').value = r.purpose || '';
        document.getElementById('qVehLbl').value = r.required_vehicle || '';
        document.getElementById('qSM').value = r.start_meter_km || '';
        document.getElementById('qEM').value = r.end_meter_km || '';
        document.getElementById('qKM').value = r.journey_total_km || '';
        document.getElementById('qStdR').value = r.standard_rate_km ? fm(r.standard_rate_km) : '';
        document.getElementById('qSpcR').value = r.special_rate_km ? fm(r.special_rate_km) : '';
        document.getElementById('qPkD').value = r.parking_days || 0;
        document.getElementById('qPkR').value = r.parking_rate ? fm(r.parking_rate) : '0';
        document.getElementById('tollList').innerHTML = '';
        if (r.expressway_json) {
            try { JSON.parse(r.expressway_json).forEach(t => addTollRow(t.route||'', t.date||'', fm(t.amount||0))); } catch(e){}
        }
        document.getElementById('qPax').value = r.passenger_count || 1;
        document.getElementById('qBus').value = r.bus_id || '';
        document.getElementById('qStaff').value = r.assigned_staff_id || '';
        document.getElementById('qSt').value = r.quotation_status || 'quoted';
        document.getElementById('qAmt').value = fm(r.quoted_amount || 0);
        document.getElementById('qAdv').value = fm(r.advance_amount || 0);
        document.getElementById('qPaid').value = fm(r.paid_amount || 0);
        document.getElementById('qMethod').value = r.payment_method || 'cash';
        document.getElementById('qRefNo').value = r.payment_ref || '';
        document.getElementById('qDesc').value = r.journey_description || '';
        document.getElementById('qNotes').value = r.admin_notes || '';
        document.getElementById('qTitle').textContent = 'Edit Quotation — ' + r.enquiry_ref;
        calcQBal();
        new bootstrap.Modal(document.getElementById('qModal')).show();
    }));
    document.querySelectorAll('.btn-pay-qte').forEach(btn => btn.addEventListener('click', () => {
        document.getElementById('pqId').value = btn.dataset.id;
        document.getElementById('pqRef').textContent = btn.dataset.ref;
        document.getElementById('pqAmt').value = fm(btn.dataset.bal);
        document.getElementById('pqMethod').value = btn.dataset.method || 'cash';
        new bootstrap.Modal(document.getElementById('payQteModal')).show();
    }));
})();
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
