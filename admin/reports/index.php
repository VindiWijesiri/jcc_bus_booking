<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('reports.view');

$reportTypes = [
    'daily_income'        => 'Daily Income Report',
    'daily_expense'       => 'Daily Expense Report',
    'daily_profit'        => 'Daily Profit Report',
    'monthly_income'      => 'Monthly Income Report',
    'monthly_expense'     => 'Monthly Expense Report',
    'monthly_pnl'         => 'Monthly Profit & Loss',
    'annual_financial'    => 'Annual Financial Report',
    'bus_income'          => 'Bus-wise Income',
    'bus_expense'         => 'Bus-wise Expenses',
    'bus_profit'          => 'Bus-wise Profit',
    'fuel_expense'        => 'Fuel Expense Report',
    'maintenance_expense' => 'Maintenance Expense Report',
    'salary_report'       => 'Salary Report',
    'loan_report'         => 'Loan Report',
    'bank_deposit'        => 'Bank Deposit Report',
    'cash_reconciliation' => 'Cash Reconciliation',
    'booking_revenue'     => 'Booking Revenue Report',
];

$report = isset($reportTypes[$_GET['report'] ?? '']) ? $_GET['report'] : 'daily_income';
$title = $reportTypes[$report];
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-t');
$busId = !empty($_GET['bus_id']) ? (int)$_GET['bus_id'] : null;
$routeId = !empty($_GET['route_id']) ? (int)$_GET['route_id'] : null;
$export = $_GET['export'] ?? '';

$buses = BusModel::allBuses(false);
$routes = BusModel::allRoutes(false);
$pdo = db();
$busClause = $busId ? ' AND bus_id = ' . $busId : '';
$rtClause = $routeId ? ' AND route_id = ' . $routeId : '';

$headers = [];
$rows = [];

switch ($report) {
    case 'daily_income':
        $headers = ['Date', 'Ref', 'Bus', 'Ticket Income', 'Other Income', 'Total Income (LKR)'];
        $st = $pdo->prepare("SELECT o.operation_date, o.operation_ref, b.bus_code, o.ticket_income, o.other_income, o.total_income FROM daily_operations o INNER JOIN buses b ON b.id=o.bus_id WHERE o.operation_date BETWEEN ? AND ? AND o.status IN ('approved','submitted') $busClause $rtClause ORDER BY o.operation_date DESC");
        $st->execute([$startDate, $endDate]);
        foreach ($st->fetchAll() as $r) $rows[] = [$r['operation_date'], $r['operation_ref'], $r['bus_code'], (float)$r['ticket_income'], (float)$r['other_income'], (float)$r['total_income']];
        break;
    case 'daily_expense':
        $headers = ['Date', 'Ref', 'Bus', 'Fuel', 'Crew/Terminal', 'Maint/Other', 'Total Expense (LKR)'];
        $st = $pdo->prepare("SELECT o.operation_date, o.operation_ref, b.bus_code, o.fuel_expense, (o.driver_expense+o.conductor_expense+o.terminal_fee) AS ct, (o.maintenance_expense+o.other_expense) AS mo, o.total_expense FROM daily_operations o INNER JOIN buses b ON b.id=o.bus_id WHERE o.operation_date BETWEEN ? AND ? AND o.status IN ('approved','submitted') $busClause $rtClause ORDER BY o.operation_date DESC");
        $st->execute([$startDate, $endDate]);
        foreach ($st->fetchAll() as $r) $rows[] = [$r['operation_date'], $r['operation_ref'], $r['bus_code'], (float)$r['fuel_expense'], (float)$r['ct'], (float)$r['mo'], (float)$r['total_expense']];
        break;
    case 'daily_profit':
        $headers = ['Date', 'Ref', 'Bus', 'Income (LKR)', 'Expenses (LKR)', 'Net Profit (LKR)'];
        $st = $pdo->prepare("SELECT o.operation_date, o.operation_ref, b.bus_code, o.total_income, o.total_expense, o.net_profit FROM daily_operations o INNER JOIN buses b ON b.id=o.bus_id WHERE o.operation_date BETWEEN ? AND ? AND o.status IN ('approved','submitted') $busClause $rtClause ORDER BY o.operation_date DESC");
        $st->execute([$startDate, $endDate]);
        foreach ($st->fetchAll() as $r) $rows[] = [$r['operation_date'], $r['operation_ref'], $r['bus_code'], (float)$r['total_income'], (float)$r['total_expense'], (float)$r['net_profit']];
        break;
    case 'monthly_income':
    case 'monthly_expense':
    case 'monthly_pnl':
        $headers = ['Month', 'Income (LKR)', 'Expenses (LKR)', 'Net Profit (LKR)'];
        $st = $pdo->prepare("SELECT DATE_FORMAT(operation_date,'%Y-%m') AS ym, SUM(total_income) AS inc, SUM(total_expense) AS exp, SUM(net_profit) AS prof FROM daily_operations WHERE operation_date BETWEEN ? AND ? AND status IN ('approved','submitted') $busClause $rtClause GROUP BY ym ORDER BY ym ASC");
        $st->execute([$startDate, $endDate]);
        foreach ($st->fetchAll() as $r) $rows[] = [$r['ym'], (float)$r['inc'], (float)$r['exp'], (float)$r['prof']];
        break;
    case 'annual_financial':
        $headers = ['Year', 'Total Income (LKR)', 'Total Expenses (LKR)', 'Net Profit (LKR)'];
        $st = $pdo->query("SELECT YEAR(operation_date) AS yr, SUM(total_income) AS inc, SUM(total_expense) AS exp, SUM(net_profit) AS prof FROM daily_operations WHERE status IN ('approved','submitted') $busClause GROUP BY yr ORDER BY yr DESC");
        foreach ($st->fetchAll() as $r) $rows[] = [$r['yr'], (float)$r['inc'], (float)$r['exp'], (float)$r['prof']];
        break;
    case 'bus_income':
    case 'bus_expense':
    case 'bus_profit':
        $headers = ['Bus Code', 'Registration', 'Trips', 'Income (LKR)', 'Expenses (LKR)', 'Net Profit (LKR)'];
        $st = $pdo->prepare("SELECT b.bus_code, b.registration_no, COUNT(o.id) AS trips, COALESCE(SUM(o.total_income),0) AS inc, COALESCE(SUM(o.total_expense),0) AS exp, COALESCE(SUM(o.net_profit),0) AS prof FROM buses b LEFT JOIN daily_operations o ON o.bus_id=b.id AND o.operation_date BETWEEN ? AND ? AND o.status IN ('approved','submitted') GROUP BY b.id ORDER BY b.id ASC");
        $st->execute([$startDate, $endDate]);
        foreach ($st->fetchAll() as $r) {
            $r = normalize_bus_labels($r);
            $rows[] = [$r['bus_code'], $r['registration_no'], (int)$r['trips'], (float)$r['inc'], (float)$r['exp'], (float)$r['prof']];
        }
        break;
    case 'fuel_expense':
        $headers = ['Date', 'Bus', 'Fuel Type', 'Litres', 'Unit Price', 'Total Cost (LKR)'];
        $st = $pdo->prepare("SELECT f.fuel_date, b.bus_code, f.fuel_type, f.litres, f.unit_price, f.total_cost FROM fuel_records f INNER JOIN buses b ON b.id=f.bus_id WHERE f.fuel_date BETWEEN ? AND ? $busClause ORDER BY f.fuel_date DESC");
        $st->execute([$startDate, $endDate]);
        foreach ($st->fetchAll() as $r) $rows[] = [$r['fuel_date'], $r['bus_code'], $r['fuel_type'], (float)$r['litres'], (float)$r['unit_price'], (float)$r['total_cost']];
        break;
    case 'maintenance_expense':
        $headers = ['Date', 'Bus', 'Type', 'Garage', 'Cost (LKR)', 'Status'];
        $st = $pdo->prepare("SELECT m.repair_date, b.bus_code, m.repair_type, m.garage_name, m.cost, m.status FROM maintenance_records m INNER JOIN buses b ON b.id=m.bus_id WHERE m.repair_date BETWEEN ? AND ? $busClause ORDER BY m.repair_date DESC");
        $st->execute([$startDate, $endDate]);
        foreach ($st->fetchAll() as $r) $rows[] = [$r['repair_date'], $r['bus_code'], $r['repair_type'], $r['garage_name'] ?: '-', (float)$r['cost'], strtoupper($r['status'])];
        break;
    case 'salary_report':
        $headers = ['Month', 'Employee', 'Basic', 'Adv. Ded.', 'Net Salary', 'Paid', 'Balance (LKR)'];
        $st = $pdo->query("SELECT s.salary_month, st.full_name, s.basic_salary, s.advance_deduction, s.net_salary, s.paid_amount FROM salaries s INNER JOIN staff st ON st.id=s.staff_id ORDER BY s.salary_month DESC, st.full_name ASC");
        foreach ($st->fetchAll() as $r) $rows[] = [$r['salary_month'], $r['full_name'], (float)$r['basic_salary'], (float)$r['advance_deduction'], (float)$r['net_salary'], (float)$r['paid_amount'], max(0,(float)$r['net_salary']-(float)$r['paid_amount'])];
        break;
    case 'loan_report':
        $headers = ['Loan Code', 'Lender', 'Purpose', 'Principal', 'Remaining Principal', 'Rate %', 'Status'];
        $st = $pdo->query("SELECT loan_code, lender, purpose, principal_amount, remaining_principal, interest_rate, status FROM loans ORDER BY id DESC");
        foreach ($st->fetchAll() as $r) $rows[] = [$r['loan_code'], $r['lender'], $r['purpose'], (float)$r['principal_amount'], (float)$r['remaining_principal'], (float)$r['interest_rate'], strtoupper($r['status'])];
        break;
    case 'bank_deposit':
        $headers = ['Date', 'Ref', 'Bank', 'Slip No', 'Amount (LKR)', 'Status'];
        $st = $pdo->prepare("SELECT bd.deposit_date, bd.deposit_ref, ba.bank_name, bd.slip_number, bd.amount, bd.reconciliation_status FROM bank_deposits bd INNER JOIN bank_accounts ba ON ba.id=bd.bank_account_id WHERE bd.deposit_date BETWEEN ? AND ? $busClause ORDER BY bd.deposit_date DESC");
        $st->execute([$startDate, $endDate]);
        foreach ($st->fetchAll() as $r) $rows[] = [$r['deposit_date'], $r['deposit_ref'], $r['bank_name'], $r['slip_number'] ?: '-', (float)$r['amount'], strtoupper($r['reconciliation_status'])];
        break;
    case 'cash_reconciliation':
        $headers = ['Date', 'Ref', 'Type', 'Description', 'Cash In (LKR)', 'Cash Out (LKR)'];
        $st = $pdo->prepare("SELECT tx_date, tx_ref, tx_type, description, direction, amount FROM cash_transactions WHERE tx_date BETWEEN ? AND ? $busClause ORDER BY tx_date ASC, id ASC");
        $st->execute([$startDate, $endDate]);
        foreach ($st->fetchAll() as $r) $rows[] = [$r['tx_date'], $r['tx_ref'], $r['tx_type'], $r['description'], $r['direction']==='in'?(float)$r['amount']:0.0, $r['direction']==='out'?(float)$r['amount']:0.0];
        break;
    case 'booking_revenue':
        $headers = ['Date', 'Ref', 'Bus', 'Passenger', 'Seats', 'Status', 'Payment', 'Total Fare (LKR)'];
        $st = $pdo->prepare("SELECT bk.travel_date, bk.booking_ref, b.bus_code, bk.contact_name, bk.passenger_count, bk.booking_status, bk.payment_status, bk.total_fare FROM bookings bk INNER JOIN buses b ON b.id=bk.bus_id WHERE bk.travel_date BETWEEN ? AND ? $busClause $rtClause ORDER BY bk.travel_date DESC");
        $st->execute([$startDate, $endDate]);
        foreach ($st->fetchAll() as $r) $rows[] = [$r['travel_date'], $r['booking_ref'], $r['bus_code'], $r['contact_name'], (int)$r['passenger_count'], strtoupper($r['booking_status']), strtoupper($r['payment_status']), (float)$r['total_fare']];
        break;
}

if ($export === 'excel') {
    ExportController::exportExcel('jcc_' . $report, $title, $headers, $rows, ['Period' => "$startDate to $endDate", 'Currency' => 'LKR']);
}
if ($export === 'pdf') {
    $html = '<table><thead><tr>';
    foreach ($headers as $h) $html .= '<th>' . e($h) . '</th>';
    $html .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr>';
        foreach ($r as $val) {
            $cls = is_float($val) ? ' class="text-end"' : '';
            $disp = is_float($val) ? format_money($val) : (string)$val;
            $html .= '<td' . $cls . '>' . e($disp) . '</td>';
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table>';
    ExportController::exportPdf('jcc_' . $report, $title . " ($startDate – $endDate)", $html);
}

$pageTitle = $title;
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="erp-panel mb-4 no-print">
    <div class="erp-panel-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Report Type</label>
                <select name="report" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($reportTypes as $k => $v): ?>
                        <option value="<?= e($k) ?>" <?= $report===$k?'selected':'' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From</label><input type="date" name="start_date" class="form-control form-control-sm" value="<?= e($startDate) ?>"></div>
            <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To</label><input type="date" name="end_date" class="form-control form-control-sm" value="<?= e($endDate) ?>"></div>
            <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Bus</label><select name="bus_id" class="form-select form-select-sm"><option value="">All Buses</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>" <?= $busId===(int)$b['id']?'selected':'' ?>><?= e($b['bus_code']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3 d-flex gap-1">
                <button class="btn btn-primary btn-sm flex-grow-1" type="submit">Run</button>
                <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'excel']))) ?>" class="btn btn-success btn-sm" title="Export Excel"><i class="fa-solid fa-file-excel"></i></a>
                <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'pdf']))) ?>" target="_blank" class="btn btn-danger btn-sm" title="Export PDF"><i class="fa-solid fa-file-pdf"></i></a>
                <button type="button" onclick="window.print()" class="btn btn-outline-dark btn-sm" title="Print"><i class="fa-solid fa-print"></i></button>
            </div>
        </form>
    </div>
</div>

<div class="erp-panel">
    <div class="erp-panel-header flex-wrap gap-2">
        <h6 class="mb-0"><?= e($title) ?> (<?= count($rows) ?> rows)</h6>
        <div class="d-flex align-items-center gap-2">
            <a href="<?= e(url('admin/reports/monthly-register.php?month=' . substr($startDate, 0, 7) . '&bus_id=' . ($busId ?: 'all'))) ?>" class="btn btn-sm btn-success fw-semibold">
                <i class="fa-solid fa-table-cells me-1"></i>1–31 Daily Income &amp; Expense Register
            </a>
            <span class="small text-muted"><?= e(format_date($startDate)) ?> – <?= e(format_date($endDate)) ?></span>
        </div>
    </div>
    <div class="table-responsive"><table class="table table-erp table-striped table-hover mb-0">
        <thead><tr><?php foreach ($headers as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <?php foreach ($r as $v): ?>
                        <td class="<?= is_float($v)?'text-end tabular-nums fw-semibold':'' ?>"><?= is_float($v) ? e(format_money($v)) : e((string)$v) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="<?= count($headers) ?>" class="text-center py-4 text-muted">No matching records for the selected filters.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
