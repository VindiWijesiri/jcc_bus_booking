<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('operations.view');

$pageTitle = 'Daily Operations';
$buses = BusModel::allBuses(false);
$routes = BusModel::allRoutes(false);
$drivers = db()->query("SELECT id, full_name FROM staff WHERE staff_type='driver' AND employment_status='active' ORDER BY full_name")->fetchAll();
$conductors = db()->query("SELECT id, full_name FROM staff WHERE staff_type='conductor' AND employment_status='active' ORDER BY full_name")->fetchAll();
$bankAccounts = db()->query("SELECT id, bank_name, account_number FROM bank_accounts WHERE is_active = 1 ORDER BY id ASC")->fetchAll();
$fuelVendors = db()->query("SELECT id, name FROM vendors WHERE is_active = 1 ORDER BY (vendor_type='fuel_station') DESC, name ASC")->fetchAll();

/**
 * Strictly validate YYYY-MM-DD operating date (never silently falls back to today!).
 */
function parse_valid_op_date(?string $raw): string
{
    $d = trim((string)$raw);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        throw new RuntimeException('Please select a valid Operating Date (YYYY-MM-DD).');
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    if (!$dt || $dt->format('Y-m-d') !== $d) {
        throw new RuntimeException('Invalid calendar Operating Date supplied.');
    }
    return $d;
}

/**
 * Captures terminal / device identifier safely.
 */
function op_terminal_id(): string
{
    $raw = trim((string)($_POST['terminal_id'] ?? ''));
    if ($raw !== '') {
        return mb_substr(preg_replace('/[^A-Za-z0-9._\-:]/', '', $raw), 0, 80);
    }
    return 'WEB-' . substr(hash('sha256', ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 12);
}

/**
 * Backend-only Administrator Password Verification for sensitive Daily Operations actions.
 * Accepts the logged-in authorized admin's password OR any active Super Admin / Admin password.
 */
function verify_admin_password_auth(PDO $pdo, string $plainPassword): array
{
    if ($plainPassword === '') {
        throw new RuntimeException('Administrator password is required to authorize this action.');
    }
    $me = current_user();
    if ($me && !empty($me['id'])) {
        $st = $pdo->prepare(
            "SELECT u.id, u.full_name, u.password_hash, r.slug
             FROM users u INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.is_active = 1 LIMIT 1"
        );
        $st->execute([(int)$me['id']]);
        $uRow = $st->fetch();
        if ($uRow && in_array($uRow['slug'], ['super_admin', 'admin'], true) && password_verify($plainPassword, (string)$uRow['password_hash'])) {
            return ['id' => (int)$uRow['id'], 'full_name' => (string)$uRow['full_name']];
        }
    }
    $admins = $pdo->query(
        "SELECT u.id, u.full_name, u.password_hash
         FROM users u INNER JOIN roles r ON r.id = u.role_id
         WHERE r.slug IN ('super_admin','admin') AND u.is_active = 1"
    )->fetchAll();
    foreach ($admins as $adm) {
        if (password_verify($plainPassword, (string)$adm['password_hash'])) {
            return ['id' => (int)$adm['id'], 'full_name' => (string)$adm['full_name']];
        }
    }
    throw new RuntimeException('Invalid administrator password. Action denied.');
}

/**
 * Appends an immutable record to `operation_audit_history`.
 */
function record_op_audit(
    PDO $pdo,
    int $opId,
    string $opRef,
    string $action,
    string $origOpDate,
    ?array $authAdmin,
    ?string $reason,
    string $terminalId,
    ?array $oldVals,
    ?array $newVals
): void {
    $me = current_user();
    $pdo->prepare(
        'INSERT INTO operation_audit_history
         (operation_id, operation_ref, action, original_operating_date, actor_user_id, actor_name,
          authorized_by_user_id, authorized_by_name, reason, terminal_id, old_values_json, new_values_json, ip_address)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $opId,
        $opRef,
        $action,
        $origOpDate,
        $me['id'] ?? null,
        (string)($me['full_name'] ?? 'System'),
        $authAdmin['id'] ?? ($me['id'] ?? null),
        $authAdmin['full_name'] ?? ($me['full_name'] ?? null),
        $reason ? mb_substr($reason, 0, 255) : null,
        $terminalId,
        $oldVals !== null ? json_encode($oldVals, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        $newVals !== null ? json_encode($newVals, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}

/**
 * Auto-sync Daily Operation fuel details into `fuel_records` AND every connected ledger:
 *  - cash   -> fuel_records (paid) + Vendor Mini Ledger
 *  - bank   -> fuel_records (paid) + bank_ledger_entries (out) + Vendor Mini Ledger
 *  - card   -> fuel_records (paid) + bank_ledger_entries (out) + Vendor Mini Ledger
 *  - cheque -> fuel_records (partial/issued) + cheque_payments (Cheque Manager) + Vendor Mini Ledger
 *  - credit -> fuel_records (unpaid) + supplier_payables (Vendor Credit Payable Ledger)
 * Duplicate-safe via operation_id / (source_module, source_id).
 */
function sync_op_fuel_record(PDO $pdo, int $opId, string $opRef, string $opDate, int $busId, float $fuelExp, ?string $fuelType, float $fuelLitres, float $unitPrice, ?int $vendorId, string $payMethod, ?string $slipPath, ?int $userId, array $extraMeta = []): bool
{
    if ($fuelExp <= 0 && $fuelLitres <= 0) {
        return false;
    }
    $chk = $pdo->prepare('SELECT id FROM fuel_records WHERE operation_id = ? LIMIT 1');
    $chk->execute([$opId]);
    if ($chk->fetchColumn()) {
        return false; // Duplicate prevented
    }
    $ft = in_array((string)$fuelType, ['Auto Diesel','Super Diesel','Petrol 92','Petrol 95','Other'], true) ? (string)$fuelType : 'Auto Diesel';
    $pm = in_array($payMethod, ['cash','bank','cheque','credit','card'], true) ? $payMethod : 'cash';
    $total = $fuelExp > 0 ? round($fuelExp, 2) : round($fuelLitres * $unitPrice, 2);
    if ($unitPrice <= 0 && $fuelLitres > 0) $unitPrice = round($total / $fuelLitres, 2);
    if ($fuelLitres <= 0 && $unitPrice > 0) $fuelLitres = round($total / $unitPrice, 2);
    $stationName = null;
    if ($vendorId) {
        $vq = $pdo->prepare('SELECT name FROM vendors WHERE id=? LIMIT 1');
        $vq->execute([$vendorId]);
        $stationName = $vq->fetchColumn() ?: null;
    }
    $paidAmt = in_array($pm, ['credit', 'cheque'], true) ? 0.00 : $total;
    $balDue  = round($total - $paidAmt, 2);
    $paySt   = ($pm === 'cheque') ? 'partial' : ($balDue <= 0.009 ? 'paid' : 'unpaid');

    $pdo->prepare(
        'INSERT INTO fuel_records
         (bus_id, operation_id, vendor_id, vendor_name, fuel_date, fuel_type, litres, unit_price, total_cost,
          payment_method, paid_amount, balance_due, payment_status, fuel_station, receipt_path, notes, created_by)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $busId, $opId, $vendorId, $stationName, $opDate, $ft,
        max(0, round($fuelLitres, 2)), max(0, round($unitPrice, 2)), $total,
        $pm, $paidAmt, $balDue, $paySt, $stationName, $slipPath,
        "Auto-synced from Daily Op $opRef ($pm)", $userId,
    ]);
    $fid = (int)$pdo->lastInsertId();

    // CREDIT -> supplier_payables (Vendor Mini Ledger Credit & Due)
    if ($pm === 'credit' && $balDue > 0.009) {
        $spChk = $pdo->prepare("SELECT id FROM supplier_payables WHERE source_module = 'fuel_records' AND source_id = ? LIMIT 1");
        $spChk->execute([$fid]);
        if (!$spChk->fetchColumn()) {
            $spRef = generate_ref('SUP');
            $pdo->prepare(
                "INSERT INTO supplier_payables
                 (payable_ref, supplier_name, bus_id, vendor_id, source_module, source_id,
                  original_amount, paid_amount, balance_amount, due_date, status, notes, created_by)
                 VALUES (?, ?, ?, ?, 'fuel_records', ?, ?, 0.00, ?, NULL, 'open', ?, ?)"
            )->execute([
                $spRef,
                mb_substr((string)($stationName ?: 'Fuel Station'), 0, 150),
                $busId > 0 ? $busId : null,
                $vendorId,
                $fid,
                $total,
                $balDue,
                mb_substr("Fuel Credit from Daily Op $opRef ($ft {$fuelLitres}L)", 0, 255),
                $userId,
            ]);
        }
    }

    // BANK / CARD -> bank_ledger_entries (outflow)
    if (in_array($pm, ['bank', 'card'], true) && $total > 0.009) {
        $bankAccId = (int)($extraMeta['bank_account_id'] ?? 0);
        if ($bankAccId <= 0) {
            $bankAccId = (int)$pdo->query('SELECT id FROM bank_accounts WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetchColumn();
        }
        if ($bankAccId > 0) {
            $blChk = $pdo->prepare("SELECT id FROM bank_ledger_entries WHERE source_module = 'fuel_records' AND source_id = ? LIMIT 1");
            $blChk->execute([$fid]);
            if (!$blChk->fetchColumn()) {
                $blRef = generate_ref('BL');
                $desc = strtoupper($pm) . " Fuel Payment ($ft {$fuelLitres}L) — " . ($stationName ?: 'Fuel Station') . " [$opRef]";
                $pdo->prepare(
                    "INSERT INTO bank_ledger_entries
                     (entry_ref, bank_account_id, entry_date, direction, amount, bus_id, source_module, source_id, cheque_no, description, created_by)
                     VALUES (?, ?, ?, 'out', ?, ?, 'fuel_records', ?, NULL, ?, ?)"
                )->execute([$blRef, $bankAccId, $opDate, $total, $busId > 0 ? $busId : null, $fid, mb_substr($desc, 0, 250), $userId]);
            }
        }
    }

    // CHEQUE -> cheque_payments (Cheque Payment Manager + 1–31 Days Grid + Vendor Pending Cheque!)
    if ($pm === 'cheque' && $total > 0.009) {
        $cqChk = $pdo->prepare("SELECT id FROM cheque_payments WHERE source_module = 'fuel_records' AND source_id = ? LIMIT 1");
        $cqChk->execute([$fid]);
        if (!$cqChk->fetchColumn()) {
            $chqNo = trim((string)($extraMeta['cheque_number'] ?? '')) ?: ('OP-' . $opId);
            $chqDue = trim((string)($extraMeta['cheque_due_date'] ?? '')) ?: null;
            $chqBank = trim((string)($extraMeta['cheque_bank_branch'] ?? ''));
            $bankAccId = (int)($extraMeta['bank_account_id'] ?? 0);
            if ($bankAccId <= 0) {
                $bankAccId = (int)$pdo->query('SELECT id FROM bank_accounts WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetchColumn();
            }
            if ($chqBank === '' && $bankAccId > 0) {
                $bq = $pdo->prepare("SELECT CONCAT(bank_name, ' – ', COALESCE(branch,'')) FROM bank_accounts WHERE id=? LIMIT 1");
                $bq->execute([$bankAccId]);
                $chqBank = trim((string)$bq->fetchColumn(), " –") ?: 'Company Bank';
            }
            if ($chqBank === '') $chqBank = 'Company Bank';
            $pdo->prepare(
                "INSERT INTO cheque_payments
                 (cheque_number, issue_date, due_date, payee_name, bank_branch, purpose, bank_account_id,
                  amount, cheque_status, cheque_photo_path, bus_id, vendor_id, source_module, source_id, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'issued', ?, ?, ?, 'fuel_records', ?, ?, ?)"
            )->execute([
                mb_substr($chqNo, 0, 60),
                $opDate,
                $chqDue,
                mb_substr((string)($stationName ?: 'Fuel Station'), 0, 150),
                mb_substr($chqBank, 0, 180),
                mb_substr("Fuel ($ft {$fuelLitres}L) – $opRef", 0, 180),
                $bankAccId > 0 ? $bankAccId : null,
                $total,
                $slipPath ?: '',
                $busId > 0 ? $busId : null,
                $vendorId,
                $fid,
                mb_substr("Auto-synced from Daily Op $opRef", 0, 255),
                $userId,
            ]);
        }
    }

    audit_log('auto_sync_fuel', 'fuel_records', $fid, null, [
        'operation_id' => $opId, 'operation_ref' => $opRef, 'fuel_type' => $ft, 'litres' => $fuelLitres, 'total' => $total, 'payment_method' => $pm, 'balance_due' => $balDue,
    ]);
    return true;
}

/**
 * Auto-sync a Daily Operation's banked amount into `bank_deposits` (duplicate-safe via operation_id).
 */
function sync_op_bank_deposit(PDO $pdo, int $opId, string $opRef, string $opDate, int $busId, string $tripNo, float $banked, ?int $bankAccountId, ?string $slipNo, ?string $bankSlipPath, ?int $userId): ?string
{
    if ($banked <= 0) {
        return null;
    }
    $chk = $pdo->prepare('SELECT deposit_ref FROM bank_deposits WHERE operation_id = ? LIMIT 1');
    $chk->execute([$opId]);
    $existingRef = $chk->fetchColumn();
    if ($existingRef) {
        return (string)$existingRef; // Duplicate prevented
    }
    $resolvedBankId = $bankAccountId ?: 0;
    if ($resolvedBankId <= 0) {
        $resolvedBankId = (int)$pdo->query('SELECT id FROM bank_accounts WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetchColumn();
    }
    if ($resolvedBankId <= 0) {
        return null;
    }
    $depRef = generate_ref('DEP');
    $pdo->prepare(
        'INSERT INTO bank_deposits
         (deposit_ref, deposit_date, bank_account_id, amount, slip_number, bus_id, operation_id,
          reference_note, attachment_path, notes, reconciliation_status, created_by, is_demo)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0)'
    )->execute([
        $depRef,
        $opDate,
        $resolvedBankId,
        round($banked, 2),
        $slipNo !== '' && $slipNo !== null ? mb_substr($slipNo, 0, 80) : null,
        $busId > 0 ? $busId : null,
        $opId,
        mb_substr("Auto-synced from Daily Op $opRef ($tripNo)", 0, 180),
        $bankSlipPath,
        "Automatically synced from Daily Operation $opRef ($tripNo). Transfer only — not new revenue.",
        'pending',
        $userId,
    ]);
    $depId = (int)$pdo->lastInsertId();
    audit_log('auto_sync_bank_deposit', 'bank_deposits', $depId, null, [
        'deposit_ref'  => $depRef,
        'operation_id' => $opId,
        'operation_ref'=> $opRef,
        'amount'       => $banked,
    ]);
    return $depRef;
}

/**
 * Auto-sync Driver / Conductor expenses from a Daily Operation into `staff_advances` (duplicate-safe).
 * NOTE: Does NOT create a duplicate cash_transactions entry because daily_operations already accounts for it!
 */
function sync_op_staff_advances(PDO $pdo, int $opId, string $opRef, string $opDate, string $tripNo, ?int $driverId, float $driverExp, ?int $condId, float $condExp, ?int $userId): int
{
    $synced = 0;
    $targets = [
        ['staff_id' => $driverId, 'amount' => $driverExp, 'type' => 'daily_operation_driver', 'label' => 'Driver'],
        ['staff_id' => $condId,   'amount' => $condExp,   'type' => 'daily_operation_conductor', 'label' => 'Conductor'],
    ];
    foreach ($targets as $t) {
        if (empty($t['staff_id']) || $t['amount'] <= 0) {
            continue;
        }
        $chk = $pdo->prepare('SELECT id FROM staff_advances WHERE operation_id = ? AND source_type = ? LIMIT 1');
        $chk->execute([$opId, $t['type']]);
        if ($chk->fetchColumn()) {
            continue; // Duplicate prevented
        }
        $reason = mb_substr("Auto-synced {$t['label']} expense from Daily Op $opRef ($tripNo)", 0, 255);
        $pdo->prepare(
            'INSERT INTO staff_advances (staff_id, operation_id, source_type, advance_date, amount, repaid_amount, reason, status, created_by)
             VALUES (?, ?, ?, ?, ?, 0.00, ?, ?, ?)'
        )->execute([(int)$t['staff_id'], $opId, $t['type'], $opDate, round($t['amount'], 2), $reason, 'outstanding', $userId]);
        $advId = (int)$pdo->lastInsertId();
        audit_log('auto_sync_staff_advance', 'staff_advances', $advId, null, [
            'operation_id' => $opId,
            'operation_ref'=> $opRef,
            'staff_id'     => (int)$t['staff_id'],
            'source_type'  => $t['type'],
            'amount'       => round($t['amount'], 2),
        ]);
        $synced++;
    }
    return $synced;
}

/**
 * Auto-sync Driver & Conductor attendance from a Daily Operation into `staff_attendance`.
 * Duplicate-safe via UNIQUE(staff_id, work_date) using INSERT IGNORE so manual edits are preserved.
 * Wrapped in try/catch so Daily Operations never fail if migration SQL is not yet imported.
 */
function sync_op_attendance(PDO $pdo, int $opId, string $opRef, string $opDate, int $busId, ?int $driverId, ?int $condId, ?int $userId): int
{
    $synced = 0;
    try {
        $ins = $pdo->prepare(
            "INSERT IGNORE INTO staff_attendance
             (staff_id, work_date, bus_id, operation_id, status, daily_rate, source, notes, created_by)
             VALUES (?, ?, ?, ?, 'present', ?, 'daily_ops', ?, ?)"
        );
        $stQ = $pdo->prepare('SELECT basic_salary, salary_method FROM staff WHERE id = ? LIMIT 1');
        $targets = [
            ['staff_id' => $driverId, 'label' => 'Driver'],
            ['staff_id' => $condId,   'label' => 'Conductor'],
        ];
        foreach ($targets as $t) {
            if (empty($t['staff_id']) || (int)$t['staff_id'] <= 0) {
                continue;
            }
            $stQ->execute([(int)$t['staff_id']]);
            $sRow = $stQ->fetch();
            if (!$sRow) {
                continue;
            }
            $basic = (float)($sRow['basic_salary'] ?? 0);
            $rate = (($sRow['salary_method'] ?? 'monthly') === 'daily') ? round($basic, 2) : ($basic > 0 ? round($basic / 30, 2) : 0.00);
            $note = mb_substr("Auto-synced {$t['label']} from Daily Op $opRef", 0, 255);
            $ins->execute([(int)$t['staff_id'], $opDate, $busId > 0 ? $busId : null, $opId, $rate, $note, $userId]);
            if ($ins->rowCount() > 0) {
                $synced++;
            }
        }
    } catch (Throwable $e) {
        // Silently skip if staff_attendance table has not been created yet
    }
    return $synced;
}

/**
 * Helper: handle one uploaded file from an array field like extra_att_files[$idx].
 */
function handle_array_upload(string $fieldName, int $index, string $subdir): ?string
{
    if (empty($_FILES[$fieldName]['name'][$index]) || ($_FILES[$fieldName]['error'][$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $err = (int)$_FILES[$fieldName]['error'][$index];
    if ($err !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Attachment upload failed with error code ' . $err);
    }
    $size = (int)$_FILES[$fieldName]['size'][$index];
    if ($size > MAX_UPLOAD_BYTES) {
        throw new RuntimeException('Attachment exceeds maximum allowed size of 5 MB.');
    }
    $origName = basename((string)$_FILES[$fieldName]['name'][$index]);
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    if (!in_array($ext, $allowedExt, true)) {
        throw new RuntimeException('Invalid attachment file type. Allowed: jpg, jpeg, png, webp, pdf.');
    }
    $tmp = (string)$_FILES[$fieldName]['tmp_name'][$index];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    if (!in_array($mime, $allowedMimes, true)) {
        throw new RuntimeException('Uploaded attachment content does not match its file extension.');
    }
    $safeDir = preg_replace('/[^a-z0-9_\-]/i', '', $subdir);
    $targetDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . $safeDir;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    $filename = $safeDir . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = $targetDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('Failed to store uploaded attachment.');
    }
    return 'uploads/' . $safeDir . '/' . $filename;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save' && has_permission('operations.manage')) {
            $opDate = parse_valid_op_date($_POST['operation_date'] ?? '');
            $terminalId = op_terminal_id();
            $busId = (int)($_POST['bus_id'] ?? 0);
            $routeId = !empty($_POST['route_id']) ? (int)$_POST['route_id'] : null;
            $driverId = !empty($_POST['driver_id']) ? (int)$_POST['driver_id'] : null;
            $condId = !empty($_POST['conductor_id']) ? (int)$_POST['conductor_id'] : null;
            $tripNo = trim($_POST['trip_number'] ?? 'Trip 1');

            $ticketUp   = max(0.0, parse_money($_POST['ticket_income_up'] ?? 0));
            $ticketDown = max(0.0, parse_money($_POST['ticket_income_down'] ?? 0));
            $ticketInc  = ($ticketUp > 0 || $ticketDown > 0)
                ? round($ticketUp + $ticketDown, 2)
                : max(0.0, parse_money($_POST['ticket_income'] ?? 0));
            $otherInc   = parse_money($_POST['other_income'] ?? 0);
            $totalInc   = round($ticketInc + $otherInc, 2);

            $fuelExp     = parse_money($_POST['fuel_expense'] ?? 0);
            $fuelType    = in_array((string)($_POST['fuel_type'] ?? ''), ['Auto Diesel','Super Diesel','Petrol 92','Petrol 95','Other'], true) ? (string)$_POST['fuel_type'] : 'Auto Diesel';
            $fuelLitres  = max(0.0, (float)($_POST['fuel_litres'] ?? 0));
            $fuelUnitP   = max(0.0, parse_money($_POST['fuel_unit_price'] ?? 0));
            if ($fuelExp <= 0 && $fuelLitres > 0 && $fuelUnitP > 0) {
                $fuelExp = round($fuelLitres * $fuelUnitP, 2);
            }
            $fuelVendorId = !empty($_POST['fuel_vendor_id']) ? (int)$_POST['fuel_vendor_id'] : null;
            $rawFuelPm   = (string)($_POST['fuel_payment_method'] ?? 'cash');
            $fuelPayMethod = in_array($rawFuelPm, ['cash','bank','cheque','credit','card'], true) ? $rawFuelPm : 'cash';
            $fuelSlipPath = handle_upload('fuel_slip', 'operations', ['jpg','jpeg','png','webp','pdf']);

            $driverExp   = parse_money($_POST['driver_expense'] ?? 0);
            $condExp     = parse_money($_POST['conductor_expense'] ?? 0);
            $termFee     = parse_money($_POST['terminal_fee'] ?? 0);
            $maintExp    = parse_money($_POST['maintenance_expense'] ?? 0);
            $runnerFee   = parse_money($_POST['runner_fee'] ?? 0);
            $logSheetFee = parse_money($_POST['log_sheet_fee'] ?? 0);
            $foodsExp    = parse_money($_POST['foods_expense'] ?? 0);
            $otherExp    = parse_money($_POST['other_expense'] ?? 0);

            // Parse dynamic Additional Expenses (+ button rows: e.g. "Payment Donation" -> 500)
            $extraExpNames = $_POST['extra_exp_name'] ?? [];
            $extraExpAmts  = $_POST['extra_exp_amount'] ?? [];
            $extraExpenses = [];
            $extraExpTotal = 0.0;
            if (is_array($extraExpNames) && is_array($extraExpAmts)) {
                foreach ($extraExpNames as $i => $rawName) {
                    $label = mb_substr(trim((string)$rawName), 0, 120);
                    $amt = parse_money($extraExpAmts[$i] ?? 0);
                    if ($amt > 0) {
                        if ($label === '') {
                            $label = 'Additional Expense';
                        }
                        $extraExpenses[] = ['name' => $label, 'amount' => $amt];
                        $extraExpTotal += $amt;
                    }
                }
            }
            $extraExpTotal = round($extraExpTotal, 2);

            $totalExp = round(
                $fuelExp + $driverExp + $condExp + $termFee + $maintExp
                + $runnerFee + $logSheetFee + $foodsExp + $otherExp + $extraExpTotal,
                2
            );

            $netProfit = round($totalInc - $totalExp, 2);
            $banked    = parse_money($_POST['banked_amount'] ?? 0);
            $bankAcctId = !empty($_POST['bank_account_id']) ? (int)$_POST['bank_account_id'] : null;
            $bankSlipNo = trim((string)($_POST['bank_slip_number'] ?? ''));
            $cashRem   = round($totalInc - $banked - $totalExp, 2);
            $notes     = trim($_POST['notes'] ?? '');
            $status    = in_array($_POST['status'] ?? 'submitted', ['draft','submitted'], true) ? $_POST['status'] : 'submitted';

            // Dedicated sheet/receipt attachments
            $incomeSheetPath = handle_upload('income_sheet', 'operations');
            $bankSlipPath    = handle_upload('bank_slip', 'operations');
            $expAttachPath   = handle_upload('expense_attachment', 'operations');
            $legacyAttach    = handle_upload('attachment', 'receipts') ?: ($incomeSheetPath ?: ($bankSlipPath ?: $expAttachPath));

            // Extra dynamic attachments (+ button rows)
            $extraAttLabels = $_POST['extra_att_label'] ?? [];
            $extraAttachments = [];
            if (!empty($_FILES['extra_att_files']['name']) && is_array($_FILES['extra_att_files']['name'])) {
                foreach ($_FILES['extra_att_files']['name'] as $idx => $fname) {
                    $savedPath = handle_array_upload('extra_att_files', (int)$idx, 'operations');
                    if ($savedPath) {
                        $lbl = mb_substr(trim((string)($extraAttLabels[$idx] ?? '')), 0, 120);
                        $extraAttachments[] = [
                            'label' => $lbl !== '' ? $lbl : pathinfo((string)$fname, PATHINFO_FILENAME),
                            'path'  => $savedPath,
                        ];
                    }
                }
            }

            $ref = generate_ref('OP');
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO daily_operations
                     (operation_ref, operation_date, bus_id, route_id, driver_id, conductor_id, trip_number,
                      ticket_income_up, ticket_income_down, ticket_income, other_income, total_income, fuel_expense, fuel_type, fuel_litres, fuel_unit_price, fuel_vendor_id, fuel_payment_method,
                      driver_expense, conductor_expense, terminal_fee, maintenance_expense, runner_fee, log_sheet_fee, foods_expense, other_expense,
                      total_expense, net_profit, banked_amount, cash_remaining, notes,
                      attachment_path, income_sheet_path, bank_slip_path, expense_attachment_path, fuel_slip_path,
                      status, submitted_by, terminal_id, is_demo, is_deleted)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,0)'
                );
                $stmt->execute([
                    $ref, $opDate, $busId, $routeId, $driverId, $condId, $tripNo,
                    $ticketUp, $ticketDown, $ticketInc, $otherInc, $totalInc, $fuelExp, $fuelType, $fuelLitres > 0 ? $fuelLitres : null, $fuelUnitP > 0 ? $fuelUnitP : null, $fuelVendorId, $fuelPayMethod,
                    $driverExp, $condExp, $termFee, $maintExp, $runnerFee, $logSheetFee, $foodsExp, $otherExp,
                    $totalExp, $netProfit, $banked, $cashRem, $notes ?: null,
                    $legacyAttach, $incomeSheetPath, $bankSlipPath, $expAttachPath, $fuelSlipPath,
                    $status, current_user()['id'], $terminalId,
                ]);
                $opId = (int)$pdo->lastInsertId();

                // Save custom additional expenses into operation_expenses
                if ($extraExpenses) {
                    $oeStmt = $pdo->prepare(
                        'INSERT INTO operation_expenses (operation_id, expense_type, description, amount)
                         VALUES (?, ?, ?, ?)'
                    );
                    foreach ($extraExpenses as $ex) {
                        $oeStmt->execute([$opId, 'additional', $ex['name'], $ex['amount']]);
                    }
                }

                // Save extra dynamic attachments into operation_attachments
                if ($extraAttachments) {
                    $oaStmt = $pdo->prepare(
                        'INSERT INTO operation_attachments (operation_id, label, file_path)
                         VALUES (?, ?, ?)'
                    );
                    foreach ($extraAttachments as $att) {
                        $oaStmt->execute([$opId, $att['label'], $att['path']]);
                    }
                }

                // Auto-sync banked amount to Bank Deposits module (duplicate-safe, transfer only)
                $syncedDepRef = sync_op_bank_deposit(
                    $pdo, $opId, $ref, $opDate, $busId, $tripNo,
                    $banked, $bankAcctId, $bankSlipNo, $bankSlipPath, current_user()['id'] ?? null
                );

                // Auto-sync Driver / Conductor expenses into Staff Advances (duplicate-safe)
                $syncedAdvCnt = sync_op_staff_advances(
                    $pdo, $opId, $ref, $opDate, $tripNo,
                    $driverId, $driverExp, $condId, $condExp, current_user()['id'] ?? null
                );

                // Auto-sync Driver / Conductor attendance into Attendance & Pay Slips (duplicate-safe)
                $syncedAttCnt = sync_op_attendance(
                    $pdo, $opId, $ref, $opDate, $busId,
                    $driverId, $condId, current_user()['id'] ?? null
                );

                // Auto-sync Fuel fill details into Fuel Management + Bank / Cheque / Credit Payable Ledgers (duplicate-safe)
                $syncedFuel = sync_op_fuel_record(
                    $pdo, $opId, $ref, $opDate, $busId, $fuelExp,
                    $fuelType, $fuelLitres, $fuelUnitP, $fuelVendorId, $fuelPayMethod,
                    $fuelSlipPath ?: $expAttachPath, current_user()['id'] ?? null,
                    [
                        'bank_account_id'    => $bankAcctId,
                        'cheque_number'      => trim((string)($_POST['fuel_cheque_number'] ?? '')),
                        'cheque_due_date'    => trim((string)($_POST['fuel_cheque_due_date'] ?? '')),
                        'cheque_bank_branch' => trim((string)($_POST['fuel_cheque_bank_branch'] ?? '')),
                    ]
                );

                record_op_audit(
                    $pdo, $opId, $ref, 'create', $opDate, null, 'Initial submission', $terminalId, null,
                    ['operation_date' => $opDate, 'trip' => $tripNo, 'income' => $totalInc, 'expense' => $totalExp, 'net_profit' => $netProfit, 'banked' => $banked]
                );
                $pdo->commit();
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            audit_log('create_operation', 'daily_operations', $opId, null, [
                'ref'            => $ref,
                'income'         => $totalInc,
                'expense'        => $totalExp,
                'runner_fee'     => $runnerFee,
                'log_sheet_fee'  => $logSheetFee,
                'foods_expense'  => $foodsExp,
                'extra_expenses' => $extraExpenses,
                'extra_attach'   => count($extraAttachments),
                'synced_deposit' => $syncedDepRef ?? null,
                'synced_advances'=> $syncedAdvCnt ?? 0,
            ]);
            $depMsg = !empty($syncedDepRef) ? " Bank Deposit {$syncedDepRef} auto-synced." : '';
            $advMsg = !empty($syncedAdvCnt) ? " {$syncedAdvCnt} staff advance(s) auto-synced." : '';
            $attMsg = !empty($syncedAttCnt) ? " {$syncedAttCnt} attendance log(s) auto-synced." : '';
            set_flash('success', "Daily operation $ref saved (Total Expense: " . format_money($totalExp, true) . ", Net Profit: " . format_money($netProfit, true) . ")." . $depMsg . $advMsg . $attMsg);
            redirect('admin/operations/index.php');
        }

        if ($action === 'delete' && has_permission('operations.manage')) {
            $opId = (int)($_POST['operation_id'] ?? 0);
            $deleteReason = mb_substr(trim((string)($_POST['delete_reason'] ?? '')), 0, 255);
            $adminPass = (string)($_POST['admin_password'] ?? '');
            $terminalId = op_terminal_id();

            $pdo = db();
            $st = $pdo->prepare('SELECT * FROM daily_operations WHERE id = ? AND is_deleted = 0 LIMIT 1');
            $st->execute([$opId]);
            $op = $st->fetch();
            if (!$op) {
                throw new RuntimeException('Operation record not found or already deleted.');
            }
            if ($deleteReason === '') {
                throw new RuntimeException('Please provide a reason for deleting this Daily Operations record.');
            }
            $authAdmin = verify_admin_password_auth($pdo, $adminPass);

            $pdo->beginTransaction();
            try {
                $pdo->prepare("DELETE FROM cash_transactions WHERE source_module='daily_operations' AND source_id=?")->execute([$opId]);
                $pdo->prepare('DELETE FROM bank_deposits WHERE operation_id=?')->execute([$opId]);
                $pdo->prepare('DELETE FROM advance_repayments WHERE advance_id IN (SELECT id FROM staff_advances WHERE operation_id=?)')->execute([$opId]);
                $pdo->prepare('DELETE FROM staff_advances WHERE operation_id=?')->execute([$opId]);
                $pdo->prepare("DELETE FROM supplier_payables WHERE source_module='fuel_records' AND source_id IN (SELECT id FROM fuel_records WHERE operation_id=?)")->execute([$opId]);
                $pdo->prepare("DELETE FROM bank_ledger_entries WHERE source_module='fuel_records' AND source_id IN (SELECT id FROM fuel_records WHERE operation_id=?)")->execute([$opId]);
                $pdo->prepare("DELETE FROM cheque_payments WHERE source_module='fuel_records' AND source_id IN (SELECT id FROM fuel_records WHERE operation_id=?)")->execute([$opId]);
                $pdo->prepare('DELETE FROM fuel_records WHERE operation_id=?')->execute([$opId]);
                $pdo->prepare(
                    'UPDATE daily_operations
                     SET is_deleted = 1, deleted_at = NOW(), deleted_by = ?, delete_reason = ?,
                         modified_by = ?, last_modified_at = NOW(), terminal_id = ?
                     WHERE id = ?'
                )->execute([$authAdmin['id'], $deleteReason, $authAdmin['id'], $terminalId, $opId]);

                record_op_audit(
                    $pdo, $opId, (string)$op['operation_ref'], 'soft_delete', (string)$op['operation_date'],
                    $authAdmin, $deleteReason, $terminalId,
                    ['status' => $op['status'], 'income' => $op['total_income'], 'expense' => $op['total_expense'], 'net_profit' => $op['net_profit'], 'banked' => $op['banked_amount']],
                    ['is_deleted' => 1, 'deleted_by' => $authAdmin['full_name']]
                );
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $ex;
            }
            audit_log('soft_delete_operation', 'daily_operations', $opId, $op, ['reason' => $deleteReason, 'authorized_by' => $authAdmin['full_name'], 'terminal_id' => $terminalId]);
            set_flash('success', "Daily operation {$op['operation_ref']} ({$op['operation_date']}) was soft-deleted with administrator authorization.");
            redirect('admin/operations/index.php');
        }

        if ($action === 'restore' && is_super_admin()) {
            $opId = (int)($_POST['operation_id'] ?? 0);
            $pdo = db();
            $st = $pdo->prepare('SELECT * FROM daily_operations WHERE id = ? AND is_deleted = 1 LIMIT 1');
            $st->execute([$opId]);
            $op = $st->fetch();
            if (!$op) throw new RuntimeException('Deleted operation not found.');
            $authAdmin = verify_admin_password_auth($pdo, (string)($_POST['admin_password'] ?? ''));
            $reason = mb_substr(trim((string)($_POST['modify_reason'] ?? 'Restored by Super Admin')), 0, 255);
            $terminalId = op_terminal_id();
            $pdo->prepare(
                'UPDATE daily_operations SET is_deleted=0, deleted_at=NULL, deleted_by=NULL, delete_reason=NULL,
                 modified_by=?, last_modified_at=NOW(), last_modify_reason=?, terminal_id=? WHERE id=?'
            )->execute([$authAdmin['id'], $reason, $terminalId, $opId]);
            record_op_audit($pdo, $opId, (string)$op['operation_ref'], 'restore', (string)$op['operation_date'], $authAdmin, $reason, $terminalId, ['is_deleted' => 1], ['is_deleted' => 0]);
            audit_log('restore_operation', 'daily_operations', $opId, ['is_deleted' => 1], ['is_deleted' => 0, 'authorized_by' => $authAdmin['full_name']]);
            set_flash('success', "Operation {$op['operation_ref']} restored.");
            redirect('admin/operations/index.php?show_deleted=1');
        }

        if ($action === 'edit_quick' && has_permission('operations.manage')) {
            $opId = (int)($_POST['operation_id'] ?? 0);
            $modifyReason = mb_substr(trim((string)($_POST['modify_reason'] ?? '')), 0, 255);
            $adminPass = (string)($_POST['admin_password'] ?? '');
            $terminalId = op_terminal_id();

            $pdo = db();
            $st = $pdo->prepare('SELECT * FROM daily_operations WHERE id = ? AND is_deleted = 0 LIMIT 1');
            $st->execute([$opId]);
            $op = $st->fetch();
            if (!$op) throw new RuntimeException('Operation not found.');
            if ($modifyReason === '') {
                throw new RuntimeException('Please provide a reason for modifying this Daily Operations record.');
            }
            $authAdmin = verify_admin_password_auth($pdo, $adminPass);

            // Preserve original Operating Date unless explicitly unlocked!
            $opDate = !empty($_POST['unlock_date'])
                ? parse_valid_op_date($_POST['operation_date'] ?? (string)$op['operation_date'])
                : (string)$op['operation_date'];

            $tripNo     = trim($_POST['trip_number'] ?? $op['trip_number']);
            $hasUpDown  = isset($_POST['ticket_income_up']) || isset($_POST['ticket_income_down']);
            $ticketUp   = $hasUpDown ? max(0.0, parse_money($_POST['ticket_income_up'] ?? 0)) : (float)($op['ticket_income_up'] ?? 0);
            $ticketDown = $hasUpDown ? max(0.0, parse_money($_POST['ticket_income_down'] ?? 0)) : (float)($op['ticket_income_down'] ?? 0);
            $ticketInc  = $hasUpDown
                ? round($ticketUp + $ticketDown, 2)
                : parse_money($_POST['ticket_income'] ?? $op['ticket_income']);
            $otherInc   = parse_money($_POST['other_income'] ?? $op['other_income']);
            $totalInc   = round($ticketInc + $otherInc, 2);
            $fuelExp   = parse_money($_POST['fuel_expense'] ?? $op['fuel_expense']);
            $drvExp    = parse_money($_POST['driver_expense'] ?? $op['driver_expense']);
            $condExp   = parse_money($_POST['conductor_expense'] ?? $op['conductor_expense']);
            $termFee   = parse_money($_POST['terminal_fee'] ?? $op['terminal_fee']);
            $maintExp  = parse_money($_POST['maintenance_expense'] ?? $op['maintenance_expense']);
            $runFee    = parse_money($_POST['runner_fee'] ?? ($op['runner_fee'] ?? 0));
            $logFee    = parse_money($_POST['log_sheet_fee'] ?? ($op['log_sheet_fee'] ?? 0));
            $foodExp   = parse_money($_POST['foods_expense'] ?? ($op['foods_expense'] ?? 0));
            $othExp    = parse_money($_POST['other_expense'] ?? $op['other_expense']);
            $extraSumQ = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM operation_expenses WHERE operation_id=?');
            $extraSumQ->execute([$opId]);
            $extraSum  = (float)$extraSumQ->fetchColumn();
            $totalExp  = round($fuelExp + $drvExp + $condExp + $termFee + $maintExp + $runFee + $logFee + $foodExp + $othExp + $extraSum, 2);
            $netProfit = round($totalInc - $totalExp, 2);
            $banked    = parse_money($_POST['banked_amount'] ?? $op['banked_amount']);
            $cashRem   = round($totalInc - $banked - $totalExp, 2);
            $notes     = trim($_POST['notes'] ?? '') ?: null;

            $oldSnap = [
                'operation_date' => $op['operation_date'], 'trip' => $op['trip_number'],
                'total_income' => (float)$op['total_income'], 'ticket_income_up' => (float)($op['ticket_income_up'] ?? 0), 'ticket_income_down' => (float)($op['ticket_income_down'] ?? 0), 'fuel_expense' => (float)$op['fuel_expense'],
                'driver_expense' => (float)$op['driver_expense'], 'conductor_expense' => (float)$op['conductor_expense'],
                'total_expense' => (float)$op['total_expense'], 'net_profit' => (float)$op['net_profit'],
                'banked' => (float)$op['banked_amount'],
            ];
            $newSnap = [
                'operation_date' => $opDate, 'trip' => $tripNo,
                'total_income' => $totalInc, 'ticket_income_up' => $ticketUp, 'ticket_income_down' => $ticketDown, 'fuel_expense' => $fuelExp,
                'driver_expense' => $drvExp, 'conductor_expense' => $condExp,
                'total_expense' => $totalExp, 'net_profit' => $netProfit,
                'banked' => $banked,
            ];

            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    'UPDATE daily_operations SET operation_date=?, trip_number=?, ticket_income_up=?, ticket_income_down=?, ticket_income=?, other_income=?, total_income=?,
                     fuel_expense=?, driver_expense=?, conductor_expense=?, terminal_fee=?, maintenance_expense=?,
                     runner_fee=?, log_sheet_fee=?, foods_expense=?, other_expense=?, total_expense=?,
                     net_profit=?, banked_amount=?, cash_remaining=?, notes=?,
                     modified_by=?, last_modified_at=NOW(), last_modify_reason=?, terminal_id=? WHERE id=?'
                )->execute([
                    $opDate, $tripNo, $ticketUp, $ticketDown, $ticketInc, $otherInc, $totalInc,
                    $fuelExp, $drvExp, $condExp, $termFee, $maintExp,
                    $runFee, $logFee, $foodExp, $othExp, $totalExp,
                    $netProfit, $banked, $cashRem, $notes,
                    $authAdmin['id'], $modifyReason, $terminalId, $opId,
                ]);
                $pdo->prepare('UPDATE bank_deposits SET deposit_date=?, amount=? WHERE operation_id=?')->execute([$opDate, $banked, $opId]);
                if ($drvExp > 0) $pdo->prepare("UPDATE staff_advances SET advance_date=?, amount=? WHERE operation_id=? AND source_type='daily_operation_driver'")->execute([$opDate, $drvExp, $opId]);
                if ($condExp > 0) $pdo->prepare("UPDATE staff_advances SET advance_date=?, amount=? WHERE operation_id=? AND source_type='daily_operation_conductor'")->execute([$opDate, $condExp, $opId]);
                $pdo->prepare('UPDATE fuel_records SET fuel_date=?, total_cost=? WHERE operation_id=?')->execute([$opDate, $fuelExp, $opId]);
                if ($op['status'] === 'approved') {
                    $pdo->prepare("UPDATE cash_transactions SET tx_date=?, amount=? WHERE source_module='daily_operations' AND source_id=? AND category='cash_income'")->execute([$opDate, $totalInc, $opId]);
                    $pdo->prepare("UPDATE cash_transactions SET tx_date=?, amount=? WHERE source_module='daily_operations' AND source_id=? AND category='cash_expense'")->execute([$opDate, $totalExp, $opId]);
                    $pdo->prepare("UPDATE cash_transactions SET tx_date=?, amount=? WHERE source_module='daily_operations' AND source_id=? AND category='bank_deposit'")->execute([$opDate, $banked, $opId]);
                }
                record_op_audit($pdo, $opId, (string)$op['operation_ref'], 'edit', (string)$op['operation_date'], $authAdmin, $modifyReason, $terminalId, $oldSnap, $newSnap);
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $ex;
            }
            audit_log('edit_operation', 'daily_operations', $opId, $oldSnap, array_merge($newSnap, ['reason' => $modifyReason, 'authorized_by' => $authAdmin['full_name'], 'terminal_id' => $terminalId]));
            set_flash('success', "Daily operation {$op['operation_ref']} updated & audited (Operating Date: $opDate).");
            redirect('admin/operations/index.php');
        }

        if (($action === 'approve' || $action === 'reject') && has_permission('operations.approve')) {
            $opId = (int)($_POST['operation_id'] ?? 0);
            $st = db()->prepare('SELECT * FROM daily_operations WHERE id = ? LIMIT 1');
            $st->execute([$opId]);
            $op = $st->fetch();
            if ($op) {
                $newStatus = $action === 'approve' ? 'approved' : 'rejected';
                db()->prepare('UPDATE daily_operations SET status=?, approved_by=?, approved_at=NOW() WHERE id=?')
                    ->execute([$newStatus, current_user()['id'], $opId]);

                if ($newStatus === 'approved') {
                    FinanceModel::recordCashTx('cash_income', 'in', (float)$op['total_income'], $op['operation_date'], 'Operation income ' . $op['operation_ref'], (int)$op['bus_id'], 'daily_operations', $opId);
                    FinanceModel::recordCashTx('cash_expense', 'out', (float)$op['total_expense'], $op['operation_date'], 'Operation expenses ' . $op['operation_ref'], (int)$op['bus_id'], 'daily_operations', $opId);
                    if ((float)$op['banked_amount'] > 0) {
                        FinanceModel::recordCashTx('bank_deposit', 'out', (float)$op['banked_amount'], $op['operation_date'], 'Banked from operation ' . $op['operation_ref'], (int)$op['bus_id'], 'daily_operations', $opId);
                        sync_op_bank_deposit(
                            db(), $opId, (string)$op['operation_ref'], (string)$op['operation_date'],
                            (int)$op['bus_id'], (string)$op['trip_number'], (float)$op['banked_amount'],
                            null, null, !empty($op['bank_slip_path']) ? (string)$op['bank_slip_path'] : null,
                            current_user()['id'] ?? null
                        );
                    }
                    sync_op_staff_advances(
                        db(), $opId, (string)$op['operation_ref'], (string)$op['operation_date'], (string)$op['trip_number'],
                        !empty($op['driver_id']) ? (int)$op['driver_id'] : null, (float)$op['driver_expense'],
                        !empty($op['conductor_id']) ? (int)$op['conductor_id'] : null, (float)$op['conductor_expense'],
                        current_user()['id'] ?? null
                    );
                    sync_op_attendance(
                        db(), $opId, (string)$op['operation_ref'], (string)$op['operation_date'], (int)$op['bus_id'],
                        !empty($op['driver_id']) ? (int)$op['driver_id'] : null,
                        !empty($op['conductor_id']) ? (int)$op['conductor_id'] : null,
                        current_user()['id'] ?? null
                    );
                    sync_op_fuel_record(
                        db(), $opId, (string)$op['operation_ref'], (string)$op['operation_date'], (int)$op['bus_id'],
                        (float)$op['fuel_expense'], $op['fuel_type'] ?? 'Auto Diesel',
                        (float)($op['fuel_litres'] ?? 0), (float)($op['fuel_unit_price'] ?? 0),
                        !empty($op['fuel_vendor_id']) ? (int)$op['fuel_vendor_id'] : null,
                        (string)($op['fuel_payment_method'] ?? 'cash'),
                        !empty($op['fuel_slip_path']) ? (string)$op['fuel_slip_path'] : null,
                        current_user()['id'] ?? null
                    );
                }
                record_op_audit(db(), $opId, (string)$op['operation_ref'], $action, (string)$op['operation_date'], current_user(), 'Status changed to ' . $newStatus, op_terminal_id(), ['status' => $op['status']], ['status' => $newStatus]);
                audit_log($action . '_operation', 'daily_operations', $opId, ['status' => $op['status']], ['status' => $newStatus]);
                set_flash('success', "Operation {$op['operation_ref']} marked as $newStatus.");
            }
            redirect('admin/operations/index.php');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$filterBus   = !empty($_GET['bus_id']) ? (int)$_GET['bus_id'] : null;
$filterFrom  = trim((string)($_GET['from_date'] ?? ''));
$filterTo    = trim((string)($_GET['to_date'] ?? ''));
$showDeleted = is_super_admin() && isset($_GET['show_deleted']) && $_GET['show_deleted'] === '1';

$sql = 'SELECT o.*, b.bus_code, b.registration_no, r.route_name,
               d.full_name AS driver_name, c.full_name AS conductor_name,
               u_sub.full_name AS created_by_name,
               u_mod.full_name AS modified_by_name,
               u_del.full_name AS deleted_by_name
        FROM daily_operations o
        INNER JOIN buses b ON b.id = o.bus_id
        LEFT JOIN routes r ON r.id = o.route_id
        LEFT JOIN staff d ON d.id = o.driver_id
        LEFT JOIN staff c ON c.id = o.conductor_id
        LEFT JOIN users u_sub ON u_sub.id = o.submitted_by
        LEFT JOIN users u_mod ON u_mod.id = o.modified_by
        LEFT JOIN users u_del ON u_del.id = o.deleted_by
        WHERE ' . ($showDeleted ? '1=1' : 'o.is_deleted = 0');
$params = [];
if ($filterBus) {
    $sql .= ' AND o.bus_id = ?';
    $params[] = $filterBus;
}
if ($filterFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterFrom)) {
    $sql .= ' AND o.operation_date >= ?';
    $params[] = $filterFrom;
}
if ($filterTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterTo)) {
    $sql .= ' AND o.operation_date <= ?';
    $params[] = $filterTo;
}
$sql .= ' ORDER BY o.operation_date DESC, o.id DESC LIMIT 150';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$operations = $stmt->fetchAll();

// Preload extra expenses, attachments & complete audit history
$extraExpMap = [];
$extraAttMap = [];
$auditMap    = [];
if ($operations) {
    $opIds = array_map(static fn($r) => (int)$r['id'], $operations);
    $ph = implode(',', array_fill(0, count($opIds), '?'));
    $oeQ = db()->prepare("SELECT operation_id, expense_type, description, amount FROM operation_expenses WHERE operation_id IN ($ph) ORDER BY id ASC");
    $oeQ->execute($opIds);
    foreach ($oeQ->fetchAll() as $row) {
        $extraExpMap[(int)$row['operation_id']][] = $row;
    }
    try {
        $oaQ = db()->prepare("SELECT operation_id, label, file_path FROM operation_attachments WHERE operation_id IN ($ph) ORDER BY id ASC");
        $oaQ->execute($opIds);
        foreach ($oaQ->fetchAll() as $row) {
            $row['url'] = url((string)$row['file_path']);
            $extraAttMap[(int)$row['operation_id']][] = $row;
        }
    } catch (Throwable $e) {}
    try {
        $ahQ = db()->prepare("SELECT operation_id, action, original_operating_date, actor_name, authorized_by_name, reason, terminal_id, old_values_json, new_values_json, created_at FROM operation_audit_history WHERE operation_id IN ($ph) ORDER BY id DESC");
        $ahQ->execute($opIds);
        foreach ($ahQ->fetchAll() as $row) {
            $auditMap[(int)$row['operation_id']][] = $row;
        }
    } catch (Throwable $e) {}
}

$autoOpenNew = isset($_GET['new']) && $_GET['new'] === '1';
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <form method="get" class="d-flex flex-wrap align-items-end gap-2">
        <div>
            <label class="form-label small fw-bold mb-1 text-muted">Bus</label>
            <select name="bus_id" class="form-select form-select-sm">
                <option value="">All Buses</option>
                <?php foreach ($buses as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $filterBus===(int)$b['id']?'selected':'' ?>><?= e($b['bus_code'] . ' - ' . $b['registration_no']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label small fw-bold mb-1 text-muted">Op Date From</label>
            <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($filterFrom) ?>">
        </div>
        <div>
            <label class="form-label small fw-bold mb-1 text-muted">To</label>
            <input type="date" name="to_date" class="form-control form-control-sm" value="<?= e($filterTo) ?>">
        </div>
        <?php if (is_super_admin()): ?>
            <div class="form-check mb-1 ms-1">
                <input class="form-check-input" type="checkbox" name="show_deleted" value="1" id="chkShowDel" <?= $showDeleted ? 'checked' : '' ?>>
                <label class="form-check-label small fw-semibold text-danger" for="chkShowDel">Show Deleted History</label>
            </div>
        <?php endif; ?>
        <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="fa-solid fa-filter me-1"></i>Filter</button>
        <a href="<?= e(url('admin/operations/index.php')) ?>" class="btn btn-sm btn-outline-secondary" title="Reset Filters"><i class="fa-solid fa-rotate-left"></i></a>
    </form>
    <?php if (has_permission('operations.manage')): ?>
        <button class="btn btn-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#opModal"><i class="fa-solid fa-plus me-1"></i>Submit Daily Operation</button>
    <?php endif; ?>
</div>

<div class="erp-panel">
    <div class="erp-panel-header">
        <h6>Daily Operations &amp; Trip History</h6>
        <span class="badge bg-light text-dark border"><?= count($operations) ?> record(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Ref / Date</th>
                    <th>Bus &amp; Trip</th>
                    <th>Crew</th>
                    <th class="text-end">Income (LKR)</th>
                    <th class="text-end">Expenses (LKR)</th>
                    <th class="text-end">Net Profit</th>
                    <th class="text-end">Banked</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($operations as $op):
                    $oid = (int)$op['id'];
                    $opExtras = $extraExpMap[$oid] ?? [];
                    $opAtts = $extraAttMap[$oid] ?? [];
                    $detailPayload = [
                        'ref'                 => $op['operation_ref'],
                        'date'                => format_date($op['operation_date']),
                        'bus'                 => $op['bus_code'] . ' – ' . $op['registration_no'],
                        'trip'                => $op['trip_number'],
                        'driver'              => $op['driver_name'] ?: '—',
                        'conductor'           => $op['conductor_name'] ?: '—',
                        'ticket_income_up'    => (float)($op['ticket_income_up'] ?? 0),
                        'ticket_income_down'  => (float)($op['ticket_income_down'] ?? 0),
                        'ticket_income'       => (float)$op['ticket_income'],
                        'other_income'        => (float)$op['other_income'],
                        'total_income'        => (float)$op['total_income'],
                        'fuel_expense'        => (float)$op['fuel_expense'],
                        'driver_expense'      => (float)$op['driver_expense'],
                        'conductor_expense'   => (float)$op['conductor_expense'],
                        'terminal_fee'        => (float)$op['terminal_fee'],
                        'maintenance_expense' => (float)$op['maintenance_expense'],
                        'runner_fee'          => (float)($op['runner_fee'] ?? 0),
                        'log_sheet_fee'       => (float)($op['log_sheet_fee'] ?? 0),
                        'foods_expense'       => (float)($op['foods_expense'] ?? 0),
                        'other_expense'       => (float)$op['other_expense'],
                        'extra_expenses'      => $opExtras,
                        'total_expense'       => (float)$op['total_expense'],
                        'net_profit'          => (float)$op['net_profit'],
                        'banked_amount'       => (float)$op['banked_amount'],
                        'cash_remaining'      => (float)$op['cash_remaining'],
                        'notes'               => (string)($op['notes'] ?? ''),
                        'income_sheet_url'    => !empty($op['income_sheet_path']) ? url($op['income_sheet_path']) : '',
                        'bank_slip_url'       => !empty($op['bank_slip_path']) ? url($op['bank_slip_path']) : '',
                        'exp_attach_url'      => !empty($op['expense_attachment_path']) ? url($op['expense_attachment_path']) : '',
                        'legacy_url'          => !empty($op['attachment_path']) ? url($op['attachment_path']) : '',
                        'extra_attachments'   => $opAtts,
                        'created_at'          => (string)($op['created_at'] ?? ''),
                        'created_by'          => (string)($op['created_by_name'] ?? '—'),
                        'last_modified_at'    => (string)($op['last_modified_at'] ?? ''),
                        'modified_by'         => (string)($op['modified_by_name'] ?? ''),
                        'last_modify_reason'  => (string)($op['last_modify_reason'] ?? ''),
                        'is_deleted'          => (int)($op['is_deleted'] ?? 0),
                        'deleted_at'          => (string)($op['deleted_at'] ?? ''),
                        'deleted_by'          => (string)($op['deleted_by_name'] ?? ''),
                        'delete_reason'       => (string)($op['delete_reason'] ?? ''),
                        'terminal_id'         => (string)($op['terminal_id'] ?? ''),
                        'audit_history'       => $auditMap[$oid] ?? [],
                    ];
                    $attCount = ($op['income_sheet_path'] ? 1 : 0) + ($op['bank_slip_path'] ? 1 : 0) + ($op['expense_attachment_path'] ? 1 : 0) + count($opAtts);
                    $isDel = !empty($op['is_deleted']);
                ?>
                    <tr class="<?= $isDel ? 'table-danger opacity-75' : '' ?>">
                        <td>
                            <div class="fw-bold"><?= e($op['operation_ref']) ?>
                                <?php if ($op['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?>
                                <?php if ($isDel): ?><span class="badge bg-danger">DELETED</span><?php endif; ?>
                            </div>
                            <div class="small fw-semibold text-primary"><i class="fa-regular fa-calendar me-1"></i>Op: <?= e(format_date($op['operation_date'])) ?></div>
                            <div class="text-muted" style="font-size:.69rem">Sub: <?= e($op['created_at'] ? date('d M Y, h:i A', strtotime((string)$op['created_at'])) : '—') ?></div>
                            <?php if (!empty($op['last_modified_at'])): ?>
                                <div class="text-warning-emphasis" style="font-size:.68rem"><i class="fa-solid fa-pen-to-square me-1"></i>Mod: <?= e(date('d M Y, h:i A', strtotime((string)$op['last_modified_at']))) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($op['bus_code']) ?> &bull; <?= e($op['trip_number']) ?></div>
                            <div class="small text-muted"><?= e($op['registration_no']) ?></div>
                        </td>
                        <td class="small">
                            <div>D: <?= e($op['driver_name'] ?: '—') ?></div>
                            <div>C: <?= e($op['conductor_name'] ?: '—') ?></div>
                        </td>
                        <td class="text-end tabular-nums text-success fw-semibold">
                            <?= e(format_money($op['total_income'])) ?>
                            <?php if ((float)($op['ticket_income_up'] ?? 0) > 0 || (float)($op['ticket_income_down'] ?? 0) > 0): ?>
                                <div class="text-muted fw-normal" style="font-size:.67rem">U: <?= e(number_format((float)$op['ticket_income_up'], 0)) ?> / D: <?= e(number_format((float)$op['ticket_income_down'], 0)) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end tabular-nums text-danger">
                            <?= e(format_money($op['total_expense'])) ?>
                            <?php if ($opExtras): ?>
                                <div class="small text-muted" style="font-size:.7rem">+<?= count($opExtras) ?> extra</div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end tabular-nums fw-bold <?= $op['net_profit']>=0?'text-primary':'text-danger' ?>"><?= e(format_money($op['net_profit'])) ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($op['banked_amount'])) ?></td>
                        <td>
                            <span class="badge bg-<?= $isDel ? 'danger' : ($op['status']==='approved'?'success':($op['status']==='rejected'?'danger':($op['status']==='submitted'?'warning text-dark':'secondary'))) ?>"><?= $isDel ? 'DELETED' : e(strtoupper($op['status'])) ?></span>
                        </td>
                        <td class="text-nowrap">
                            <div class="dropdown">
                                <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2" data-bs-toggle="dropdown" aria-expanded="false" title="Actions">
                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                    <li>
                                        <button type="button" class="dropdown-item small btn-op-detail"
                                            data-op='<?= e(json_encode($detailPayload, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'>
                                            <i class="fa-solid fa-eye text-primary me-2"></i>View Details &amp; History<?= $attCount > 0 ? ' (' . $attCount . ')' : '' ?>
                                        </button>
                                    </li>
                                    <?php if (!$isDel && has_permission('operations.manage')): ?>
                                        <li>
                                            <button type="button" class="dropdown-item small btn-op-edit"
                                                data-op='<?= e(json_encode(['id'=>$oid,'ref'=>$op['operation_ref'],'date'=>$op['operation_date'],'trip'=>$op['trip_number'],'ticket_income_up'=>(float)($op['ticket_income_up']??0),'ticket_income_down'=>(float)($op['ticket_income_down']??0),'ticket_income'=>(float)$op['ticket_income'],'other_income'=>(float)$op['other_income'],'fuel_expense'=>(float)$op['fuel_expense'],'driver_expense'=>(float)$op['driver_expense'],'conductor_expense'=>(float)$op['conductor_expense'],'terminal_fee'=>(float)$op['terminal_fee'],'maintenance_expense'=>(float)$op['maintenance_expense'],'runner_fee'=>(float)($op['runner_fee']??0),'log_sheet_fee'=>(float)($op['log_sheet_fee']??0),'foods_expense'=>(float)($op['foods_expense']??0),'other_expense'=>(float)$op['other_expense'],'banked_amount'=>(float)$op['banked_amount'],'notes'=>(string)($op['notes']??'')], JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'>
                                                <i class="fa-solid fa-pen text-warning me-2"></i>Edit / Modify (Admin Auth)
                                            </button>
                                        </li>
                                    <?php endif; ?>
                                    <?php if (!$isDel && has_permission('operations.approve') && in_array($op['status'], ['draft','submitted'], true)): ?>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <form method="post" class="m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="operation_id" value="<?= $oid ?>">
                                                <button name="action" value="approve" class="dropdown-item small text-success fw-semibold"><i class="fa-solid fa-check me-2"></i>Approve &amp; Sync</button>
                                            </form>
                                        </li>
                                        <li>
                                            <form method="post" class="m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="operation_id" value="<?= $oid ?>">
                                                <button name="action" value="reject" class="dropdown-item small text-danger"><i class="fa-solid fa-xmark me-2"></i>Reject</button>
                                            </form>
                                        </li>
                                    <?php endif; ?>
                                    <?php if (!$isDel && has_permission('operations.manage')): ?>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <button type="button" class="dropdown-item small text-danger fw-semibold btn-op-delete"
                                                data-id="<?= $oid ?>" data-ref="<?= e($op['operation_ref']) ?>" data-date="<?= e($op['operation_date']) ?>">
                                                <i class="fa-solid fa-trash me-2"></i>Delete (Admin Auth)
                                            </button>
                                        </li>
                                    <?php endif; ?>
                                    <?php if ($isDel && is_super_admin()): ?>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <button type="button" class="dropdown-item small text-success fw-semibold btn-op-restore"
                                                data-id="<?= $oid ?>" data-ref="<?= e($op['operation_ref']) ?>">
                                                <i class="fa-solid fa-rotate-left me-2"></i>Restore Record
                                            </button>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$operations): ?><tr><td colspan="9" class="text-center py-4 text-muted">No daily operations recorded yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Operation Modal -->
<div class="modal fade" id="opModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form method="post" enctype="multipart/form-data" class="modal-content" id="opForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="terminal_id" class="js-term-id" value="">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-clipboard-list text-primary me-2"></i>Submit Daily Operation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label small fw-semibold">Operation Date *</label><input type="date" name="operation_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Bus *</label><select name="bus_id" class="form-select" required><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Trip Number</label><input type="text" name="trip_number" class="form-control" value="Round Trip"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Route</label><select name="route_id" class="form-select"><option value="">— Select —</option><?php foreach ($routes as $rt): ?><option value="<?= (int)$rt['id'] ?>"><?= e($rt['route_name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Driver</label><select name="driver_id" class="form-select"><option value="">— Select —</option><?php foreach ($drivers as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['full_name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Conductor</label><select name="conductor_id" class="form-select"><option value="">— Select —</option><?php foreach ($conductors as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['full_name']) ?></option><?php endforeach; ?></select></div>

                    <!-- Income Section (Up + Down Ticket Income + Other Income) -->
                    <div class="col-12"><hr class="my-1"><div class="small fw-bold text-success text-uppercase"><i class="fa-solid fa-arrow-trend-up me-1"></i>Income (LKR)</div></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold"><i class="fa-solid fa-arrow-up text-success me-1"></i>Up Income</label><input type="text" name="ticket_income_up" id="opTickUp" class="form-control money-input op-inc" placeholder="0.00" value="0"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold"><i class="fa-solid fa-arrow-down text-primary me-1"></i>Down Income</label><input type="text" name="ticket_income_down" id="opTickDown" class="form-control money-input op-inc" placeholder="0.00" value="0"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Total Ticket Income</label><input type="text" name="ticket_income" id="opTickTotal" class="form-control money-input bg-light fw-bold text-success" placeholder="0.00" value="0" readonly></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Other Income</label><input type="text" name="other_income" class="form-control money-input op-inc" placeholder="0.00" value="0"></div>

                    <!-- Standard Operating Expenses (incl. Runner Fees, Log Sheet, Foods) -->
                    <div class="col-12"><hr class="my-1"><div class="small fw-bold text-danger text-uppercase"><i class="fa-solid fa-arrow-trend-down me-1"></i>Operating Expenses (LKR)</div></div>
                    <div class="col-12">
                        <div class="border rounded-3 p-3 bg-light">
                            <div class="small fw-bold text-warning text-uppercase mb-2"><i class="fa-solid fa-gas-pump me-1"></i>Fuel Fill Details (Auto-Synced to Fuel, Bank, Cheque &amp; Vendor Ledgers)</div>
                            <div class="row g-2">
                                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Fuel Type</label><select name="fuel_type" class="form-select form-select-sm"><option>Auto Diesel</option><option>Super Diesel</option><option>Petrol 92</option><option>Petrol 95</option><option>Other</option></select></div>
                                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Qty (Litres)</label><input type="number" step="0.01" min="0" name="fuel_litres" id="opFuelL" class="form-control form-control-sm" placeholder="e.g. 50.5"></div>
                                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Unit Price</label><input type="text" name="fuel_unit_price" id="opFuelP" class="form-control form-control-sm money-input" value="0"></div>
                                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Fuel Station</label><select name="fuel_vendor_id" class="form-select form-select-sm"><option value="">— Station —</option><?php foreach ($fuelVendors as $fv): ?><option value="<?= (int)$fv['id'] ?>"><?= e($fv['name']) ?></option><?php endforeach; ?></select></div>
                                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Payment Type</label><select name="fuel_payment_method" id="opFuelPayMethod" class="form-select form-select-sm"><option value="cash">Cash</option><option value="bank">Bank</option><option value="cheque">Cheque</option><option value="credit">Credit</option><option value="card">Card</option></select></div>
                                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Slip / Pump Photo</label><input type="file" name="fuel_slip" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf" capture="environment"></div>
                            </div>
                            <div class="row g-2 mt-2 d-none" id="opFuelChequeBox">
                                <div class="col-md-4"><label class="form-label small fw-bold text-primary mb-1">Cheque Number *</label><input type="text" name="fuel_cheque_number" class="form-control form-control-sm" placeholder="e.g. 458921"></div>
                                <div class="col-md-4"><label class="form-label small fw-bold text-primary mb-1">Cheque Due / Post-Date</label><input type="date" name="fuel_cheque_due_date" class="form-control form-control-sm"></div>
                                <div class="col-md-4"><label class="form-label small fw-bold text-primary mb-1">Bank / Branch</label><input type="text" name="fuel_cheque_bank_branch" class="form-control form-control-sm" placeholder="e.g. BOC – Dehiattakandiya"></div>
                            </div>
                            <div class="small text-muted mt-2" id="opFuelSyncHint"><i class="fa-solid fa-circle-info me-1 text-primary"></i>Cash syncs to <strong>Fuel Management</strong> &amp; <strong>Vendor Paid Ledger</strong>.</div>
                        </div>
                    </div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Fuel Expenses (Auto / Manual)</label><input type="text" name="fuel_expense" id="opFuelTotal" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Driver Expenses</label><input type="text" name="driver_expense" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Conductor Expenses</label><input type="text" name="conductor_expense" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Terminal Fees</label><input type="text" name="terminal_fee" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Maintenance</label><input type="text" name="maintenance_expense" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Runner Fees</label><input type="text" name="runner_fee" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Log Sheet</label><input type="text" name="log_sheet_fee" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Foods</label><input type="text" name="foods_expense" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Other Expenses</label><input type="text" name="other_expense" class="form-control money-input op-exp" value="0"></div>

                    <!-- Dynamic Additional Expenses (+ button) -->
                    <div class="col-12">
                        <div class="border rounded-3 p-3 bg-light">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-bold text-danger"><i class="fa-solid fa-plus-circle me-1"></i>Additional Expenses (Custom Name &amp; Amount)</span>
                                <button type="button" class="btn btn-sm btn-danger fw-bold" id="addExtraExpBtn">
                                    <i class="fa-solid fa-plus me-1"></i>Add Additional Expense
                                </button>
                            </div>
                            <div id="extraExpList" class="d-flex flex-column gap-2"></div>
                            <div class="small text-muted mt-1" id="extraExpHint">Example: click <strong>+ Add Additional Expense</strong> to add <em>Payment Donation</em> → <em>Rs. 500</em>.</div>
                        </div>
                    </div>

                    <!-- Banking & Status -->
                    <div class="col-12"><hr class="my-1"><div class="small fw-bold text-warning text-uppercase"><i class="fa-solid fa-building-columns me-1"></i>Bank Deposit Auto-Sync (Transfer Only)</div></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Banked Amount (LKR)</label><input type="text" name="banked_amount" class="form-control money-input" id="opBanked" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Bank Account (Auto-Synced)</label><select name="bank_account_id" class="form-select"><?php foreach ($bankAccounts as $ba): ?><option value="<?= (int)$ba['id'] ?>"><?= e($ba['bank_name'] . ' – ' . $ba['account_number']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-2"><label class="form-label small fw-semibold">Slip No.</label><input type="text" name="bank_slip_number" class="form-control" placeholder="Optional"></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Status</label><select name="status" class="form-select"><option value="submitted">Submit for Approval</option><option value="draft">Save as Draft</option></select></div>

                    <!-- Dedicated Attachments + Dynamic More Attachments (+ button) -->
                    <div class="col-12"><hr class="my-1"><div class="small fw-bold text-primary text-uppercase"><i class="fa-solid fa-paperclip me-1"></i>Sheets &amp; Proof Attachments</div></div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Bus Income Sheet</label>
                        <input type="file" name="income_sheet" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Bank Slip Attached</label>
                        <input type="file" name="bank_slip" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Expense Attachment</label>
                        <input type="file" name="expense_attachment" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf">
                    </div>

                    <div class="col-12">
                        <div class="border rounded-3 p-3 bg-light">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-bold text-primary"><i class="fa-solid fa-paperclip me-1"></i>More Attachments</span>
                                <button type="button" class="btn btn-sm btn-primary fw-bold" id="addExtraAttBtn">
                                    <i class="fa-solid fa-plus me-1"></i>Add Attachment
                                </button>
                            </div>
                            <div id="extraAttList" class="d-flex flex-column gap-2"></div>
                        </div>
                    </div>

                    <div class="col-12"><label class="form-label small fw-semibold">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>

                    <!-- Live Calculation Strip -->
                    <div class="col-12">
                        <div class="row g-2 text-center bg-light p-2 rounded border">
                            <div class="col-3"><div class="small text-muted">Total Income</div><strong class="text-success fs-6" id="calcInc">0.00</strong></div>
                            <div class="col-3"><div class="small text-muted">Total Expense</div><strong class="text-danger fs-6" id="calcExp">0.00</strong></div>
                            <div class="col-3"><div class="small text-muted">Net Profit</div><strong class="text-primary fs-6" id="calcProf">0.00</strong></div>
                            <div class="col-3"><div class="small text-muted">Cash Remaining</div><strong class="fs-6" id="calcCash">0.00</strong></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-bold px-4"><i class="fa-solid fa-floppy-disk me-1"></i>Save Daily Operation</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit / Modify Operation Modal (Admin Password Protected + Original Date Locked) -->
<div class="modal fade" id="opEditModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrf_field() ?><input type="hidden" name="action" value="edit_quick"><input type="hidden" name="operation_id" id="oeId"><input type="hidden" name="terminal_id" class="js-term-id" value="">
            <div class="modal-header bg-dark text-white"><h5 class="modal-title fw-bold"><i class="fa-solid fa-pen text-warning me-2"></i>Modify Daily Operation — <span id="oeRef"></span></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Operating Date <span class="badge bg-secondary ms-1" id="oeDateLockBadge">Locked</span></label>
                    <input type="date" name="operation_date" id="oeDate" class="form-control form-control-sm" readonly required>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="unlock_date" value="1" id="oeUnlockDate">
                        <label class="form-check-label" style="font-size:.7rem" for="oeUnlockDate">Change original operating date</label>
                    </div>
                </div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Trip Number</label><input type="text" name="trip_number" id="oeTrip" class="form-control form-control-sm"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Banked Amount</label><input type="text" name="banked_amount" id="oeBanked" class="form-control form-control-sm money-input"></div>
                <div class="col-md-3"><label class="form-label small fw-semibold"><i class="fa-solid fa-arrow-up text-success me-1"></i>Up Income</label><input type="text" name="ticket_income_up" id="oeTickUp" class="form-control form-control-sm money-input oe-tick-part"></div>
                <div class="col-md-3"><label class="form-label small fw-semibold"><i class="fa-solid fa-arrow-down text-primary me-1"></i>Down Income</label><input type="text" name="ticket_income_down" id="oeTickDown" class="form-control form-control-sm money-input oe-tick-part"></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Total Ticket Inc.</label><input type="text" name="ticket_income" id="oeTick" class="form-control form-control-sm money-input bg-light fw-bold text-success" readonly></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Other Income</label><input type="text" name="other_income" id="oeOinc" class="form-control form-control-sm money-input"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Fuel</label><input type="text" name="fuel_expense" id="oeFuel" class="form-control form-control-sm money-input"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Driver Exp.</label><input type="text" name="driver_expense" id="oeDrv" class="form-control form-control-sm money-input"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Conductor Exp.</label><input type="text" name="conductor_expense" id="oeCond" class="form-control form-control-sm money-input"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Terminal Fee</label><input type="text" name="terminal_fee" id="oeTerm" class="form-control form-control-sm money-input"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Maintenance</label><input type="text" name="maintenance_expense" id="oeMaint" class="form-control form-control-sm money-input"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Runner Fees</label><input type="text" name="runner_fee" id="oeRun" class="form-control form-control-sm money-input"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Log Sheet</label><input type="text" name="log_sheet_fee" id="oeLog" class="form-control form-control-sm money-input"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Foods</label><input type="text" name="foods_expense" id="oeFood" class="form-control form-control-sm money-input"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Other Exp.</label><input type="text" name="other_expense" id="oeOth" class="form-control form-control-sm money-input"></div>
                <div class="col-12"><label class="form-label small fw-semibold">Notes</label><textarea name="notes" id="oeNotes" class="form-control form-control-sm" rows="2"></textarea></div>
                <div class="col-12"><hr class="my-1"><div class="alert alert-warning py-2 px-3 small mb-2"><i class="fa-solid fa-shield-halved me-1"></i><strong>Administrator Authorization Required:</strong> Modifying this record is audited with before/after values.</div></div>
                <div class="col-md-6"><label class="form-label small fw-bold text-danger">Reason for Modification *</label><input type="text" name="modify_reason" id="oeReason" class="form-control form-control-sm" required placeholder="e.g. Corrected fuel bill amount"></div>
                <div class="col-md-6"><label class="form-label small fw-bold text-danger">Administrator Password *</label><input type="password" name="admin_password" class="form-control form-control-sm" required placeholder="Enter admin password to authorize"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold"><i class="fa-solid fa-lock me-1"></i>Authorize &amp; Update</button></div>
        </form>
    </div>
</div>

<!-- Secure Soft-Delete Confirmation Modal -->
<div class="modal fade" id="opDeleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="operation_id" id="odId"><input type="hidden" name="terminal_id" class="js-term-id" value="">
            <div class="modal-header bg-danger text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-triangle-exclamation me-2"></i>Delete Daily Operation — <span id="odRef"></span></h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="fw-semibold mb-2">Are you sure you want to delete this Daily Operations record? This action requires administrator authorization.</p>
                <p class="small text-muted mb-3">Operating Date: <strong id="odDate"></strong>. The record will be soft-deleted so its full audit trail remains reviewable by Super Admin, while linked cash/deposit/advance/fuel sync entries are reversed.</p>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-danger">Reason for Deletion *</label>
                    <input type="text" name="delete_reason" class="form-control" required placeholder="e.g. Duplicate entry / wrong bus selected">
                </div>
                <div class="mb-1">
                    <label class="form-label small fw-bold text-danger">Administrator Password *</label>
                    <input type="password" name="admin_password" class="form-control" required placeholder="Enter authorized administrator password">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger fw-bold"><i class="fa-solid fa-trash me-1"></i>Authorize &amp; Delete</button>
            </div>
        </form>
    </div>
</div>

<!-- Restore Soft-Deleted Operation Modal (Super Admin) -->
<div class="modal fade" id="opRestoreModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="operation_id" id="orId"><input type="hidden" name="terminal_id" class="js-term-id" value="">
            <div class="modal-header bg-success text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-rotate-left me-2"></i>Restore Daily Operation — <span id="orRef"></span></h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label small fw-bold">Reason for Restore</label><input type="text" name="modify_reason" class="form-control" value="Restored after review"></div>
                <div class="mb-1"><label class="form-label small fw-bold">Administrator Password *</label><input type="password" name="admin_password" class="form-control" required placeholder="Enter Super Admin password"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success fw-bold">Authorize &amp; Restore</button>
            </div>
        </form>
    </div>
</div>

<!-- View Operation Details & Attachments Modal -->
<div class="modal fade" id="opDetailModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold" id="opDetTitle">Operation Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="opDetBody"></div>
        </div>
    </div>
</div>

<?php
$openNewJs = $autoOpenNew ? "document.addEventListener('DOMContentLoaded', () => { new bootstrap.Modal(document.getElementById('opModal')).show(); });" : '';
$extraScripts = <<<HTML
<script>
function recalcOp(){
    const up = JCCMoney.parse(document.getElementById('opTickUp')?.value || 0);
    const dn = JCCMoney.parse(document.getElementById('opTickDown')?.value || 0);
    const tickTotEl = document.getElementById('opTickTotal');
    if (tickTotEl) tickTotEl.value = JCCMoney.formatFixed(up + dn);
    let inc = 0, exp = 0;
    document.querySelectorAll('.op-inc').forEach(i => inc += JCCMoney.parse(i.value));
    document.querySelectorAll('.op-exp').forEach(i => exp += JCCMoney.parse(i.value));
    document.querySelectorAll('.extra-exp-amt').forEach(i => exp += JCCMoney.parse(i.value));
    const banked = JCCMoney.parse(document.getElementById('opBanked')?.value || 0);
    document.getElementById('calcInc').textContent = JCCMoney.formatFixed(inc);
    document.getElementById('calcExp').textContent = JCCMoney.formatFixed(exp);
    document.getElementById('calcProf').textContent = JCCMoney.formatFixed(inc - exp);
    document.getElementById('calcCash').textContent = JCCMoney.formatFixed(inc - exp - banked);
}
function recalcEditTicket(){
    const up = JCCMoney.parse(document.getElementById('oeTickUp')?.value || 0);
    const dn = JCCMoney.parse(document.getElementById('oeTickDown')?.value || 0);
    const tEl = document.getElementById('oeTick');
    if (tEl) tEl.value = JCCMoney.formatFixed(up + dn);
}
document.getElementById('opTickUp')?.addEventListener('input', recalcOp);
document.getElementById('opTickDown')?.addEventListener('input', recalcOp);
document.getElementById('oeTickUp')?.addEventListener('input', recalcEditTicket);
document.getElementById('oeTickDown')?.addEventListener('input', recalcEditTicket);
document.addEventListener('money:change', () => { recalcOp(); recalcEditTicket(); });

// Auto-calc Fuel Expenses from Litres x Unit Price
function recalcOpFuel() {
    const l = parseFloat(document.getElementById('opFuelL')?.value || 0);
    const p = JCCMoney.parse(document.getElementById('opFuelP')?.value || 0);
    if (l > 0 && p > 0) {
        document.getElementById('opFuelTotal').value = JCCMoney.formatFixed(l * p);
        recalcOp();
    }
}
document.getElementById('opFuelL')?.addEventListener('input', recalcOpFuel);
document.getElementById('opFuelP')?.addEventListener('input', recalcOpFuel);

// Show conditional Cheque fields & sync target hint for Fuel Payment Type
document.getElementById('opFuelPayMethod')?.addEventListener('change', function () {
    const m = this.value;
    const chqBox = document.getElementById('opFuelChequeBox');
    const hint = document.getElementById('opFuelSyncHint');
    if (chqBox) chqBox.classList.toggle('d-none', m !== 'cheque');
    const msgs = {
        cash:   'Cash syncs to <strong>Fuel Management</strong> &amp; <strong>Vendor Paid Ledger</strong>.',
        bank:   'Bank transfer syncs to <strong>Fuel Management</strong>, <strong>Bank Ledger (Outflow)</strong> &amp; <strong>Vendor Paid Ledger</strong>.',
        card:   'Card payment syncs to <strong>Fuel Management</strong>, <strong>Bank Ledger (Outflow)</strong> &amp; <strong>Vendor Paid Ledger</strong>.',
        cheque: 'Cheque syncs to <strong>Fuel Management</strong>, <strong>Cheque Payment Manager (1–31 Grid)</strong> &amp; <strong>Vendor Pending Cheques</strong>.',
        credit: 'Credit syncs to <strong>Fuel Management</strong> &amp; <strong>Vendor Credit / Payable Due Ledger</strong>.',
    };
    if (hint) hint.innerHTML = '<i class="fa-solid fa-circle-info me-1 text-primary"></i>' + (msgs[m] || msgs.cash);
});

// + Add Additional Expense row
document.getElementById('addExtraExpBtn')?.addEventListener('click', function () {
    const list = document.getElementById('extraExpList');
    const row = document.createElement('div');
    row.className = 'row g-2 align-items-center extra-exp-row';
    row.innerHTML =
        '<div class="col-md-7"><input type="text" name="extra_exp_name[]" class="form-control form-control-sm" placeholder="Expense name (e.g. Payment Donation)" required></div>' +
        '<div class="col-md-4"><input type="text" name="extra_exp_amount[]" class="form-control form-control-sm money-input extra-exp-amt" placeholder="Amount (LKR)" value="0" inputmode="decimal"></div>' +
        '<div class="col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger btn-rm-row" title="Remove"><i class="fa-solid fa-xmark"></i></button></div>';
    list.appendChild(row);
    const amtInput = row.querySelector('.extra-exp-amt');
    if (window.JCCMoney && typeof JCCMoney.bind === 'function') {
        JCCMoney.bind(amtInput);
    }
    amtInput.addEventListener('input', recalcOp);
    row.querySelector('.btn-rm-row').addEventListener('click', function () {
        row.remove();
        recalcOp();
    });
    row.querySelector('input[name="extra_exp_name[]"]').focus();
});

// + Add More Attachment row
document.getElementById('addExtraAttBtn')?.addEventListener('click', function () {
    const list = document.getElementById('extraAttList');
    const row = document.createElement('div');
    row.className = 'row g-2 align-items-center extra-att-row';
    row.innerHTML =
        '<div class="col-md-5"><input type="text" name="extra_att_label[]" class="form-control form-control-sm" placeholder="Document name (e.g. Donation Receipt)"></div>' +
        '<div class="col-md-6"><input type="file" name="extra_att_files[]" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf" required></div>' +
        '<div class="col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger btn-rm-row" title="Remove"><i class="fa-solid fa-xmark"></i></button></div>';
    list.appendChild(row);
    row.querySelector('.btn-rm-row').addEventListener('click', function () { row.remove(); });
});

// View Details Modal
const fmtLkr = v => 'LKR ' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const esc = s => String(s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
document.querySelectorAll('.btn-op-detail').forEach(btn => {
    btn.addEventListener('click', () => {
        const d = JSON.parse(btn.dataset.op);
        document.getElementById('opDetTitle').textContent = d.ref + ' — ' + d.bus + ' (' + d.trip + ')';
        const rows = [
            ['Fuel Expenses', d.fuel_expense],
            ['Driver Expenses', d.driver_expense],
            ['Conductor Expenses', d.conductor_expense],
            ['Terminal Fees', d.terminal_fee],
            ['Maintenance', d.maintenance_expense],
            ['Runner Fees', d.runner_fee],
            ['Log Sheet', d.log_sheet_fee],
            ['Foods', d.foods_expense],
            ['Other Expenses', d.other_expense],
        ].filter(x => x[1] > 0);
        (d.extra_expenses || []).forEach(ex => rows.push(['Additional: ' + ex.description, Number(ex.amount)]));

        const atts = [];
        if (d.income_sheet_url) atts.push(['Bus Income Sheet', d.income_sheet_url]);
        if (d.bank_slip_url) atts.push(['Bank Slip', d.bank_slip_url]);
        if (d.exp_attach_url) atts.push(['Expense Attachment', d.exp_attach_url]);
        if (d.legacy_url && !d.income_sheet_url && !d.bank_slip_url && !d.exp_attach_url) atts.push(['Attachment', d.legacy_url]);
        (d.extra_attachments || []).forEach(a => atts.push([a.label || 'Attachment', a.url]));

        const auditHtml = (d.audit_history && d.audit_history.length)
            ? '<h6 class="small fw-bold text-uppercase text-secondary mt-4 mb-2"><i class="fa-solid fa-clock-rotate-left me-1"></i>Audit Trail &amp; Change History (' + d.audit_history.length + ')</h6>' +
              '<div class="table-responsive"><table class="table table-sm table-bordered small mb-0"><thead class="table-light"><tr><th>When</th><th>Action</th><th>Actor / Authorized By</th><th>Reason &amp; Terminal</th></tr></thead><tbody>' +
              d.audit_history.map(ah =>
                  '<tr><td class="text-nowrap">' + esc(ah.created_at) + '</td>' +
                  '<td><span class="badge bg-dark text-uppercase">' + esc(ah.action) + '</span></td>' +
                  '<td>' + esc(ah.actor_name) + (ah.authorized_by_name && ah.authorized_by_name !== ah.actor_name ? '<br><span class="text-success">Auth: ' + esc(ah.authorized_by_name) + '</span>' : '') + '</td>' +
                  '<td>' + esc(ah.reason || '—') + '<br><span class="text-muted" style="font-size:.68rem">Term: ' + esc(ah.terminal_id || '—') + '</span></td></tr>'
              ).join('') + '</tbody></table></div>'
            : '';

        const delBanner = d.is_deleted
            ? '<div class="alert alert-danger py-2 small mb-3"><strong>SOFT-DELETED:</strong> ' + esc(d.deleted_at) + ' by ' + esc(d.deleted_by || 'Admin') + ' — Reason: ' + esc(d.delete_reason || '—') + '</div>'
            : '';

        document.getElementById('opDetBody').innerHTML =
            delBanner +
            '<div class="border rounded p-2 mb-3 bg-light small"><div class="row g-2">' +
                '<div class="col-md-4"><strong>Operating Date:</strong><br><span class="text-primary fw-bold">' + esc(d.date) + '</span></div>' +
                '<div class="col-md-4"><strong>Created Date &amp; Time:</strong><br>' + esc(d.created_at || '—') + ' <span class="text-muted">(' + esc(d.created_by || '—') + ')</span></div>' +
                '<div class="col-md-4"><strong>Last Modified:</strong><br>' + esc(d.last_modified_at || 'Never') + (d.modified_by ? ' <span class="text-muted">(' + esc(d.modified_by) + ')</span>' : '') + '</div>' +
                (d.terminal_id ? '<div class="col-12 text-muted" style="font-size:.72rem">Terminal ID: <code>' + esc(d.terminal_id) + '</code></div>' : '') +
            '</div></div>' +
            '<div class="row g-2 small mb-3">' +
                '<div class="col-6"><strong>Crew:</strong> D: ' + esc(d.driver) + ' / C: ' + esc(d.conductor) + '</div>' +
                '<div class="col-md-6"><strong>Total Income:</strong> <strong class="text-success">' + fmtLkr(d.total_income) + '</strong><div class="text-muted" style="font-size:.75rem">Up: <strong>' + fmtLkr(d.ticket_income_up) + '</strong> &bull; Down: <strong>' + fmtLkr(d.ticket_income_down) + '</strong> &bull; Ticket: ' + fmtLkr(d.ticket_income) + ' &bull; Other: ' + fmtLkr(d.other_income) + '</div></div>' +
            '</div>' +
            '<h6 class="small fw-bold text-uppercase text-danger mb-2">Expense Breakdown</h6>' +
            '<table class="table table-sm table-bordered mb-3"><tbody>' +
                (rows.length ? rows.map(([l,a]) => '<tr><td>' + esc(l) + '</td><td class="text-end tabular-nums fw-semibold">' + fmtLkr(a) + '</td></tr>').join('') : '<tr><td colspan="2" class="text-muted text-center">No expenses</td></tr>') +
                '<tr class="table-light fw-bold"><td>Total Expenses</td><td class="text-end text-danger">' + fmtLkr(d.total_expense) + '</td></tr>' +
                '<tr class="table-light fw-bold"><td>Net Profit</td><td class="text-end text-primary">' + fmtLkr(d.net_profit) + '</td></tr>' +
                '<tr class="table-light"><td>Banked / Cash Remaining</td><td class="text-end">' + fmtLkr(d.banked_amount) + ' / <strong>' + fmtLkr(d.cash_remaining) + '</strong></td></tr>' +
            '</tbody></table>' +
            (d.notes ? '<div class="small mb-3"><strong>Notes:</strong> ' + esc(d.notes) + '</div>' : '') +
            '<h6 class="small fw-bold text-uppercase text-primary mb-2">Attached Sheets &amp; Receipts (' + atts.length + ')</h6>' +
            (atts.length ? '<div class="d-flex flex-wrap gap-2">' + atts.map(([l,u]) =>
                '<a href="' + esc(u) + '" target="_blank" class="btn btn-sm btn-outline-dark"><i class="fa-solid fa-paperclip me-1"></i>' + esc(l) + '</a>'
            ).join('') + '</div>' : '<div class="small text-muted">No attachments uploaded.</div>') +
            auditHtml;
        new bootstrap.Modal(document.getElementById('opDetailModal')).show();
    });
});
document.querySelectorAll('.btn-op-edit').forEach(btn => btn.addEventListener('click', () => {
    const o = JSON.parse(btn.dataset.op);
    const fm = v => Number(v||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
    document.getElementById('oeId').value = o.id;
    document.getElementById('oeRef').textContent = o.ref;
    document.getElementById('oeDate').value = o.date;
    document.getElementById('oeTrip').value = o.trip;
    document.getElementById('oeBanked').value = fm(o.banked_amount);
    const legUp = (Number(o.ticket_income_up || 0) === 0 && Number(o.ticket_income_down || 0) === 0 && Number(o.ticket_income || 0) > 0) ? Number(o.ticket_income) : Number(o.ticket_income_up || 0);
    const legDn = Number(o.ticket_income_down || 0);
    document.getElementById('oeTickUp').value = fm(legUp);
    document.getElementById('oeTickDown').value = fm(legDn);
    document.getElementById('oeTick').value = fm(legUp + legDn);
    document.getElementById('oeOinc').value = fm(o.other_income);
    document.getElementById('oeFuel').value = fm(o.fuel_expense);
    document.getElementById('oeDrv').value = fm(o.driver_expense);
    document.getElementById('oeCond').value = fm(o.conductor_expense);
    document.getElementById('oeTerm').value = fm(o.terminal_fee);
    document.getElementById('oeMaint').value = fm(o.maintenance_expense);
    document.getElementById('oeRun').value = fm(o.runner_fee);
    document.getElementById('oeLog').value = fm(o.log_sheet_fee);
    document.getElementById('oeFood').value = fm(o.foods_expense);
    document.getElementById('oeOth').value = fm(o.other_expense);
    document.getElementById('oeNotes').value = o.notes || '';
    document.getElementById('oeReason').value = '';
    const ulk = document.getElementById('oeUnlockDate');
    const dtEl = document.getElementById('oeDate');
    if (ulk && dtEl) { ulk.checked = false; dtEl.readOnly = true; }
    new bootstrap.Modal(document.getElementById('opEditModal')).show();
}));

// Lock/Unlock original operating date inside Edit modal
document.getElementById('oeUnlockDate')?.addEventListener('change', e => {
    const dtEl = document.getElementById('oeDate');
    const bdg = document.getElementById('oeDateLockBadge');
    dtEl.readOnly = !e.target.checked;
    if (bdg) { bdg.textContent = e.target.checked ? 'Unlocked' : 'Locked'; bdg.className = 'badge ms-1 ' + (e.target.checked ? 'bg-warning text-dark' : 'bg-secondary'); }
});

// Delete modal trigger
document.querySelectorAll('.btn-op-delete').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('odId').value = btn.dataset.id;
    document.getElementById('odRef').textContent = btn.dataset.ref;
    document.getElementById('odDate').textContent = btn.dataset.date;
    new bootstrap.Modal(document.getElementById('opDeleteModal')).show();
}));

// Restore modal trigger
document.querySelectorAll('.btn-op-restore').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('orId').value = btn.dataset.id;
    document.getElementById('orRef').textContent = btn.dataset.ref;
    new bootstrap.Modal(document.getElementById('opRestoreModal')).show();
}));

// Stable per-device Terminal ID persisted in localStorage
(function(){
    try {
        let tid = localStorage.getItem('jcc_terminal_id');
        if (!tid) { tid = 'TERM-' + Math.random().toString(36).slice(2, 10).toUpperCase(); localStorage.setItem('jcc_terminal_id', tid); }
        document.querySelectorAll('.js-term-id').forEach(el => el.value = tid);
    } catch (e) {}
})();
{$openNewJs}
</script>
HTML;
require dirname(__DIR__) . '/includes/footer.php';
?>
