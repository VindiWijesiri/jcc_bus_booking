<?php
/**
 * JCC.LK - Vendors / Shops Directory & Individual Supplier Mini Ledger Model
 */

declare(strict_types=1);

class VendorModel
{
    public const TYPES = [
        'fuel_station' => 'Fuel Stations',
        'tyre_shop'    => 'Tyre Shops',
        'oil_kade'     => 'Engine Oil / The Oil Kade',
        'battery_shop' => 'Battery Shops',
        'garage'       => 'Garage & Repair Shops',
        'spare_parts'  => 'Spare Parts Suppliers',
        'other'        => 'Other Maintenance Suppliers',
    ];

    /**
     * Find an existing vendor by name or create one automatically (for seamless credit/cheque linking).
     */
    public static function findOrCreateByName(string $name, string $type = 'other', ?int $userId = null): ?int
    {
        $clean = trim($name);
        if ($clean === '') {
            return null;
        }
        if (!array_key_exists($type, self::TYPES)) {
            $type = 'other';
        }
        $pdo = db();
        $stmt = $pdo->prepare('SELECT id FROM vendors WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $stmt->execute([$clean]);
        $existing = $stmt->fetchColumn();
        if ($existing) {
            return (int)$existing;
        }
        $code = 'VND-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $ins = $pdo->prepare(
            'INSERT INTO vendors (vendor_code, name, vendor_type, is_active, created_by)
             VALUES (?, ?, ?, 1, ?)'
        );
        $ins->execute([$code, mb_substr($clean, 0, 160), $type, $userId]);
        return (int)$pdo->lastInsertId();
    }

    /**
     * Fetch all vendors enriched with live Mini Ledger totals.
     *
     * @return list<array<string,mixed>>
     */
    public static function allWithLedger(?string $type = null): array
    {
        $pdo = db();
        $sql = 'SELECT * FROM vendors WHERE 1=1';
        $params = [];
        if ($type && array_key_exists($type, self::TYPES)) {
            $sql .= ' AND vendor_type = ?';
            $params[] = $type;
        }
        $sql .= ' ORDER BY is_active DESC, name ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $vendors = $stmt->fetchAll();

        foreach ($vendors as &$v) {
            $vid = (int)$v['id'];
            $vName = (string)$v['name'];

            // Credit / Payable ledger summary (match by vendor_id OR exact supplier_name fallback)
            $pStmt = $pdo->prepare(
                'SELECT COALESCE(SUM(original_amount),0) AS tot_credit,
                        COALESCE(SUM(paid_amount),0) AS tot_paid,
                        COALESCE(SUM(balance_amount),0) AS tot_due
                 FROM supplier_payables
                 WHERE vendor_id = ? OR LOWER(supplier_name) = LOWER(?)'
            );
            $pStmt->execute([$vid, $vName]);
            $pRow = $pStmt->fetch() ?: ['tot_credit' => 0, 'tot_paid' => 0, 'tot_due' => 0];

            // Cheque summary
            $cStmt = $pdo->prepare(
                "SELECT COUNT(*) AS chq_cnt,
                        SUM(CASE WHEN cheque_status IN ('issued','pending') THEN 1 ELSE 0 END) AS chq_pend_cnt,
                        COALESCE(SUM(CASE WHEN cheque_status IN ('issued','pending') THEN amount ELSE 0 END),0) AS chq_pend_amt,
                        COALESCE(SUM(amount),0) AS chq_total
                 FROM cheque_payments
                 WHERE vendor_id = ? OR LOWER(payee_name) = LOWER(?)"
            );
            $cStmt->execute([$vid, $vName]);
            $cRow = $cStmt->fetch() ?: ['chq_cnt' => 0, 'chq_pend_cnt' => 0, 'chq_pend_amt' => 0, 'chq_total' => 0];

            // Total spend from maintenance_expenses
            $mStmt = $pdo->prepare(
                'SELECT COUNT(*) AS tx_cnt, COALESCE(SUM(amount),0) AS tx_total
                 FROM maintenance_expenses
                 WHERE vendor_id = ? OR LOWER(COALESCE(supplier_payee,"")) = LOWER(?)'
            );
            $mStmt->execute([$vid, $vName]);
            $mRow = $mStmt->fetch() ?: ['tx_cnt' => 0, 'tx_total' => 0];

            // Also aggregate unlinked fuel_records, maintenance_records, tyre_records & standalone cheque_payments (ZERO double counting!)
            $extraCredit = 0.0;
            $extraPaid   = 0.0;
            $extraDue    = 0.0;
            $extraTxCnt  = 0;
            try {
                $frStmt = $pdo->prepare(
                    "SELECT COUNT(*) AS cnt,
                            COALESCE(SUM(CASE WHEN fr.payment_method='credit' OR fr.balance_due > 0 THEN fr.total_cost ELSE 0 END), 0) AS cr,
                            COALESCE(SUM(fr.paid_amount), 0) AS pd,
                            COALESCE(SUM(fr.balance_due), 0) AS due
                     FROM fuel_records fr
                     WHERE (fr.vendor_id = ? OR LOWER(COALESCE(fr.vendor_name, fr.fuel_station, '')) = LOWER(?))
                       AND fr.payment_method <> 'cheque'
                       AND NOT EXISTS (SELECT 1 FROM supplier_payables sp WHERE sp.source_module='fuel_records' AND sp.source_id = fr.id)"
                );
                $frStmt->execute([$vid, $vName]);
                $frRow = $frStmt->fetch() ?: ['cnt' => 0, 'cr' => 0, 'pd' => 0, 'due' => 0];
                $extraTxCnt  += (int)$frRow['cnt'];
                $extraCredit += (float)$frRow['cr'];
                $extraPaid   += (float)$frRow['pd'];
                $extraDue    += (float)$frRow['due'];
            } catch (Throwable $e) {}
            try {
                $grStmt = $pdo->prepare(
                    "SELECT COUNT(*) AS cnt,
                            COALESCE(SUM(CASE WHEN mr.payment_method='credit' OR mr.balance_due > 0 THEN mr.cost ELSE 0 END), 0) AS cr,
                            COALESCE(SUM(mr.paid_amount), 0) AS pd,
                            COALESCE(SUM(mr.balance_due), 0) AS due
                     FROM maintenance_records mr
                     WHERE (mr.vendor_id = ? OR LOWER(COALESCE(mr.vendor_name, mr.garage_name, '')) = LOWER(?))
                       AND NOT EXISTS (SELECT 1 FROM supplier_payables sp WHERE sp.source_module='maintenance_records' AND sp.source_id = mr.id)"
                );
                $grStmt->execute([$vid, $vName]);
                $grRow = $grStmt->fetch() ?: ['cnt' => 0, 'cr' => 0, 'pd' => 0, 'due' => 0];
                $extraTxCnt  += (int)$grRow['cnt'];
                $extraCredit += (float)$grRow['cr'];
                $extraPaid   += (float)$grRow['pd'];
                $extraDue    += (float)$grRow['due'];
            } catch (Throwable $e) {}
            try {
                // Note: tyre_records stores `cost` and `paid_amount` (NO balance_due column!)
                $trStmt = $pdo->prepare(
                    "SELECT COUNT(*) AS cnt,
                            COALESCE(SUM(CASE WHEN tr.payment_method='credit' OR (tr.cost - tr.paid_amount) > 0.009 THEN tr.cost ELSE 0 END), 0) AS cr,
                            COALESCE(SUM(tr.paid_amount), 0) AS pd,
                            COALESCE(SUM(GREATEST(0, tr.cost - tr.paid_amount)), 0) AS due
                     FROM tyre_records tr
                     WHERE (tr.vendor_id = ? OR LOWER(COALESCE(tr.vendor_name, '')) = LOWER(?))
                       AND NOT EXISTS (SELECT 1 FROM supplier_payables sp WHERE sp.source_module='tyre_records' AND sp.source_id = tr.id)"
                );
                $trStmt->execute([$vid, $vName]);
                $trRow = $trStmt->fetch() ?: ['cnt' => 0, 'cr' => 0, 'pd' => 0, 'due' => 0];
                $extraTxCnt  += (int)$trRow['cnt'];
                $extraCredit += (float)$trRow['cr'];
                $extraPaid   += (float)$trRow['pd'];
                $extraDue    += (float)$trRow['due'];
            } catch (Throwable $e) {}
            try {
                // Also aggregate unlinked Dag / Retread purchases (`tyre_dag_history`)
                $dgStmt = $pdo->prepare(
                    "SELECT COUNT(*) AS cnt,
                            COALESCE(SUM(CASE WHEN dg.payment_method='credit' OR dg.balance_due > 0.009 THEN dg.dag_cost ELSE 0 END), 0) AS cr,
                            COALESCE(SUM(dg.paid_amount), 0) AS pd,
                            COALESCE(SUM(dg.balance_due), 0) AS due
                     FROM tyre_dag_history dg
                     WHERE (dg.vendor_id = ? OR LOWER(COALESCE(dg.vendor_name, '')) = LOWER(?))
                       AND NOT EXISTS (SELECT 1 FROM supplier_payables sp WHERE sp.source_module='tyre_dag_history' AND sp.source_id = dg.id)"
                );
                $dgStmt->execute([$vid, $vName]);
                $dgRow = $dgStmt->fetch() ?: ['cnt' => 0, 'cr' => 0, 'pd' => 0, 'due' => 0];
                $extraTxCnt  += (int)$dgRow['cnt'];
                $extraCredit += (float)$dgRow['cr'];
                $extraPaid   += (float)$dgRow['pd'];
                $extraDue    += (float)$dgRow['due'];
            } catch (Throwable $e) {}
            // Standalone / Fuel Cheques from Cheque Payment Manager not linked to maintenance_expenses or supplier_payables
            try {
                $cqStmt = $pdo->prepare(
                    "SELECT COUNT(*) AS cnt,
                            COALESCE(SUM(CASE WHEN cp.cheque_status IN ('issued','pending','cleared') THEN cp.amount ELSE 0 END), 0) AS cr,
                            COALESCE(SUM(CASE WHEN cp.cheque_status = 'cleared' THEN cp.amount ELSE 0 END), 0) AS pd,
                            COALESCE(SUM(CASE WHEN cp.cheque_status IN ('issued','pending') THEN cp.amount ELSE 0 END), 0) AS due
                     FROM cheque_payments cp
                     WHERE (cp.vendor_id = ? OR LOWER(cp.payee_name) = LOWER(?))
                       AND cp.source_module NOT IN ('maintenance_expenses')
                       AND NOT EXISTS (SELECT 1 FROM supplier_payables sp WHERE sp.source_module = cp.source_module AND sp.source_id = cp.source_id)"
                );
                $cqStmt->execute([$vid, $vName]);
                $cqRow = $cqStmt->fetch() ?: ['cnt' => 0, 'cr' => 0, 'pd' => 0, 'due' => 0];
                $extraTxCnt  += (int)$cqRow['cnt'];
                $extraCredit += (float)$cqRow['cr'];
                $extraPaid   += (float)$cqRow['pd'];
                $extraDue    += (float)$cqRow['due'];
            } catch (Throwable $e) {}

            $v['total_credit']     = (float)$pRow['tot_credit'] + $extraCredit;
            $v['total_paid']       = (float)$pRow['tot_paid'] + $extraPaid;
            $v['outstanding_due']  = (float)$pRow['tot_due'] + $extraDue;
            $v['cheque_count']     = (int)$cRow['chq_cnt'];
            $v['cheque_pending']   = (int)$cRow['chq_pend_cnt'];
            $v['cheque_pend_amt']  = (float)$cRow['chq_pend_amt'];
            $v['cheque_total']     = (float)$cRow['chq_total'];
            $v['tx_count']         = (int)$mRow['tx_cnt'] + $extraTxCnt;
            $v['tx_total']         = (float)$mRow['tx_total'];
        }
        unset($v);
        return $vendors;
    }

    /**
     * Full individual Mini Ledger for one vendor.
     */
    public static function getMiniLedger(int $vendorId): ?array
    {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT * FROM vendors WHERE id = ? LIMIT 1');
        $stmt->execute([$vendorId]);
        $vendor = $stmt->fetch();
        if (!$vendor) {
            return null;
        }
        $vName = (string)$vendor['name'];

        $payStmt = $pdo->prepare(
            'SELECT sp.*, b.bus_code, b.registration_no, me.expense_ref, me.bill_photo_path, me.item_photo_path
             FROM supplier_payables sp
             LEFT JOIN buses b ON b.id = sp.bus_id
             LEFT JOIN maintenance_expenses me ON me.payable_id = sp.id
             WHERE sp.vendor_id = ? OR LOWER(sp.supplier_name) = LOWER(?)
             ORDER BY sp.id DESC'
        );
        $payStmt->execute([$vendorId, $vName]);
        $payables = $payStmt->fetchAll();

        $chqStmt = $pdo->prepare(
            'SELECT cp.*, b.bus_code, b.registration_no, me.expense_ref
             FROM cheque_payments cp
             LEFT JOIN buses b ON b.id = cp.bus_id
             LEFT JOIN maintenance_expenses me ON me.cheque_id = cp.id
             WHERE cp.vendor_id = ? OR LOWER(cp.payee_name) = LOWER(?)
             ORDER BY cp.issue_date DESC, cp.id DESC'
        );
        $chqStmt->execute([$vendorId, $vName]);
        $cheques = $chqStmt->fetchAll();

        $txStmt = $pdo->prepare(
            'SELECT me.*, b.bus_code
             FROM maintenance_expenses me
             JOIN buses b ON b.id = me.bus_id
             WHERE me.vendor_id = ? OR LOWER(COALESCE(me.supplier_payee,"")) = LOWER(?)
             ORDER BY me.expense_date DESC, me.id DESC'
        );
        $txStmt->execute([$vendorId, $vName]);
        $transactions = $txStmt->fetchAll();

        // General expenses matching vendor name
        $genStmt = $pdo->prepare(
            'SELECT e.*, c.name AS category_name, b.bus_code
             FROM expenses e
             JOIN expense_categories c ON c.id = e.category_id
             LEFT JOIN buses b ON b.id = e.bus_id
             WHERE LOWER(COALESCE(e.vendor,"")) = LOWER(?)
             ORDER BY e.expense_date DESC, e.id DESC LIMIT 100'
        );
        $genStmt->execute([$vName]);
        $generalExpenses = $genStmt->fetchAll();

        // Settlement audit log history for this vendor's payables
        $paymentHistory = [];
        if ($payables) {
            $pIds = array_map(static fn($p) => (string)(int)$p['id'], $payables);
            $ph = implode(',', array_fill(0, count($pIds), '?'));
            $alStmt = $pdo->prepare(
                "SELECT record_id, user_name, new_value, created_at
                 FROM audit_logs
                 WHERE module = 'supplier_payables' AND action = 'settle_supplier_payable'
                   AND record_id IN ($ph)
                 ORDER BY id DESC"
            );
            $alStmt->execute($pIds);
            $paymentHistory = $alStmt->fetchAll();
        }

        // Fuel Records linked to this vendor (incl. Daily Operations auto-synced fuel!)
        $fuelRecords = [];
        try {
            $flStmt = $pdo->prepare(
                "SELECT fr.*, b.bus_code, b.registration_no
                 FROM fuel_records fr
                 LEFT JOIN buses b ON b.id = fr.bus_id
                 WHERE fr.vendor_id = ? OR LOWER(COALESCE(fr.vendor_name, fr.fuel_station, '')) = LOWER(?)
                 ORDER BY fr.fuel_date DESC, fr.id DESC LIMIT 100"
            );
            $flStmt->execute([$vendorId, $vName]);
            $fuelRecords = $flStmt->fetchAll();
        } catch (Throwable $e) {}

        // Tyre & Dag Records linked to this vendor
        $tyreRecords = [];
        try {
            $tyStmt = $pdo->prepare(
                "SELECT tr.*, b.bus_code, b.registration_no
                 FROM tyre_records tr
                 LEFT JOIN buses b ON b.id = tr.bus_id
                 WHERE tr.vendor_id = ? OR LOWER(COALESCE(tr.vendor_name, '')) = LOWER(?)
                 ORDER BY tr.purchase_date DESC, tr.id DESC LIMIT 100"
            );
            $tyStmt->execute([$vendorId, $vName]);
            $tyreRecords = $tyStmt->fetchAll();
        } catch (Throwable $e) {}

        $dagRecords = [];
        try {
            $dgStmt = $pdo->prepare(
                "SELECT dg.*, tr.tyre_code, b.bus_code, b.registration_no
                 FROM tyre_dag_history dg
                 JOIN tyre_records tr ON tr.id = dg.tyre_id
                 LEFT JOIN buses b ON b.id = tr.bus_id
                 WHERE dg.vendor_id = ? OR LOWER(COALESCE(dg.vendor_name, '')) = LOWER(?)
                 ORDER BY dg.handover_date DESC, dg.id DESC LIMIT 100"
            );
            $dgStmt->execute([$vendorId, $vName]);
            $dagRecords = $dgStmt->fetchAll();
        } catch (Throwable $e) {}

        // Garage & Repairs records linked to this vendor
        $garageRecords = [];
        try {
            $grStmt = $pdo->prepare(
                "SELECT mr.*, b.bus_code, b.registration_no
                 FROM maintenance_records mr
                 LEFT JOIN buses b ON b.id = mr.bus_id
                 WHERE mr.vendor_id = ? OR LOWER(COALESCE(mr.vendor_name, mr.garage_name, '')) = LOWER(?)
                 ORDER BY mr.repair_date DESC, mr.id DESC LIMIT 100"
            );
            $grStmt->execute([$vendorId, $vName]);
            $garageRecords = $grStmt->fetchAll();
        } catch (Throwable $e) {}

        $totCredit = array_sum(array_map(static fn($p) => (float)$p['original_amount'], $payables));
        $totPaid = array_sum(array_map(static fn($p) => (float)$p['paid_amount'], $payables));
        $totDue = array_sum(array_map(static fn($p) => (float)$p['balance_amount'], $payables));

        $linkedByKey = [];
        foreach ($payables as $p) {
            $linkedByKey[($p['source_module'] ?? '') . ':' . (int)$p['source_id']] = true;
        }
        foreach ($fuelRecords as $fr) {
            if (isset($linkedByKey['fuel_records:' . (int)$fr['id']])) continue;
            if (($fr['payment_method'] ?? '') === 'cheque') continue;
            if (($fr['payment_method'] ?? '') === 'credit' || (float)$fr['balance_due'] > 0.009) {
                $totCredit += (float)$fr['total_cost'];
            }
            $totPaid += (float)$fr['paid_amount'];
            $totDue  += (float)$fr['balance_due'];
        }
        foreach ($tyreRecords as $tr) {
            if (isset($linkedByKey['tyre_records:' . (int)$tr['id']])) continue;
            $tCost = (float)($tr['cost'] ?? 0);
            $tPaid = (float)($tr['paid_amount'] ?? 0);
            $tDue  = max(0.0, $tCost - $tPaid);
            if (($tr['payment_method'] ?? '') === 'credit' || $tDue > 0.009) {
                $totCredit += $tCost;
            }
            $totPaid += $tPaid;
            $totDue  += $tDue;
        }
        foreach ($dagRecords as $dg) {
            if (isset($linkedByKey['tyre_dag_history:' . (int)$dg['id']])) continue;
            $dCost = (float)($dg['dag_cost'] ?? 0);
            $dPaid = (float)($dg['paid_amount'] ?? 0);
            $dDue  = (float)($dg['balance_due'] ?? 0);
            if (($dg['payment_method'] ?? '') === 'credit' || $dDue > 0.009) {
                $totCredit += $dCost;
            }
            $totPaid += $dPaid;
            $totDue  += $dDue;
        }
        foreach ($garageRecords as $mr) {
            if (isset($linkedByKey['maintenance_records:' . (int)$mr['id']])) continue;
            $mCost = (float)($mr['cost'] ?? 0);
            $mPaid = (float)($mr['paid_amount'] ?? 0);
            $mDue  = (float)($mr['balance_due'] ?? 0);
            if (($mr['payment_method'] ?? '') === 'credit' || $mDue > 0.009) {
                $totCredit += $mCost;
            }
            $totPaid += $mPaid;
            $totDue  += $mDue;
        }
        // Include standalone / fuel cheques not already tracked via maintenance_expenses or supplier_payables
        foreach ($cheques as $cp) {
            if (($cp['source_module'] ?? '') === 'maintenance_expenses') continue;
            if (isset($linkedByKey[($cp['source_module'] ?? '') . ':' . (int)$cp['source_id']])) continue;
            $st = (string)($cp['cheque_status'] ?? 'issued');
            $amt = (float)$cp['amount'];
            if (in_array($st, ['issued', 'pending'], true)) {
                $totCredit += $amt;
                $totDue    += $amt;
            } elseif ($st === 'cleared') {
                $totCredit += $amt;
                $totPaid   += $amt;
            }
        }
        $pendCheques = array_values(array_filter($cheques, static fn($c) => in_array($c['cheque_status'], ['issued', 'pending'], true)));

        return [
            'vendor'           => $vendor,
            'total_credit'     => $totCredit,
            'total_paid'       => $totPaid,
            'outstanding_due'  => $totDue,
            'payables'         => $payables,
            'fuel_records'     => $fuelRecords,
            'tyre_records'     => $tyreRecords,
            'dag_records'      => $dagRecords,
            'garage_records'   => $garageRecords,
            'cheques'          => $cheques,
            'pending_cheques'  => $pendCheques,
            'transactions'     => $transactions,
            'general_expenses' => $generalExpenses,
            'payment_history'  => $paymentHistory,
        ];
    }

    /**
     * Record a sensitive financial export in audit_export_logs.
     */
    public static function logExport(string $reportType, string $format = 'csv', array $filters = [], ?string $terminalId = null): string
    {
        $ref = 'EXP-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $user = current_user();
        try {
            $stmt = db()->prepare(
                'INSERT INTO audit_export_logs (user_id, user_name, report_type, report_ref, export_format, filters_json, terminal_id, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $user['id'] ?? null,
                $user['full_name'] ?? 'System',
                mb_substr($reportType, 0, 100),
                $ref,
                strtolower(mb_substr($format, 0, 20)),
                json_encode($filters, JSON_UNESCAPED_UNICODE),
                $terminalId ?: ('JCC-WEB-' . strtoupper(substr(md5((string)($_SERVER['REMOTE_ADDR'] ?? '0')), 0, 6))),
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);
            audit_log('export_report', 'audit_export_logs', $ref, null, [
                'report_type' => $reportType,
                'format'      => $format,
                'terminal_id' => $terminalId,
            ]);
        } catch (Throwable $e) {
            error_log('Export audit log error: ' . $e->getMessage());
        }
        return $ref;
    }
}
