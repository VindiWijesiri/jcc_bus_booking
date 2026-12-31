<?php
/**
 * JCC.LK - Staff Attendance (1-31 Matrix), Daily Operations Auto-Sync & Pay Slip Generator / Checker
 * Official Corporate Branding: JAYATHISSA LANKA ENTERPRISES (PVT) LTD.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('employees.view');

$pageTitle = 'Attendance & Pay Slips';
$pdo = db();
$canManage = has_permission('employees.manage') || has_permission('finance.manage') || is_super_admin();

// Safe schema detection so live sites show a helpful notice before SQL import instead of HTTP 500
$tablesReady = true;
try {
    $pdo->query('SELECT 1 FROM staff_attendance LIMIT 1');
    $pdo->query('SELECT 1 FROM staff_payslips LIMIT 1');
} catch (Throwable $e) {
    $tablesReady = false;
}

$month = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', (string)$_GET['month']))
    ? (string)$_GET['month']
    : date('Y-m');
$monthStart  = $month . '-01';
$daysInMonth = (int)date('t', strtotime($monthStart));
$monthEnd    = $month . '-' . str_pad((string)$daysInMonth, 2, '0', STR_PAD_LEFT);

$rawTab = (string)($_GET['tab'] ?? 'matrix');
$tab    = in_array($rawTab, ['matrix', 'payslips', 'summary'], true) ? $rawTab : 'matrix';
$filterStaffId = (!empty($_GET['staff_id']) && ctype_digit((string)$_GET['staff_id'])) ? (int)$_GET['staff_id'] : 0;

$allStaff = $pdo->query("SELECT * FROM staff WHERE employment_status='active' ORDER BY (staff_type IN ('driver','conductor')) DESC, full_name ASC")->fetchAll();
$buses    = array_map('normalize_bus_labels', $pdo->query('SELECT id, bus_code, registration_no FROM buses ORDER BY id ASC')->fetchAll());

// Map for quick lookup
$staffMap = [];
foreach ($allStaff as $st) {
    $staffMap[(int)$st['id']] = $st;
}
$busMap = [];
foreach ($buses as $b) {
    $busMap[(int)$b['id']] = $b;
}

/**
 * Helper: compute default daily rate from staff row.
 */
function att_default_daily_rate(array $st): float
{
    $basic = (float)($st['basic_salary'] ?? 0);
    if (($st['salary_method'] ?? 'monthly') === 'daily') {
        return round($basic, 2);
    }
    return $basic > 0 ? round($basic / 30, 2) : 0.00;
}

/**
 * Helper: weight of each attendance status.
 */
function att_status_weight(string $status): float
{
    return match ($status) {
        'present'  => 1.0,
        'half_day' => 0.5,
        default    => 0.0,
    };
}

// ---------- POST Actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage && $tablesReady) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');
    $retMonth = (isset($_POST['month']) && preg_match('/^\d{4}-\d{2}$/', (string)$_POST['month'])) ? (string)$_POST['month'] : $month;
    $retTab   = in_array((string)($_POST['tab'] ?? $tab), ['matrix', 'payslips', 'summary'], true) ? (string)($_POST['tab'] ?? $tab) : 'matrix';
    $retStaff = (!empty($_POST['filter_staff_id']) && ctype_digit((string)$_POST['filter_staff_id'])) ? (int)$_POST['filter_staff_id'] : 0;
    $retUrl   = 'admin/employees/attendance.php?month=' . urlencode($retMonth) . '&tab=' . urlencode($retTab) . ($retStaff > 0 ? '&staff_id=' . $retStaff : '');

    try {
        if ($action === 'sync_daily_ops') {
            $mStart = $retMonth . '-01';
            $mEnd   = date('Y-m-t', strtotime($mStart));
            $hasIsDel = true;
            try {
                $pdo->query('SELECT is_deleted FROM daily_operations LIMIT 1');
            } catch (Throwable $e) {
                $hasIsDel = false;
            }
            $opSql = 'SELECT id, operation_ref, operation_date, bus_id, driver_id, conductor_id, trip_number
                      FROM daily_operations
                      WHERE operation_date BETWEEN ? AND ?'
                      . ($hasIsDel ? ' AND (is_deleted = 0 OR is_deleted IS NULL)' : '')
                      . ' ORDER BY operation_date ASC, id ASC';
            $opQ = $pdo->prepare($opSql);
            $opQ->execute([$mStart, $mEnd]);
            $ops = $opQ->fetchAll();

            $ins = $pdo->prepare(
                "INSERT IGNORE INTO staff_attendance
                 (staff_id, work_date, bus_id, operation_id, status, daily_rate, source, notes, created_by)
                 VALUES (?, ?, ?, ?, 'present', ?, 'daily_ops', ?, ?)"
            );
            $syncedCount = 0;
            $meId = current_user()['id'] ?? null;
            foreach ($ops as $op) {
                $pairs = [
                    ['sid' => !empty($op['driver_id']) ? (int)$op['driver_id'] : 0, 'role' => 'Driver'],
                    ['sid' => !empty($op['conductor_id']) ? (int)$op['conductor_id'] : 0, 'role' => 'Conductor'],
                ];
                foreach ($pairs as $p) {
                    if ($p['sid'] <= 0 || !isset($staffMap[$p['sid']])) {
                        continue;
                    }
                    $rate = att_default_daily_rate($staffMap[$p['sid']]);
                    $note = mb_substr("Auto-synced {$p['role']} – {$op['operation_ref']} ({$op['trip_number']})", 0, 255);
                    $ins->execute([
                        $p['sid'],
                        (string)$op['operation_date'],
                        !empty($op['bus_id']) ? (int)$op['bus_id'] : null,
                        (int)$op['id'],
                        $rate,
                        $note,
                        $meId,
                    ]);
                    if ($ins->rowCount() > 0) {
                        $syncedCount++;
                    }
                }
            }
            audit_log('sync_attendance_daily_ops', 'staff_attendance', null, null, ['month' => $retMonth, 'ops_scanned' => count($ops), 'inserted' => $syncedCount]);
            set_flash('success', "Auto-sync complete for $retMonth: scanned " . count($ops) . " Daily Operation(s), added $syncedCount new attendance entry/entries (manual edits preserved).");
            redirect($retUrl);
        }

        if ($action === 'mark_attendance') {
            $sid   = (int)($_POST['staff_id'] ?? 0);
            $wDate = trim((string)($_POST['work_date'] ?? ''));
            if (!isset($staffMap[$sid])) {
                throw new RuntimeException('Please select a valid active staff member.');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $wDate)) {
                throw new RuntimeException('Invalid work date.');
            }
            $rawSt  = (string)($_POST['status'] ?? 'present');
            $status = in_array($rawSt, ['present', 'half_day', 'absent', 'leave', 'off'], true) ? $rawSt : 'present';
            $busId  = (!empty($_POST['bus_id']) && ctype_digit((string)$_POST['bus_id'])) ? (int)$_POST['bus_id'] : null;
            $rawRate = trim((string)($_POST['daily_rate'] ?? ''));
            $rate   = $rawRate !== '' ? max(0.0, parse_money($rawRate)) : att_default_daily_rate($staffMap[$sid]);
            $notes  = mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 255) ?: null;
            $meId   = current_user()['id'] ?? null;

            $pdo->prepare(
                "INSERT INTO staff_attendance (staff_id, work_date, bus_id, status, daily_rate, source, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, 'manual', ?, ?)
                 ON DUPLICATE KEY UPDATE
                     status = VALUES(status),
                     bus_id = VALUES(bus_id),
                     daily_rate = VALUES(daily_rate),
                     source = 'manual',
                     notes = VALUES(notes)"
            )->execute([$sid, $wDate, $busId, $status, $rate, $notes, $meId]);

            audit_log('mark_attendance', 'staff_attendance', $sid, null, ['work_date' => $wDate, 'status' => $status, 'daily_rate' => $rate, 'notes' => $notes]);
            set_flash('success', "Attendance updated for {$staffMap[$sid]['full_name']} on $wDate (" . ucwords(str_replace('_', ' ', $status)) . ").");
            redirect($retUrl);
        }

        if ($action === 'delete_attendance') {
            $sid   = (int)($_POST['staff_id'] ?? 0);
            $wDate = trim((string)($_POST['work_date'] ?? ''));
            if ($sid > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $wDate)) {
                $pdo->prepare('DELETE FROM staff_attendance WHERE staff_id = ? AND work_date = ?')->execute([$sid, $wDate]);
                audit_log('delete_attendance', 'staff_attendance', $sid, null, ['work_date' => $wDate]);
                set_flash('success', "Attendance entry removed for $wDate.");
            }
            redirect($retUrl);
        }

        if ($action === 'save_payslip') {
            $sid     = (int)($_POST['staff_id'] ?? 0);
            $pMonth  = preg_match('/^\d{4}-\d{2}$/', (string)($_POST['pay_month'] ?? '')) ? (string)$_POST['pay_month'] : $retMonth;
            if (!isset($staffMap[$sid])) {
                throw new RuntimeException('Staff member not found.');
            }
            $stRow   = $staffMap[$sid];
            $rawMeth = (string)($_POST['salary_method'] ?? ($stRow['salary_method'] ?? 'monthly'));
            $sMethod = in_array($rawMeth, ['daily', 'monthly'], true) ? $rawMeth : 'monthly';
            $rate    = max(0.0, parse_money($_POST['rate_amount'] ?? ($stRow['basic_salary'] ?? 0)));
            $wDays   = max(0.0, round((float)($_POST['working_days'] ?? 0), 2));
            $allow   = max(0.0, parse_money($_POST['allowances'] ?? 0));
            $bonus   = max(0.0, parse_money($_POST['bonus'] ?? 0));
            $othDed  = max(0.0, parse_money($_POST['other_deductions'] ?? 0));

            // Always pull authoritative total advances from staff_advances for pay_month
            $advQ = $pdo->prepare(
                "SELECT COALESCE(SUM(amount - repaid_amount), 0)
                 FROM staff_advances
                 WHERE staff_id = ? AND DATE_FORMAT(advance_date, '%Y-%m') = ?"
            );
            $advQ->execute([$sid, $pMonth]);
            $autoAdv = max(0.0, round((float)$advQ->fetchColumn(), 2));
            $useAdv  = (isset($_POST['override_advances']) && $_POST['override_advances'] === '1')
                ? max(0.0, parse_money($_POST['total_advances'] ?? $autoAdv))
                : $autoAdv;

            $gross = ($sMethod === 'daily') ? round($rate * $wDays, 2) : round($rate, 2);
            $net   = round(($gross + $allow + $bonus) - ($useAdv + $othDed), 2);

            $rawPm   = (string)($_POST['payment_method'] ?? 'cash');
            $payMeth = in_array($rawPm, ['cash', 'bank', 'cheque', 'card'], true) ? $rawPm : 'cash';
            $payRef  = mb_substr(trim((string)($_POST['payment_ref'] ?? '')), 0, 80) ?: null;
            $rawPst  = (string)($_POST['payment_status'] ?? 'draft');
            $payStat = in_array($rawPst, ['draft', 'verified', 'paid'], true) ? $rawPst : 'draft';
            $notes   = mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 255) ?: null;
            $meId    = current_user()['id'] ?? null;
            $verBy   = in_array($payStat, ['verified', 'paid'], true) ? $meId : null;
            $paidAt  = ($payStat === 'paid') ? date('Y-m-d H:i:s') : null;

            $chk = $pdo->prepare('SELECT id, payslip_ref FROM staff_payslips WHERE staff_id = ? AND pay_month = ? LIMIT 1');
            $chk->execute([$sid, $pMonth]);
            $existing = $chk->fetch();

            if ($existing) {
                $ref = (string)$existing['payslip_ref'];
                $pdo->prepare(
                    'UPDATE staff_payslips
                     SET salary_method=?, rate_amount=?, working_days=?, gross_salary=?,
                         allowances=?, bonus=?, total_advances=?, other_deductions=?, net_payable=?,
                         payment_method=?, payment_ref=?, payment_status=?,
                         paid_at = COALESCE(?, paid_at),
                         verified_by = COALESCE(?, verified_by),
                         notes=?
                     WHERE id=?'
                )->execute([
                    $sMethod, $rate, $wDays, $gross,
                    $allow, $bonus, $useAdv, $othDed, $net,
                    $payMeth, $payRef, $payStat,
                    $paidAt, $verBy, $notes, (int)$existing['id'],
                ]);
                $psId = (int)$existing['id'];
            } else {
                $empTag = preg_replace('/[^A-Z0-9]/', '', strtoupper((string)($stRow['employee_code'] ?: ('S' . $sid))));
                $ref = 'PS-' . str_replace('-', '', $pMonth) . '-' . substr($empTag, -5);
                $pdo->prepare(
                    'INSERT INTO staff_payslips
                     (payslip_ref, staff_id, pay_month, salary_method, rate_amount, working_days, gross_salary,
                      allowances, bonus, total_advances, other_deductions, net_payable,
                      payment_method, payment_ref, payment_status, paid_at, notes, created_by, verified_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $ref, $sid, $pMonth, $sMethod, $rate, $wDays, $gross,
                    $allow, $bonus, $useAdv, $othDed, $net,
                    $payMeth, $payRef, $payStat, $paidAt, $notes, $meId, $verBy,
                ]);
                $psId = (int)$pdo->lastInsertId();
            }
            audit_log('save_payslip', 'staff_payslips', $psId, null, [
                'ref' => $ref, 'staff' => $stRow['full_name'], 'month' => $pMonth,
                'method' => $sMethod, 'rate' => $rate, 'days' => $wDays, 'gross' => $gross, 'advances' => $useAdv, 'net' => $net, 'pay_type' => $payMeth, 'status' => $payStat,
            ]);
            set_flash('success', "Pay slip $ref saved for {$stRow['full_name']} (Gross: LKR " . format_money($gross) . ", Net Payable: LKR " . format_money($net) . ").");
            redirect($retUrl);
        }

        if ($action === 'generate_all_payslips') {
            $mStart = $retMonth . '-01';
            $mEnd   = date('Y-m-t', strtotime($mStart));
            $meId   = current_user()['id'] ?? null;
            $created = 0; $updated = 0;

            foreach ($allStaff as $st) {
                $sid = (int)$st['id'];
                $attQ = $pdo->prepare("SELECT status FROM staff_attendance WHERE staff_id = ? AND work_date BETWEEN ? AND ?");
                $attQ->execute([$sid, $mStart, $mEnd]);
                $wDays = 0.0;
                foreach ($attQ->fetchAll() as $ar) {
                    $wDays += att_status_weight((string)$ar['status']);
                }
                $advQ = $pdo->prepare(
                    "SELECT COALESCE(SUM(amount - repaid_amount), 0)
                     FROM staff_advances WHERE staff_id = ? AND DATE_FORMAT(advance_date, '%Y-%m') = ?"
                );
                $advQ->execute([$sid, $retMonth]);
                $advSum = max(0.0, round((float)$advQ->fetchColumn(), 2));

                $sMethod = (($st['salary_method'] ?? 'monthly') === 'daily') ? 'daily' : 'monthly';
                $rate    = round((float)($st['basic_salary'] ?? 0), 2);
                $gross   = ($sMethod === 'daily') ? round($rate * $wDays, 2) : round($rate, 2);

                $chk = $pdo->prepare('SELECT id, allowances, bonus, other_deductions, payment_status FROM staff_payslips WHERE staff_id = ? AND pay_month = ? LIMIT 1');
                $chk->execute([$sid, $retMonth]);
                $ex = $chk->fetch();
                if ($ex) {
                    if ($ex['payment_status'] === 'paid') {
                        continue; // Never silently alter already-paid slips
                    }
                    $net = round(($gross + (float)$ex['allowances'] + (float)$ex['bonus']) - ($advSum + (float)$ex['other_deductions']), 2);
                    $pdo->prepare('UPDATE staff_payslips SET salary_method=?, rate_amount=?, working_days=?, gross_salary=?, total_advances=?, net_payable=? WHERE id=?')
                        ->execute([$sMethod, $rate, $wDays, $gross, $advSum, $net, (int)$ex['id']]);
                    $updated++;
                } else {
                    if ($gross <= 0 && $wDays <= 0 && $advSum <= 0) {
                        continue;
                    }
                    $net = round($gross - $advSum, 2);
                    $empTag = preg_replace('/[^A-Z0-9]/', '', strtoupper((string)($st['employee_code'] ?: ('S' . $sid))));
                    $ref = 'PS-' . str_replace('-', '', $retMonth) . '-' . substr($empTag, -5);
                    $pdo->prepare(
                        "INSERT INTO staff_payslips
                         (payslip_ref, staff_id, pay_month, salary_method, rate_amount, working_days, gross_salary,
                          allowances, bonus, total_advances, other_deductions, net_payable,
                          payment_method, payment_status, created_by)
                         VALUES (?,?,?,?,?,?,?,0,0,?,0,?,'cash','draft',?)"
                    )->execute([$ref, $sid, $retMonth, $sMethod, $rate, $wDays, $gross, $advSum, $net, $meId]);
                    $created++;
                }
            }
            audit_log('generate_all_payslips', 'staff_payslips', null, null, ['month' => $retMonth, 'created' => $created, 'updated' => $updated]);
            set_flash('success', "Batch pay slip generation complete for $retMonth: $created created, $updated refreshed (paid slips preserved).");
            redirect('admin/employees/attendance.php?month=' . urlencode($retMonth) . '&tab=payslips');
        }

        if ($action === 'set_payslip_status') {
            $psId   = (int)($_POST['payslip_id'] ?? 0);
            $rawSt  = (string)($_POST['payment_status'] ?? 'verified');
            $newSt  = in_array($rawSt, ['draft', 'verified', 'paid'], true) ? $rawSt : 'verified';
            $meId   = current_user()['id'] ?? null;
            $pdo->prepare(
                "UPDATE staff_payslips
                 SET payment_status = ?,
                     verified_by = IF(? IN ('verified','paid'), ?, verified_by),
                     paid_at = IF(? = 'paid', COALESCE(paid_at, NOW()), paid_at)
                 WHERE id = ?"
            )->execute([$newSt, $newSt, $meId, $newSt, $psId]);
            audit_log('payslip_status', 'staff_payslips', $psId, null, ['status' => $newSt]);
            set_flash('success', 'Pay slip marked as ' . strtoupper($newSt) . '.');
            redirect($retUrl);
        }

        if ($action === 'delete_payslip') {
            $psId = (int)($_POST['payslip_id'] ?? 0);
            $st = $pdo->prepare('SELECT * FROM staff_payslips WHERE id = ? LIMIT 1');
            $st->execute([$psId]);
            $row = $st->fetch();
            if ($row) {
                if ($row['payment_status'] === 'paid' && !is_super_admin()) {
                    throw new RuntimeException('Only Super Admin can delete a paid pay slip.');
                }
                $pdo->prepare('DELETE FROM staff_payslips WHERE id = ?')->execute([$psId]);
                audit_log('delete_payslip', 'staff_payslips', $psId, $row, null);
                set_flash('success', "Pay slip {$row['payslip_ref']} deleted.");
            }
            redirect($retUrl);
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect($retUrl);
    }
}

// ---------- Load Data for Current Month ----------
$displayStaff = $filterStaffId > 0 && isset($staffMap[$filterStaffId])
    ? [$staffMap[$filterStaffId]]
    : $allStaff;

$attMatrix = [];   // [staff_id][day_int] => row
$attTotals = [];   // [staff_id] => ['present'=>, 'half_day'=>, 'absent'=>, 'leave'=>, 'off'=>, 'working_days'=>, 'earned'=>]
$advByStaff = [];  // [staff_id] => ['total'=>, 'count'=>, 'items'=>[]]
$allMonthAdv = [];
$payslipByStaff = [];

if ($tablesReady) {
    $attQ = $pdo->prepare(
        'SELECT a.*, b.bus_code, b.registration_no
         FROM staff_attendance a
         LEFT JOIN buses b ON b.id = a.bus_id
         WHERE a.work_date BETWEEN ? AND ?
         ORDER BY a.work_date ASC'
    );
    $attQ->execute([$monthStart, $monthEnd]);
    foreach ($attQ->fetchAll() as $ar) {
        $sid = (int)$ar['staff_id'];
        $day = (int)date('j', strtotime((string)$ar['work_date']));
        $attMatrix[$sid][$day] = $ar;
        if (!isset($attTotals[$sid])) {
            $attTotals[$sid] = ['present' => 0, 'half_day' => 0, 'absent' => 0, 'leave' => 0, 'off' => 0, 'working_days' => 0.0, 'earned' => 0.0];
        }
        $stKey = (string)$ar['status'];
        if (isset($attTotals[$sid][$stKey])) {
            $attTotals[$sid][$stKey]++;
        }
        $w = att_status_weight($stKey);
        $attTotals[$sid]['working_days'] += $w;
        $attTotals[$sid]['earned'] += round($w * (float)$ar['daily_rate'], 2);
    }

    $psQ = $pdo->prepare('SELECT * FROM staff_payslips WHERE pay_month = ?');
    $psQ->execute([$month]);
    foreach ($psQ->fetchAll() as $pr) {
        $payslipByStaff[(int)$pr['staff_id']] = $pr;
    }
}

$advQ = $pdo->prepare(
    "SELECT a.*, st.full_name, st.employee_code, o.operation_ref
     FROM staff_advances a
     INNER JOIN staff st ON st.id = a.staff_id
     LEFT JOIN daily_operations o ON o.id = a.operation_id
     WHERE DATE_FORMAT(a.advance_date, '%Y-%m') = ?
     ORDER BY a.advance_date ASC, a.id ASC"
);
$advQ->execute([$month]);
$allMonthAdv = $advQ->fetchAll();
foreach ($allMonthAdv as $av) {
    $sid = (int)$av['staff_id'];
    $owed = max(0.0, (float)$av['amount'] - (float)$av['repaid_amount']);
    if (!isset($advByStaff[$sid])) {
        $advByStaff[$sid] = ['issued' => 0.0, 'repaid' => 0.0, 'owed' => 0.0, 'count' => 0, 'items' => []];
    }
    $advByStaff[$sid]['issued'] += (float)$av['amount'];
    $advByStaff[$sid]['repaid'] += (float)$av['repaid_amount'];
    $advByStaff[$sid]['owed']   += $owed;
    $advByStaff[$sid]['count']++;
    $advByStaff[$sid]['items'][] = $av;
}

// Compute unified payroll rows
$payrollRows = [];
$kpiWorkingDays = 0.0;
$kpiGross       = 0.0;
$kpiAdvances    = 0.0;
$kpiNet         = 0.0;
$payTypeTotals  = ['cash' => 0.0, 'bank' => 0.0, 'cheque' => 0.0, 'card' => 0.0];

foreach ($displayStaff as $st) {
    $sid     = (int)$st['id'];
    $tot     = $attTotals[$sid] ?? ['present' => 0, 'half_day' => 0, 'absent' => 0, 'leave' => 0, 'off' => 0, 'working_days' => 0.0, 'earned' => 0.0];
    $advInfo = $advByStaff[$sid] ?? ['issued' => 0.0, 'repaid' => 0.0, 'owed' => 0.0, 'count' => 0, 'items' => []];
    $ps      = $payslipByStaff[$sid] ?? null;

    $sMethod = $ps ? (string)$ps['salary_method'] : (($st['salary_method'] ?? 'monthly') === 'daily' ? 'daily' : 'monthly');
    $rate    = $ps ? (float)$ps['rate_amount'] : (float)($st['basic_salary'] ?? 0);
    $wDays   = $ps ? (float)$ps['working_days'] : (float)$tot['working_days'];
    $gross   = $ps ? (float)$ps['gross_salary'] : (($sMethod === 'daily') ? round($rate * $wDays, 2) : round($rate, 2));
    $allow   = $ps ? (float)$ps['allowances'] : 0.0;
    $bonus   = $ps ? (float)$ps['bonus'] : 0.0;
    $advAmt  = $ps ? (float)$ps['total_advances'] : (float)$advInfo['owed'];
    $othDed  = $ps ? (float)$ps['other_deductions'] : 0.0;
    $net     = $ps ? (float)$ps['net_payable'] : round(($gross + $allow + $bonus) - ($advAmt + $othDed), 2);
    $payMeth = $ps ? (string)$ps['payment_method'] : 'cash';
    $payStat = $ps ? (string)$ps['payment_status'] : 'not_generated';

    $formula = ($sMethod === 'daily')
        ? ('LKR ' . format_money($rate) . ' × ' . rtrim(rtrim(number_format($wDays, 2), '0'), '.') . ' = LKR ' . format_money($gross))
        : ('Monthly: LKR ' . format_money($rate) . ' (' . rtrim(rtrim(number_format($wDays, 2), '0'), '.') . 'd)');

    $kpiWorkingDays += $wDays;
    $kpiGross       += $gross;
    $kpiAdvances    += $advAmt;
    $kpiNet         += $net;
    if (isset($payTypeTotals[$payMeth])) {
        $payTypeTotals[$payMeth] += $net;
    }

    $payrollRows[] = [
        'staff'       => $st,
        'sid'         => $sid,
        'tot'         => $tot,
        'live_days'   => (float)$tot['working_days'],
        'live_adv'    => (float)$advInfo['owed'],
        'adv_count'   => (int)$advInfo['count'],
        'ps'          => $ps,
        's_method'    => $sMethod,
        'rate'        => $rate,
        'w_days'      => $wDays,
        'gross'       => $gross,
        'allow'       => $allow,
        'bonus'       => $bonus,
        'adv_amt'     => $advAmt,
        'oth_ded'     => $othDed,
        'net'         => $net,
        'pay_method'  => $payMeth,
        'pay_ref'     => $ps['payment_ref'] ?? '',
        'pay_status'  => $payStat,
        'notes'       => $ps['notes'] ?? '',
        'formula'     => $formula,
    ];
}

// ---------- CSV Export ----------
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    audit_log('export_payslips_csv', 'staff_payslips', null, null, ['month' => $month, 'rows' => count($payrollRows)]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="JCC-Attendance-PaySlips-' . $month . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, [COMPANY_NAME . ' — Attendance & Pay Slips Register (' . $month . ')']);
    fputcsv($out, ['Payslip Ref', 'Emp Code', 'Full Name', 'Position', 'Salary Method', 'Rate (LKR)', 'Working Days', 'Formula', 'Gross (LKR)', 'Allowances (LKR)', 'Bonus (LKR)', 'Advances (LKR)', 'Other Deductions (LKR)', 'Net Payable (LKR)', 'Payment Type', 'Payment Ref', 'Status', 'Notes']);
    foreach ($payrollRows as $r) {
        fputcsv($out, [
            $r['ps']['payslip_ref'] ?? 'PREVIEW',
            $r['staff']['employee_code'],
            $r['staff']['full_name'],
            $r['staff']['position'],
            strtoupper($r['s_method']),
            number_format($r['rate'], 2, '.', ''),
            number_format($r['w_days'], 2, '.', ''),
            $r['formula'],
            number_format($r['gross'], 2, '.', ''),
            number_format($r['allow'], 2, '.', ''),
            number_format($r['bonus'], 2, '.', ''),
            number_format($r['adv_amt'], 2, '.', ''),
            number_format($r['oth_ded'], 2, '.', ''),
            number_format($r['net'], 2, '.', ''),
            strtoupper($r['pay_method']),
            $r['pay_ref'],
            strtoupper(str_replace('_', ' ', $r['pay_status'])),
            $r['notes'],
        ]);
    }
    fputcsv($out, ['', '', 'GRAND TOTAL', '', '', '', number_format($kpiWorkingDays, 2, '.', ''), '', number_format($kpiGross, 2, '.', ''), '', '', number_format($kpiAdvances, 2, '.', ''), '', number_format($kpiNet, 2, '.', ''), '', '', '', '']);
    fclose($out);
    exit;
}

$extraHead = '<style>
.jcc-att-btn-grad{background:linear-gradient(135deg,#00A8E8 0%,#1D4ED8 55%,#3730A3 100%);color:#fff!important;border:0;}
.jcc-att-btn-grad:hover{filter:brightness(1.08);color:#fff!important;}
.jcc-att-table th.att-day{min-width:30px;padding:.35rem .15rem!important;font-size:.66rem;text-align:center;}
.jcc-att-table th.att-sun{background:#1e293b!important;color:#38BDF8!important;}
.jcc-att-table td.att-cell{padding:.22rem .1rem!important;text-align:center;vertical-align:middle;}
.att-pill{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:6px;font-size:.68rem;font-weight:800;border:1px solid transparent;cursor:pointer;transition:.12s;text-decoration:none;background:rgba(148,163,184,.12);color:#94a3b8;}
.att-pill:hover{transform:scale(1.1);border-color:#2563EB;}
.att-pill.st-present{background:rgba(22,163,74,.16);color:#15803D;border-color:rgba(22,163,74,.3);}
.att-pill.st-half_day{background:rgba(2,132,199,.18);color:#0369A1;border-color:rgba(2,132,199,.35);}
.att-pill.st-absent{background:rgba(220,38,38,.15);color:#B91C1C;border-color:rgba(220,38,38,.3);}
.att-pill.st-leave{background:rgba(100,116,139,.18);color:#334155;border-color:rgba(100,116,139,.3);}
.att-pill.st-off{background:rgba(71,85,105,.12);color:#64748B;border-color:rgba(71,85,105,.22);}
[data-theme="dark"] .att-pill.st-present{color:#4ADE80;}
[data-theme="dark"] .att-pill.st-half_day{color:#38BDF8;}
[data-theme="dark"] .att-pill.st-absent{color:#F87171;}
[data-theme="dark"] .att-pill.st-leave{color:#CBD5E1;}
[data-theme="dark"] .att-pill.st-off{color:#94A3B8;}
.jcc-formula-chip{font-family:Inter,monospace;font-size:.76rem;font-weight:700;background:rgba(29,78,216,.08);color:#1D4ED8;border:1px solid rgba(29,78,216,.22);border-radius:6px;padding:3px 7px;white-space:nowrap;}
[data-theme="dark"] .jcc-formula-chip{background:rgba(56,189,248,.12);color:#38BDF8;border-color:rgba(56,189,248,.28);}
.jcc-ps-tabs .nav-link{color:#475569;font-weight:600;border-radius:8px;padding:.45rem .9rem;}
.jcc-ps-tabs .nav-link.active{background:linear-gradient(135deg,#00A8E8 0%,#1D4ED8 55%,#3730A3 100%);color:#fff;}
[data-theme="dark"] .jcc-ps-tabs .nav-link{color:#CBD5E1;}
</style>';

require dirname(__DIR__) . '/includes/header.php';
?>

<?php if (!$tablesReady): ?>
    <div class="alert alert-danger border-0 shadow-sm mb-4">
        <h6 class="fw-bold mb-1"><i class="fa-solid fa-database me-2"></i>Database Migration Required</h6>
        <p class="mb-0 small">Please import <code>database/upgrade_attendance_payslips.sql</code> in phpMyAdmin (both locally and on <strong>jcc.lk</strong>) to enable Attendance tracking &amp; Pay Slip generation.</p>
    </div>
<?php endif; ?>

<!-- KPI Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="kpi-label">Active Staff Shown</div>
            <div class="kpi-value fs-4"><?= count($displayStaff) ?></div>
            <div class="small text-muted">Month: <?= e(date('F Y', strtotime($monthStart))) ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="kpi-label">Total Working Days</div>
            <div class="kpi-value fs-4"><?= rtrim(rtrim(number_format($kpiWorkingDays, 2), '0'), '.') ?> <span class="fs-6 fw-normal text-muted">days</span></div>
            <div class="small text-muted">Auto-synced + manual</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="kpi-label">Gross Salary (Rate × Days)</div>
            <div class="kpi-value fs-5 text-primary">LKR <?= e(format_money($kpiGross)) ?></div>
            <div class="small text-muted">Advances: LKR <?= e(format_money($kpiAdvances)) ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card" style="border-top:3px solid #1D4ED8">
            <div class="kpi-label">Total Net Payable</div>
            <div class="kpi-value fs-5" style="color:#1D4ED8">LKR <?= e(format_money($kpiNet)) ?></div>
            <div class="small text-muted">After advances &amp; deductions</div>
        </div>
    </div>
</div>

<!-- Filter & Action Toolbar -->
<div class="erp-panel mb-3">
    <div class="p-3 d-flex flex-wrap justify-content-between align-items-end gap-2">
        <form method="get" class="d-flex flex-wrap align-items-end gap-2">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <div>
                <label class="form-label small fw-semibold mb-1">Month (1–<?= $daysInMonth ?>)</label>
                <input type="month" name="month" class="form-control form-control-sm" value="<?= e($month) ?>" onchange="this.form.submit()">
            </div>
            <div>
                <label class="form-label small fw-semibold mb-1">Employee Filter</label>
                <select name="staff_id" class="form-select form-select-sm" style="min-width:190px" onchange="this.form.submit()">
                    <option value="">All Active Staff (<?= count($allStaff) ?>)</option>
                    <?php foreach ($allStaff as $st): ?>
                        <option value="<?= (int)$st['id'] ?>" <?= $filterStaffId === (int)$st['id'] ? 'selected' : '' ?>>
                            <?= e($st['full_name']) ?> (<?= e($st['employee_code']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-filter me-1"></i>Apply</button>
        </form>

        <div class="d-flex flex-wrap gap-2">
            <?php if ($canManage && $tablesReady): ?>
                <form method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="sync_daily_ops">
                    <input type="hidden" name="month" value="<?= e($month) ?>">
                    <input type="hidden" name="tab" value="<?= e($tab) ?>">
                    <input type="hidden" name="filter_staff_id" value="<?= $filterStaffId ?>">
                    <button type="submit" class="btn btn-sm jcc-att-btn-grad fw-semibold" data-confirm="Auto-sync Driver & Conductor attendance from Daily Operations for <?= e($month) ?>? Existing manual edits will be preserved.">
                        <i class="fa-solid fa-arrows-rotate me-1"></i>Auto-Sync Daily Jobs
                    </button>
                </form>
                <form method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="generate_all_payslips">
                    <input type="hidden" name="month" value="<?= e($month) ?>">
                    <input type="hidden" name="tab" value="<?= e($tab) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-primary fw-semibold" data-confirm="Generate / refresh draft pay slips for all active staff for <?= e($month) ?>?">
                        <i class="fa-solid fa-wand-magic-sparkles me-1"></i>Generate All Slips
                    </button>
                </form>
            <?php endif; ?>
            <a href="<?= e(url('admin/employees/payslip-pdf.php?month=' . urlencode($month) . '&all=1' . ($filterStaffId ? '&staff_id=' . $filterStaffId : ''))) ?>" target="_blank" class="btn btn-sm btn-danger fw-semibold">
                <i class="fa-solid fa-file-pdf me-1"></i>Batch PDF (All)
            </a>
            <a href="<?= e(url('admin/employees/attendance.php?month=' . urlencode($month) . '&export=csv' . ($filterStaffId ? '&staff_id=' . $filterStaffId : ''))) ?>" class="btn btn-sm btn-success fw-semibold">
                <i class="fa-solid fa-file-csv me-1"></i>Export CSV
            </a>
        </div>
    </div>
</div>

<!-- Navigation Tabs -->
<ul class="nav jcc-ps-tabs gap-2 mb-3">
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'matrix' ? 'active' : '' ?>" href="<?= e(url('admin/employees/attendance.php?month=' . urlencode($month) . '&tab=matrix' . ($filterStaffId ? '&staff_id=' . $filterStaffId : ''))) ?>">
            <i class="fa-solid fa-table-cells me-1"></i>1–<?= $daysInMonth ?> Days Attendance Matrix
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'payslips' ? 'active' : '' ?>" href="<?= e(url('admin/employees/attendance.php?month=' . urlencode($month) . '&tab=payslips' . ($filterStaffId ? '&staff_id=' . $filterStaffId : ''))) ?>">
            <i class="fa-solid fa-file-invoice-dollar me-1"></i>Pay Slip Generator &amp; Checker
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'summary' ? 'active' : '' ?>" href="<?= e(url('admin/employees/attendance.php?month=' . urlencode($month) . '&tab=summary' . ($filterStaffId ? '&staff_id=' . $filterStaffId : ''))) ?>">
            <i class="fa-solid fa-list-check me-1"></i>Summary &amp; Advances Breakdown
        </a>
    </li>
</ul>

<?php if ($tab === 'matrix'): ?>
<!-- TAB 1: 1–31 Days Attendance Matrix -->
<div class="erp-panel">
    <div class="erp-panel-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="mb-0"><i class="fa-solid fa-calendar-check me-2 text-primary"></i>Attendance Matrix — <?= e(date('F Y', strtotime($monthStart))) ?></h6>
        <div class="d-flex flex-wrap gap-2 small">
            <span><span class="att-pill st-present" style="width:20px;height:20px">P</span> Present (1)</span>
            <span><span class="att-pill st-half_day" style="width:20px;height:20px">H</span> Half (0.5)</span>
            <span><span class="att-pill st-absent" style="width:20px;height:20px">A</span> Absent</span>
            <span><span class="att-pill st-leave" style="width:20px;height:20px">L</span> Leave</span>
            <span><span class="att-pill st-off" style="width:20px;height:20px">O</span> Off</span>
            <span class="text-muted"><i class="fa-solid fa-bolt text-primary"></i> = Daily Op Sync</span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-bordered table-hover mb-0 jcc-att-table">
            <thead>
                <tr>
                    <th style="min-width:190px;position:sticky;left:0;z-index:2;background:#0B1F3A">Employee</th>
                    <?php for ($d = 1; $d <= $daysInMonth; $d++):
                        $ds = $month . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
                        $isSun = ((int)date('w', strtotime($ds)) === 0);
                    ?>
                        <th class="att-day <?= $isSun ? 'att-sun' : '' ?>" title="<?= e(date('D, d M Y', strtotime($ds))) ?>">
                            <div><?= $d ?></div>
                            <div style="font-size:.55rem;opacity:.75"><?= e(substr(date('D', strtotime($ds)), 0, 1)) ?></div>
                        </th>
                    <?php endfor; ?>
                    <th class="text-center" style="min-width:60px">Days</th>
                    <th class="text-end" style="min-width:140px">Rate × Days</th>
                    <th class="text-end" style="min-width:95px">Advance</th>
                    <th class="text-end" style="min-width:105px">Net Due</th>
                    <th class="text-center" style="min-width:58px">PDF</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$payrollRows): ?>
                    <tr><td colspan="<?= $daysInMonth + 6 ?>" class="text-center py-4 text-muted">No active staff found.</td></tr>
                <?php endif; ?>
                <?php foreach ($payrollRows as $row):
                    $st = $row['staff'];
                    $sid = $row['sid'];
                    $defRate = att_default_daily_rate($st);
                ?>
                    <tr>
                        <td style="position:sticky;left:0;z-index:1;background:inherit">
                            <div class="fw-bold small lh-sm"><?= e($st['full_name']) ?></div>
                            <div class="text-muted" style="font-size:.68rem">
                                <?= e($st['employee_code']) ?> &bull; <?= e(ucfirst($row['s_method'])) ?>
                                (LKR <?= e(format_money($row['rate'])) ?>)
                            </div>
                        </td>
                        <?php for ($d = 1; $d <= $daysInMonth; $d++):
                            $ds = $month . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
                            $cell = $attMatrix[$sid][$d] ?? null;
                            $cst = $cell ? (string)$cell['status'] : '';
                            $lbl = match ($cst) {
                                'present'  => 'P',
                                'half_day' => 'H',
                                'absent'   => 'A',
                                'leave'    => 'L',
                                'off'      => 'O',
                                default    => '·',
                            };
                            $tip = $cell
                                ? ($ds . ' — ' . ucwords(str_replace('_', ' ', $cst)) . ($cell['bus_code'] ? ' | ' . $cell['bus_code'] : '') . ' | ' . ($cell['source'] === 'daily_ops' ? 'Daily Op' : 'Manual') . ($cell['notes'] ? ' | ' . $cell['notes'] : ''))
                                : ($ds . ' — Click to mark');
                            $cData = [
                                'staff_id'   => $sid,
                                'staff_name' => $st['full_name'],
                                'work_date'  => $ds,
                                'status'     => $cst ?: 'present',
                                'bus_id'     => $cell ? (int)($cell['bus_id'] ?? 0) : 0,
                                'daily_rate' => $cell ? (float)$cell['daily_rate'] : $defRate,
                                'notes'      => $cell ? (string)($cell['notes'] ?? '') : '',
                                'exists'     => (bool)$cell,
                            ];
                        ?>
                            <td class="att-cell">
                                <?php if ($canManage && $tablesReady): ?>
                                    <button type="button" class="att-pill <?= $cst ? 'st-' . e($cst) : '' ?> btn-att-cell"
                                        title="<?= e($tip) ?>"
                                        data-cell='<?= e(json_encode($cData, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'><?= $lbl ?><?= ($cell && $cell['source'] === 'daily_ops') ? '<sup style="font-size:.42rem">•</sup>' : '' ?></button>
                                <?php else: ?>
                                    <span class="att-pill <?= $cst ? 'st-' . e($cst) : '' ?>" title="<?= e($tip) ?>"><?= $lbl ?></span>
                                <?php endif; ?>
                            </td>
                        <?php endfor; ?>
                        <td class="text-center fw-bold tabular-nums"><?= rtrim(rtrim(number_format($row['w_days'], 2), '0'), '.') ?></td>
                        <td class="text-end tabular-nums small">
                            <div class="fw-bold text-primary">LKR <?= e(format_money($row['gross'])) ?></div>
                            <div class="text-muted" style="font-size:.66rem">
                                <?= $row['s_method'] === 'daily' ? (e(format_money($row['rate'])) . ' × ' . rtrim(rtrim(number_format($row['w_days'], 2), '0'), '.')) : 'Monthly Base' ?>
                            </div>
                        </td>
                        <td class="text-end tabular-nums small <?= $row['adv_amt'] > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= e(format_money($row['adv_amt'])) ?></td>
                        <td class="text-end tabular-nums fw-bold small"><?= e(format_money($row['net'])) ?></td>
                        <td class="text-center">
                            <a href="<?= e(url('admin/employees/payslip-pdf.php?staff_id=' . $sid . '&month=' . urlencode($month))) ?>" target="_blank" class="btn btn-sm btn-outline-danger py-0 px-2" title="Open Pay Slip PDF"><i class="fa-solid fa-file-pdf"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-primary fw-bold">
                    <td colspan="<?= $daysInMonth + 1 ?>" class="text-end">GRAND TOTAL (<?= count($payrollRows) ?> staff)</td>
                    <td class="text-center tabular-nums"><?= rtrim(rtrim(number_format($kpiWorkingDays, 2), '0'), '.') ?></td>
                    <td class="text-end tabular-nums">LKR <?= e(format_money($kpiGross)) ?></td>
                    <td class="text-end tabular-nums text-danger">LKR <?= e(format_money($kpiAdvances)) ?></td>
                    <td class="text-end tabular-nums">LKR <?= e(format_money($kpiNet)) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php elseif ($tab === 'payslips'): ?>
<!-- TAB 2: Pay Slip Generator & Checker -->
<div class="erp-panel">
    <div class="erp-panel-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="mb-0"><i class="fa-solid fa-file-invoice-dollar me-2 text-primary"></i>Pay Slip Generator &amp; Checker — <?= e(date('F Y', strtotime($monthStart))) ?></h6>
        <span class="small text-muted">Formula: <strong>Daily Rate × Working Days = Gross</strong> &minus; Advances &minus; Deductions = Net Payable</span>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th class="text-center">Work Days</th>
                    <th>Calculation Formula (Rate × Days = Gross)</th>
                    <th class="text-end">Allow / Bonus</th>
                    <th class="text-end">Advances (Auto)</th>
                    <th class="text-end">Deductions</th>
                    <th class="text-end">Net Payable</th>
                    <th class="text-center">Pay Type</th>
                    <th class="text-center">Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$payrollRows): ?>
                    <tr><td colspan="10" class="text-center py-4 text-muted">No active staff found.</td></tr>
                <?php endif; ?>
                <?php foreach ($payrollRows as $r):
                    $st = $r['staff'];
                    $sid = $r['sid'];
                    $ps = $r['ps'];
                    $badgeCls = match ($r['pay_status']) {
                        'paid'     => 'success',
                        'verified' => 'primary',
                        'draft'    => 'info text-dark',
                        default    => 'secondary',
                    };
                    $pmBadge = match ($r['pay_method']) {
                        'bank'   => 'bg-primary-subtle text-primary',
                        'cheque' => 'bg-info-subtle text-info-emphasis',
                        'card'   => 'bg-dark text-white',
                        default  => 'bg-success-subtle text-success',
                    };
                    $modalData = [
                        'staff_id'     => $sid,
                        'staff_name'   => $st['full_name'],
                        'pay_month'    => $month,
                        'salary_method'=> $r['s_method'],
                        'rate_amount'  => $r['rate'],
                        'working_days' => $r['w_days'],
                        'live_days'    => $r['live_days'],
                        'allowances'   => $r['allow'],
                        'bonus'        => $r['bonus'],
                        'live_adv'     => $r['live_adv'],
                        'total_adv'    => $r['adv_amt'],
                        'other_ded'    => $r['oth_ded'],
                        'payment_method' => $r['pay_method'],
                        'payment_ref'    => $r['pay_ref'],
                        'payment_status' => $ps ? $r['pay_status'] : 'draft',
                        'notes'          => $r['notes'],
                    ];
                ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?= e($st['full_name']) ?></div>
                            <div class="small text-muted">
                                <?= e($st['employee_code']) ?> &bull; <?= e($st['position']) ?>
                                <?php if ($ps): ?><span class="badge bg-light text-dark border ms-1"><?= e($ps['payslip_ref']) ?></span><?php endif; ?>
                            </div>
                        </td>
                        <td class="text-center tabular-nums">
                            <span class="fw-bold fs-6"><?= rtrim(rtrim(number_format($r['w_days'], 2), '0'), '.') ?></span>
                            <div class="text-muted" style="font-size:.66rem">P:<?= $r['tot']['present'] ?> H:<?= $r['tot']['half_day'] ?> A:<?= $r['tot']['absent'] ?></div>
                        </td>
                        <td>
                            <span class="jcc-formula-chip"><?= e($r['formula']) ?></span>
                            <div class="small text-muted mt-1"><?= strtoupper($r['s_method']) ?> basis</div>
                        </td>
                        <td class="text-end tabular-nums small">LKR <?= e(format_money($r['allow'] + $r['bonus'])) ?></td>
                        <td class="text-end tabular-nums small">
                            <div class="<?= $r['adv_amt'] > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>">LKR <?= e(format_money($r['adv_amt'])) ?></div>
                            <?php if ($r['adv_count'] > 0): ?><span class="badge bg-danger-subtle text-danger" style="font-size:.63rem"><?= $r['adv_count'] ?> item(s)</span><?php endif; ?>
                        </td>
                        <td class="text-end tabular-nums small">LKR <?= e(format_money($r['oth_ded'])) ?></td>
                        <td class="text-end tabular-nums fw-bold" style="color:#1D4ED8">LKR <?= e(format_money($r['net'])) ?></td>
                        <td class="text-center">
                            <span class="badge <?= $pmBadge ?> text-uppercase"><?= e($r['pay_method']) ?></span>
                            <?php if ($r['pay_ref']): ?><div class="text-muted" style="font-size:.64rem"><?= e($r['pay_ref']) ?></div><?php endif; ?>
                        </td>
                        <td class="text-center"><span class="badge bg-<?= $badgeCls ?> text-uppercase"><?= e(str_replace('_', ' ', $r['pay_status'])) ?></span></td>
                        <td class="text-end text-nowrap">
                            <?php if ($canManage && $tablesReady): ?>
                                <button type="button" class="btn btn-sm jcc-att-btn-grad btn-gen-ps" title="Generate / Edit Pay Slip" data-ps='<?= e(json_encode($modalData, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'><i class="fa-solid fa-pen-to-square"></i></button>
                                <?php if ($ps && $ps['payment_status'] === 'draft'): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="set_payslip_status">
                                        <input type="hidden" name="payslip_id" value="<?= (int)$ps['id'] ?>">
                                        <input type="hidden" name="payment_status" value="verified">
                                        <input type="hidden" name="month" value="<?= e($month) ?>">
                                        <input type="hidden" name="tab" value="payslips">
                                        <button type="submit" class="btn btn-sm btn-outline-primary" title="Verify Pay Slip"><i class="fa-solid fa-check-double"></i></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($ps && $ps['payment_status'] !== 'paid'): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="set_payslip_status">
                                        <input type="hidden" name="payslip_id" value="<?= (int)$ps['id'] ?>">
                                        <input type="hidden" name="payment_status" value="paid">
                                        <input type="hidden" name="month" value="<?= e($month) ?>">
                                        <input type="hidden" name="tab" value="payslips">
                                        <button type="submit" class="btn btn-sm btn-outline-success" title="Mark Paid" data-confirm="Mark <?= e($ps['payslip_ref']) ?> as PAID?"><i class="fa-solid fa-circle-check"></i></button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                            <a href="<?= e(url('admin/employees/payslip-pdf.php?staff_id=' . $sid . '&month=' . urlencode($month))) ?>" target="_blank" class="btn btn-sm btn-outline-danger" title="Print / PDF Checker"><i class="fa-solid fa-file-pdf"></i></a>
                            <?php if ($canManage && $tablesReady && $ps): ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_payslip">
                                    <input type="hidden" name="payslip_id" value="<?= (int)$ps['id'] ?>">
                                    <input type="hidden" name="month" value="<?= e($month) ?>">
                                    <input type="hidden" name="tab" value="payslips">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Delete Pay Slip" data-confirm="Delete pay slip <?= e($ps['payslip_ref']) ?>?"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-primary fw-bold">
                    <td>GRAND TOTAL (<?= count($payrollRows) ?>)</td>
                    <td class="text-center tabular-nums"><?= rtrim(rtrim(number_format($kpiWorkingDays, 2), '0'), '.') ?></td>
                    <td class="tabular-nums">Gross: LKR <?= e(format_money($kpiGross)) ?></td>
                    <td></td>
                    <td class="text-end tabular-nums text-danger">LKR <?= e(format_money($kpiAdvances)) ?></td>
                    <td></td>
                    <td class="text-end tabular-nums">LKR <?= e(format_money($kpiNet)) ?></td>
                    <td colspan="3"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php else: ?>
<!-- TAB 3: Payment Type Summary & Itemized Advances Breakdown -->
<div class="row g-3 mb-4">
    <?php foreach (['cash' => ['Cash', 'fa-money-bill-wave'], 'bank' => ['Bank Transfer', 'fa-building-columns'], 'cheque' => ['Cheque', 'fa-money-check'], 'card' => ['Card', 'fa-credit-card']] as $pk => $pm): ?>
        <div class="col-6 col-xl-3">
            <div class="kpi-card">
                <div class="kpi-label"><i class="fa-solid <?= $pm[1] ?> me-1 text-primary"></i><?= e($pm[0]) ?> Total</div>
                <div class="kpi-value fs-5">LKR <?= e(format_money($payTypeTotals[$pk])) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="erp-panel mb-4">
    <div class="erp-panel-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0"><i class="fa-solid fa-hand-holding-dollar me-2 text-danger"></i>Itemized Staff Advances (One by One) — <?= e(date('F Y', strtotime($monthStart))) ?></h6>
        <span class="badge bg-danger-subtle text-danger"><?= count($allMonthAdv) ?> record(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Employee</th>
                    <th>Source</th>
                    <th>Reason / Description</th>
                    <th class="text-end">Amount (LKR)</th>
                    <th class="text-end">Repaid</th>
                    <th class="text-end">Balance</th>
                    <th class="text-center">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$allMonthAdv): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted">No staff advances recorded for <?= e($month) ?>.</td></tr>
                <?php endif; ?>
                <?php $sumAdvAmt = 0; $sumAdvRep = 0; $sumAdvBal = 0;
                foreach ($allMonthAdv as $av):
                    if ($filterStaffId > 0 && (int)$av['staff_id'] !== $filterStaffId) continue;
                    $bal = max(0.0, (float)$av['amount'] - (float)$av['repaid_amount']);
                    $sumAdvAmt += (float)$av['amount'];
                    $sumAdvRep += (float)$av['repaid_amount'];
                    $sumAdvBal += $bal;
                ?>
                    <tr>
                        <td class="text-nowrap small"><?= e(format_date($av['advance_date'])) ?></td>
                        <td><strong><?= e($av['full_name']) ?></strong> <span class="small text-muted">(<?= e($av['employee_code']) ?>)</span></td>
                        <td>
                            <?php if (($av['source_type'] ?? 'manual') !== 'manual'): ?>
                                <span class="badge bg-primary-subtle text-primary"><i class="fa-solid fa-bolt me-1"></i><?= e($av['operation_ref'] ?: 'Daily Op') ?></span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark border">Manual</span>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= e($av['reason'] ?: '—') ?></td>
                        <td class="text-end tabular-nums fw-semibold"><?= e(format_money($av['amount'])) ?></td>
                        <td class="text-end tabular-nums text-success"><?= e(format_money($av['repaid_amount'])) ?></td>
                        <td class="text-end tabular-nums fw-bold <?= $bal > 0 ? 'text-danger' : 'text-muted' ?>"><?= e(format_money($bal)) ?></td>
                        <td class="text-center"><span class="badge bg-<?= $av['status'] === 'settled' ? 'success' : ($av['status'] === 'partial' ? 'info text-dark' : 'danger') ?> text-uppercase"><?= e($av['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-primary fw-bold">
                    <td colspan="4" class="text-end">TOTAL ADVANCES</td>
                    <td class="text-end tabular-nums">LKR <?= e(format_money($sumAdvAmt)) ?></td>
                    <td class="text-end tabular-nums text-success">LKR <?= e(format_money($sumAdvRep)) ?></td>
                    <td class="text-end tabular-nums text-danger">LKR <?= e(format_money($sumAdvBal)) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Modal: Mark / Edit Attendance Cell -->
<div class="modal fade" id="attModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content" id="attForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_attendance" id="attAction">
            <input type="hidden" name="staff_id" id="attStaffId">
            <input type="hidden" name="work_date" id="attWorkDate">
            <input type="hidden" name="month" value="<?= e($month) ?>">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <input type="hidden" name="filter_staff_id" value="<?= $filterStaffId ?>">
            <div class="modal-header jcc-att-btn-grad">
                <h6 class="modal-title fw-bold mb-0"><i class="fa-solid fa-calendar-check me-2"></i>Mark Attendance — <span id="attTitleStaff"></span></h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-6">
                    <label class="form-label small fw-semibold">Work Date</label>
                    <input type="text" id="attDateDisplay" class="form-control form-control-sm" readonly>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Status *</label>
                    <select name="status" id="attStatus" class="form-select form-select-sm" required>
                        <option value="present">Present (1.0 day)</option>
                        <option value="half_day">Half Day (0.5 day)</option>
                        <option value="absent">Absent (0 day)</option>
                        <option value="leave">Leave (0 day)</option>
                        <option value="off">Off Day (0 day)</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Assigned Bus</label>
                    <select name="bus_id" id="attBusId" class="form-select form-select-sm">
                        <option value="">— None / General —</option>
                        <?php foreach ($buses as $b): ?>
                            <option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code']) ?> (<?= e($b['registration_no']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold">Daily Rate (LKR)</label>
                    <input type="text" name="daily_rate" id="attRate" class="form-control form-control-sm" placeholder="e.g. 3,000.00">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Notes</label>
                    <input type="text" name="notes" id="attNotes" class="form-control form-control-sm" maxlength="255" placeholder="Optional trip / shift note">
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-sm btn-outline-danger d-none" id="btnDelAtt"><i class="fa-solid fa-trash me-1"></i>Clear Entry</button>
                <div class="ms-auto d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm jcc-att-btn-grad fw-bold"><i class="fa-solid fa-save me-1"></i>Save Attendance</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Generate / Edit Pay Slip -->
<div class="modal fade" id="psModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content" id="psForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_payslip">
            <input type="hidden" name="staff_id" id="psStaffId">
            <input type="hidden" name="pay_month" id="psPayMonth" value="<?= e($month) ?>">
            <input type="hidden" name="month" value="<?= e($month) ?>">
            <input type="hidden" name="tab" value="payslips">
            <input type="hidden" name="filter_staff_id" value="<?= $filterStaffId ?>">
            <div class="modal-header jcc-att-btn-grad">
                <h6 class="modal-title fw-bold mb-0"><i class="fa-solid fa-file-invoice-dollar me-2"></i>Pay Slip — <span id="psTitleStaff"></span> (<?= e($month) ?>)</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-3">
                <!-- Live Formula Banner -->
                <div class="col-12">
                    <div class="p-3 rounded-3 border" style="background:rgba(29,78,216,.06);border-color:rgba(29,78,216,.25)!important">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <div class="small text-muted fw-semibold text-uppercase">Salary Calculation Formula</div>
                                <div class="fw-bold fs-6" style="color:#1D4ED8" id="psFormulaPreview">LKR 0.00 × 0 = LKR 0.00</div>
                            </div>
                            <div class="text-end">
                                <div class="small text-muted fw-semibold text-uppercase">Net Payable</div>
                                <div class="fw-bold fs-4" style="color:#0B1F3A" id="psNetPreview">LKR 0.00</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Salary Method</label>
                    <select name="salary_method" id="psMethod" class="form-select form-select-sm ps-calc">
                        <option value="daily">Daily (Rate × Working Days)</option>
                        <option value="monthly">Monthly Fixed Base</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Rate / Basic (LKR)</label>
                    <input type="text" name="rate_amount" id="psRate" class="form-control form-control-sm ps-calc" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Working Days <span class="text-muted" id="psLiveDaysHint"></span></label>
                    <input type="number" step="0.5" min="0" max="31" name="working_days" id="psDays" class="form-control form-control-sm ps-calc" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Allowances (LKR)</label>
                    <input type="text" name="allowances" id="psAllow" class="form-control form-control-sm ps-calc" value="0.00">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Bonus (LKR)</label>
                    <input type="text" name="bonus" id="psBonus" class="form-control form-control-sm ps-calc" value="0.00">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Advances (Auto)</label>
                    <input type="text" name="total_advances" id="psAdv" class="form-control form-control-sm ps-calc" readonly>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="override_advances" value="1" id="psOverrideAdv">
                        <label class="form-check-label" style="font-size:.68rem" for="psOverrideAdv">Override auto sum</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Other Deductions</label>
                    <input type="text" name="other_deductions" id="psDed" class="form-control form-control-sm ps-calc" value="0.00">
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Payment Type *</label>
                    <select name="payment_method" id="psPayMeth" class="form-select form-select-sm">
                        <option value="cash">Cash</option>
                        <option value="bank">Bank Transfer</option>
                        <option value="cheque">Cheque</option>
                        <option value="card">Card</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Payment Reference / Cheque #</label>
                    <input type="text" name="payment_ref" id="psPayRef" class="form-control form-control-sm" maxlength="80" placeholder="Optional slip / cheque #">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Checker Status</label>
                    <select name="payment_status" id="psStatus" class="form-select form-select-sm">
                        <option value="draft">Draft</option>
                        <option value="verified">Verified (Checked)</option>
                        <option value="paid">Paid</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Notes</label>
                    <input type="text" name="notes" id="psNotes" class="form-control form-control-sm" maxlength="255" placeholder="Optional remarks shown on pay slip PDF">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm jcc-att-btn-grad fw-bold"><i class="fa-solid fa-save me-1"></i>Save Pay Slip</button>
            </div>
        </form>
    </div>
</div>

<script>
(function(){
    function parseNum(v){
        if (v === null || v === undefined) return 0;
        var n = parseFloat(String(v).replace(/,/g, '').trim());
        return isNaN(n) ? 0 : n;
    }
    function fmt(n){
        return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Attendance Matrix cell modal
    var attModalEl = document.getElementById('attModal');
    var attModal = attModalEl ? new bootstrap.Modal(attModalEl) : null;
    document.querySelectorAll('.btn-att-cell').forEach(function(btn){
        btn.addEventListener('click', function(){
            var d = JSON.parse(btn.getAttribute('data-cell') || '{}');
            document.getElementById('attAction').value = 'mark_attendance';
            document.getElementById('attStaffId').value = d.staff_id || '';
            document.getElementById('attWorkDate').value = d.work_date || '';
            document.getElementById('attDateDisplay').value = d.work_date || '';
            document.getElementById('attTitleStaff').textContent = d.staff_name || '';
            document.getElementById('attStatus').value = d.status || 'present';
            document.getElementById('attBusId').value = d.bus_id ? String(d.bus_id) : '';
            document.getElementById('attRate').value = fmt(d.daily_rate || 0);
            document.getElementById('attNotes').value = d.notes || '';
            var delBtn = document.getElementById('btnDelAtt');
            if (delBtn) {
                if (d.exists) delBtn.classList.remove('d-none');
                else delBtn.classList.add('d-none');
            }
            if (attModal) attModal.show();
        });
    });
    var delAttBtn = document.getElementById('btnDelAtt');
    if (delAttBtn) {
        delAttBtn.addEventListener('click', function(){
            document.getElementById('attAction').value = 'delete_attendance';
            document.getElementById('attForm').submit();
        });
    }

    // Pay Slip modal & live formula calculator
    var psModalEl = document.getElementById('psModal');
    var psModal = psModalEl ? new bootstrap.Modal(psModalEl) : null;
    function recalcPs(){
        var method = document.getElementById('psMethod').value;
        var rate   = parseNum(document.getElementById('psRate').value);
        var days   = parseNum(document.getElementById('psDays').value);
        var allow  = parseNum(document.getElementById('psAllow').value);
        var bonus  = parseNum(document.getElementById('psBonus').value);
        var adv    = parseNum(document.getElementById('psAdv').value);
        var ded    = parseNum(document.getElementById('psDed').value);
        var gross  = method === 'daily' ? (rate * days) : rate;
        var net    = (gross + allow + bonus) - (adv + ded);
        var fText  = method === 'daily'
            ? ('LKR ' + fmt(rate) + ' × ' + days + ' Days = LKR ' + fmt(gross))
            : ('Monthly Fixed: LKR ' + fmt(rate) + ' (' + days + ' Days Recorded)');
        document.getElementById('psFormulaPreview').textContent = fText;
        document.getElementById('psNetPreview').textContent = 'LKR ' + fmt(net);
    }

    document.querySelectorAll('.btn-gen-ps').forEach(function(btn){
        btn.addEventListener('click', function(){
            var d = JSON.parse(btn.getAttribute('data-ps') || '{}');
            document.getElementById('psStaffId').value = d.staff_id || '';
            document.getElementById('psPayMonth').value = d.pay_month || '';
            document.getElementById('psTitleStaff').textContent = d.staff_name || '';
            document.getElementById('psMethod').value = d.salary_method || 'monthly';
            document.getElementById('psRate').value = fmt(d.rate_amount || 0);
            document.getElementById('psDays').value = d.working_days || 0;
            document.getElementById('psLiveDaysHint').textContent = '(Att: ' + (d.live_days || 0) + ')';
            document.getElementById('psAllow').value = fmt(d.allowances || 0);
            document.getElementById('psBonus').value = fmt(d.bonus || 0);
            document.getElementById('psAdv').value = fmt(d.total_adv || 0);
            document.getElementById('psAdv').readOnly = true;
            document.getElementById('psOverrideAdv').checked = false;
            document.getElementById('psDed').value = fmt(d.other_ded || 0);
            document.getElementById('psPayMeth').value = d.payment_method || 'cash';
            document.getElementById('psPayRef').value = d.payment_ref || '';
            document.getElementById('psStatus').value = d.payment_status || 'draft';
            document.getElementById('psNotes').value = d.notes || '';
            recalcPs();
            if (psModal) psModal.show();
        });
    });

    var ovChk = document.getElementById('psOverrideAdv');
    if (ovChk) {
        ovChk.addEventListener('change', function(){
            document.getElementById('psAdv').readOnly = !ovChk.checked;
        });
    }
    document.querySelectorAll('.ps-calc').forEach(function(el){
        el.addEventListener('input', recalcPs);
        el.addEventListener('change', recalcPs);
    });
})();
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
