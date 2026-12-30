<?php
/**
 * JCC.LK - Day-End Executive Report Generator & Emailer
 * Compiles ALL real database figures for a given date (Operations, Bookings,
 * Conductor POS Tickets, Expenses, Non-Op Maintenance, Bank Deposits, Cheques,
 * Fuel, Hire Enquiries, and Bus GPS Running Hours / KM), renders an A4 PDF-ready
 * report (binary PDF via Dompdf if installed, otherwise printable HTML attachment),
 * and emails it to info@jcc.lk & jayathissapvt@gmail.com.
 */

declare(strict_types=1);

class DayEndReportService
{
    public static function collect(string $date): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $pdo = db();

        // 1. Daily Operations
        $ops = [];
        $opsTot = ['income' => 0.0, 'expenses' => 0.0, 'profit' => 0.0, 'banked' => 0.0, 'cash' => 0.0];
        try {
            $st = $pdo->prepare(
                'SELECT o.*, b.bus_code, b.registration_no
                 FROM daily_operations o
                 LEFT JOIN buses b ON b.id = o.bus_id
                 WHERE o.operation_date = ?
                 ORDER BY o.id ASC'
            );
            $st->execute([$date]);
            $ops = $st->fetchAll();
            foreach ($ops as $o) {
                $opsTot['income']   += (float)($o['total_income'] ?? 0);
                $opsTot['expenses'] += (float)($o['total_expenses'] ?? 0);
                $opsTot['profit']   += (float)($o['net_profit'] ?? 0);
                $opsTot['banked']   += (float)($o['bank_deposited'] ?? 0);
                $opsTot['cash']     += (float)($o['cash_remaining'] ?? 0);
            }
        } catch (Throwable $e) {}

        // 2. Online Bookings
        $bkg = ['total' => 0, 'confirmed' => 0, 'pending' => 0, 'cancelled' => 0, 'revenue' => 0.0, 'seats' => 0];
        try {
            $st = $pdo->prepare(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN booking_status='confirmed' THEN 1 ELSE 0 END) AS confirmed,
                        SUM(CASE WHEN booking_status='pending' THEN 1 ELSE 0 END) AS pending,
                        SUM(CASE WHEN booking_status='cancelled' THEN 1 ELSE 0 END) AS cancelled,
                        COALESCE(SUM(CASE WHEN booking_status!='cancelled' THEN total_amount ELSE 0 END), 0) AS revenue
                 FROM bookings WHERE travel_date = ?"
            );
            $st->execute([$date]);
            $r = $st->fetch();
            if ($r) {
                $bkg['total']     = (int)$r['total'];
                $bkg['confirmed'] = (int)$r['confirmed'];
                $bkg['pending']   = (int)$r['pending'];
                $bkg['cancelled'] = (int)$r['cancelled'];
                $bkg['revenue']   = (float)$r['revenue'];
            }
            $ss = $pdo->prepare("SELECT COUNT(*) FROM booking_seats WHERE travel_date = ? AND seat_status IN ('locked','reserved','confirmed')");
            $ss->execute([$date]);
            $bkg['seats'] = (int)$ss->fetchColumn();
        } catch (Throwable $e) {}

        // 3. Conductor POS Tickets
        $pos = ['count' => 0, 'total' => 0.0];
        try {
            $st = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(SUM(total_fare), 0) AS tot FROM conductor_tickets WHERE DATE(issued_at) = ?');
            $st->execute([$date]);
            $r = $st->fetch();
            if ($r) {
                $pos['count'] = (int)$r['cnt'];
                $pos['total'] = (float)$r['tot'];
            }
        } catch (Throwable $e) {}

        // 4. Expenses & Non-Operating Maintenance
        $expTot = 0.0;
        $maintTot = 0.0;
        $maintRows = [];
        try {
            $st = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE expense_date = ?");
            $st->execute([$date]);
            $expTot = (float)$st->fetchColumn();
        } catch (Throwable $e) {}
        try {
            $st = $pdo->prepare(
                'SELECT m.*, b.bus_code, b.registration_no
                 FROM maintenance_expenses m
                 LEFT JOIN buses b ON b.id = m.bus_id
                 WHERE m.expense_date = ?
                 ORDER BY m.id ASC'
            );
            $st->execute([$date]);
            $maintRows = $st->fetchAll();
            foreach ($maintRows as $mr) {
                $maintTot += (float)$mr['amount'];
            }
        } catch (Throwable $e) {}

        // 5. Bank Deposits
        $depTot = 0.0;
        $depCnt = 0;
        try {
            $st = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS tot FROM bank_deposits WHERE deposit_date = ?');
            $st->execute([$date]);
            $r = $st->fetch();
            if ($r) {
                $depCnt = (int)$r['cnt'];
                $depTot = (float)$r['tot'];
            }
        } catch (Throwable $e) {}

        // 6. Cheques Issued Today
        $chqRows = [];
        $chqTot = 0.0;
        try {
            $st = $pdo->prepare(
                'SELECT c.*, b.bus_code FROM cheque_payments c LEFT JOIN buses b ON b.id = c.bus_id WHERE c.issue_date = ? ORDER BY c.id ASC'
            );
            $st->execute([$date]);
            $chqRows = $st->fetchAll();
            foreach ($chqRows as $cr) {
                $chqTot += (float)$cr['amount'];
            }
        } catch (Throwable $e) {}

        // 7. Fuel Filled Today
        $fuel = ['liters' => 0.0, 'cost' => 0.0, 'count' => 0];
        try {
            $st = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(SUM(liters),0) AS ltr, COALESCE(SUM(total_cost),0) AS tot FROM fuel_records WHERE fuel_date = ?');
            $st->execute([$date]);
            $r = $st->fetch();
            if ($r) {
                $fuel = ['count' => (int)$r['cnt'], 'liters' => (float)$r['liters'], 'cost' => (float)$r['tot']];
            }
        } catch (Throwable $e) {}

        // 8. Special Hire / Car & Van Hire Enquiries Today
        $hires = [];
        try {
            $st = $pdo->prepare('SELECT enquiry_ref, customer_name, mobile, required_vehicle, purpose, journey_date, quotation_status FROM special_hire_enquiries WHERE DATE(created_at) = ? ORDER BY id DESC');
            $st->execute([$date]);
            $hires = $st->fetchAll();
        } catch (Throwable $e) {}

        // 9. GPS Daily Running Hours & KM
        $gps = null;
        try {
            if (class_exists('GpsReportService')) {
                $gps = GpsReportService::getDashboardFleetMetrics('custom', $date, $date, null);
            }
        } catch (Throwable $e) {}

        return [
            'date'       => $date,
            'generated'  => date('d M Y, h:i A'),
            'ops'        => $ops,
            'ops_tot'    => $opsTot,
            'bookings'   => $bkg,
            'pos'        => $pos,
            'exp_total'  => $expTot,
            'maint_rows' => $maintRows,
            'maint_tot'  => $maintTot,
            'dep_count'  => $depCnt,
            'dep_total'  => $depTot,
            'cheques'    => $chqRows,
            'chq_total'  => $chqTot,
            'fuel'       => $fuel,
            'hires'      => $hires,
            'gps'        => $gps,
        ];
    }

    public static function renderHtml(array $d, bool $forBrowser = false): string
    {
        $esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $fmt = static fn(float $v): string => number_format($v, 2);
        $dateLabel = date('l, d F Y', strtotime($d['date']));

        $opsRowsHtml = '';
        foreach ($d['ops'] as $o) {
            $opsRowsHtml .= '<tr>'
                . '<td>' . $esc($o['operation_ref']) . '</td>'
                . '<td>' . $esc(($o['bus_code'] ?? '') . ' ' . ($o['registration_no'] ?? '')) . '</td>'
                . '<td style="text-align:right">' . $fmt((float)$o['total_income']) . '</td>'
                . '<td style="text-align:right">' . $fmt((float)$o['total_expenses']) . '</td>'
                . '<td style="text-align:right;font-weight:700">' . $fmt((float)$o['net_profit']) . '</td>'
                . '<td style="text-align:right">' . $fmt((float)($o['bank_deposited'] ?? 0)) . '</td>'
                . '<td style="text-align:center">' . strtoupper($esc($o['status'])) . '</td>'
                . '</tr>';
        }
        if ($opsRowsHtml === '') {
            $opsRowsHtml = '<tr><td colspan="7" style="text-align:center;color:#64748B;padding:10px">No daily operations recorded for this date.</td></tr>';
        }

        $gpsRowsHtml = '';
        if (!empty($d['gps']['buses'])) {
            foreach ($d['gps']['buses'] as $gb) {
                $gpsRowsHtml .= '<tr>'
                    . '<td>' . $esc($gb['bus_code'] . ' • ' . $gb['short_reg']) . '</td>'
                    . '<td style="text-align:right;font-weight:700">' . $fmt((float)$gb['distance_km']) . ' km</td>'
                    . '<td style="text-align:right">' . $esc($gb['running_fmt']) . '</td>'
                    . '<td style="text-align:right">' . $esc($gb['stop_fmt']) . '</td>'
                    . '<td style="text-align:center">' . (int)$gb['trips_count'] . '</td>'
                    . '<td style="text-align:right">' . $fmt((float)$gb['avg_speed_kmh']) . ' km/h</td>'
                    . '</tr>';
            }
        } else {
            $gpsRowsHtml = '<tr><td colspan="6" style="text-align:center;color:#64748B;padding:10px">No GPS telemetry available for this date.</td></tr>';
        }

        $chqRowsHtml = '';
        foreach ($d['cheques'] as $c) {
            $chqRowsHtml .= '<tr>'
                . '<td>#' . $esc($c['cheque_number']) . '</td>'
                . '<td>' . $esc($c['payee_name']) . '</td>'
                . '<td>' . $esc($c['bank_branch']) . '</td>'
                . '<td>' . $esc($c['bus_code'] ?: 'General') . '</td>'
                . '<td style="text-align:center">' . strtoupper($esc($c['cheque_status'])) . '</td>'
                . '<td style="text-align:right;font-weight:700">' . $fmt((float)$c['amount']) . '</td>'
                . '</tr>';
        }
        if ($chqRowsHtml === '') {
            $chqRowsHtml = '<tr><td colspan="6" style="text-align:center;color:#64748B;padding:8px">No cheques issued on this date.</td></tr>';
        }

        $hireRowsHtml = '';
        foreach ($d['hires'] as $hr) {
            $hireRowsHtml .= '<tr>'
                . '<td>' . $esc($hr['enquiry_ref']) . '</td>'
                . '<td>' . $esc($hr['customer_name']) . ' (' . $esc($hr['mobile']) . ')</td>'
                . '<td>' . $esc($hr['required_vehicle'] ?: '—') . '</td>'
                . '<td>' . $esc($hr['purpose'] ?: '—') . '</td>'
                . '<td>' . $esc($hr['journey_date']) . '</td>'
                . '</tr>';
        }
        if ($hireRowsHtml === '') {
            $hireRowsHtml = '<tr><td colspan="5" style="text-align:center;color:#64748B;padding:8px">No new hire enquiries submitted today.</td></tr>';
        }

        $browserBar = $forBrowser
            ? '<div class="noprint" style="text-align:center;padding:12px;background:#071528"><button onclick="window.print()" style="background:#F5C542;color:#071528;border:0;padding:8px 20px;border-radius:6px;font-weight:800;cursor:pointer;margin-right:8px">Print / Save as PDF</button></div>'
            : '';

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Day-End Report – ' . $esc($d['date']) . '</title>'
            . '<style>'
            . '@page{size:A4 portrait;margin:10mm;}'
            . 'body{font-family:Arial,Helvetica,"Noto Sans Sinhala",sans-serif;margin:0;color:#0F172A;background:#E2E8F0;font-size:11px;}'
            . '.sheet{max-width:200mm;margin:10px auto;background:#fff;padding:16px;box-shadow:0 6px 24px rgba(0,0,0,.12);}'
            . '.hdr{background:#0B1F3A;color:#fff;padding:14px 16px;border-bottom:4px solid #D4A017;border-radius:6px;display:flex;justify-content:space-between;align-items:center;}'
            . '.hdr h1{margin:0;font-size:15px;color:#F5C542;}.hdr small{color:#CBD5E1;font-size:10px;}'
            . '.kgrid{width:100%;border-collapse:separate;border-spacing:6px;margin:10px 0;}'
            . '.kpi{border:1px solid #CBD5E1;border-left:4px solid #1D4ED8;background:#F8FAFC;padding:8px 10px;border-radius:4px;}'
            . '.kpi.g{border-left-color:#16A34A}.kpi.r{border-left-color:#DC2626}.kpi.y{border-left-color:#D4A017}'
            . '.kpi small{display:block;font-size:9px;text-transform:uppercase;color:#64748B;font-weight:700;}'
            . '.kpi strong{font-size:14px;color:#0B1F3A;}'
            . 'h3{font-size:11.5px;color:#0B1F3A;text-transform:uppercase;letter-spacing:.4px;border-left:4px solid #D4A017;padding-left:7px;margin:14px 0 6px;}'
            . 'table.dt{width:100%;border-collapse:collapse;font-size:10px;}'
            . 'table.dt th{background:#0B1F3A;color:#fff;padding:5px 6px;border:1px solid #1E3A5F;text-align:left;}'
            . 'table.dt td{padding:5px 6px;border:1px solid #CBD5E1;}'
            . 'table.dt tr:nth-child(even) td{background:#F8FAFC;}'
            . 'table.dt tfoot td{background:#0B1F3A;color:#F5C542;font-weight:700;}'
            . '@media print{body{background:#fff}.sheet{margin:0;padding:0;box-shadow:none}.noprint{display:none!important}}'
            . '</style></head><body>' . $browserBar . '<div class="sheet">'
            . '<div class="hdr"><div><h1>' . $esc(COMPANY_NAME) . '</h1><small>Reg. PV 00284276 &bull; 367, Muruthagaspitiya, Dehiattakandiya &bull; Tel: ' . $esc(COMPANY_PHONE) . '</small></div>'
            . '<div style="text-align:right"><div style="font-size:13px;font-weight:800">DAY-END EXECUTIVE REPORT</div><small>' . $esc($dateLabel) . '<br>Generated: ' . $esc($d['generated']) . '</small></div></div>'
            . '<table class="kgrid"><tr>'
            . '<td class="kpi g"><small>Daily Ops Income</small><strong>LKR ' . $fmt($d['ops_tot']['income']) . '</strong></td>'
            . '<td class="kpi r"><small>Daily Ops Expenses</small><strong>LKR ' . $fmt($d['ops_tot']['expenses']) . '</strong></td>'
            . '<td class="kpi"><small>Net Profit</small><strong>LKR ' . $fmt($d['ops_tot']['profit']) . '</strong></td>'
            . '<td class="kpi y"><small>Bank Deposits (' . $d['dep_count'] . ')</small><strong>LKR ' . $fmt($d['dep_total']) . '</strong></td>'
            . '</tr><tr>'
            . '<td class="kpi"><small>Bookings (' . $d['bookings']['seats'] . ' Seats)</small><strong>' . $d['bookings']['confirmed'] . ' OK / ' . $d['bookings']['pending'] . ' Pend</strong></td>'
            . '<td class="kpi g"><small>Conductor POS (' . $d['pos']['count'] . ')</small><strong>LKR ' . $fmt($d['pos']['total']) . '</strong></td>'
            . '<td class="kpi r"><small>Non-Op Maint (' . count($d['maint_rows']) . ')</small><strong>LKR ' . $fmt($d['maint_tot']) . '</strong></td>'
            . '<td class="kpi y"><small>Fuel Filled (' . $fmt($d['fuel']['liters']) . ' L)</small><strong>LKR ' . $fmt($d['fuel']['cost']) . '</strong></td>'
            . '</tr></table>'
            . '<h3>1. Daily Operations Summary</h3>'
            . '<table class="dt"><thead><tr><th>Ref</th><th>Bus</th><th style="text-align:right">Income</th><th style="text-align:right">Expenses</th><th style="text-align:right">Net Profit</th><th style="text-align:right">Banked</th><th style="text-align:center">Status</th></tr></thead>'
            . '<tbody>' . $opsRowsHtml . '</tbody>'
            . '<tfoot><tr><td colspan="2">TOTAL (' . count($d['ops']) . ' OPS)</td><td style="text-align:right">' . $fmt($d['ops_tot']['income']) . '</td><td style="text-align:right">' . $fmt($d['ops_tot']['expenses']) . '</td><td style="text-align:right">' . $fmt($d['ops_tot']['profit']) . '</td><td style="text-align:right">' . $fmt($d['ops_tot']['banked']) . '</td><td></td></tr></tfoot></table>'
            . '<h3>2. Bus GPS Daily Running Hours &amp; Total KM</h3>'
            . '<table class="dt"><thead><tr><th>Bus / Reg</th><th style="text-align:right">Total KM</th><th style="text-align:right">Running Hrs</th><th style="text-align:right">Stop Time</th><th style="text-align:center">Trips</th><th style="text-align:right">Avg Speed</th></tr></thead>'
            . '<tbody>' . $gpsRowsHtml . '</tbody></table>'
            . '<h3>3. Cheques Issued Today (' . count($d['cheques']) . ' — LKR ' . $fmt($d['chq_total']) . ')</h3>'
            . '<table class="dt"><thead><tr><th>Cheque #</th><th>Payee</th><th>Bank / Branch</th><th>Vehicle</th><th style="text-align:center">Status</th><th style="text-align:right">Amount (LKR)</th></tr></thead><tbody>' . $chqRowsHtml . '</tbody></table>'
            . '<h3>4. Special Hire / Car &amp; Van Enquiries Today (' . count($d['hires']) . ')</h3>'
            . '<table class="dt"><thead><tr><th>Ref</th><th>Customer</th><th>Vehicle</th><th>Service</th><th>Journey Date</th></tr></thead><tbody>' . $hireRowsHtml . '</tbody></table>'
            . '<div style="margin-top:26px;display:flex;justify-content:space-between;text-align:center;font-size:10px">'
            . '<div style="width:30%;border-top:1px solid #475569;padding-top:4px"><strong>Prepared By</strong><br>JCC ERP Automated Report</div>'
            . '<div style="width:30%;border-top:1px solid #475569;padding-top:4px"><strong>Checked By</strong><br>Accounts Department</div>'
            . '<div style="width:30%;border-top:1px solid #475569;padding-top:4px"><strong>Authorized By</strong><br>N.A.P.C.M. Jayathissa</div>'
            . '</div></div></body></html>';
    }

    /**
     * Generates PDF binary via Dompdf if available, else returns printable HTML report attachment.
     */
    public static function buildAttachment(array $data): array
    {
        $html = self::renderHtml($data, false);
        if (class_exists('\Dompdf\Dompdf')) {
            try {
                $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => true]);
                $dompdf->loadHtml($html);
                $dompdf->setPaper('A4', 'portrait');
                $dompdf->render();
                return [
                    'filename' => 'JCC_Day_End_Report_' . $data['date'] . '.pdf',
                    'content'  => $dompdf->output(),
                    'mime'     => 'application/pdf',
                    'is_pdf'   => true,
                ];
            } catch (Throwable $e) {
                error_log('Day-End Dompdf error: ' . $e->getMessage());
            }
        }
        return [
            'filename' => 'JCC_Day_End_Report_' . $data['date'] . '.html',
            'content'  => $html,
            'mime'     => 'text/html',
            'is_pdf'   => false,
        ];
    }

    public static function sendDayEndEmail(string $date, bool $force = false): array
    {
        $lastSent = get_setting('day_end_last_sent_date', '');
        if (!$force && $lastSent === $date) {
            return ['ok' => true, 'skipped' => true, 'message' => "Day-End report for $date was already sent."];
        }
        $data = self::collect($date);
        $att = self::buildAttachment($data);
        $emailHtml = self::renderHtml($data, false);
        $subject = 'JCC Day-End Report (' . $date . ') — Income LKR ' . number_format($data['ops_tot']['income'], 2)
            . ' | Profit LKR ' . number_format($data['ops_tot']['profit'], 2);

        $results = MailController::sendToAdmins($subject, $emailHtml, [$att]);
        $anyOk = in_array(true, $results, true);
        if ($anyOk) {
            set_setting('day_end_last_sent_date', $date, 'email');
            audit_log('send_day_end_report', 'reports', null, null, ['date' => $date, 'recipients' => $results, 'attachment' => $att['filename']]);
        }
        return [
            'ok'         => $anyOk,
            'date'       => $date,
            'attachment' => $att['filename'],
            'is_pdf'     => $att['is_pdf'],
            'results'    => $results,
        ];
    }
}
