<?php
/**
 * JCC.LK - Reusable Vendor Quick-Add & Purchase History / Previous Balance API
 * Used by Garage & Repairs, Fuel Management, Tyre Management, and Expenses.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Session expired.'], 401);
}
if (!has_permission('maintenance.manage') && !has_permission('finance.view') && !is_super_admin()) {
    json_response(['ok' => false, 'error' => 'Access denied.'], 403);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$pdo = db();

if ($action === 'quick_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf(is_string($csrf) ? $csrf : '')) {
        json_response(['ok' => false, 'error' => 'Invalid security token.'], 419);
    }
    $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 160);
    if ($name === '') {
        json_response(['ok' => false, 'error' => 'Vendor / Shop name is required.'], 422);
    }
    $rawType = (string)($_POST['vendor_type'] ?? 'other');
    $type = array_key_exists($rawType, VendorModel::TYPES) ? $rawType : 'other';
    $phone = mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 40) ?: null;

    $chk = $pdo->prepare('SELECT id, vendor_code, name, vendor_type FROM vendors WHERE LOWER(name)=LOWER(?) LIMIT 1');
    $chk->execute([$name]);
    $ex = $chk->fetch();
    if ($ex) {
        json_response(['ok' => true, 'vendor' => $ex, 'existing' => true]);
    }

    $code = 'VND-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    $pdo->prepare('INSERT INTO vendors (vendor_code, name, vendor_type, phone, is_active, created_by) VALUES (?,?,?,?,1,?)')
        ->execute([$code, $name, $type, $phone, current_user()['id'] ?? null]);
    $vid = (int)$pdo->lastInsertId();
    audit_log('quick_add_vendor', 'vendors', $vid, null, ['name' => $name, 'type' => $type]);
    json_response(['ok' => true, 'vendor' => ['id' => $vid, 'vendor_code' => $code, 'name' => $name, 'vendor_type' => $type]]);
}

if ($action === 'history' && !empty($_GET['vendor_id'])) {
    $vid = (int)$_GET['vendor_id'];
    $vq = $pdo->prepare('SELECT id, vendor_code, name, vendor_type, phone FROM vendors WHERE id=? LIMIT 1');
    $vq->execute([$vid]);
    $vendor = $vq->fetch();
    if (!$vendor) {
        json_response(['ok' => false, 'error' => 'Vendor not found.'], 404);
    }
    $vName = (string)$vendor['name'];

    // Previous balance from supplier_payables
    $pbQ = $pdo->prepare(
        'SELECT COALESCE(SUM(original_amount),0) AS tot_credit,
                COALESCE(SUM(paid_amount),0) AS tot_paid,
                COALESCE(SUM(balance_amount),0) AS tot_due
         FROM supplier_payables
         WHERE vendor_id=? OR LOWER(supplier_name)=LOWER(?)'
    );
    $pbQ->execute([$vid, $vName]);
    $pb = $pbQ->fetch() ?: ['tot_credit' => 0, 'tot_paid' => 0, 'tot_due' => 0];

    // Recent Garage & Repair history
    $gQ = $pdo->prepare(
        "SELECT repair_date AS dt, repair_type AS title, cost AS amount, balance_due, payment_status, invoice_no AS ref, invoice_path AS file_path
         FROM maintenance_records
         WHERE vendor_id=? OR LOWER(COALESCE(garage_name,''))=LOWER(?) OR LOWER(COALESCE(vendor_name,''))=LOWER(?)
         ORDER BY repair_date DESC, id DESC LIMIT 12"
    );
    $gQ->execute([$vid, $vName, $vName]);
    $garage = array_map(static function ($r) { $r['file_url'] = $r['file_path'] ? url($r['file_path']) : ''; $r['kind'] = 'Garage / Repair'; return $r; }, $gQ->fetchAll());

    // Recent Fuel history
    $fQ = $pdo->prepare(
        "SELECT fuel_date AS dt, CONCAT(fuel_type,' (',litres,' L)') AS title, total_cost AS amount, balance_due, payment_status, payment_ref AS ref, receipt_path AS file_path
         FROM fuel_records
         WHERE vendor_id=? OR LOWER(COALESCE(fuel_station,''))=LOWER(?) OR LOWER(COALESCE(vendor_name,''))=LOWER(?)
         ORDER BY fuel_date DESC, id DESC LIMIT 12"
    );
    $fQ->execute([$vid, $vName, $vName]);
    $fuel = array_map(static function ($r) { $r['file_url'] = $r['file_path'] ? url($r['file_path']) : ''; $r['kind'] = 'Fuel'; return $r; }, $fQ->fetchAll());

    // Recent Tyre purchases
    $tQ = $pdo->prepare(
        "SELECT purchase_date AS dt, CONCAT(tyre_code,' – ',brand,' (',position,')') AS title, cost AS amount, GREATEST(cost - paid_amount, 0) AS balance_due, payment_status, payment_ref AS ref, attachment_path AS file_path
         FROM tyre_records
         WHERE vendor_id=? OR LOWER(COALESCE(vendor_name,''))=LOWER(?)
         ORDER BY id DESC LIMIT 12"
    );
    $tQ->execute([$vid, $vName]);
    $tyres = array_map(static function ($r) { $r['file_url'] = $r['file_path'] ? url($r['file_path']) : ''; $r['kind'] = 'Tyre'; return $r; }, $tQ->fetchAll());

    $combined = array_merge($garage, $fuel, $tyres);
    usort($combined, static fn($a, $b) => strcmp((string)($b['dt'] ?? ''), (string)($a['dt'] ?? '')));

    json_response([
        'ok'              => true,
        'vendor'          => $vendor,
        'total_credit'    => (float)$pb['tot_credit'],
        'total_paid'      => (float)$pb['tot_paid'],
        'outstanding_due' => (float)$pb['tot_due'],
        'history'         => array_slice($combined, 0, 20),
    ]);
}

json_response(['ok' => false, 'error' => 'Invalid action.'], 400);
