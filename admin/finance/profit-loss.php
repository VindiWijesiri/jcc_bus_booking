<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('finance.view');

$pageTitle = 'Profit & Loss Statement';
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-t');
$busId = !empty($_GET['bus_id']) ? (int)$_GET['bus_id'] : null;
$buses = BusModel::allBuses(false);

$busClause = $busId ? ' AND bus_id = ' . $busId : '';
$op = db()->prepare(
    "SELECT COALESCE(SUM(ticket_income),0) AS ticket_inc,
            COALESCE(SUM(other_income),0) AS other_inc,
            COALESCE(SUM(total_income),0) AS total_inc,
            COALESCE(SUM(fuel_expense),0) AS fuel,
            COALESCE(SUM(driver_expense),0) AS driver,
            COALESCE(SUM(conductor_expense),0) AS conductor,
            COALESCE(SUM(terminal_fee),0) AS terminal,
            COALESCE(SUM(maintenance_expense),0) AS maint,
            COALESCE(SUM(other_expense),0) AS other_exp
     FROM daily_operations
     WHERE operation_date BETWEEN ? AND ? AND status IN ('approved','submitted') $busClause"
);
$op->execute([$startDate, $endDate]);
$o = $op->fetch();

$se = db()->prepare(
    "SELECT c.name, COALESCE(SUM(e.amount),0) AS total
     FROM expenses e INNER JOIN expense_categories c ON c.id = e.category_id
     WHERE e.expense_date BETWEEN ? AND ? AND e.operation_id IS NULL AND e.status = 'approved' $busClause
     GROUP BY c.id, c.name ORDER BY total DESC"
);
$se->execute([$startDate, $endDate]);
$standalone = $se->fetchAll();

$totalIncome = (float)$o['total_inc'];
$totalOpExp = (float)$o['fuel'] + (float)$o['driver'] + (float)$o['conductor'] + (float)$o['terminal'] + (float)$o['maint'] + (float)$o['other_exp'];
$totalStandalone = array_sum(array_column($standalone, 'total'));
$totalExpenses = $totalOpExp + $totalStandalone;
$netProfit = $totalIncome - $totalExpenses;

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="erp-panel mb-4 no-print">
    <div class="erp-panel-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3"><label class="form-label small fw-semibold mb-1">From</label><input type="date" name="start_date" class="form-control form-control-sm" value="<?= e($startDate) ?>"></div>
            <div class="col-md-3"><label class="form-label small fw-semibold mb-1">To</label><input type="date" name="end_date" class="form-control form-control-sm" value="<?= e($endDate) ?>"></div>
            <div class="col-md-3"><label class="form-label small fw-semibold mb-1">Bus</label><select name="bus_id" class="form-select form-select-sm"><option value="">All Buses</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>" <?= $busId===(int)$b['id']?'selected':'' ?>><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-primary btn-sm flex-grow-1" type="submit">Generate</button>
                <button class="btn btn-outline-dark btn-sm" type="button" onclick="window.print()"><i class="fa-solid fa-print"></i></button>
            </div>
        </form>
    </div>
</div>

<div class="erp-panel">
    <div class="erp-panel-header">
        <h6>Profit &amp; Loss Statement (<?= e(format_date($startDate)) ?> – <?= e(format_date($endDate)) ?>)</h6>
        <span class="badge bg-info-subtle text-dark">Excludes Bank Deposits &amp; Loan Principal</span>
    </div>
    <div class="erp-panel-body">
        <table class="table table-bordered">
            <thead class="table-light"><tr><th>Account / Category</th><th class="text-end" style="width:220px">Amount (LKR)</th></tr></thead>
            <tbody>
                <tr class="table-success fw-bold"><td colspan="2">REVENUE / INCOME</td></tr>
                <tr><td class="ps-4">Ticket Income</td><td class="text-end tabular-nums"><?= e(format_money($o['ticket_inc'])) ?></td></tr>
                <tr><td class="ps-4">Other Operating Income</td><td class="text-end tabular-nums"><?= e(format_money($o['other_inc'])) ?></td></tr>
                <tr class="fw-bold bg-light"><td>Total Income</td><td class="text-end tabular-nums text-success"><?= e(format_money($totalIncome)) ?></td></tr>

                <tr class="table-danger fw-bold"><td colspan="2">OPERATING EXPENSES</td></tr>
                <tr><td class="ps-4">Fuel Expenses</td><td class="text-end tabular-nums"><?= e(format_money($o['fuel'])) ?></td></tr>
                <tr><td class="ps-4">Driver Allowances / Expenses</td><td class="text-end tabular-nums"><?= e(format_money($o['driver'])) ?></td></tr>
                <tr><td class="ps-4">Conductor Allowances / Expenses</td><td class="text-end tabular-nums"><?= e(format_money($o['conductor'])) ?></td></tr>
                <tr><td class="ps-4">Terminal Fees</td><td class="text-end tabular-nums"><?= e(format_money($o['terminal'])) ?></td></tr>
                <tr><td class="ps-4">Maintenance Expenses</td><td class="text-end tabular-nums"><?= e(format_money($o['maint'])) ?></td></tr>
                <tr><td class="ps-4">Other Operating Expenses</td><td class="text-end tabular-nums"><?= e(format_money($o['other_exp'])) ?></td></tr>
                <?php foreach ($standalone as $row): ?>
                    <tr><td class="ps-4"><?= e($row['name']) ?> (Standalone)</td><td class="text-end tabular-nums"><?= e(format_money($row['total'])) ?></td></tr>
                <?php endforeach; ?>
                <tr class="fw-bold bg-light"><td>Total Expenses</td><td class="text-end tabular-nums text-danger"><?= e(format_money($totalExpenses)) ?></td></tr>

                <tr class="fw-bold fs-5 <?= $netProfit>=0?'table-primary':'table-danger' ?>">
                    <td>NET PROFIT / (LOSS)</td>
                    <td class="text-end tabular-nums">LKR <?= e(format_money($netProfit)) ?></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
