<?php
/**
 * JCC.LK - ERP Administration Sidebar (Collapsible Groups + Quick Menu Search)
 * Official Corporate Branding: JAYATHISSA LANKA ENTERPRISES (PVT) LTD.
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
            <img src="<?= e(url('assets/images/jcc-logo.png')) ?>" alt="<?= e(COMPANY_NAME) ?>" style="max-height:36px;max-width:100%;height:auto;width:auto;display:inline-block">
        </div>
        <div class="erp-brand-sub ps-1" style="font-size:.6rem;line-height:1.25"><?= e(COMPANY_NAME) ?></div>
    </a>

    <div class="px-3 pt-2 pb-1">
        <div class="input-group input-group-sm erp-sb-search">
            <span class="input-group-text bg-transparent border-secondary text-secondary"><i class="fa-solid fa-magnifying-glass"></i></span>
            <input type="text" id="erpMenuSearch" class="form-control bg-transparent border-secondary text-light" placeholder="Search menu..." autocomplete="off">
        </div>
    </div>

    <nav class="pb-4" id="erpSidebarNav">
        <div class="erp-nav-section" data-group="overview">
            <button type="button" class="erp-nav-group erp-nav-toggle"><span>Overview</span><i class="fa-solid fa-chevron-down erp-grp-chev"></i></button>
            <div class="erp-nav-items">
                <a href="<?= e(url('admin/dashboard/index.php')) ?>" class="erp-nav-link <?= $isActive('/admin/dashboard/') ?>">
                    <i class="fa-solid fa-gauge-high"></i><span>Dashboard Overview</span>
                </a>
            </div>
        </div>

        <div class="erp-nav-section" data-group="ops">
            <button type="button" class="erp-nav-group erp-nav-toggle"><span>Daily Operations</span><i class="fa-solid fa-chevron-down erp-grp-chev"></i></button>
            <div class="erp-nav-items">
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
            </div>
        </div>

        <div class="erp-nav-section" data-group="fleet">
            <button type="button" class="erp-nav-group erp-nav-toggle"><span>Fleet &amp; Crew</span><i class="fa-solid fa-chevron-down erp-grp-chev"></i></button>
            <div class="erp-nav-items">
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
                    <a href="<?= e(url('admin/bookings/conductor-tickets.php')) ?>" class="erp-nav-link <?= $isActive('/conductor-tickets.php') ?>">
                        <i class="fa-solid fa-receipt"></i><span>Conductor POS Tickets</span>
                    </a>
                    <a href="<?= e(url('admin/bookings/special-hire.php')) ?>" class="erp-nav-link <?= $isActive('/special-hire.php') ?>">
                        <i class="fa-solid fa-van-shuttle"></i><span>Special Hire Enquiries</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (has_permission('maintenance.manage') || has_permission('finance.view')): ?>
        <div class="erp-nav-section" data-group="maint">
            <button type="button" class="erp-nav-group erp-nav-toggle"><span>Maintenance &amp; Fuel</span><i class="fa-solid fa-chevron-down erp-grp-chev"></i></button>
            <div class="erp-nav-items">
                <a href="<?= e(url('admin/maintenance/non-operating.php')) ?>" class="erp-nav-link <?= $isActive('/non-operating.php') ?>">
                    <i class="fa-solid fa-screwdriver-wrench"></i><span>Non-Op / Maintenance</span>
                </a>
                <?php if (has_permission('maintenance.manage')): ?>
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
            </div>
        </div>
        <?php endif; ?>

        <?php if (has_permission('finance.view') || has_permission('maintenance.manage')): ?>
        <div class="erp-nav-section" data-group="finance">
            <button type="button" class="erp-nav-group erp-nav-toggle"><span>Finance &amp; Vendors</span><i class="fa-solid fa-chevron-down erp-grp-chev"></i></button>
            <div class="erp-nav-items">
                <a href="<?= e(url('admin/finance/vendors.php')) ?>" class="erp-nav-link <?= $isActive('/vendors.php') ?>">
                    <i class="fa-solid fa-store"></i><span>Vendors &amp; Mini Ledger</span>
                </a>
                <?php if (has_permission('finance.view')): ?>
                    <a href="<?= e(url('admin/finance/bank-accounts.php')) ?>" class="erp-nav-link <?= $isActive('/bank-accounts.php') ?>">
                        <i class="fa-solid fa-building-columns"></i><span>Bank Accounts</span>
                    </a>
                    <a href="<?= e(url('admin/finance/cash-book.php')) ?>" class="erp-nav-link <?= $isActive('/cash-book.php') ?>">
                        <i class="fa-solid fa-book"></i><span>Cash Book</span>
                    </a>
                    <a href="<?= e(url('admin/finance/expenses.php')) ?>" class="erp-nav-link <?= $isActive('/expenses.php') ?>">
                        <i class="fa-solid fa-receipt"></i><span>Expense Management</span>
                    </a>
                    <a href="<?= e(url('admin/finance/cheques.php')) ?>" class="erp-nav-link <?= $isActive('/cheques') ?>">
                        <i class="fa-solid fa-money-check-dollar"></i><span>Cheque Payment Manager</span>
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
            </div>
        </div>
        <?php endif; ?>

        <?php if (has_permission('documents.manage')): ?>
        <div class="erp-nav-section" data-group="docs">
            <button type="button" class="erp-nav-group erp-nav-toggle"><span>Documents</span><i class="fa-solid fa-chevron-down erp-grp-chev"></i></button>
            <div class="erp-nav-items">
                <a href="<?= e(url('admin/documents/compliance.php')) ?>" class="erp-nav-link <?= $isActive('/compliance.php') ?>">
                    <i class="fa-solid fa-shield-halved"></i><span>Compliance &amp; Expiry Alerts</span>
                </a>
                <a href="<?= e(url('admin/documents/index.php')) ?>" class="erp-nav-link <?= $isActive('/admin/documents/index.php') ?>">
                    <i class="fa-solid fa-folder-open"></i><span>Attachments &amp; Documents</span>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if (has_permission('reports.view') || has_permission('maintenance.manage')): ?>
        <div class="erp-nav-section" data-group="reports">
            <button type="button" class="erp-nav-group erp-nav-toggle"><span>Reports</span><i class="fa-solid fa-chevron-down erp-grp-chev"></i></button>
            <div class="erp-nav-items">
                <?php if (has_permission('reports.view')): ?>
                    <a href="<?= e(url('admin/reports/index.php?report=daily_income')) ?>" class="erp-nav-link <?= ($isQueryActive('/admin/reports/index.php', 'report=daily_income') || ($isActive('/admin/reports/index.php') && !str_contains($reqQuery, 'report='))) ? 'active' : '' ?>">
                        <i class="fa-solid fa-file-invoice-dollar"></i><span>Daily Reports</span>
                    </a>
                    <a href="<?= e(url('admin/reports/index.php?report=monthly_pnl')) ?>" class="erp-nav-link <?= $isQueryActive('/admin/reports/', 'report=monthly_pnl') ?>">
                        <i class="fa-solid fa-calendar-days"></i><span>Monthly Reports</span>
                    </a>
                    <a href="<?= e(url('admin/reports/monthly-register.php')) ?>" class="erp-nav-link <?= $isActive('/monthly-register.php') ?>">
                        <i class="fa-solid fa-table-cells"></i><span>1–31 Daily Register (Excel)</span>
                    </a>
                    <a href="<?= e(url('admin/reports/index.php?report=annual_financial')) ?>" class="erp-nav-link <?= $isQueryActive('/admin/reports/', 'report=annual_financial') ?>">
                        <i class="fa-solid fa-chart-line"></i><span>Annual Financial Reports</span>
                    </a>
                    <a href="<?= e(url('admin/reports/index.php?report=cash_reconciliation')) ?>" class="erp-nav-link <?= $isQueryActive('/admin/reports/', 'report=cash_reconciliation') ?>">
                        <i class="fa-solid fa-check-double"></i><span>Financial Reconciliation</span>
                    </a>
                <?php endif; ?>
                <a href="<?= e(url('admin/reports/maintenance-expenses.php')) ?>" class="erp-nav-link <?= $isActive('/maintenance-expenses.php') ?>">
                    <i class="fa-solid fa-file-invoice"></i><span>Maintenance Exp. Report</span>
                </a>
                <a href="<?= e(url('admin/reports/day-end-pdf.php')) ?>" target="_blank" class="erp-nav-link <?= $isActive('/day-end-pdf.php') ?>">
                    <i class="fa-solid fa-file-pdf"></i><span>Day-End Report PDF</span>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <div class="erp-nav-section" data-group="admin">
            <button type="button" class="erp-nav-group erp-nav-toggle"><span>Administration</span><i class="fa-solid fa-chevron-down erp-grp-chev"></i></button>
            <div class="erp-nav-items">
                <?php if (has_permission('employees.view')): ?>
                    <a href="<?= e(url('admin/employees/index.php')) ?>" class="erp-nav-link <?= $isActive('/admin/employees/index.php') ?>">
                        <i class="fa-solid fa-users"></i><span>Staff Management</span>
                    </a>
                    <a href="<?= e(url('admin/employees/attendance.php')) ?>" class="erp-nav-link <?= ($isActive('/admin/employees/attendance.php') || $isActive('/admin/employees/payslip-pdf.php')) ? 'active' : '' ?>">
                        <i class="fa-solid fa-file-invoice-dollar"></i><span>Attendance &amp; Pay Slips</span>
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
            </div>
        </div>

        <?php if (has_permission('gps.view')): ?>
        <div class="erp-nav-section" data-group="tracking">
            <button type="button" class="erp-nav-group erp-nav-toggle"><span>Tracking</span><i class="fa-solid fa-chevron-down erp-grp-chev"></i></button>
            <div class="erp-nav-items">
                <a href="<?= e(url('admin/settings/gps.php')) ?>" class="erp-nav-link <?= $isActive('/settings/gps.php') ?>">
                    <i class="fa-solid fa-location-crosshairs"></i><span>Bus GPS Tracking</span>
                </a>
                <a href="<?= e(url('admin/settings/gps-reports.php')) ?>" class="erp-nav-link <?= $isActive('/gps-reports.php') ?>">
                    <i class="fa-solid fa-chart-column"></i><span>GPS Reports &amp; KM</span>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <div class="erp-nav-section" data-group="website">
            <button type="button" class="erp-nav-group erp-nav-toggle"><span>Website</span><i class="fa-solid fa-chevron-down erp-grp-chev"></i></button>
            <div class="erp-nav-items">
                <?php if (has_permission('website.manage')): ?>
                    <a href="<?= e(url('admin/settings/website.php')) ?>" class="erp-nav-link <?= $isActive('/website.php') ?>">
                        <i class="fa-solid fa-pen-to-square"></i><span>Website Management</span>
                    </a>
                    <a href="<?= e(url('admin/settings/team.php')) ?>" class="erp-nav-link <?= $isActive('/settings/team.php') ?>">
                        <i class="fa-solid fa-people-group"></i><span>Our Team (Public)</span>
                    </a>
                <?php endif; ?>
                <a href="<?= e(url('index.php')) ?>" target="_blank" class="erp-nav-link">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i><span>View Website</span>
                </a>
                <a href="<?= e(url('logout.php')) ?>" class="erp-nav-link text-warning mt-2">
                    <i class="fa-solid fa-right-from-bracket text-warning"></i><span>Sign Out</span>
                </a>
            </div>
        </div>
    </nav>
</aside>
<script>(function(){try{var sb=document.getElementById('erpSidebar');var y=parseInt(sessionStorage.getItem('jcc_erp_sidebar_scroll')||'0',10);if(sb&&y>0){sb.scrollTop=y;}}catch(e){}})();</script>
<div class="erp-backdrop" id="erpBackdrop"></div>
