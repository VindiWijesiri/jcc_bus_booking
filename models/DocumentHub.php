<?php
/**
 * JCC.LK - Unified Auto-Aggregated Document & Compliance Hub
 * Automatically collects ALL documents, licences, compliance records, and uploaded files
 * across the entire ERP (Staff DL/NIC/NTC/NTC DL, Bus Permits/Insurance/Fitness/Revenue Licence,
 * Daily Operations Sheets & Slips, Fuel, Tyres/Dag, Non-Op Maintenance, Garage, Cheques,
 * Bank Deposits, Expenses, Cash Book, and Manual Document Repository).
 */
class DocumentHub
{
    /**
     * Collect all documents across all modules. Every optional query is safely wrapped
     * in try/catch so missing upgrade tables never cause HTTP 500 on live hosting.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function collectAll(PDO $pdo): array
    {
        $items = [];
        $seenFiles = [];

        $add = static function (array $row) use (&$items, &$seenFiles): void {
            $fp = trim((string)($row['file_path'] ?? ''));
            $row['file_path'] = $fp !== '' ? $fp : null;
            $row['has_file'] = $fp !== '';
            $row['file_exists'] = $fp !== '' && is_file(ROOT_PATH . '/' . ltrim($fp, '/'));
            $row['file_url'] = $fp !== '' ? url($fp) : '';
            $exp = trim((string)($row['expiry_date'] ?? ''));
            $row['expiry_date'] = ($exp !== '' && $exp !== '0000-00-00') ? $exp : null;
            $iss = trim((string)($row['issue_date'] ?? ''));
            $row['issue_date'] = ($iss !== '' && $iss !== '0000-00-00') ? $iss : null;
            $row['alert'] = $row['expiry_date'] ? doc_expiry_status($row['expiry_date']) : ['code' => 'none', 'label' => 'Recorded', 'class' => 'secondary'];
            $row['is_manual'] = !empty($row['is_manual']);
            $row['manual_payload'] = $row['manual_payload'] ?? null;

            // Deduplicate identical file_path within same source_module+entity
            if ($fp !== '') {
                $dk = ($row['source_key'] ?? '') . '|' . ($row['entity_label'] ?? '') . '|' . strtolower($fp);
                if (isset($seenFiles[$dk])) {
                    return;
                }
                $seenFiles[$dk] = true;
            }
            $items[] = $row;
        };

        // 1. Manual Document Repository (`documents` — exclude [SYNC:...] rows so they never duplicate live sources)
        try {
            $docs = $pdo->query('SELECT * FROM documents ORDER BY created_at DESC, id DESC')->fetchAll();
            foreach ($docs as $d) {
                $noteStr = (string)($d['notes'] ?? '');
                if (str_contains($noteStr, '[SYNC:')) {
                    continue;
                }
                $catMap = [
                    'driver_licence'    => 'Driver Licence (DL)',
                    'conductor_licence' => 'Conductor Licence (NTC DL)',
                    'ntc_permit'        => 'NTC Permit',
                    'revenue_licence'   => 'Revenue Licence',
                    'bus_registration'  => 'Bus Registration',
                    'insurance'         => 'Insurance',
                    'fitness'           => 'Fitness Certificate',
                    'employee_doc'      => 'Employee Document',
                    'financial_doc'     => 'Financial Document',
                    'other'             => 'Other',
                ];
                $cat = (string)($d['category'] ?? 'other');
                $payload = array_merge($d, ['file_url' => !empty($d['file_path']) ? url((string)$d['file_path']) : '']);
                $add([
                    'id'             => 'doc-' . $d['id'],
                    'manual_id'      => (int)$d['id'],
                    'is_manual'      => true,
                    'manual_payload' => $payload,
                    'title'          => (string)$d['title'],
                    'category_key'   => $cat,
                    'category_label' => $catMap[$cat] ?? ucwords(str_replace('_', ' ', $cat)),
                    'source_key'     => 'manual',
                    'source_label'   => 'Manual Repository',
                    'entity_label'   => ucfirst((string)($d['entity_type'] ?? 'company')) . (!empty($d['entity_id']) ? ' #' . (int)$d['entity_id'] : ''),
                    'doc_no'         => (string)($d['document_no'] ?? ''),
                    'issue_date'     => $d['issue_date'] ?? null,
                    'expiry_date'    => $d['expiry_date'] ?? null,
                    'file_path'      => $d['file_path'] ?? null,
                    'notes'          => (string)($d['notes'] ?? ''),
                    'manage_url'     => '',
                    'sort_date'      => (string)($d['created_at'] ?? ($d['issue_date'] ?? '1970-01-01')),
                ]);
            }
        } catch (Throwable $e) {}

        // 2. Staff Compliance: DL, NIC, NTC, Conductor NTC DL, Photo (`staff`)
        try {
            $staff = $pdo->query('SELECT * FROM staff ORDER BY employment_status ASC, full_name ASC')->fetchAll();
            foreach ($staff as $s) {
                $sid   = (int)$s['id'];
                $name  = (string)$s['full_name'];
                $code  = (string)($s['employee_code'] ?? ('EMP-' . $sid));
                $role  = ucwords(str_replace('_', ' ', (string)($s['staff_type'] ?? 'staff')));
                $ent   = "$name ($code)";
                $link  = url('admin/employees/index.php');
                $sortD = (string)($s['updated_at'] ?? $s['created_at'] ?? '2000-01-01');

                // Driver Licence (DL)
                $licNo   = trim((string)($s['licence_number'] ?? ''));
                $licExp  = trim((string)($s['licence_expiry'] ?? ''));
                $drvFile = trim((string)($s['driver_license_photo'] ?? ''));
                if ($licNo !== '' || ($licExp !== '' && $licExp !== '0000-00-00') || $drvFile !== '') {
                    $add([
                        'id'             => 'staff-dl-' . $sid,
                        'title'          => "Driver Licence (DL) — $name",
                        'category_key'   => 'driver_licence',
                        'category_label' => 'Driver Licence (DL)',
                        'source_key'     => 'staff',
                        'source_label'   => 'Staff Management',
                        'entity_label'   => $ent . ' • ' . $role,
                        'doc_no'         => $licNo,
                        'issue_date'     => $s['joining_date'] ?? null,
                        'expiry_date'    => $licExp ?: null,
                        'file_path'      => $drvFile ?: null,
                        'notes'          => $drvFile === '' ? 'No DL photo uploaded yet' : '',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }

                // Conductor Licence (NTC DL)
                $ntcNo    = trim((string)($s['ntc_number'] ?? ''));
                $condExp  = trim((string)($s['conductor_licence_expiry'] ?? ''));
                $condFile = trim((string)($s['conductor_license_photo'] ?? ''));
                if ($condFile !== '' || ($condExp !== '' && $condExp !== '0000-00-00') || (($s['staff_type'] ?? '') === 'conductor' && $ntcNo !== '')) {
                    $add([
                        'id'             => 'staff-ntcdl-' . $sid,
                        'title'          => "Conductor / NTC DL — $name",
                        'category_key'   => 'conductor_licence',
                        'category_label' => 'Conductor Licence (NTC DL)',
                        'source_key'     => 'staff',
                        'source_label'   => 'Staff Management',
                        'entity_label'   => $ent . ' • ' . $role,
                        'doc_no'         => $ntcNo,
                        'issue_date'     => $s['joining_date'] ?? null,
                        'expiry_date'    => $condExp ?: null,
                        'file_path'      => $condFile ?: null,
                        'notes'          => $condFile === '' ? 'No NTC DL photo uploaded yet' : '',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }

                // NTC Registration / Badge Number (for drivers & other staff with NTC #)
                if ($ntcNo !== '' && ($s['staff_type'] ?? '') !== 'conductor') {
                    $add([
                        'id'             => 'staff-ntc-' . $sid,
                        'title'          => "NTC Registration — $name",
                        'category_key'   => 'ntc_permit',
                        'category_label' => 'NTC Permit / Badge',
                        'source_key'     => 'staff',
                        'source_label'   => 'Staff Management',
                        'entity_label'   => $ent . ' • ' . $role,
                        'doc_no'         => $ntcNo,
                        'issue_date'     => $s['joining_date'] ?? null,
                        'expiry_date'    => null,
                        'file_path'      => $condFile ?: null,
                        'notes'          => 'NTC crew registration number',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }

                // NIC Record
                $nic = trim((string)($s['nic'] ?? ''));
                if ($nic !== '') {
                    $add([
                        'id'             => 'staff-nic-' . $sid,
                        'title'          => "NIC — $name",
                        'category_key'   => 'nic',
                        'category_label' => 'NIC',
                        'source_key'     => 'staff',
                        'source_label'   => 'Staff Management',
                        'entity_label'   => $ent . ' • ' . $role,
                        'doc_no'         => $nic,
                        'issue_date'     => $s['joining_date'] ?? null,
                        'expiry_date'    => null,
                        'file_path'      => null,
                        'notes'          => 'National Identity Card on staff profile',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }

                // EPF / ETF Record
                $epf = trim((string)($s['epf_number'] ?? ''));
                $etf = trim((string)($s['etf_number'] ?? ''));
                if ($epf !== '' || $etf !== '') {
                    $add([
                        'id'             => 'staff-epf-' . $sid,
                        'title'          => "EPF / ETF — $name",
                        'category_key'   => 'employee_doc',
                        'category_label' => 'Employee Document',
                        'source_key'     => 'staff',
                        'source_label'   => 'Staff Management',
                        'entity_label'   => $ent,
                        'doc_no'         => trim(($epf ? "EPF: $epf" : '') . ($epf && $etf ? ' / ' : '') . ($etf ? "ETF: $etf" : '')),
                        'issue_date'     => $s['joining_date'] ?? null,
                        'expiry_date'    => null,
                        'file_path'      => null,
                        'notes'          => 'Statutory registration',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }

                // Staff Photo
                $photo = trim((string)($s['photo_path'] ?? ''));
                if ($photo !== '') {
                    $add([
                        'id'             => 'staff-photo-' . $sid,
                        'title'          => "Staff Photo — $name",
                        'category_key'   => 'photo',
                        'category_label' => 'Photo',
                        'source_key'     => 'staff',
                        'source_label'   => 'Staff Management',
                        'entity_label'   => $ent,
                        'doc_no'         => $code,
                        'issue_date'     => $s['joining_date'] ?? null,
                        'expiry_date'    => null,
                        'file_path'      => $photo,
                        'notes'          => 'Employee profile photograph',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }
            }
        } catch (Throwable $e) {}

        // 3. Bus Compliance: NTC Route Permit, Revenue Licence, Insurance, Fitness, Photo (`buses`)
        try {
            $buses = $pdo->query('SELECT * FROM buses ORDER BY bus_code ASC')->fetchAll();
            foreach ($buses as $b) {
                $bid   = (int)$b['id'];
                $bCode = (string)$b['bus_code'];
                $reg   = (string)$b['registration_no'];
                $ent   = "$bCode ($reg)";
                $link  = url('admin/buses/index.php');
                $sortD = (string)($b['updated_at'] ?? $b['created_at'] ?? '2000-01-01');

                if (!empty($b['ntc_permit_no']) || !empty($b['permit_expiry'])) {
                    $add([
                        'id'             => 'bus-ntc-' . $bid,
                        'title'          => "NTC Route Permit — $ent",
                        'category_key'   => 'ntc_permit',
                        'category_label' => 'NTC Permit / Badge',
                        'source_key'     => 'buses',
                        'source_label'   => 'Bus Management',
                        'entity_label'   => $ent,
                        'doc_no'         => (string)($b['ntc_permit_no'] ?? ''),
                        'issue_date'     => null,
                        'expiry_date'    => $b['permit_expiry'] ?? null,
                        'file_path'      => null,
                        'notes'          => 'Bus route permit on fleet record',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }
                if (!empty($b['revenue_licence_expiry'])) {
                    $add([
                        'id'             => 'bus-rev-' . $bid,
                        'title'          => "Revenue Licence — $ent",
                        'category_key'   => 'revenue_licence',
                        'category_label' => 'Revenue Licence',
                        'source_key'     => 'buses',
                        'source_label'   => 'Bus Management',
                        'entity_label'   => $ent,
                        'doc_no'         => $reg,
                        'issue_date'     => null,
                        'expiry_date'    => $b['revenue_licence_expiry'],
                        'file_path'      => null,
                        'notes'          => 'Annual revenue licence expiry',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }
                if (!empty($b['insurance_expiry'])) {
                    $add([
                        'id'             => 'bus-ins-' . $bid,
                        'title'          => "Insurance Certificate — $ent",
                        'category_key'   => 'insurance',
                        'category_label' => 'Insurance',
                        'source_key'     => 'buses',
                        'source_label'   => 'Bus Management',
                        'entity_label'   => $ent,
                        'doc_no'         => $reg,
                        'issue_date'     => null,
                        'expiry_date'    => $b['insurance_expiry'],
                        'file_path'      => null,
                        'notes'          => 'Motor insurance expiry',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }
                if (!empty($b['fitness_expiry'])) {
                    $add([
                        'id'             => 'bus-fit-' . $bid,
                        'title'          => "Fitness Certificate — $ent",
                        'category_key'   => 'fitness',
                        'category_label' => 'Fitness Certificate',
                        'source_key'     => 'buses',
                        'source_label'   => 'Bus Management',
                        'entity_label'   => $ent,
                        'doc_no'         => $reg,
                        'issue_date'     => null,
                        'expiry_date'    => $b['fitness_expiry'],
                        'file_path'      => null,
                        'notes'          => 'Vehicle fitness certificate expiry',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }
                if (!empty($b['photo_path'])) {
                    $add([
                        'id'             => 'bus-photo-' . $bid,
                        'title'          => "Fleet Photo — $ent",
                        'category_key'   => 'photo',
                        'category_label' => 'Photo',
                        'source_key'     => 'buses',
                        'source_label'   => 'Bus Management',
                        'entity_label'   => $ent,
                        'doc_no'         => $reg,
                        'issue_date'     => null,
                        'expiry_date'    => null,
                        'file_path'      => (string)$b['photo_path'],
                        'notes'          => 'Vehicle photograph',
                        'manage_url'     => $link,
                        'sort_date'      => $sortD,
                    ]);
                }
            }
        } catch (Throwable $e) {}

        // 4. Daily Operations Sheets & Slips (`daily_operations` + `operation_attachments`)
        try {
            $hasIsDel = true;
            try { $pdo->query('SELECT is_deleted FROM daily_operations LIMIT 1'); } catch (Throwable $e) { $hasIsDel = false; }
            $cols = ['o.id', 'o.operation_ref', 'o.operation_date', 'o.attachment_path', 'b.bus_code', 'b.registration_no'];
            foreach (['income_sheet_path', 'bank_slip_path', 'expense_attachment_path', 'fuel_slip_path'] as $optCol) {
                try {
                    $pdo->query("SELECT `$optCol` FROM daily_operations LIMIT 1");
                    $cols[] = "o.`$optCol`";
                } catch (Throwable $e) {}
            }
            $opRows = $pdo->query(
                'SELECT ' . implode(', ', $cols) . ' FROM daily_operations o LEFT JOIN buses b ON b.id = o.bus_id'
                . ($hasIsDel ? ' WHERE (o.is_deleted = 0 OR o.is_deleted IS NULL)' : '')
                . ' ORDER BY o.operation_date DESC, o.id DESC LIMIT 300'
            )->fetchAll();
            $opLink = url('admin/operations/index.php');
            foreach ($opRows as $op) {
                $ent = ($op['bus_code'] ?: 'Bus') . ' • ' . $op['operation_ref'];
                $fields = [
                    'income_sheet_path'       => 'Income Sheet',
                    'bank_slip_path'          => 'Bank Deposit Slip',
                    'expense_attachment_path' => 'Expense Attachment',
                    'fuel_slip_path'          => 'Fuel Slip / Pump Photo',
                    'attachment_path'         => 'Operation Attachment',
                ];
                foreach ($fields as $col => $lbl) {
                    if (!empty($op[$col])) {
                        $add([
                            'id'             => 'op-' . $op['id'] . '-' . $col,
                            'title'          => "$lbl — {$op['operation_ref']}",
                            'category_key'   => 'ops_doc',
                            'category_label' => 'Operations Sheet / Slip',
                            'source_key'     => 'operations',
                            'source_label'   => 'Daily Operations',
                            'entity_label'   => $ent,
                            'doc_no'         => (string)$op['operation_ref'],
                            'issue_date'     => $op['operation_date'],
                            'expiry_date'    => null,
                            'file_path'      => (string)$op[$col],
                            'notes'          => '',
                            'manage_url'     => $opLink,
                            'sort_date'      => (string)$op['operation_date'],
                        ]);
                    }
                }
            }
        } catch (Throwable $e) {}

        try {
            $oaRows = $pdo->query(
                'SELECT oa.*, o.operation_ref, o.operation_date, b.bus_code
                 FROM operation_attachments oa
                 INNER JOIN daily_operations o ON o.id = oa.operation_id
                 LEFT JOIN buses b ON b.id = o.bus_id
                 ORDER BY oa.id DESC LIMIT 300'
            )->fetchAll();
            foreach ($oaRows as $oa) {
                $add([
                    'id'             => 'oa-' . $oa['id'],
                    'title'          => ($oa['label'] ?: 'Extra Attachment') . ' — ' . $oa['operation_ref'],
                    'category_key'   => 'ops_doc',
                    'category_label' => 'Operations Sheet / Slip',
                    'source_key'     => 'operations',
                    'source_label'   => 'Daily Operations',
                    'entity_label'   => ($oa['bus_code'] ?: 'Bus') . ' • ' . $oa['operation_ref'],
                    'doc_no'         => (string)$oa['operation_ref'],
                    'issue_date'     => $oa['operation_date'],
                    'expiry_date'    => null,
                    'file_path'      => (string)$oa['file_path'],
                    'notes'          => 'Extra operation attachment',
                    'manage_url'     => url('admin/operations/index.php'),
                    'sort_date'      => (string)$oa['operation_date'],
                ]);
            }
        } catch (Throwable $e) {}

        // 5. Fuel Receipts (`fuel_records`)
        try {
            $fRows = $pdo->query(
                "SELECT f.id, f.fuel_date, f.fuel_type, f.litres, f.fuel_station, f.receipt_path, b.bus_code
                 FROM fuel_records f LEFT JOIN buses b ON b.id = f.bus_id
                 WHERE f.receipt_path IS NOT NULL AND f.receipt_path <> ''
                 ORDER BY f.fuel_date DESC, f.id DESC LIMIT 300"
            )->fetchAll();
            foreach ($fRows as $fr) {
                $add([
                    'id'             => 'fuel-' . $fr['id'],
                    'title'          => "Fuel Receipt — {$fr['fuel_type']} ({$fr['litres']}L)",
                    'category_key'   => 'fuel_receipt',
                    'category_label' => 'Fuel Receipt',
                    'source_key'     => 'fuel',
                    'source_label'   => 'Fuel Management',
                    'entity_label'   => ($fr['bus_code'] ?: 'Bus') . ($fr['fuel_station'] ? ' • ' . $fr['fuel_station'] : ''),
                    'doc_no'         => 'FUEL-' . $fr['id'],
                    'issue_date'     => $fr['fuel_date'],
                    'expiry_date'    => null,
                    'file_path'      => (string)$fr['receipt_path'],
                    'notes'          => '',
                    'manage_url'     => url('admin/maintenance/fuel.php'),
                    'sort_date'      => (string)$fr['fuel_date'],
                ]);
            }
        } catch (Throwable $e) {}

        // 6. Tyre & Dag Bills (`tyre_attachments` + `tyre_dag_history`)
        try {
            $taRows = $pdo->query(
                'SELECT ta.*, t.tyre_code, b.bus_code
                 FROM tyre_attachments ta
                 INNER JOIN tyre_records t ON t.id = ta.tyre_id
                 LEFT JOIN buses b ON b.id = t.bus_id
                 ORDER BY ta.id DESC LIMIT 200'
            )->fetchAll();
            foreach ($taRows as $ta) {
                $add([
                    'id'             => 'tyre-att-' . $ta['id'],
                    'title'          => ($ta['label'] ?: 'Tyre Attachment') . ' — ' . $ta['tyre_code'],
                    'category_key'   => 'tyre_bill',
                    'category_label' => 'Tyre & Dag Bill',
                    'source_key'     => 'tyres',
                    'source_label'   => 'Tyre Management',
                    'entity_label'   => ($ta['bus_code'] ?: 'Bus') . ' • ' . $ta['tyre_code'],
                    'doc_no'         => (string)$ta['tyre_code'],
                    'issue_date'     => substr((string)$ta['created_at'], 0, 10),
                    'expiry_date'    => null,
                    'file_path'      => (string)$ta['file_path'],
                    'notes'          => '',
                    'manage_url'     => url('admin/maintenance/tyres.php'),
                    'sort_date'      => (string)$ta['created_at'],
                ]);
            }
        } catch (Throwable $e) {}

        try {
            $dagRows = $pdo->query(
                "SELECT d.id, d.dag_number, d.handover_date, d.vendor_name, d.bill_attachment_path, t.tyre_code, b.bus_code
                 FROM tyre_dag_history d
                 INNER JOIN tyre_records t ON t.id = d.tyre_id
                 LEFT JOIN buses b ON b.id = t.bus_id
                 WHERE d.bill_attachment_path IS NOT NULL AND d.bill_attachment_path <> ''
                 ORDER BY d.handover_date DESC, d.id DESC LIMIT 200"
            )->fetchAll();
            foreach ($dagRows as $dr) {
                $add([
                    'id'             => 'dag-bill-' . $dr['id'],
                    'title'          => "Dag #{$dr['dag_number']} Bill — {$dr['tyre_code']}",
                    'category_key'   => 'tyre_bill',
                    'category_label' => 'Tyre & Dag Bill',
                    'source_key'     => 'tyres',
                    'source_label'   => 'Tyre Management',
                    'entity_label'   => ($dr['bus_code'] ?: 'Bus') . ($dr['vendor_name'] ? ' • ' . $dr['vendor_name'] : ''),
                    'doc_no'         => $dr['tyre_code'] . '-D' . $dr['dag_number'],
                    'issue_date'     => $dr['handover_date'],
                    'expiry_date'    => null,
                    'file_path'      => (string)$dr['bill_attachment_path'],
                    'notes'          => '',
                    'manage_url'     => url('admin/maintenance/tyres.php'),
                    'sort_date'      => (string)$dr['handover_date'],
                ]);
            }
        } catch (Throwable $e) {}

        // 7. Non-Operating Maintenance Photos & Bills (`maintenance_expenses`)
        try {
            $meRows = $pdo->query(
                "SELECT id, expense_ref, vehicle_reg, sub_category, supplier_payee, expense_date, item_photo_path, bill_photo_path, cheque_photo_path
                 FROM maintenance_expenses
                 WHERE (item_photo_path IS NOT NULL AND item_photo_path <> '')
                    OR (bill_photo_path IS NOT NULL AND bill_photo_path <> '')
                    OR (cheque_photo_path IS NOT NULL AND cheque_photo_path <> '')
                 ORDER BY expense_date DESC, id DESC LIMIT 250"
            )->fetchAll();
            $mLink = url('admin/maintenance/non-operating.php');
            foreach ($meRows as $mr) {
                $ent = $mr['vehicle_reg'] . ($mr['supplier_payee'] ? ' • ' . $mr['supplier_payee'] : '');
                foreach (['item_photo_path' => 'Item Photo', 'bill_photo_path' => 'Bill / Invoice Photo', 'cheque_photo_path' => 'Cheque Photo'] as $col => $lbl) {
                    if (!empty($mr[$col])) {
                        $add([
                            'id'             => 'mexp-' . $mr['id'] . '-' . $col,
                            'title'          => "$lbl — {$mr['sub_category']} ({$mr['expense_ref']})",
                            'category_key'   => $col === 'cheque_photo_path' ? 'cheque_bank' : 'maintenance_doc',
                            'category_label' => $col === 'cheque_photo_path' ? 'Cheque / Bank Slip' : 'Maintenance / Repair',
                            'source_key'     => 'maintenance',
                            'source_label'   => 'Non-Op Maintenance',
                            'entity_label'   => $ent,
                            'doc_no'         => (string)$mr['expense_ref'],
                            'issue_date'     => $mr['expense_date'],
                            'expiry_date'    => null,
                            'file_path'      => (string)$mr[$col],
                            'notes'          => '',
                            'manage_url'     => $mLink,
                            'sort_date'      => (string)$mr['expense_date'],
                        ]);
                    }
                }
            }
        } catch (Throwable $e) {}

        // 8. Garage & Repair Invoices (`maintenance_records`)
        try {
            $gRows = $pdo->query(
                "SELECT m.id, m.repair_date, m.repair_type, m.garage_name, m.invoice_no, m.invoice_path, b.bus_code
                 FROM maintenance_records m LEFT JOIN buses b ON b.id = m.bus_id
                 WHERE m.invoice_path IS NOT NULL AND m.invoice_path <> ''
                 ORDER BY m.repair_date DESC, m.id DESC LIMIT 200"
            )->fetchAll();
            foreach ($gRows as $gr) {
                $add([
                    'id'             => 'garage-' . $gr['id'],
                    'title'          => "Repair Invoice — {$gr['repair_type']}",
                    'category_key'   => 'maintenance_doc',
                    'category_label' => 'Maintenance / Repair',
                    'source_key'     => 'garage',
                    'source_label'   => 'Garage & Repairs',
                    'entity_label'   => ($gr['bus_code'] ?: 'Bus') . ($gr['garage_name'] ? ' • ' . $gr['garage_name'] : ''),
                    'doc_no'         => (string)($gr['invoice_no'] ?: ('GRG-' . $gr['id'])),
                    'issue_date'     => $gr['repair_date'],
                    'expiry_date'    => null,
                    'file_path'      => (string)$gr['invoice_path'],
                    'notes'          => '',
                    'manage_url'     => url('admin/maintenance/garage.php'),
                    'sort_date'      => (string)$gr['repair_date'],
                ]);
            }
        } catch (Throwable $e) {}

        // 9. Cheque Payments (`cheque_payments`)
        try {
            $cqRows = $pdo->query(
                "SELECT c.id, c.cheque_number, c.issue_date, c.payee_name, c.bank_branch, c.cheque_photo_path, b.bus_code
                 FROM cheque_payments c LEFT JOIN buses b ON b.id = c.bus_id
                 WHERE c.cheque_photo_path IS NOT NULL AND c.cheque_photo_path <> ''
                 ORDER BY c.issue_date DESC, c.id DESC LIMIT 250"
            )->fetchAll();
            foreach ($cqRows as $cq) {
                $add([
                    'id'             => 'chq-' . $cq['id'],
                    'title'          => "Cheque #{$cq['cheque_number']} — {$cq['payee_name']}",
                    'category_key'   => 'cheque_bank',
                    'category_label' => 'Cheque / Bank Slip',
                    'source_key'     => 'cheques',
                    'source_label'   => 'Cheque Manager',
                    'entity_label'   => ($cq['bus_code'] ?: 'General') . ' • ' . $cq['bank_branch'],
                    'doc_no'         => '#' . $cq['cheque_number'],
                    'issue_date'     => $cq['issue_date'],
                    'expiry_date'    => null,
                    'file_path'      => (string)$cq['cheque_photo_path'],
                    'notes'          => '',
                    'manage_url'     => url('admin/finance/cheques.php'),
                    'sort_date'      => (string)$cq['issue_date'],
                ]);
            }
        } catch (Throwable $e) {}

        // 10. Bank Deposit Slips (`bank_deposits`)
        try {
            $bdRows = $pdo->query(
                "SELECT d.id, d.deposit_ref, d.deposit_date, d.slip_number, d.attachment_path, b.bus_code
                 FROM bank_deposits d LEFT JOIN buses b ON b.id = d.bus_id
                 WHERE d.attachment_path IS NOT NULL AND d.attachment_path <> ''
                 ORDER BY d.deposit_date DESC, d.id DESC LIMIT 250"
            )->fetchAll();
            foreach ($bdRows as $bd) {
                $add([
                    'id'             => 'bdep-' . $bd['id'],
                    'title'          => "Bank Deposit Slip — {$bd['deposit_ref']}",
                    'category_key'   => 'cheque_bank',
                    'category_label' => 'Cheque / Bank Slip',
                    'source_key'     => 'bank_deposits',
                    'source_label'   => 'Bank Deposits',
                    'entity_label'   => $bd['bus_code'] ?: 'Company Bank',
                    'doc_no'         => (string)($bd['slip_number'] ?: $bd['deposit_ref']),
                    'issue_date'     => $bd['deposit_date'],
                    'expiry_date'    => null,
                    'file_path'      => (string)$bd['attachment_path'],
                    'notes'          => '',
                    'manage_url'     => url('admin/operations/bank-deposits.php'),
                    'sort_date'      => (string)$bd['deposit_date'],
                ]);
            }
        } catch (Throwable $e) {}

        // 11. General Expense Receipts (`expenses`)
        try {
            $exRows = $pdo->query(
                "SELECT e.id, e.expense_ref, e.expense_date, e.description, e.vendor, e.receipt_path, b.bus_code
                 FROM expenses e LEFT JOIN buses b ON b.id = e.bus_id
                 WHERE e.receipt_path IS NOT NULL AND e.receipt_path <> ''
                 ORDER BY e.expense_date DESC, e.id DESC LIMIT 250"
            )->fetchAll();
            foreach ($exRows as $ex) {
                $add([
                    'id'             => 'exp-' . $ex['id'],
                    'title'          => "Expense Receipt — {$ex['description']}",
                    'category_key'   => 'financial_doc',
                    'category_label' => 'Financial Document',
                    'source_key'     => 'expenses',
                    'source_label'   => 'Expense Management',
                    'entity_label'   => ($ex['bus_code'] ?: 'Company') . ($ex['vendor'] ? ' • ' . $ex['vendor'] : ''),
                    'doc_no'         => (string)$ex['expense_ref'],
                    'issue_date'     => $ex['expense_date'],
                    'expiry_date'    => null,
                    'file_path'      => (string)$ex['receipt_path'],
                    'notes'          => '',
                    'manage_url'     => url('admin/finance/expenses.php'),
                    'sort_date'      => (string)$ex['expense_date'],
                ]);
            }
        } catch (Throwable $e) {}

        // 12. Cash Book Attachments (`cash_transactions`)
        try {
            $cbRows = $pdo->query(
                "SELECT c.id, c.tx_ref, c.tx_date, c.description, c.attachment_path, b.bus_code
                 FROM cash_transactions c LEFT JOIN buses b ON b.id = c.bus_id
                 WHERE c.attachment_path IS NOT NULL AND c.attachment_path <> ''
                 ORDER BY c.tx_date DESC, c.id DESC LIMIT 200"
            )->fetchAll();
            foreach ($cbRows as $cb) {
                $add([
                    'id'             => 'cash-' . $cb['id'],
                    'title'          => "Cash Attachment — {$cb['description']}",
                    'category_key'   => 'financial_doc',
                    'category_label' => 'Financial Document',
                    'source_key'     => 'cash_book',
                    'source_label'   => 'Cash Book',
                    'entity_label'   => $cb['bus_code'] ?: 'Company Cash',
                    'doc_no'         => (string)$cb['tx_ref'],
                    'issue_date'     => $cb['tx_date'],
                    'expiry_date'    => null,
                    'file_path'      => (string)$cb['attachment_path'],
                    'notes'          => '',
                    'manage_url'     => url('admin/finance/cash-book.php'),
                    'sort_date'      => (string)$cb['tx_date'],
                ]);
            }
        } catch (Throwable $e) {}

        // Sort: newest first
        usort($items, static function (array $a, array $b): int {
            return strcmp((string)$b['sort_date'], (string)$a['sort_date']);
        });

        return $items;
    }

    /**
     * Automatically upsert ALL system documents & compliance records into the `documents` table
     * WITHOUT duplicating rows and WITHOUT modifying or deleting any manually added documents.
     * Uses a deterministic `[SYNC:<id>]` marker inside `documents.notes` (zero schema changes required!).
     *
     * @return array{inserted:int, updated:int, total_sources:int}
     */
    public static function syncToDocumentsTable(PDO $pdo, ?int $userId = null): array
    {
        $items = self::collectAll($pdo);
        $validCats = ['bus_registration','ntc_permit','revenue_licence','insurance','fitness','driver_licence','conductor_licence','employee_doc','financial_doc','other'];
        $catMap = static function (string $ck) use ($validCats): string {
            if (in_array($ck, $validCats, true)) return $ck;
            return match ($ck) {
                'nic'             => 'employee_doc',
                'ops_doc',
                'fuel_receipt',
                'tyre_bill',
                'maintenance_doc',
                'cheque_bank'     => 'financial_doc',
                default           => 'other',
            };
        };
        $entMap = static function (string $sk): string {
            return match ($sk) {
                'staff'           => 'staff',
                'buses'           => 'bus',
                'operations',
                'fuel',
                'tyres',
                'maintenance',
                'garage',
                'cheques',
                'bank_deposits',
                'expenses',
                'cash_book'       => 'finance',
                default           => 'company',
            };
        };

        // Load existing auto-synced rows keyed by [SYNC:<key>]
        $existing = [];
        try {
            $exRows = $pdo->query("SELECT id, category, title, entity_type, entity_id, document_no, issue_date, expiry_date, file_path, notes FROM documents WHERE notes LIKE '%[SYNC:%'")->fetchAll();
            foreach ($exRows as $er) {
                if (preg_match('/\[SYNC:([^\]]+)\]/', (string)$er['notes'], $m)) {
                    $existing[$m[1]] = $er;
                }
            }
        } catch (Throwable $e) {
            return ['inserted' => 0, 'updated' => 0, 'total_sources' => count($items)];
        }

        $insStmt = $pdo->prepare(
            'INSERT INTO documents (category, title, entity_type, entity_id, document_no, issue_date, expiry_date, file_path, notes, uploaded_by)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        );
        $updStmt = $pdo->prepare(
            'UPDATE documents SET category=?, title=?, entity_type=?, entity_id=?, document_no=?, issue_date=?, expiry_date=?, file_path=?, notes=? WHERE id=?'
        );

        $inserted = 0;
        $updated  = 0;
        foreach ($items as $it) {
            if (!empty($it['is_manual'])) {
                continue; // Never touch manually added records
            }
            $syncKey = (string)($it['id'] ?? '');
            if ($syncKey === '') {
                continue;
            }
            $cat   = $catMap((string)($it['category_key'] ?? 'other'));
            $ent   = $entMap((string)($it['source_key'] ?? 'company'));
            $entId = null;
            if (preg_match('/-(\d+)$/', $syncKey, $em)) {
                $entId = (int)$em[1];
            } elseif (preg_match('/^op-(\d+)-/', $syncKey, $em)) {
                $entId = (int)$em[1];
            } elseif (preg_match('/^mexp-(\d+)-/', $syncKey, $em)) {
                $entId = (int)$em[1];
            }
            $title = mb_substr((string)$it['title'], 0, 180);
            $docNo = trim((string)($it['doc_no'] ?? '')) !== '' ? mb_substr(trim((string)$it['doc_no']), 0, 100) : null;
            $iss   = $it['issue_date'] ?: null;
            $exp   = $it['expiry_date'] ?: null;
            $fp    = $it['file_path'] ?: null;
            $cleanNote = trim((string)($it['notes'] ?? ''));
            $marker = '[SYNC:' . $syncKey . ']';
            $notes = trim(($cleanNote !== '' ? ($cleanNote . ' ') : '') . $marker);

            if (isset($existing[$syncKey])) {
                $old = $existing[$syncKey];
                $changed = (
                    (string)$old['category'] !== $cat ||
                    (string)$old['title'] !== $title ||
                    (string)$old['entity_type'] !== $ent ||
                    (string)($old['document_no'] ?? '') !== (string)($docNo ?? '') ||
                    (string)($old['issue_date'] ?? '') !== (string)($iss ?? '') ||
                    (string)($old['expiry_date'] ?? '') !== (string)($exp ?? '') ||
                    (string)($old['file_path'] ?? '') !== (string)($fp ?? '')
                );
                if ($changed) {
                    $updStmt->execute([$cat, $title, $ent, $entId, $docNo, $iss, $exp, $fp, $notes, (int)$old['id']]);
                    $updated++;
                }
            } else {
                $insStmt->execute([$cat, $title, $ent, $entId, $docNo, $iss, $exp, $fp, $notes, $userId]);
                $inserted++;
            }
        }

        return ['inserted' => $inserted, 'updated' => $updated, 'total_sources' => count($items)];
    }
}
