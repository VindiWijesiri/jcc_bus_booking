<?php
/**
 * JCC.LK - Finance & Dashboard Real-Database Aggregation Model
 *
 * CRITICAL ACCOUNTING RULE:
 * Bank deposits are TRANSFERS of existing company cash into a bank account.
 * They are NEVER counted as new income/revenue!
 */

declare(strict_types=1);

class FinanceModel
{
    /**
     * Resolve dashboard date range filter into [startDate, endDate].
     */
    public static function resolveDateRange(string $range, ?string $customStart = null, ?string $customEnd = null): array
    {
        $today = date('Y-m-d');
        return match ($range) {
            'today'      => [$today, $today],
            'yesterday'  => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
            'week'       => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week'))],
            'custom'     => [
                ($customStart && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customStart)) ? $customStart : date('Y-m-01'),
                ($customEnd && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customEnd)) ? $customEnd : $today,
            ],
            default      => [date('Y-m-01'), date('Y-m-t')], // this month
        };
    }

    /**
     * Compute all live dashboard KPIs from real MySQL records.
     */
    public static function getDashboardSummary(array $filters = []): array
    {
        $pdo = db();
        $busId = !empty($filters['bus_id']) ? (int)$filters['bus_id'] : null;
        $routeId = !empty($filters['route_id']) ? (int)$filters['route_id'] : null;
        $realOnly = !empty($filters['real_only']);
        $demoClause = $realOnly ? ' AND is_demo = 0' : '';
        [$startDate, $endDate] = self::resolveDateRange(
            (string)($filters['range'] ?? 'month'),
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null
        );
        $today = date('Y-m-d');

        // Build operation filter
        $opWhere = "status IN ('approved','submitted')" . $demoClause;
        $opParams = [];
        if ($busId) {
            $opWhere .= ' AND bus_id = ?';
            $opParams[] = $busId;
        }
        if ($routeId) {
            $opWhere .= ' AND route_id = ?';
            $opParams[] = $routeId;
        }

        // TODAY'S SUMMARY
        $tStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(total_income),0) AS inc,
                    COALESCE(SUM(total_expense),0) AS exp,
                    COUNT(*) AS trips,
                    SUM(CASE WHEN status='approved' THEN 1 ELSE 0 END) AS completed
             FROM daily_operations
             WHERE operation_date = ? AND is_deleted = 0 AND $opWhere"
        );
        $tStmt->execute(array_merge([$today], $opParams));
        $todayRow = $tStmt->fetch();
        $todayIncome = (float)$todayRow['inc'];
        $todayExpenses = (float)$todayRow['exp'];
        $todayProfit = $todayIncome - $todayExpenses;

        // FILTERED PERIOD (Default Monthly) SUMMARY
        $mStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(total_income),0) AS inc,
                    COALESCE(SUM(total_expense),0) AS exp,
                    COUNT(*) AS trips
             FROM daily_operations
             WHERE operation_date BETWEEN ? AND ? AND is_deleted = 0 AND $opWhere"
        );
        $mStmt->execute(array_merge([$startDate, $endDate], $opParams));
        $monthRow = $mStmt->fetch();
        $periodIncome = (float)$monthRow['inc'];
        $periodExpenses = (float)$monthRow['exp'];
        $periodProfit = $periodIncome - $periodExpenses;

        // Include standalone approved expenses NOT linked to an operation
        $standaloneExpWhere = "operation_id IS NULL AND status = 'approved'" . $demoClause;
        $standaloneParams = [$startDate, $endDate];
        if ($busId) {
            $standaloneExpWhere .= ' AND bus_id = ?';
            $standaloneParams[] = $busId;
        }
        $seStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ? AND $standaloneExpWhere");
        $seStmt->execute($standaloneParams);
        $standaloneMonthExp = (float)$seStmt->fetchColumn();
        $periodExpenses += $standaloneMonthExp;
        $periodProfit = $periodIncome - $periodExpenses;

        // Today's standalone expenses
        $seTodayParams = [$today];
        if ($busId) {
            $seTodayParams[] = $busId;
        }
        $seTodayStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date = ? AND $standaloneExpWhere");
        $seTodayStmt->execute($seTodayParams);
        $todayExpenses += (float)$seTodayStmt->fetchColumn();
        $todayProfit = $todayIncome - $todayExpenses;

        // BANK DEPOSITS (TRANSFERS ONLY - NEVER ADDED TO INCOME!)
        $depWhere = '1=1' . $demoClause;
        $depParams = [$startDate, $endDate];
        if ($busId) {
            $depWhere .= ' AND bus_id = ?';
            $depParams[] = $busId;
        }
        $dStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM bank_deposits WHERE deposit_date BETWEEN ? AND ? AND $depWhere");
        $dStmt->execute($depParams);
        $totalBankDeposits = (float)$dStmt->fetchColumn();

        // Total Bank Balance = Opening Balance + ALL verified/recorded deposits - bank ledger outflows (maintenance/cheques)
        $openingBank = (float)$pdo->query('SELECT COALESCE(SUM(opening_balance),0) FROM bank_accounts WHERE is_active = 1')->fetchColumn();
        $allDeposits = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM bank_deposits WHERE 1=1 $demoClause")->fetchColumn();
        $bankLedgerNet = 0.0;
        try {
            $bankLedgerNet = (float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END),0) FROM bank_ledger_entries")->fetchColumn();
        } catch (Throwable $e) {
            $bankLedgerNet = 0.0;
        }
        $bankBalance = $openingBank + $allDeposits + $bankLedgerNet;

        // CASH IN HAND = Total Cash IN - Total Cash OUT from cash_transactions ledger
        $cashSql = "SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END),0)
                    FROM cash_transactions WHERE 1=1 $demoClause";
        $cashParams = [];
        if ($busId) {
            $cashSql .= ' AND (bus_id = ? OR bus_id IS NULL)';
            $cashParams[] = $busId;
        }
        $cStmt = $pdo->prepare($cashSql);
        $cStmt->execute($cashParams);
        $cashInHand = (float)$cStmt->fetchColumn();

        // OUTSTANDING LOANS
        $loanSql = "SELECT COALESCE(SUM(remaining_principal),0) FROM loans WHERE status IN ('active','overdue') $demoClause";
        $outstandingLoans = (float)$pdo->query($loanSql)->fetchColumn();

        // TOTAL SALARY (selected period month) & PENDING STAFF PAYMENTS & OUTSTANDING ADVANCES
        $salMonth = substr($endDate, 0, 7);
        $totSalStmt = $pdo->prepare("SELECT COALESCE(SUM(net_salary),0) FROM salaries WHERE salary_month = ? $demoClause");
        $totSalStmt->execute([$salMonth]);
        $totalSalary = (float)$totSalStmt->fetchColumn();
        $salSql = "SELECT COALESCE(SUM(GREATEST(net_salary - paid_amount, 0)),0) FROM salaries WHERE status IN ('pending','partial') $demoClause";
        $pendingSalaries = (float)$pdo->query($salSql)->fetchColumn();
        $outstandingAdvances = 0.0;
        try {
            $outstandingAdvances = (float)$pdo->query("SELECT COALESCE(SUM(GREATEST(amount - repaid_amount, 0)),0) FROM staff_advances WHERE status IN ('outstanding','partial')")->fetchColumn();
        } catch (Throwable $e) {}

        // BANK RECONCILIATION & SYNC STATUS (distinguishes true 0.00 vs missing/unsynced data)
        $hasBankData = ((int)$pdo->query('SELECT COUNT(*) FROM bank_deposits')->fetchColumn() > 0)
            || ($openingBank != 0.0);
        try {
            $hasBankData = $hasBankData || ((int)$pdo->query('SELECT COUNT(*) FROM bank_ledger_entries')->fetchColumn() > 0);
        } catch (Throwable $e) {}
        $depMeta = $pdo->query(
            "SELECT MAX(created_at) AS last_dep_at,
                    MAX(CASE WHEN reconciliation_status='verified' THEN COALESCE(verified_at, created_at) END) AS last_rec_at,
                    SUM(CASE WHEN reconciliation_status='pending' THEN 1 ELSE 0 END) AS unrec_cnt,
                    SUM(CASE WHEN reconciliation_status='discrepancy' THEN 1 ELSE 0 END) AS disc_cnt
             FROM bank_deposits"
        )->fetch() ?: [];
        $syncPendingCnt = 0;
        $syncFailedCnt = 0;
        $openPayablesDue = 0.0;
        try {
            $syncPendingCnt = (int)$pdo->query("SELECT COUNT(*) FROM maintenance_expenses WHERE sync_status='pending'")->fetchColumn();
            $syncFailedCnt = (int)$pdo->query("SELECT COUNT(*) FROM maintenance_expenses WHERE sync_status='failed'")->fetchColumn();
            $openPayablesDue = (float)$pdo->query("SELECT COALESCE(SUM(balance_amount),0) FROM supplier_payables WHERE status IN ('open','partial')")->fetchColumn();
        } catch (Throwable $e) {}

        // BOOKING SUMMARY — Strictly aligned with the selected reporting period ($startDate .. $endDate) & Asia/Colombo timezone
        $bkWhere = 'travel_date BETWEEN ? AND ?' . $demoClause;
        $bkParams = [$startDate, $endDate];
        if ($busId) {
            $bkWhere .= ' AND bus_id = ?';
            $bkParams[] = $busId;
        }
        if ($routeId) {
            $bkWhere .= ' AND route_id = ?';
            $bkParams[] = $routeId;
        }
        $bkStmt = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN booking_status IN ('pending','locked') THEN 1 ELSE 0 END) AS pending_cnt,
                SUM(CASE WHEN booking_status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed_cnt,
                SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_cnt
             FROM bookings WHERE $bkWhere"
        );
        $bkStmt->execute($bkParams);
        $bkRow = $bkStmt->fetch();

        $seatWhere = "bs.seat_status IN ('locked','reserved','confirmed') AND b.travel_date BETWEEN ? AND ?" . ($realOnly ? ' AND b.is_demo = 0' : '');
        $seatParams = [$startDate, $endDate];
        if ($busId) {
            $seatWhere .= ' AND bs.bus_id = ?';
            $seatParams[] = $busId;
        }
        if ($routeId) {
            $seatWhere .= ' AND b.route_id = ?';
            $seatParams[] = $routeId;
        }
        $stStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM booking_seats bs
             INNER JOIN bookings b ON b.id = bs.booking_id
             WHERE $seatWhere"
        );
        $stStmt->execute($seatParams);
        $seatsReserved = (int)$stStmt->fetchColumn();

        // DOCUMENT EXPIRY ALERTS
        $docRow = $pdo->query(
            "SELECT
                SUM(CASE WHEN expiry_date IS NOT NULL AND expiry_date < CURDATE() THEN 1 ELSE 0 END) AS expired_cnt,
                SUM(CASE WHEN expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS exp_7_cnt,
                SUM(CASE WHEN expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS exp_30_cnt
             FROM documents"
        )->fetch();

        return [
            'range_start'            => $startDate,
            'range_end'              => $endDate,
            'timezone'               => date_default_timezone_get(),
            'today_income'           => $todayIncome,
            'today_expenses'         => $todayExpenses,
            'today_profit'           => $todayProfit,
            'today_trips'            => (int)$todayRow['trips'],
            'today_completed'        => (int)$todayRow['completed'],
            'cash_in_hand'           => $cashInHand,
            'total_bank_deposits'    => $totalBankDeposits,
            'period_income'          => $periodIncome,
            'period_expenses'        => $periodExpenses,
            'period_profit'          => $periodProfit,
            'period_trips'           => (int)$monthRow['trips'],
            'bank_balance'           => $bankBalance,
            'has_bank_data'          => $hasBankData,
            'last_bank_deposit_at'   => $depMeta['last_dep_at'] ?? null,
            'last_bank_reconciled_at'=> $depMeta['last_rec_at'] ?? null,
            'unreconciled_deposits'  => (int)($depMeta['unrec_cnt'] ?? 0),
            'discrepancy_deposits'   => (int)($depMeta['disc_cnt'] ?? 0),
            'sync_pending_cnt'       => $syncPendingCnt,
            'sync_failed_cnt'        => $syncFailedCnt,
            'open_payables_due'      => $openPayablesDue,
            'outstanding_loans'      => $outstandingLoans,
            'total_salary'           => $totalSalary,
            'salary_month'           => $salMonth,
            'outstanding_advances'   => $outstandingAdvances,
            'pending_staff_payments' => $pendingSalaries,
            'pending_bookings'       => (int)($bkRow['pending_cnt'] ?? 0),
            'confirmed_bookings'     => (int)($bkRow['confirmed_cnt'] ?? 0),
            'cancelled_bookings'     => (int)($bkRow['cancelled_cnt'] ?? 0),
            'seats_reserved'         => $seatsReserved,
            'docs_expired'           => (int)($docRow['expired_cnt'] ?? 0),
            'docs_expiring_7'        => (int)($docRow['exp_7_cnt'] ?? 0),
            'docs_expiring_30'       => (int)($docRow['exp_30_cnt'] ?? 0),
            'has_demo'               => has_demo_data(),
        ];
    }

    /**
     * Real-time integration connection statuses (DirectPay, SMS Text.lk, Bus GPS).
     * Never returns credentials or IMEIs!
     */
    public static function getIntegrationStatuses(): array
    {
        $pdo = db();

        // DirectPay
        $dpMode = get_setting('directpay_mode', 'disabled');
        $dpHasKey = trim(get_setting('directpay_api_key', '')) !== '';
        $dpLast = null;
        $dpFail = 0;
        try {
            $r = $pdo->query("SELECT MAX(created_at) last_at, SUM(CASE WHEN status IN ('failed','error') THEN 1 ELSE 0 END) fail_cnt FROM payment_gateway_logs")->fetch() ?: [];
            $dpLast = $r['last_at'] ?? null;
            $dpFail = (int)($r['fail_cnt'] ?? 0);
        } catch (Throwable $e) {}

        // SMS (Text.lk)
        $smsEnabled = get_setting('sms_enabled', '0') === '1';
        $smsHasTok = trim(get_setting('sms_api_token', '')) !== '';
        $smsLast = null;
        $smsFail = 0;
        try {
            $r = $pdo->query("SELECT MAX(CASE WHEN status='sent' THEN created_at END) last_ok, SUM(CASE WHEN status!='sent' THEN 1 ELSE 0 END) fail_cnt FROM sms_logs")->fetch() ?: [];
            $smsLast = $r['last_ok'] ?? null;
            $smsFail = (int)($r['fail_cnt'] ?? 0);
        } catch (Throwable $e) {}

        // GPS Tracking (LankaGPS NC-7431 + KainGlobe ND-3774)
        $gpsRows = [];
        try {
            $q = $pdo->query(
                "SELECT gp.bus_id, b.bus_code, b.registration_no, gp.source, gp.recorded_at, gp.location_text, gp.speed_kmh
                 FROM gps_positions gp
                 JOIN buses b ON b.id = gp.bus_id
                 INNER JOIN (SELECT bus_id, MAX(id) max_id FROM gps_positions GROUP BY bus_id) latest
                   ON latest.max_id = gp.id
                 ORDER BY gp.bus_id ASC"
            );
            $gpsRows = $q->fetchAll();
        } catch (Throwable $e) {}

        return [
            'directpay' => [
                'mode'      => $dpMode,
                'connected' => ($dpMode !== 'disabled' && $dpHasKey),
                'last_sync' => $dpLast,
                'fail_cnt'  => $dpFail,
                'error'     => ($dpMode !== 'disabled' && !$dpHasKey) ? 'API key missing' : null,
            ],
            'sms' => [
                'provider'  => get_setting('sms_provider', 'text.lk'),
                'connected' => ($smsEnabled && $smsHasTok),
                'last_ok'   => $smsLast,
                'fail_cnt'  => $smsFail,
                'error'     => ($smsEnabled && !$smsHasTok) ? 'API token missing' : null,
            ],
            'gps' => [
                'traccar_enabled' => get_setting('traccar_enabled', '0') === '1',
                'traccar_sync'    => get_setting('traccar_last_sync', ''),
                'traccar_error'   => get_setting('traccar_last_error', ''),
                'ktrack_enabled'  => get_setting('ktrack_enabled', '0') === '1',
                'ktrack_sync'     => get_setting('ktrack_last_sync', ''),
                'ktrack_error'    => get_setting('ktrack_last_error', ''),
                'vehicles'        => $gpsRows,
            ],
        ];
    }

    /**
     * Build Chart.js datasets responding to date & bus filters.
     */
    public static function getChartData(array $filters = []): array
    {
        $pdo = db();
        $busId = !empty($filters['bus_id']) ? (int)$filters['bus_id'] : null;
        $realOnly = !empty($filters['real_only']);
        $demoClause = $realOnly ? ' AND is_demo = 0' : '';
        [$startDate, $endDate] = self::resolveDateRange(
            (string)($filters['range'] ?? 'month'),
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null
        );
        $busClause = $busId ? ' AND bus_id = ' . $busId : '';

        // Daily Income, Expenses, Profit Trend
        $dailyStmt = $pdo->prepare(
            "SELECT operation_date AS dt,
                    COALESCE(SUM(total_income),0) AS inc,
                    COALESCE(SUM(total_expense),0) AS exp,
                    COALESCE(SUM(net_profit),0) AS prof
             FROM daily_operations
             WHERE operation_date BETWEEN ? AND ? AND is_deleted = 0 AND status IN ('approved','submitted') $demoClause $busClause
             GROUP BY operation_date
             ORDER BY operation_date ASC"
        );
        $dailyStmt->execute([$startDate, $endDate]);
        $dailyRows = $dailyStmt->fetchAll();

        // Daily Bank Deposits
        $depStmt = $pdo->prepare(
            "SELECT deposit_date AS dt, COALESCE(SUM(amount),0) AS amt
             FROM bank_deposits
             WHERE deposit_date BETWEEN ? AND ? $demoClause $busClause
             GROUP BY deposit_date ORDER BY deposit_date ASC"
        );
        $depStmt->execute([$startDate, $endDate]);
        $depRows = $depStmt->fetchAll();

        // Bus-wise Income / Expenses / Profit
        $busRows = $pdo->prepare(
            "SELECT b.bus_code, b.service_name,
                    COALESCE(SUM(o.total_income),0) AS inc,
                    COALESCE(SUM(o.total_expense),0) AS exp,
                    COALESCE(SUM(o.net_profit),0) AS prof
             FROM buses b
             LEFT JOIN daily_operations o
               ON o.bus_id = b.id AND o.operation_date BETWEEN ? AND ?
                  AND o.is_deleted = 0 AND o.status IN ('approved','submitted') $demoClause
             GROUP BY b.id, b.bus_code, b.service_name
             ORDER BY b.id ASC"
        );
        $busRows->execute([$startDate, $endDate]);
        $busData = $busRows->fetchAll();

        // Fuel Expense Trend
        $fuelStmt = $pdo->prepare(
            "SELECT operation_date AS dt, COALESCE(SUM(fuel_expense),0) AS fuel
             FROM daily_operations
             WHERE operation_date BETWEEN ? AND ? AND is_deleted = 0 AND status IN ('approved','submitted') $demoClause $busClause
             GROUP BY operation_date ORDER BY operation_date ASC"
        );
        $fuelStmt->execute([$startDate, $endDate]);
        $fuelRows = $fuelStmt->fetchAll();

        // Booking stats by status
        $bkStmt = $pdo->query(
            "SELECT booking_status, COUNT(*) AS cnt FROM bookings WHERE 1=1 $demoClause $busClause GROUP BY booking_status"
        );
        $bkStats = [];
        foreach ($bkStmt->fetchAll() as $r) {
            $bkStats[$r['booking_status']] = (int)$r['cnt'];
        }

        // Monthly Income vs Expense (Last 6 months)
        $mStmt = $pdo->query(
            "SELECT DATE_FORMAT(operation_date,'%Y-%m') AS ym,
                    COALESCE(SUM(total_income),0) AS inc,
                    COALESCE(SUM(total_expense),0) AS exp
             FROM daily_operations
             WHERE operation_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
               AND is_deleted = 0 AND status IN ('approved','submitted') $demoClause $busClause
             GROUP BY ym ORDER BY ym ASC"
        );
        $monthlyRows = $mStmt->fetchAll();

        return [
            'daily' => [
                'labels'  => array_column($dailyRows, 'dt'),
                'income'  => array_map('floatval', array_column($dailyRows, 'inc')),
                'expense' => array_map('floatval', array_column($dailyRows, 'exp')),
                'profit'  => array_map('floatval', array_column($dailyRows, 'prof')),
            ],
            'deposits' => [
                'labels' => array_column($depRows, 'dt'),
                'values' => array_map('floatval', array_column($depRows, 'amt')),
            ],
            'monthly' => [
                'labels'  => array_column($monthlyRows, 'ym'),
                'income'  => array_map('floatval', array_column($monthlyRows, 'inc')),
                'expense' => array_map('floatval', array_column($monthlyRows, 'exp')),
            ],
            'buswise' => [
                'labels'  => array_column($busData, 'bus_code'),
                'income'  => array_map('floatval', array_column($busData, 'inc')),
                'expense' => array_map('floatval', array_column($busData, 'exp')),
                'profit'  => array_map('floatval', array_column($busData, 'prof')),
            ],
            'fuel' => [
                'labels' => array_column($fuelRows, 'dt'),
                'values' => array_map('floatval', array_column($fuelRows, 'fuel')),
            ],
            'bookings' => [
                'labels' => ['Pending', 'Locked', 'Reserved', 'Confirmed', 'Cancelled'],
                'values' => [
                    $bkStats['pending'] ?? 0,
                    $bkStats['locked'] ?? 0,
                    $bkStats['reserved'] ?? 0,
                    $bkStats['confirmed'] ?? 0,
                    $bkStats['cancelled'] ?? 0,
                ],
            ],
        ];
    }

    /**
     * Record a cash transaction cleanly, preventing duplicate source references.
     */
    public static function recordCashTx(string $txType, string $direction, float $amount, string $date, string $description, ?int $busId = null, ?string $sourceModule = null, ?int $sourceId = null): void
    {
        if ($amount <= 0) {
            return;
        }
        $pdo = db();
        if ($sourceModule && $sourceId) {
            $chk = $pdo->prepare('SELECT id FROM cash_transactions WHERE source_module = ? AND source_id = ? AND tx_type = ? LIMIT 1');
            $chk->execute([$sourceModule, $sourceId, $txType]);
            if ($chk->fetch()) {
                return; // Prevent duplicate cash ledger entry
            }
        }
        $ref = generate_ref('CSH');
        $stmt = $pdo->prepare(
            'INSERT INTO cash_transactions (tx_ref, tx_date, tx_type, direction, amount, bus_id, source_module, source_id, description, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $ref, $date, $txType, $direction, round($amount, 2),
            $busId, $sourceModule, $sourceId, $description, current_user()['id'] ?? null,
        ]);
    }
}
