<?php
/**
 * JCC.LK - Upgraded Fleet Tyre Management & Dag (Retread / Re-cap) Registry
 * Includes: Date & LKR validations, searchable Vendor + inline Quick-Add + previous bills lookup,
 * optional Expense / Cash Book / Supplier Payable sync (anti-double-counting),
 * multi-attachments (preview + remove), and full Dag / Retread lifespan history under same Tyre ID.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('maintenance.manage');

$pageTitle = 'Tyre Management & Dag (Retread)';
$pdo = db();
$buses = BusModel::allBuses(false);
$vendors = db()->query('SELECT * FROM vendors WHERE is_active = 1 ORDER BY name ASC')->fetchAll();

// ==================== AJAX HELPER ENDPOINTS ====================
$ajaxAction = $_GET['ajax'] ?? $_POST['ajax'] ?? '';
if ($ajaxAction === 'quick_add_vendor' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf(is_string($csrf) ? $csrf : '')) {
        json_response(['ok' => false, 'error' => 'Invalid CSRF token.'], 419);
    }
    try {
        $vName = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 160);
        if ($vName === '') {
            json_response(['ok' => false, 'error' => 'Vendor name is required.'], 422);
        }
        $vType = array_key_exists((string)($_POST['vendor_type'] ?? ''), VendorModel::TYPES) ? (string)$_POST['vendor_type'] : 'spare_parts';
        $vPhone = mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 40) ?: null;
        $chk = db()->prepare('SELECT id, name, vendor_code FROM vendors WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $chk->execute([$vName]);
        $ex = $chk->fetch();
        if ($ex) {
            json_response(['ok' => true, 'vendor' => $ex, 'existing' => true]);
        }
        $code = 'VND-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        db()->prepare('INSERT INTO vendors (vendor_code, name, vendor_type, phone, is_active, created_by) VALUES (?,?,?,?,1,?)')
            ->execute([$code, $vName, $vType, $vPhone, current_user()['id'] ?? null]);
        $vid = (int)db()->lastInsertId();
        audit_log('quick_add_vendor', 'vendors', $vid, null, ['name' => $vName, 'type' => $vType]);
        json_response(['ok' => true, 'vendor' => ['id' => $vid, 'name' => $vName, 'vendor_code' => $code]]);
    } catch (Throwable $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    }
}

if ($ajaxAction === 'vendor_history' && !empty($_GET['vendor_id'])) {
    $vid = (int)$_GET['vendor_id'];
    $vq = db()->prepare('SELECT name FROM vendors WHERE id=? LIMIT 1');
    $vq->execute([$vid]);
    $vName = (string)($vq->fetchColumn() ?: '');
    $tStmt = db()->prepare('SELECT tyre_code, brand, position, cost, purchase_date, payment_status, payment_ref FROM tyre_records WHERE vendor_id=? ORDER BY id DESC LIMIT 10');
    $tStmt->execute([$vid]);
    $dStmt = db()->prepare('SELECT d.dag_number, d.dag_cost, d.handover_date, d.payment_status, d.payment_ref, t.tyre_code FROM tyre_dag_history d JOIN tyre_records t ON t.id=d.tyre_id WHERE d.vendor_id=? ORDER BY d.id DESC LIMIT 10');
    $dStmt->execute([$vid]);
    $eStmt = db()->prepare('SELECT expense_ref, expense_date, description, amount, payment_method FROM expenses WHERE LOWER(COALESCE(vendor,""))=LOWER(?) ORDER BY id DESC LIMIT 8');
    $eStmt->execute([$vName]);
    json_response([
        'ok'       => true,
        'vendor'   => $vName,
        'tyres'    => $tStmt->fetchAll(),
        'dags'     => $dStmt->fetchAll(),
        'expenses' => $eStmt->fetchAll(),
    ]);
}

/**
 * Helper: handle multi-file upload from $_FILES['attachments'].
 */
function upload_tyre_attachments(PDO $pdo, int $tyreId, array $labels): int
{
    if (empty($_FILES['attachments']['name']) || !is_array($_FILES['attachments']['name'])) {
        return 0;
    }
    $count = 0;
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    $allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    $dir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'tyres';
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    foreach ($_FILES['attachments']['name'] as $i => $orig) {
        if (empty($orig) || ($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        if ((int)$_FILES['attachments']['error'][$i] !== UPLOAD_ERR_OK) continue;
        if ((int)$_FILES['attachments']['size'][$i] > MAX_UPLOAD_BYTES) throw new RuntimeException('Attachment exceeds 5 MB limit.');
        $ext = strtolower(pathinfo((string)$orig, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) throw new RuntimeException('Allowed attachment types: jpg, jpeg, png, webp, pdf.');
        $tmp = (string)$_FILES['attachments']['tmp_name'][$i];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        if (!in_array($finfo->file($tmp) ?: '', $allowedMime, true)) throw new RuntimeException('Invalid attachment file content.');
        $fname = 'tyre_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (move_uploaded_file($tmp, $dir . DIRECTORY_SEPARATOR . $fname)) {
            $lbl = mb_substr(trim((string)($labels[$i] ?? '')), 0, 120) ?: pathinfo((string)$orig, PATHINFO_FILENAME);
            $pdo->prepare('INSERT INTO tyre_attachments (tyre_id, label, file_path) VALUES (?,?,?)')
                ->execute([$tyreId, $lbl, 'uploads/tyres/' . $fname]);
            $count++;
        }
    }
    return $count;
}

/**
 * Helper: resolve Tyres expense category ID.
 */
function tyre_expense_category_id(): int
{
    $id = db()->query("SELECT id FROM expense_categories WHERE slug='tyres' LIMIT 1")->fetchColumn();
    if ($id) return (int)$id;
    $id = db()->query("SELECT id FROM expense_categories ORDER BY id ASC LIMIT 1")->fetchColumn();
    return (int)$id;
}

// ==================== POST HANDLERS ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'save_tyre';
    $pdo = db();
    try {
        // Delete single attachment
        if ($action === 'delete_attachment') {
            $attId = (int)($_POST['attachment_id'] ?? 0);
            $st = $pdo->prepare('SELECT * FROM tyre_attachments WHERE id=? LIMIT 1');
            $st->execute([$attId]);
            $att = $st->fetch();
            if ($att) {
                $full = ROOT_PATH . '/' . ltrim($att['file_path'], '/');
                if (is_file($full)) @unlink($full);
                $pdo->prepare('DELETE FROM tyre_attachments WHERE id=?')->execute([$attId]);
                audit_log('delete_tyre_attachment', 'tyre_records', (int)$att['tyre_id'], $att, null);
                set_flash('success', 'Attachment removed.');
            }
            redirect('admin/maintenance/tyres.php');
        }

        // Delete Tyre Record
        if ($action === 'delete_tyre') {
            $tid = (int)($_POST['tyre_id'] ?? 0);
            $st = $pdo->prepare('SELECT * FROM tyre_records WHERE id=? LIMIT 1');
            $st->execute([$tid]);
            $cur = $st->fetch();
            if ($cur) {
                if (!empty($cur['synced_to_expenses']) && !is_super_admin()) {
                    throw new RuntimeException('Only Super Admin can delete tyres synced to Expense Management.');
                }
                if (!empty($cur['expense_id'])) {
                    $pdo->prepare("DELETE FROM cash_transactions WHERE source_module='expenses' AND source_id=?")->execute([(int)$cur['expense_id']]);
                    $pdo->prepare('DELETE FROM expenses WHERE id=?')->execute([(int)$cur['expense_id']]);
                }
                if (!empty($cur['payable_id'])) {
                    $pdo->prepare('DELETE FROM supplier_payables WHERE id=?')->execute([(int)$cur['payable_id']]);
                }
                $pdo->prepare('DELETE FROM tyre_records WHERE id=?')->execute([$tid]);
                audit_log('delete_tyre', 'tyre_records', $tid, $cur, null);
                set_flash('success', "Tyre record {$cur['tyre_code']} deleted.");
            }
            redirect('admin/maintenance/tyres.php');
        }

        // Save / Update Tyre Record
        if ($action === 'save_tyre') {
            $tid = !empty($_POST['tyre_id']) ? (int)$_POST['tyre_id'] : 0;
            $code = trim($_POST['tyre_code'] ?? '') ?: generate_ref('TYR');
            $busId = (int)($_POST['bus_id'] ?? 0);
            $rawTyreType = (string)($_POST['tyre_type'] ?? 'new');
            $tyreType = in_array($rawTyreType, ['new', 'dag'], true) ? $rawTyreType : 'new';
            $position = mb_substr(trim($_POST['position'] ?? ''), 0, 60);
            $brand = mb_substr(trim($_POST['brand'] ?? ''), 0, 100);
            $serial = mb_substr(trim($_POST['serial_number'] ?? ''), 0, 80) ?: null;
            $cost = parse_money($_POST['cost'] ?? 0);
            if ($cost <= 0) throw new RuntimeException('Tyre Price / Cost must be greater than LKR 0.00.');
            if ($position === '' || $brand === '') throw new RuntimeException('Position and Brand are required.');

            $purchaseDate = trim($_POST['purchase_date'] ?? '') ?: null;
            $installDate  = trim($_POST['installation_date'] ?? '') ?: null;
            $overdueDate  = trim($_POST['overdue_date'] ?? '') ?: null;
            $handoverDate = trim($_POST['handover_date'] ?? '') ?: null;
            $receivedDate = trim($_POST['received_date'] ?? '') ?: null;
            $removalDate  = trim($_POST['removal_date'] ?? '') ?: null;

            // Logical date validations
            if ($purchaseDate && $installDate && $installDate < $purchaseDate) {
                throw new RuntimeException('Install Date cannot be earlier than Purchase Date.');
            }
            if ($handoverDate && $receivedDate && $receivedDate < $handoverDate) {
                throw new RuntimeException('Received Date cannot be earlier than Handover / Issued Date.');
            }

            $vendorId = !empty($_POST['vendor_id']) ? (int)$_POST['vendor_id'] : null;
            $vendorName = null;
            if ($vendorId) {
                $vq = $pdo->prepare('SELECT name FROM vendors WHERE id=? LIMIT 1');
                $vq->execute([$vendorId]);
                $vendorName = $vq->fetchColumn() ?: null;
            }

            $rawPayM = (string)($_POST['payment_method'] ?? 'cash');
            $payMethod = in_array($rawPayM, ['cash','bank','cheque','credit','card'], true) ? $rawPayM : 'cash';
            $payRef = mb_substr(trim($_POST['payment_ref'] ?? ''), 0, 80) ?: null;
            $paidAmtRaw = trim((string)($_POST['paid_amount'] ?? ''));
            $paidAmt = $paidAmtRaw === '' ? ($payMethod === 'credit' ? 0.0 : $cost) : max(0.0, parse_money($paidAmtRaw));
            $paidAmt = min($paidAmt, $cost);
            $payStatus = $paidAmt >= $cost - 0.009 ? 'paid' : ($paidAmt > 0 ? 'partial' : 'unpaid');
            $rawCond = (string)($_POST['condition_status'] ?? 'new');
            $cond = in_array($rawCond, ['new','good','fair','worn','replaced','scrapped'], true) ? $rawCond : 'new';
            $mileage = max(0.0, (float)($_POST['mileage_km'] ?? 0));
            $notes = trim($_POST['notes'] ?? '') ?: null;
            $syncExp = !empty($_POST['sync_to_expenses']) ? 1 : 0;

            $pdo->beginTransaction();
            try {
                if ($tid > 0) {
                    $curStmt = $pdo->prepare('SELECT * FROM tyre_records WHERE id=? LIMIT 1');
                    $curStmt->execute([$tid]);
                    $cur = $curStmt->fetch();
                    if (!$cur) throw new RuntimeException('Tyre record not found.');
                    $pdo->prepare(
                        'UPDATE tyre_records SET tyre_type=?, bus_id=?, vendor_id=?, vendor_name=?, position=?, brand=?, serial_number=?,
                         purchase_date=?, cost=?, payment_method=?, payment_ref=?, paid_amount=?, payment_status=?,
                         installation_date=?, overdue_date=?, handover_date=?, received_date=?, removal_date=?,
                         mileage_km=?, condition_status=?, notes=? WHERE id=?'
                    )->execute([
                        $tyreType, $busId, $vendorId, $vendorName, $position, $brand, $serial,
                        $purchaseDate, $cost, $payMethod, $payRef, $paidAmt, $payStatus,
                        $installDate, $overdueDate, $handoverDate, $receivedDate, $removalDate,
                        $mileage, $cond, $notes, $tid,
                    ]);
                    $code = $cur['tyre_code'];
                    $expenseId = $cur['expense_id'] ? (int)$cur['expense_id'] : null;
                    $payableId = $cur['payable_id'] ? (int)$cur['payable_id'] : null;
                    $alreadySynced = (int)$cur['synced_to_expenses'];
                } else {
                    $pdo->prepare(
                        'INSERT INTO tyre_records
                         (tyre_code, tyre_type, bus_id, vendor_id, vendor_name, position, brand, serial_number,
                          purchase_date, cost, payment_method, payment_ref, paid_amount, payment_status,
                          installation_date, overdue_date, handover_date, received_date, removal_date,
                          mileage_km, condition_status, notes, synced_to_expenses)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)'
                    )->execute([
                        $code, $tyreType, $busId, $vendorId, $vendorName, $position, $brand, $serial,
                        $purchaseDate, $cost, $payMethod, $payRef, $paidAmt, $payStatus,
                        $installDate, $overdueDate, $handoverDate, $receivedDate, $removalDate,
                        $mileage, $cond, $notes,
                    ]);
                    $tid = (int)$pdo->lastInsertId();
                    $expenseId = null;
                    $payableId = null;
                    $alreadySynced = 0;
                }

                // Multi-attachments upload
                upload_tyre_attachments($pdo, $tid, $_POST['att_label'] ?? []);

                // Optional Accounting Sync (prevents double counting!)
                if ($syncExp && !$alreadySynced) {
                    $expDate = $purchaseDate ?: date('Y-m-d');
                    $expRef = 'TYR-' . $code;
                    $expMethod = in_array($payMethod, ['cash','bank','cheque','card'], true) ? $payMethod : 'bank';
                    $pdo->prepare(
                        'INSERT INTO expenses (expense_ref, expense_date, category_id, bus_id, description, amount, payment_method, vendor, status, created_by, approved_by, is_demo)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,0)'
                    )->execute([
                        $expRef, $expDate, tyre_expense_category_id(), $busId,
                        "Tyre Purchase [$code] $brand ($position)" . ($tyreType === 'dag' ? ' [DAG]' : ''),
                        $cost, $expMethod, $vendorName, 'approved', current_user()['id'] ?? null, current_user()['id'] ?? null,
                    ]);
                    $expenseId = (int)$pdo->lastInsertId();

                    if ($payMethod === 'cash' && $paidAmt > 0) {
                        FinanceModel::recordCashTx('cash_expense', 'out', $paidAmt, $expDate, "Tyre Purchase $code ($brand)", $busId, 'expenses', $expenseId);
                    }
                    $balDue = round($cost - $paidAmt, 2);
                    if ($balDue > 0.009 || $payMethod === 'credit') {
                        $pRef = 'PAY-' . $code;
                        $pdo->prepare(
                            'INSERT INTO supplier_payables (payable_ref, supplier_name, bus_id, vendor_id, source_module, source_id, original_amount, paid_amount, balance_amount, due_date, status, notes, created_by)
                             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
                        )->execute([
                            $pRef, $vendorName ?: 'Tyre Supplier', $busId, $vendorId, 'tyre_records', $tid,
                            $cost, $paidAmt, $balDue, $overdueDate, $paidAmt > 0 ? 'partial' : 'open',
                            "Tyre $code ($brand - $position)", current_user()['id'] ?? null,
                        ]);
                        $payableId = (int)$pdo->lastInsertId();
                    }
                    $pdo->prepare('UPDATE tyre_records SET synced_to_expenses=1, expense_id=?, payable_id=? WHERE id=?')
                        ->execute([$expenseId, $payableId, $tid]);
                }

                $pdo->commit();
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $txErr;
            }

            audit_log($action === 'save_tyre' && !empty($_POST['tyre_id']) ? 'edit_tyre' : 'create_tyre', 'tyre_records', $tid, null, ['code' => $code, 'cost' => $cost, 'type' => $tyreType, 'synced' => $syncExp]);
            set_flash('success', "Tyre record $code saved" . ($syncExp && !$alreadySynced ? ' & synced to Expenses / Ledger.' : '.'));
            redirect('admin/maintenance/tyres.php');
        }

        // Convert to Dag / Log Retread (keeps SAME Tyre ID!)
        if ($action === 'add_dag') {
            $tid = (int)($_POST['tyre_id'] ?? 0);
            $tStmt = $pdo->prepare('SELECT * FROM tyre_records WHERE id=? LIMIT 1');
            $tStmt->execute([$tid]);
            $tyre = $tStmt->fetch();
            if (!$tyre) throw new RuntimeException('Tyre record not found.');

            $dagCost = parse_money($_POST['dag_cost'] ?? 0);
            if ($dagCost <= 0) throw new RuntimeException('Dag / Retread Price must be greater than LKR 0.00.');
            $handover = trim($_POST['dag_handover_date'] ?? '');
            $received = trim($_POST['dag_received_date'] ?? '') ?: null;
            $expected = trim($_POST['dag_expected_return_date'] ?? '') ?: null;
            if (!$handover) throw new RuntimeException('Dag Handover Date is required.');
            if ($received && $received < $handover) {
                throw new RuntimeException('Dag Received Date cannot be earlier than Dag Handover Date.');
            }

            $vId = !empty($_POST['dag_vendor_id']) ? (int)$_POST['dag_vendor_id'] : null;
            $vName = null;
            if ($vId) {
                $vq = $pdo->prepare('SELECT name FROM vendors WHERE id=? LIMIT 1');
                $vq->execute([$vId]);
                $vName = $vq->fetchColumn() ?: null;
            }
            $dagNum = ((int)($tyre['dag_count'] ?? 0)) + 1;
            $tread = mb_substr(trim($_POST['tread_pattern'] ?? ''), 0, 120) ?: null;
            $dNotes = trim($_POST['dag_notes'] ?? '') ?: null;
            $rawDagM = (string)($_POST['dag_payment_method'] ?? 'cash');
            $dMethod = in_array($rawDagM, ['cash','bank','cheque','credit','card'], true) ? $rawDagM : 'cash';
            $dRef = mb_substr(trim($_POST['dag_payment_ref'] ?? ''), 0, 80) ?: null;
            $dPaidRaw = trim((string)($_POST['dag_paid_amount'] ?? ''));
            $dPaid = $dPaidRaw === '' ? ($dMethod === 'credit' ? 0.0 : $dagCost) : max(0.0, parse_money($dPaidRaw));
            $dPaid = min($dPaid, $dagCost);
            $dBal = round($dagCost - $dPaid, 2);
            $dStatus = $dBal <= 0.009 ? 'paid' : ($dPaid > 0 ? 'partial' : 'unpaid');
            $dagBillPath = handle_upload('dag_bill', 'tyres', ['jpg','jpeg','png','webp','pdf']);
            $syncDagExp = !empty($_POST['dag_sync_expenses']);

            $pdo->beginTransaction();
            try {
                $expId = null; $payId = null;
                if ($syncDagExp) {
                    $expRef = 'DAG-' . $tyre['tyre_code'] . '-' . $dagNum;
                    $em = in_array($dMethod, ['cash','bank','cheque','card'], true) ? $dMethod : 'bank';
                    $pdo->prepare(
                        'INSERT INTO expenses (expense_ref, expense_date, category_id, bus_id, description, amount, payment_method, vendor, receipt_path, status, created_by, approved_by, is_demo)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0)'
                    )->execute([
                        $expRef, $handover, tyre_expense_category_id(), (int)$tyre['bus_id'],
                        "Dag/Retread #{$dagNum} for {$tyre['tyre_code']} ({$tyre['brand']} - {$tyre['position']})",
                        $dagCost, $em, $vName, $dagBillPath, 'approved', current_user()['id'] ?? null, current_user()['id'] ?? null,
                    ]);
                    $expId = (int)$pdo->lastInsertId();
                    if ($dMethod === 'cash' && $dPaid > 0) {
                        FinanceModel::recordCashTx('cash_expense', 'out', $dPaid, $handover, "Dag #{$dagNum} {$tyre['tyre_code']}", (int)$tyre['bus_id'], 'expenses', $expId);
                    }
                    if ($dBal > 0.009 || $dMethod === 'credit') {
                        $pdo->prepare(
                            'INSERT INTO supplier_payables (payable_ref, supplier_name, bus_id, vendor_id, source_module, source_id, original_amount, paid_amount, balance_amount, due_date, status, notes, created_by)
                             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
                        )->execute([
                            'PAY-' . $expRef, $vName ?: 'Dag Workshop', (int)$tyre['bus_id'], $vId,
                            'tyre_dag_history', $tid * 100 + $dagNum,
                            $dagCost, $dPaid, $dBal, $expected, $dPaid > 0 ? 'partial' : 'open',
                            "Dag #{$dagNum} ({$tyre['tyre_code']})", current_user()['id'] ?? null,
                        ]);
                        $payId = (int)$pdo->lastInsertId();
                    }
                }

                $pdo->prepare(
                    'INSERT INTO tyre_dag_history
                     (tyre_id, dag_number, vendor_id, vendor_name, dag_cost, handover_date, received_date, expected_return_date,
                      tread_pattern, payment_method, payment_ref, paid_amount, balance_due, payment_status,
                      bill_attachment_path, expense_id, payable_id, notes, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $tid, $dagNum, $vId, $vName, $dagCost, $handover, $received, $expected,
                    $tread, $dMethod, $dRef, $dPaid, $dBal, $dStatus,
                    $dagBillPath, $expId, $payId, $dNotes, current_user()['id'] ?? null,
                ]);

                // Convert SAME tyre_id to 'dag' & accumulate total lifespan cost!
                $newTotalDag = round((float)($tyre['total_dag_cost'] ?? 0) + $dagCost, 2);
                $pdo->prepare(
                    "UPDATE tyre_records SET tyre_type='dag', dag_count=?, total_dag_cost=?, handover_date=?, received_date=?, overdue_date=COALESCE(?, overdue_date) WHERE id=?"
                )->execute([$dagNum, $newTotalDag, $handover, $received, $expected, $tid]);

                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $ex;
            }
            audit_log('add_dag_retread', 'tyre_records', $tid, ['dag_count' => $tyre['dag_count']], ['dag_number' => $dagNum, 'dag_cost' => $dagCost]);
            set_flash('success', "Tyre {$tyre['tyre_code']} converted/updated with Dag #{$dagNum} (LKR " . format_money($dagCost) . ").");
            redirect('admin/maintenance/tyres.php');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

// ==================== QUERY & FILTERS ====================
$fBus  = !empty($_GET['bus_id']) ? (int)$_GET['bus_id'] : 0;
$fType = trim((string)($_GET['tyre_type'] ?? ''));
$fCond = trim((string)($_GET['condition_status'] ?? ''));
$fPay  = trim((string)($_GET['payment_status'] ?? ''));
$fOver = !empty($_GET['overdue_only']);

$sql = 'SELECT t.*, b.bus_code, b.registration_no FROM tyre_records t INNER JOIN buses b ON b.id = t.bus_id WHERE 1=1';
$params = [];
if ($fBus > 0) { $sql .= ' AND t.bus_id=?'; $params[] = $fBus; }
if (in_array($fType, ['new','dag'], true)) { $sql .= ' AND t.tyre_type=?'; $params[] = $fType; }
if ($fCond !== '') { $sql .= ' AND t.condition_status=?'; $params[] = $fCond; }
if (in_array($fPay, ['paid','partial','unpaid'], true)) { $sql .= ' AND t.payment_status=?'; $params[] = $fPay; }
if ($fOver) { $sql .= ' AND t.overdue_date IS NOT NULL AND t.overdue_date < CURDATE()'; }
$sql .= ' ORDER BY t.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Preload attachments & dag history
$attMap = []; $dagMap = [];
if ($rows) {
    $ids = array_map(static fn($r) => (int)$r['id'], $rows);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $aq = $pdo->prepare("SELECT * FROM tyre_attachments WHERE tyre_id IN ($ph) ORDER BY id ASC");
    $aq->execute($ids);
    foreach ($aq->fetchAll() as $a) { $a['url'] = url($a['file_path']); $attMap[(int)$a['tyre_id']][] = $a; }
    $dq = $pdo->prepare("SELECT * FROM tyre_dag_history WHERE tyre_id IN ($ph) ORDER BY dag_number ASC");
    $dq->execute($ids);
    foreach ($dq->fetchAll() as $d) { $d['bill_url'] = $d['bill_attachment_path'] ? url($d['bill_attachment_path']) : ''; $dagMap[(int)$d['tyre_id']][] = $d; }
}

$today = date('Y-m-d');
$kTotal = count($rows);
$kDag = count(array_filter($rows, static fn($r) => $r['tyre_type'] === 'dag'));
$kOver = count(array_filter($rows, static fn($r) => !empty($r['overdue_date']) && $r['overdue_date'] < $today && empty($r['received_date'])));
$kInvest = array_sum(array_map(static fn($r) => (float)$r['cost'] + (float)($r['total_dag_cost'] ?? 0), $rows));
$kDue = array_sum(array_map(static fn($r) => max(0, (float)$r['cost'] - (float)$r['paid_amount']), $rows));
foreach ($dagMap as $dl) { foreach ($dl as $dh) $kDue += max(0, (float)$dh['balance_due']); }

require dirname(__DIR__) . '/includes/header.php';
?>
<!-- KPI Strip -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl"><div class="kpi-card"><div class="kpi-label">Total Tyres</div><div class="kpi-value fs-4"><?= $kTotal ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-gold"><div class="kpi-label">Dag / Retreaded</div><div class="kpi-value fs-4"><?= $kDag ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-red"><div class="kpi-label">Overdue Alerts</div><div class="kpi-value fs-4"><?= $kOver ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-green"><div class="kpi-label">Total Investment</div><div class="kpi-value fs-6">LKR <?= e(format_money($kInvest)) ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-red"><div class="kpi-label">Balance Due</div><div class="kpi-value fs-6">LKR <?= e(format_money($kDue)) ?></div></div></div>
</div>

<!-- Filter & Action Bar -->
<div class="erp-panel mb-3">
    <div class="erp-panel-body py-2">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2"><select name="bus_id" class="form-select form-select-sm"><option value="">All Buses</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>" <?= $fBus===(int)$b['id']?'selected':'' ?>><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><select name="tyre_type" class="form-select form-select-sm"><option value="">New &amp; Dag</option><option value="new" <?= $fType==='new'?'selected':'' ?>>New Only</option><option value="dag" <?= $fType==='dag'?'selected':'' ?>>Dag / Retreaded</option></select></div>
            <div class="col-md-2"><select name="condition_status" class="form-select form-select-sm"><option value="">All Conditions</option><?php foreach (['new','good','fair','worn','replaced','scrapped'] as $cs): ?><option value="<?= $cs ?>" <?= $fCond===$cs?'selected':'' ?>><?= ucfirst($cs) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2"><select name="payment_status" class="form-select form-select-sm"><option value="">All Payments</option><option value="paid" <?= $fPay==='paid'?'selected':'' ?>>Paid</option><option value="partial" <?= $fPay==='partial'?'selected':'' ?>>Partial</option><option value="unpaid" <?= $fPay==='unpaid'?'selected':'' ?>>Unpaid / Credit</option></select></div>
            <div class="col-md-1"><div class="form-check small"><input class="form-check-input" type="checkbox" name="overdue_only" value="1" id="fOver" <?= $fOver?'checked':'' ?>><label class="form-check-label" for="fOver">Overdue</label></div></div>
            <div class="col-md-3 d-flex gap-2 justify-content-end">
                <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
                <a href="tyres.php" class="btn btn-sm btn-outline-secondary">Reset</a>
                <button type="button" class="btn btn-sm btn-primary fw-bold" id="btnNewTyre" data-bs-toggle="modal" data-bs-target="#tyreModal"><i class="fa-solid fa-plus me-1"></i>Add Tyre</button>
            </div>
        </form>
    </div>
</div>

<!-- Fleet Tyre Registry Table -->
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Fleet Tyre Registry &amp; Dag Lifespan Tracker</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Tyre ID / Type</th>
                    <th>Bus &amp; Position</th>
                    <th>Vendor</th>
                    <th>Dates (Install / Due)</th>
                    <th>Payment</th>
                    <th class="text-end">Total Cost (LKR)</th>
                    <th>Condition</th>
                    <th>Files</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r):
                    $tid = (int)$r['id'];
                    $atts = $attMap[$tid] ?? [];
                    $dags = $dagMap[$tid] ?? [];
                    $isOverdue = !empty($r['overdue_date']) && $r['overdue_date'] < $today;
                    $totCost = (float)$r['cost'] + (float)($r['total_dag_cost'] ?? 0);
                    $balDue = max(0, (float)$r['cost'] - (float)$r['paid_amount']);
                    $payload = array_merge($r, ['attachments' => $atts, 'dag_history' => $dags]);
                ?>
                    <tr class="<?= $isOverdue ? 'table-danger' : '' ?>">
                        <td>
                            <div class="fw-bold"><?= e($r['tyre_code']) ?></div>
                            <span class="badge bg-<?= $r['tyre_type']==='dag'?'warning text-dark':'primary' ?>" style="font-size:.66rem">
                                <?= $r['tyre_type']==='dag' ? ('DAG × ' . max(1, (int)$r['dag_count'])) : 'NEW TYRE' ?>
                            </span>
                            <div class="small text-muted"><?= e($r['brand']) ?><?= $r['serial_number'] ? ' • ' . e($r['serial_number']) : '' ?></div>
                        </td>
                        <td class="small"><strong><?= e($r['bus_code']) ?></strong> (<?= e($r['registration_no']) ?>)<div class="text-muted"><?= e($r['position']) ?></div></td>
                        <td class="small"><?= e($r['vendor_name'] ?: '—') ?></td>
                        <td class="small text-nowrap">
                            <div>Inst: <?= e(format_date($r['installation_date'])) ?></div>
                            <?php if ($r['overdue_date']): ?>
                                <div><span class="badge bg-<?= $isOverdue?'danger':'light text-dark border' ?>" style="font-size:.65rem"><?= $isOverdue?'OVERDUE: ':'Due: ' ?><?= e(format_date($r['overdue_date'])) ?></span></div>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <span class="badge bg-<?= $r['payment_status']==='paid'?'success':($r['payment_status']==='partial'?'warning text-dark':'danger') ?>"><?= e(strtoupper($r['payment_status'])) ?></span>
                            <div class="text-muted" style="font-size:.7rem"><?= e(strtoupper($r['payment_method'])) ?><?= $balDue > 0 ? ' • Due: ' . e(format_money($balDue)) : '' ?></div>
                        </td>
                        <td class="text-end tabular-nums">
                            <div class="fw-bold"><?= e(format_money($totCost)) ?></div>
                            <?php if ((float)$r['total_dag_cost'] > 0): ?><div class="small text-muted" style="font-size:.68rem">Orig: <?= e(format_money($r['cost'])) ?> + Dag: <?= e(format_money($r['total_dag_cost'])) ?></div><?php endif; ?>
                        </td>
                        <td><span class="badge bg-<?= in_array($r['condition_status'],['new','good'],true)?'success':($r['condition_status']==='fair'?'info text-dark':'warning text-dark') ?>"><?= e(strtoupper($r['condition_status'])) ?></span></td>
                        <td class="text-nowrap small">
                            <?php if ($atts): ?><span class="badge bg-light text-dark border"><i class="fa-solid fa-paperclip me-1"></i><?= count($atts) ?></span><?php else: ?><span class="text-muted">—</span><?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary btn-tyre-view" data-t='<?= e(json_encode($payload, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="Details, Attachments &amp; Dag History"><i class="fa-solid fa-eye"></i></button>
                            <button type="button" class="btn btn-sm btn-warning btn-tyre-dag" data-id="<?= $tid ?>" data-code="<?= e($r['tyre_code']) ?>" data-count="<?= (int)$r['dag_count'] + 1 ?>" title="Convert / Log Dag Retread"><i class="fa-solid fa-rotate"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary btn-tyre-edit" data-t='<?= e(json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="Edit Tyre"><i class="fa-solid fa-pen"></i></button>
                            <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete_tyre"><input type="hidden" name="tyre_id" value="<?= $tid ?>"><button class="btn btn-sm btn-outline-danger" title="Delete Tyre" data-confirm="Delete tyre <?= e($r['tyre_code']) ?> and its dag history?"><i class="fa-solid fa-trash"></i></button></form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="9" class="text-center py-4 text-muted">No tyre records match your filters.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ==================== MODAL: ADD / EDIT TYRE ==================== -->
<div class="modal fade" id="tyreModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form method="post" enctype="multipart/form-data" class="modal-content" id="tyreForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_tyre">
            <input type="hidden" name="tyre_id" id="tyId" value="">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold" id="tyTitle">Add Tyre Record</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-md-3"><label class="form-label small fw-bold">Tyre ID (Kept for Dag History)</label><input type="text" name="tyre_code" id="tyCode" class="form-control" placeholder="Auto if blank"></div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">Tyre Type *</label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="tyre_type" id="ttNew" value="new" checked><label class="btn btn-outline-primary btn-sm fw-bold" for="ttNew">New Tyre</label>
                        <input type="radio" class="btn-check" name="tyre_type" id="ttDag" value="dag"><label class="btn btn-outline-warning btn-sm fw-bold" for="ttDag">Dag / Retread</label>
                    </div>
                </div>
                <div class="col-md-3"><label class="form-label small fw-bold">Bus *</label><select name="bus_id" id="tyBus" class="form-select"><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Position *</label><input type="text" name="position" id="tyPos" class="form-control" list="posOptions" placeholder="e.g. Rear Left Outer" required><datalist id="posOptions"><option value="Front Left"><option value="Front Right"><option value="Rear Left Outer"><option value="Rear Left Inner"><option value="Rear Right Outer"><option value="Rear Right Inner"><option value="Spare"></datalist></div>

                <div class="col-md-3"><label class="form-label small fw-bold">Brand *</label><input type="text" name="brand" id="tyBrand" class="form-control" required></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Serial No.</label><input type="text" name="serial_number" id="tySerial" class="form-control"></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Condition</label><select name="condition_status" id="tyCond" class="form-select"><option value="new">New</option><option value="good">Good</option><option value="fair">Fair</option><option value="worn">Worn</option><option value="replaced">Replaced</option><option value="scrapped">Scrapped</option></select></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Mileage (km)</label><input type="number" name="mileage_km" id="tyKm" class="form-control" value="0" min="0"></div>

                <!-- Vendor Selector + Inline Quick-Add + Previous Bills Lookup -->
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Vendor / Supplier</label>
                    <div class="input-group">
                        <select name="vendor_id" id="tyVendor" class="form-select vendor-dropdown">
                            <option value="">— Select Vendor —</option>
                            <?php foreach ($vendors as $v): ?><option value="<?= (int)$v['id'] ?>"><?= e($v['name'] . ' (' . $v['vendor_code'] . ')') ?></option><?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-warning fw-bold btn-open-qv" data-target="tyVendor" title="Quick-Add New Vendor"><i class="fa-solid fa-plus"></i> New</button>
                    </div>
                </div>
                <div class="col-md-6">
                    <div id="tyVendorHistory" class="small p-2 border rounded bg-light h-100 text-muted">Select a vendor to view their previous tyre bills &amp; invoices.</div>
                </div>

                <!-- Dates & Logical Validation -->
                <div class="col-12"><hr class="my-1"><div class="small fw-bold text-primary text-uppercase">Dates &amp; Validation</div></div>
                <div class="col-md"><label class="form-label small fw-bold">Purchase Date</label><input type="date" name="purchase_date" id="tyPurDate" class="form-control" value="<?= date('Y-m-d') ?>"></div>
                <div class="col-md"><label class="form-label small fw-bold">Install Date</label><input type="date" name="installation_date" id="tyInstDate" class="form-control" value="<?= date('Y-m-d') ?>"></div>
                <div class="col-md"><label class="form-label small fw-bold text-danger">Overdue / Due Date</label><input type="date" name="overdue_date" id="tyDueDate" class="form-control"></div>
                <div class="col-md"><label class="form-label small fw-bold">Handover / Issued Date</label><input type="date" name="handover_date" id="tyHandDate" class="form-control"></div>
                <div class="col-md"><label class="form-label small fw-bold">Received Date</label><input type="date" name="received_date" id="tyRecDate" class="form-control"></div>

                <!-- Payment & Optional Accounting Sync -->
                <div class="col-12"><hr class="my-1"><div class="small fw-bold text-success text-uppercase">Pricing, Payment &amp; Accounting Sync</div></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Tyre Price / Cost (LKR) *</label><input type="text" name="cost" id="tyCost" class="form-control money-input fw-bold" required placeholder="0.00"></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Payment Method</label><select name="payment_method" id="tyPayMethod" class="form-select"><option value="cash">Cash</option><option value="bank">Bank Transfer</option><option value="cheque">Cheque</option><option value="credit">Credit / On Account</option><option value="card">Card</option></select></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Paid Amount (LKR)</label><input type="text" name="paid_amount" id="tyPaid" class="form-control money-input" placeholder="Blank = full/0 if credit"></div>
                <div class="col-md-3"><label class="form-label small fw-bold">Ref / Cheque No.</label><input type="text" name="payment_ref" id="tyPayRef" class="form-control" placeholder="Optional"></div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="sync_to_expenses" id="tySyncExp" value="1">
                        <label class="form-check-label small fw-semibold" for="tySyncExp">Auto-sync to Expense Management / Cash Book / Supplier Payable Ledger (turn OFF if already entered elsewhere to prevent double-counting)</label>
                    </div>
                </div>

                <!-- Attachments -->
                <div class="col-12"><hr class="my-1">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold text-uppercase"><i class="fa-solid fa-paperclip me-1"></i>Bills, Warranty Cards &amp; Inspection Photos</span>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddTyreAtt"><i class="fa-solid fa-plus me-1"></i>Add Attachment</button>
                    </div>
                    <div id="tyAttList" class="d-flex flex-column gap-2">
                        <div class="row g-2"><div class="col-5"><input type="text" name="att_label[]" class="form-control form-control-sm" placeholder="Label (e.g. Purchase Bill)"></div><div class="col-7"><input type="file" name="attachments[]" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf"></div></div>
                    </div>
                </div>
                <div class="col-12"><label class="form-label small fw-bold">Notes</label><textarea name="notes" id="tyNotes" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold px-4" id="tySaveBtn" type="submit">Save Tyre</button></div>
        </form>
    </div>
</div>

<!-- ==================== MODAL: CONVERT TO DAG / LOG RETREAD ==================== -->
<div class="modal fade" id="dagModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="post" enctype="multipart/form-data" class="modal-content" id="dagForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_dag">
            <input type="hidden" name="tyre_id" id="dgTyreId">
            <div class="modal-header bg-warning bg-opacity-25">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-rotate text-warning me-2"></i>Convert / Log Dag Retread — <span id="dgTyreCode"></span> (Dag #<span id="dgNum"></span>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-md-4"><label class="form-label small fw-bold">Dag Price / Cost (LKR) *</label><input type="text" name="dag_cost" id="dgCost" class="form-control money-input fw-bold" required placeholder="0.00"></div>
                <div class="col-md-8">
                    <label class="form-label small fw-bold">Dag Vendor / Workshop *</label>
                    <div class="input-group">
                        <select name="dag_vendor_id" id="dgVendor" class="form-select vendor-dropdown">
                            <option value="">— Select Workshop —</option>
                            <?php foreach ($vendors as $v): ?><option value="<?= (int)$v['id'] ?>"><?= e($v['name'] . ' (' . $v['vendor_code'] . ')') ?></option><?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-warning fw-bold btn-open-qv" data-target="dgVendor"><i class="fa-solid fa-plus"></i> New</button>
                    </div>
                </div>
                <div class="col-md-4"><label class="form-label small fw-bold">Handover Date *</label><input type="date" name="dag_handover_date" id="dgHand" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-md-4"><label class="form-label small fw-bold text-danger">Expected / Overdue Return</label><input type="date" name="dag_expected_return_date" class="form-control"></div>
                <div class="col-md-4"><label class="form-label small fw-bold">Received Date</label><input type="date" name="dag_received_date" id="dgRec" class="form-control"></div>

                <div class="col-md-4"><label class="form-label small fw-bold">Payment Type</label><select name="dag_payment_method" class="form-select"><option value="cash">Cash</option><option value="bank">Bank Transfer</option><option value="cheque">Cheque</option><option value="credit">Credit / On Account</option><option value="card">Card</option></select></div>
                <div class="col-md-4"><label class="form-label small fw-bold">Paid Amount (LKR)</label><input type="text" name="dag_paid_amount" id="dgPaid" class="form-control money-input" placeholder="Partial / advance OK"></div>
                <div class="col-md-4"><label class="form-label small fw-bold">Ref / Cheque No.</label><input type="text" name="dag_payment_ref" class="form-control"></div>

                <div class="col-md-6"><label class="form-label small fw-bold">Tread Pattern</label><input type="text" name="tread_pattern" class="form-control" placeholder="e.g. Deep Lug / Highway"></div>
                <div class="col-md-6"><label class="form-label small fw-bold">Dag / Retread Bill Attachment</label><input type="file" name="dag_bill" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf"></div>
                <div class="col-12"><label class="form-label small fw-bold">Notes</label><textarea name="dag_notes" class="form-control" rows="2"></textarea></div>
                <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="dag_sync_expenses" id="dgSync" value="1" checked><label class="form-check-label small fw-semibold" for="dgSync">Sync Dag cost to Expense Management / Cash Book / Supplier Payable</label></div></div>
                <div class="col-12 small text-muted" id="dgBalHint">Same Tyre ID is preserved so full lifespan cost (Original + all Dags) stays together.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-warning fw-bold px-4">Save Dag Retread</button></div>
        </form>
    </div>
</div>

<!-- ==================== MODAL: INLINE QUICK-ADD VENDOR ==================== -->
<div class="modal fade" id="qvModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header bg-warning bg-opacity-25"><h6 class="modal-title fw-bold">Quick-Add Vendor</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-12"><label class="form-label small fw-bold">Vendor / Shop Name *</label><input type="text" id="qvName" class="form-control form-control-sm"></div>
                <div class="col-12"><label class="form-label small fw-bold">Category</label><select id="qvType" class="form-select form-select-sm"><?php foreach (VendorModel::TYPES as $tk => $tl): ?><option value="<?= e($tk) ?>"><?= e($tl) ?></option><?php endforeach; ?></select></div>
                <div class="col-12"><label class="form-label small fw-bold">Phone</label><input type="text" id="qvPhone" class="form-control form-control-sm"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-sm btn-primary fw-bold w-100" id="qvSaveBtn">Add &amp; Select Vendor</button></div>
        </div>
    </div>
</div>

<!-- ==================== MODAL: VIEW DETAILS, ATTACHMENTS & DAG HISTORY ==================== -->
<div class="modal fade" id="tyViewModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="tvTitle">Tyre Lifespan &amp; History</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="tvBody"></div>
        </div>
    </div>
</div>

<script>
(function(){
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const fm = v => 'LKR ' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = s => String(s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let qvTarget = null;

    // Reset modal on Add New
    document.getElementById('btnNewTyre')?.addEventListener('click', () => {
        document.getElementById('tyreForm').reset();
        document.getElementById('tyId').value = '';
        document.getElementById('tyCode').readOnly = false;
        document.getElementById('tyTitle').textContent = 'Add Tyre Record';
        document.getElementById('tyVendorHistory').textContent = 'Select a vendor to view their previous tyre bills & invoices.';
    });

    // Edit Tyre
    document.querySelectorAll('.btn-tyre-edit').forEach(btn => btn.addEventListener('click', () => {
        const t = JSON.parse(btn.dataset.t);
        document.getElementById('tyId').value = t.id;
        document.getElementById('tyCode').value = t.tyre_code;
        document.getElementById('tyCode').readOnly = true;
        document.getElementById(t.tyre_type === 'dag' ? 'ttDag' : 'ttNew').checked = true;
        document.getElementById('tyBus').value = t.bus_id;
        document.getElementById('tyPos').value = t.position;
        document.getElementById('tyBrand').value = t.brand;
        document.getElementById('tySerial').value = t.serial_number || '';
        document.getElementById('tyCond').value = t.condition_status;
        document.getElementById('tyKm').value = t.mileage_km || 0;
        document.getElementById('tyVendor').value = t.vendor_id || '';
        document.getElementById('tyPurDate').value = t.purchase_date || '';
        document.getElementById('tyInstDate').value = t.installation_date || '';
        document.getElementById('tyDueDate').value = t.overdue_date || '';
        document.getElementById('tyHandDate').value = t.handover_date || '';
        document.getElementById('tyRecDate').value = t.received_date || '';
        document.getElementById('tyCost').value = Number(t.cost||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
        document.getElementById('tyPayMethod').value = t.payment_method || 'cash';
        document.getElementById('tyPaid').value = Number(t.paid_amount||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
        document.getElementById('tyPayRef').value = t.payment_ref || '';
        document.getElementById('tyNotes').value = t.notes || '';
        document.getElementById('tySyncExp').checked = false;
        document.getElementById('tyTitle').textContent = 'Edit Tyre — ' + t.tyre_code;
        if (t.vendor_id) loadVendorHistory(t.vendor_id);
        new bootstrap.Modal(document.getElementById('tyreModal')).show();
    }));

    // Client-side logical date validation
    document.getElementById('tyreForm')?.addEventListener('submit', function(e) {
        const p = document.getElementById('tyPurDate').value;
        const i = document.getElementById('tyInstDate').value;
        const h = document.getElementById('tyHandDate').value;
        const r = document.getElementById('tyRecDate').value;
        const c = parseFloat(String(document.getElementById('tyCost').value||'').replace(/,/g,''));
        if (!(c > 0)) { e.preventDefault(); alert('Tyre Price / Cost must be greater than LKR 0.00.'); return; }
        if (p && i && i < p) { e.preventDefault(); alert('Install Date cannot be earlier than Purchase Date.'); return; }
        if (h && r && r < h) { e.preventDefault(); alert('Received Date cannot be earlier than Handover Date.'); return; }
    });
    document.getElementById('dagForm')?.addEventListener('submit', function(e) {
        const h = document.getElementById('dgHand').value;
        const r = document.getElementById('dgRec').value;
        const c = parseFloat(String(document.getElementById('dgCost').value||'').replace(/,/g,''));
        if (!(c > 0)) { e.preventDefault(); alert('Dag Price / Cost must be greater than LKR 0.00.'); return; }
        if (h && r && r < h) { e.preventDefault(); alert('Dag Received Date cannot be earlier than Dag Handover Date.'); return; }
    });

    // Live Dag remaining balance hint
    function updateDagBal() {
        const c = parseFloat(String(document.getElementById('dgCost')?.value||'0').replace(/,/g,'')) || 0;
        const p = parseFloat(String(document.getElementById('dgPaid')?.value||'0').replace(/,/g,'')) || 0;
        const h = document.getElementById('dgBalHint');
        if (h && c > 0) h.innerHTML = 'Dag Cost: <strong>' + fm(c) + '</strong> &bull; Remaining Balance: <strong class="text-' + (c-p>0?'danger':'success') + '">' + fm(Math.max(0, c - p)) + '</strong>';
    }
    document.getElementById('dgCost')?.addEventListener('input', updateDagBal);
    document.getElementById('dgPaid')?.addEventListener('input', updateDagBal);

    // Extra attachment rows
    document.getElementById('btnAddTyreAtt')?.addEventListener('click', () => {
        const row = document.createElement('div');
        row.className = 'row g-2 align-items-center';
        row.innerHTML = '<div class="col-5"><input type="text" name="att_label[]" class="form-control form-control-sm" placeholder="Label (e.g. Warranty Card)"></div><div class="col-6"><input type="file" name="attachments[]" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf"></div><div class="col-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest(\'.row\').remove()"><i class="fa-solid fa-xmark"></i></button></div>';
        document.getElementById('tyAttList').appendChild(row);
    });

    // Convert / Log Dag modal open
    document.querySelectorAll('.btn-tyre-dag').forEach(btn => btn.addEventListener('click', () => {
        document.getElementById('dagForm').reset();
        document.getElementById('dgTyreId').value = btn.dataset.id;
        document.getElementById('dgTyreCode').textContent = btn.dataset.code;
        document.getElementById('dgNum').textContent = btn.dataset.count;
        new bootstrap.Modal(document.getElementById('dagModal')).show();
    }));

    // Quick-Add Vendor
    document.querySelectorAll('.btn-open-qv').forEach(btn => btn.addEventListener('click', () => {
        qvTarget = btn.dataset.target;
        document.getElementById('qvName').value = '';
        document.getElementById('qvPhone').value = '';
        new bootstrap.Modal(document.getElementById('qvModal')).show();
    }));
    document.getElementById('qvSaveBtn')?.addEventListener('click', async () => {
        const name = document.getElementById('qvName').value.trim();
        if (!name) { alert('Enter vendor name.'); return; }
        const fd = new FormData();
        fd.append('ajax', 'quick_add_vendor');
        fd.append('csrf_token', CSRF);
        fd.append('name', name);
        fd.append('vendor_type', document.getElementById('qvType').value);
        fd.append('phone', document.getElementById('qvPhone').value.trim());
        const res = await fetch('tyres.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        const d = await res.json();
        if (!d.ok) { alert(d.error || 'Could not add vendor.'); return; }
        document.querySelectorAll('.vendor-dropdown').forEach(sel => {
            if (!sel.querySelector('option[value="' + d.vendor.id + '"]')) {
                const opt = document.createElement('option');
                opt.value = d.vendor.id;
                opt.textContent = d.vendor.name + ' (' + d.vendor.vendor_code + ')';
                sel.appendChild(opt);
            }
        });
        if (qvTarget) {
            const tgt = document.getElementById(qvTarget);
            tgt.value = d.vendor.id;
            if (qvTarget === 'tyVendor') loadVendorHistory(d.vendor.id);
        }
        bootstrap.Modal.getInstance(document.getElementById('qvModal'))?.hide();
    });

    // Vendor Previous Bills Lookup
    async function loadVendorHistory(vid) {
        const box = document.getElementById('tyVendorHistory');
        if (!vid) { box.textContent = 'Select a vendor to view their previous tyre bills & invoices.'; return; }
        box.textContent = 'Loading previous bills...';
        const res = await fetch('tyres.php?ajax=vendor_history&vendor_id=' + encodeURIComponent(vid), { credentials: 'same-origin' });
        const d = await res.json();
        if (!d.ok) { box.textContent = 'Could not load vendor history.'; return; }
        const lines = [];
        (d.tyres || []).slice(0, 3).forEach(x => lines.push('Tyre <strong>' + esc(x.tyre_code) + '</strong> (' + esc(x.brand) + ') — ' + fm(x.cost) + ' [' + esc(x.payment_status) + ']'));
        (d.dags || []).slice(0, 3).forEach(x => lines.push('Dag #' + x.dag_number + ' on <strong>' + esc(x.tyre_code) + '</strong> — ' + fm(x.dag_cost)));
        (d.expenses || []).slice(0, 2).forEach(x => lines.push('Bill <strong>' + esc(x.expense_ref) + '</strong> — ' + fm(x.amount)));
        box.innerHTML = lines.length ? ('<strong>Previous Bills (' + esc(d.vendor) + '):</strong><br>' + lines.join('<br>')) : ('No previous tyre bills yet for <strong>' + esc(d.vendor) + '</strong>.');
    }
    document.getElementById('tyVendor')?.addEventListener('change', function(){ loadVendorHistory(this.value); });

    // View Details + Attachments (with delete) + Dag Lifespan History
    document.querySelectorAll('.btn-tyre-view').forEach(btn => btn.addEventListener('click', () => {
        const t = JSON.parse(btn.dataset.t);
        document.getElementById('tvTitle').textContent = t.tyre_code + ' — ' + t.brand + ' (' + t.position + ')';
        const orig = Number(t.cost || 0), dagSum = Number(t.total_dag_cost || 0);
        const attsHtml = (t.attachments || []).map(a =>
            '<div class="d-flex justify-content-between align-items-center border rounded p-2 mb-1">' +
            '<a href="' + esc(a.url) + '" target="_blank" class="small fw-semibold"><i class="fa-solid fa-paperclip me-1"></i>' + esc(a.label) + '</a>' +
            '<form method="post" class="d-inline"><input type="hidden" name="csrf_token" value="' + esc(CSRF) + '"><input type="hidden" name="action" value="delete_attachment"><input type="hidden" name="attachment_id" value="' + a.id + '"><button class="btn btn-sm btn-outline-danger py-0" onclick="return confirm(\'Remove attachment?\')"><i class="fa-solid fa-trash"></i></button></form></div>'
        ).join('') || '<div class="small text-muted">No attachments uploaded.</div>';
        const dagsHtml = (t.dag_history || []).map(d =>
            '<tr><td>Dag #' + d.dag_number + '</td><td>' + esc(d.vendor_name||'—') + '</td><td>' + esc(d.handover_date) + ' → ' + esc(d.received_date||'Pending') + '</td><td class="text-end">' + fm(d.dag_cost) + '</td><td class="text-end">' + fm(d.balance_due) + '</td><td>' + (d.bill_url ? '<a href="' + esc(d.bill_url) + '" target="_blank">Bill</a>' : '—') + '</td></tr>'
        ).join('');
        document.getElementById('tvBody').innerHTML =
            '<div class="row g-2 small mb-3">' +
            '<div class="col-6"><strong>Type:</strong> ' + esc(t.tyre_type.toUpperCase()) + ' (Dag count: ' + (t.dag_count||0) + ')</div>' +
            '<div class="col-6"><strong>Vendor:</strong> ' + esc(t.vendor_name||'—') + '</div>' +
            '<div class="col-4"><strong>Purchase:</strong> ' + fm(orig) + '</div>' +
            '<div class="col-4"><strong>Total Dags:</strong> ' + fm(dagSum) + '</div>' +
            '<div class="col-4"><strong>Lifespan Total:</strong> <strong class="text-danger">' + fm(orig + dagSum) + '</strong></div>' +
            '<div class="col-12"><strong>Dates:</strong> Pur: ' + esc(t.purchase_date||'—') + ' | Inst: ' + esc(t.installation_date||'—') + ' | Due: ' + esc(t.overdue_date||'—') + ' | Handover: ' + esc(t.handover_date||'—') + ' | Received: ' + esc(t.received_date||'—') + '</div>' +
            '</div>' +
            '<h6 class="small fw-bold text-uppercase text-warning">Dag / Retread Lifespan History</h6>' +
            (dagsHtml ? '<table class="table table-sm table-bordered mb-3"><thead><tr><th>#</th><th>Workshop</th><th>Dates</th><th class="text-end">Cost</th><th class="text-end">Bal Due</th><th>Bill</th></tr></thead><tbody>' + dagsHtml + '</tbody></table>' : '<div class="small text-muted mb-3">No Dag retreads recorded on this tyre yet.</div>') +
            '<h6 class="small fw-bold text-uppercase text-primary">Attachments (' + (t.attachments||[]).length + ')</h6>' + attsHtml;
        new bootstrap.Modal(document.getElementById('tyViewModal')).show();
    }));
})();
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
