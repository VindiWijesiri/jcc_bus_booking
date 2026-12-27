<?php
/**
 * JCC.LK - ERP Administration Sidebar
 * Matches exact corporate hierarchy requested.
 */
$reqUri = $_SERVER['PHP_SELF'] ?? '';
$reqQuery = $_SERVER['QUERY_STRING'] ?? '';
$isActive = static function (string $needle) use ($reqUri): string {
    return str_contains($reqUri, $needle) ? 'active' : '';
};
$isQueryActive = static function (string $pathNeedle, string $queryNeedle) use ($reqUri, $reqQuery): string {
    return (str_contains($reqUri, $pathNeedle) && str_contains($reqQuery, $queryNeedle)) ? 'active' : '';
};
?>
<aside class="erp-sidebar" id="erpSidebar">
    <a href="<?= e(url('admin/dashboard/index.php')) ?>" class="erp-brand flex-column align-items-start gap-2">
        <div class="bg-white rounded-3 px-2 py-2 w-100 text-center shadow-sm">
            <img src="<?= e(url('assets/images/jcc-logo.png')) ?>" alt="<?= e(COMPANY_NAME) ?>" style="max-height:38px;max-width:100%;height:auto;width:auto;display:inline-block">
        </div>
        <div class="erp-brand-sub ps-1">Enterprise Management</div>
    </a>

    <nav class="pb-4">
        <div class="erp-nav-group">Overview</div>
        <a href="<?= e(url('admin/dashboard/index.php')) ?>" class="erp-nav-link <?= $isActive('/admin/dashboard/') ?>">
            <i class="fa-solid fa-gauge-high"></i><span>Dashboard Overview</span>
        </a>

        <div class="erp-nav-group">Daily Operations</div>
        <?php if (has_permission('operations.view')): ?>
            <a href="<?= e(url('admin/operations/index.php')) ?>" class="erp-nav-link <?= ($isActive('/admin/operations/index.php') && !str_contains($reqQuery, 'tab=summary')) ? 'active' : '' ?>">
                <i class="fa-solid fa-clipboard-list"></i><span>Daily Operations</span>
            </a>
            <a href="<?= e(url('admin/operations/index.php?tab=summary')) ?>" class="erp-nav-link <?= $isQueryActive('/admin/operations/index.php', 'tab=summary') ?>">
                <i class="fa-solid fa-scale-balanced"></i><span>Daily Income &amp; Expenses</span>
            </a>
        <?php endif; ?>
        <?php if (has_permission('finance.view') || has_permission('operations.view')): ?>
            <a href="<?= e(url('admin/operations/bank-deposits.php')) ?>" class="erp-nav-link <?= $isActive('/bank-deposits.php') ?>">
                <i class="fa-solid fa-building-columns"></i><span>Bank Deposits</span>
            </a>
        <?php endif; ?>

        <div class="erp-nav-group">Fleet &amp; Crew</div>
        <?php if (has_permission('buses.view')): ?>
            <a href="<?= e(url('admin/buses/index.php')) ?>" class="erp-nav-link <?= $isActive('/admin/buses/index.php') ?>">
                <i class="fa-solid fa-bus"></i><span>Bus Management</span>
            </a>
            <a href="<?= e(url('admin/buses/routes.php')) ?>" class="erp-nav-link <?= $isActive('/admin/buses/routes.php') ?>">
                <i class="fa-solid fa-route"></i><span>Route Management</span>
            </a>
            <a href="<?= e(url('admin/buses/fares.php')) ?>" class="erp-nav-link <?= $isActive('/admin/buses/fares.php') ?>">
                <i class="fa-solid fa-tags"></i><span>Fare Stage Management</span>
            </a>
            <a href="<?= e(url('admin/buses/crew.php')) ?>" class="erp-nav-link <?= $isActive('/admin/buses/crew.php') ?>">
                <i class="fa-solid fa-id-card"></i><span>Driver &amp; Conductor</span>
            </a>
            <a href="<?= e(url('admin/buses/conductor-logins.php')) ?>" class="erp-nav-link <?= $isActive('/conductor-logins.php') ?>">
                <i class="fa-solid fa-mobile-screen-button"></i><span>Conductor Logins</span>
            </a>
        <?php endif; ?>
        <?php if (has_permission('bookings.view')): ?>
            <a href="<?= e(url('admin/bookings/index.php')) ?>" class="erp-nav-link <?= $isActive('/admin/bookings/index.php') ?>">
                <i class="fa-solid fa-ticket"></i><span>Bus Bookings</span>
            </a>
            <a href="<?= e(url('admin/bookings/special-hire.php')) ?>" class="erp-nav-link <?= $isActive('/special-hire.php') ?>">
                <i class="fa-solid fa-van-shuttle"></i><span>Special Hire Enquiries</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('maintenance.manage')): ?>
        <div class="erp-nav-group">Maintenance &amp; Fuel</div>
            <a href="<?= e(url('admin/maintenance/tyres.php')) ?>" class="erp-nav-link <?= $isActive('/tyres.php') ?>">
                <i class="fa-solid fa-circle-dot"></i><span>Tyre Management</span>
            </a>
            <a href="<?= e(url('admin/maintenance/garage.php')) ?>" class="erp-nav-link <?= $isActive('/garage.php') ?>">
                <i class="fa-solid fa-wrench"></i><span>Garage &amp; Repairs</span>
            </a>
            <a href="<?= e(url('admin/maintenance/fuel.php')) ?>" class="erp-nav-link <?= $isActive('/fuel.php') ?>">
                <i class="fa-solid fa-gas-pump"></i><span>Fuel Management</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('finance.view')): ?>
        <div class="erp-nav-group">Finance</div>
            <a href="<?= e(url('admin/finance/cash-book.php')) ?>" class="erp-nav-link <?= $isActive('/cash-book.php') ?>">
                <i class="fa-solid fa-book"></i><span>Cash Book</span>
            </a>
            <a href="<?= e(url('admin/finance/expenses.php')) ?>" class="erp-nav-link <?= $isActive('/expenses.php') ?>">
                <i class="fa-solid fa-receipt"></i><span>Expense Management</span>
            </a>
            <a href="<?= e(url('admin/finance/salaries.php')) ?>" class="erp-nav-link <?= $isActive('/salaries.php') ?>">
                <i class="fa-solid fa-money-check-dollar"></i><span>Staff Salary &amp; Advances</span>
            </a>
            <a href="<?= e(url('admin/finance/loans.php')) ?>" class="erp-nav-link <?= $isActive('/loans.php') ?>">
                <i class="fa-solid fa-hand-holding-dollar"></i><span>Loans &amp; Installments</span>
            </a>
            <a href="<?= e(url('admin/finance/profit-loss.php')) ?>" class="erp-nav-link <?= $isActive('/profit-loss.php') ?>">
                <i class="fa-solid fa-chart-pie"></i><span>Profit &amp; Loss</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('documents.manage')): ?>
        <div class="erp-nav-group">Documents</div>
            <a href="<?= e(url('admin/documents/compliance.php')) ?>" class="erp-nav-link <?= $isActive('/compliance.php') ?>">
                <i class="fa-solid fa-shield-halved"></i><span>Compliance &amp; Expiry Alerts</span>
            </a>
            <a href="<?= e(url('admin/documents/index.php')) ?>" class="erp-nav-link <?= $isActive('/admin/documents/index.php') ?>">
                <i class="fa-solid fa-folder-open"></i><span>Attachments &amp; Documents</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('reports.view')): ?>
        <div class="erp-nav-group">Reports</div>
            <a href="<?= e(url('admin/reports/index.php?report=daily_income')) ?>" class="erp-nav-link <?= ($isQueryActive('/admin/reports/', 'report=daily_income') || ($isActive('/admin/reports/') && !str_contains($reqQuery, 'report='))) ? 'active' : '' ?>">
                <i class="fa-solid fa-file-invoice-dollar"></i><span>Daily Reports</span>
            </a>
            <a href="<?= e(url('admin/reports/index.php?report=monthly_pnl')) ?>" class="erp-nav-link <?= $isQueryActive('/admin/reports/', 'report=monthly_pnl') ?>">
                <i class="fa-solid fa-calendar-days"></i><span>Monthly Reports</span>
            </a>
            <a href="<?= e(url('admin/reports/index.php?report=annual_financial')) ?>" class="erp-nav-link <?= $isQueryActive('/admin/reports/', 'report=annual_financial') ?>">
                <i class="fa-solid fa-chart-line"></i><span>Annual Financial Reports</span>
            </a>
            <a href="<?= e(url('admin/reports/index.php?report=cash_reconciliation')) ?>" class="erp-nav-link <?= $isQueryActive('/admin/reports/', 'report=cash_reconciliation') ?>">
                <i class="fa-solid fa-check-double"></i><span>Financial Reconciliation</span>
            </a>
        <?php endif; ?>

        <div class="erp-nav-group">Administration</div>
        <?php if (has_permission('employees.view')): ?>
            <a href="<?= e(url('admin/employees/index.php')) ?>" class="erp-nav-link <?= $isActive('/admin/employees/') ?>">
                <i class="fa-solid fa-users"></i><span>Staff Management</span>
            </a>
        <?php endif; ?>
        <?php if (has_permission('roles.manage')): ?>
            <a href="<?= e(url('admin/settings/roles.php')) ?>" class="erp-nav-link <?= $isActive('/roles.php') ?>">
                <i class="fa-solid fa-user-shield"></i><span>Roles &amp; Permissions</span>
            </a>
        <?php endif; ?>
        <?php if (has_permission('audit.view')): ?>
            <a href="<?= e(url('admin/settings/audit-log.php')) ?>" class="erp-nav-link <?= $isActive('/audit-log.php') ?>">
                <i class="fa-solid fa-clock-rotate-left"></i><span>Audit Log</span>
            </a>
        <?php endif; ?>
        <?php if (has_permission('settings.manage')): ?>
            <a href="<?= e(url('admin/settings/integrations.php')) ?>" class="erp-nav-link <?= $isActive('/integrations.php') ?>">
                <i class="fa-solid fa-plug"></i><span>DirectPay &amp; SMS Config</span>
            </a>
            <a href="<?= e(url('admin/settings/index.php')) ?>" class="erp-nav-link <?= $isActive('/admin/settings/index.php') ?>">
                <i class="fa-solid fa-gear"></i><span>Settings</span>
            </a>
        <?php endif; ?>

        <?php if (has_permission('gps.view')): ?>
        <div class="erp-nav-group">Tracking</div>
            <a href="<?= e(url('admin/settings/gps.php')) ?>" class="erp-nav-link <?= $isActive('/gps.php') ?>">
                <i class="fa-solid fa-location-crosshairs"></i><span>Bus GPS Tracking</span>
            </a>
        <?php endif; ?>

        <div class="erp-nav-group">Website</div>
        <?php if (has_permission('website.manage')): ?>
            <a href="<?= e(url('admin/settings/website.php')) ?>" class="erp-nav-link <?= $isActive('/website.php') ?>">
                <i class="fa-solid fa-pen-to-square"></i><span>Website Management</span>
            </a>
        <?php endif; ?>
        <a href="<?= e(url('index.php')) ?>" target="_blank" class="erp-nav-link">
            <i class="fa-solid fa-arrow-up-right-from-square"></i><span>View Website</span>
        </a>
        <a href="<?= e(url('logout.php')) ?>" class="erp-nav-link text-warning mt-2">
            <i class="fa-solid fa-right-from-bracket text-warning"></i><span>Sign Out</span>
        </a>
    </nav>
</aside>
<script>(function(){try{var sb=document.getElementById('erpSidebar');var y=parseInt(sessionStorage.getItem('jcc_erp_sidebar_scroll')||'0',10);if(sb&&y>0){sb.scrollTop=y;}}catch(e){}})();</script>
<div class="erp-backdrop" id="erpBackdrop"></div>
