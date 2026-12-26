<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('settings.manage');

$pageTitle = 'System Settings';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'save_settings';
    if ($action === 'save_settings') {
        $keys = [
            'company_name','company_tagline','company_address','company_phone','company_email','website_url',
            'seat_lock_minutes','payment_gateway_mode','payment_gateway_name','payment_merchant_id',
            'smtp_host','smtp_port','smtp_username','smtp_encryption','smtp_from_email','smtp_from_name',
            'google_maps_api_key','gps_webhook_token'
        ];
        foreach ($keys as $k) {
            if (isset($_POST[$k])) {
                set_setting($k, trim((string)$_POST[$k]));
            }
        }
        if (!empty($_POST['smtp_password'])) set_setting('smtp_password', (string)$_POST['smtp_password'], 'mail');
        if (!empty($_POST['payment_merchant_secret'])) set_setting('payment_merchant_secret', (string)$_POST['payment_merchant_secret'], 'payment');

        try {
            $logo = handle_upload('company_logo', 'branding', ['png','jpg','jpeg','webp','svg']);
            if ($logo) set_setting('company_logo_path', $logo, 'company');
        } catch (Throwable $e) { set_flash('danger', $e->getMessage()); }

        audit_log('update_settings', 'settings');
        set_flash('success', 'System settings saved to MySQL.');
        redirect('admin/settings/index.php');
    } elseif ($action === 'clear_demo' && is_super_admin()) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM booking_seats WHERE booking_id IN (SELECT id FROM bookings WHERE is_demo=1)');
            $pdo->exec('DELETE FROM booking_passengers WHERE booking_id IN (SELECT id FROM bookings WHERE is_demo=1)');
            $pdo->exec('DELETE FROM payments WHERE is_demo=1');
            $pdo->exec('DELETE FROM bookings WHERE is_demo=1');
            $pdo->exec('DELETE FROM cash_transactions WHERE is_demo=1');
            $pdo->exec('DELETE FROM bank_deposits WHERE is_demo=1');
            $pdo->exec('DELETE FROM expenses WHERE is_demo=1');
            $pdo->exec('DELETE FROM daily_operations WHERE is_demo=1');
            $pdo->exec('DELETE FROM salaries WHERE is_demo=1');
            $pdo->exec('DELETE FROM loans WHERE is_demo=1');
            set_setting('demo_mode_active', '0', 'system');
            $pdo->commit();
            audit_log('clear_demo_data', 'settings');
            set_flash('success', 'All clearly labelled DEMO records have been removed. System now shows purely live records.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('danger', $e->getMessage());
        }
        redirect('admin/settings/index.php');
    }
}

require dirname(__DIR__) . '/includes/header.php';
?>
<form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_settings">
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="erp-panel h-100">
                <div class="erp-panel-header"><h6>Company Branding &amp; Contact</h6></div>
                <div class="erp-panel-body row g-3">
                    <div class="col-12"><label class="form-label small fw-semibold">Company Name</label><input type="text" name="company_name" class="form-control" value="<?= e(get_setting('company_name', COMPANY_NAME)) ?>"></div>
                    <div class="col-12"><label class="form-label small fw-semibold">Tagline</label><input type="text" name="company_tagline" class="form-control" value="<?= e(get_setting('company_tagline', COMPANY_TAGLINE)) ?>"></div>
                    <div class="col-12"><label class="form-label small fw-semibold">Address</label><input type="text" name="company_address" class="form-control" value="<?= e(get_setting('company_address', COMPANY_ADDRESS)) ?>"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Phone</label><input type="text" name="company_phone" class="form-control" value="<?= e(get_setting('company_phone', COMPANY_PHONE)) ?>"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Email</label><input type="email" name="company_email" class="form-control" value="<?= e(get_setting('company_email', COMPANY_EMAIL)) ?>"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Seat Lock Expiry (mins)</label><input type="number" name="seat_lock_minutes" class="form-control" value="<?= e(get_setting('seat_lock_minutes', '15')) ?>" min="5" max="60"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Upload Company Logo</label><input type="file" name="company_logo" class="form-control" accept=".png,.jpg,.jpeg,.webp,.svg"></div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="erp-panel mb-4">
                <div class="erp-panel-header">
                    <h6>DirectPay &amp; Text.lk SMS Integrations</h6>
                    <a href="<?= e(url('admin/settings/integrations.php')) ?>" class="btn btn-sm btn-primary fw-bold">Configure DirectPay &amp; SMS</a>
                </div>
                <div class="erp-panel-body row g-3">
                    <div class="col-md-6 small"><strong>DirectPay Card Mode:</strong><br><span class="badge bg-<?= get_setting('directpay_mode','disabled')==='live'?'success':(get_setting('directpay_mode','disabled')==='sandbox'?'warning text-dark':'secondary') ?>"><?= e(strtoupper(get_setting('directpay_mode','disabled'))) ?></span></div>
                    <div class="col-md-6 small"><strong>Text.lk SMS:</strong><br><span class="badge bg-<?= get_setting('sms_enabled','0')==='1'?'success':'secondary' ?>"><?= get_setting('sms_enabled','0')==='1'?'ENABLED':'DISABLED' ?></span></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Google Maps API Key (Optional)</label><input type="text" name="google_maps_api_key" class="form-control" value="<?= e(get_setting('google_maps_api_key')) ?>"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">GPS Webhook Secret Token</label><input type="text" name="gps_webhook_token" class="form-control" value="<?= e(get_setting('gps_webhook_token')) ?>"></div>
                </div>
            </div>
            <div class="erp-panel">
                <div class="erp-panel-header"><h6>SMTP Email Integration</h6></div>
                <div class="erp-panel-body row g-3">
                    <div class="col-md-8"><label class="form-label small fw-semibold">SMTP Host</label><input type="text" name="smtp_host" class="form-control" value="<?= e(get_setting('smtp_host')) ?>" placeholder="mail.jcc.lk"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Port</label><input type="number" name="smtp_port" class="form-control" value="<?= e(get_setting('smtp_port','587')) ?>"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Username</label><input type="text" name="smtp_username" class="form-control" value="<?= e(get_setting('smtp_username')) ?>"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Password (blank to keep)</label><input type="password" name="smtp_password" class="form-control"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Encryption</label><select name="smtp_encryption" class="form-select"><option value="tls" <?= get_setting('smtp_encryption')==='tls'?'selected':'' ?>>TLS</option><option value="ssl" <?= get_setting('smtp_encryption')==='ssl'?'selected':'' ?>>SSL</option></select></div>
                    <div class="col-md-8"><label class="form-label small fw-semibold">From Email</label><input type="email" name="smtp_from_email" class="form-control" value="<?= e(get_setting('smtp_from_email','noreply@jcc.lk')) ?>"></div>
                </div>
            </div>
        </div>
    </div>
    <div class="mt-3 text-end"><button type="submit" class="btn btn-primary btn-lg px-5 fw-bold">Save All Settings</button></div>
</form>

<?php if (is_super_admin()): ?>
<div class="erp-panel mt-4 border-warning" id="demo">
    <div class="erp-panel-header bg-warning-subtle"><h6>Demonstration Data Controls (Super Admin)</h6></div>
    <div class="erp-panel-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="small">Status: <strong><?= has_demo_data() ? 'Demo seed records exist in database.' : 'No demo financial/booking records found.' ?></strong> Clearing removes only rows tagged <code>is_demo = 1</code>.</div>
        <?php if (has_demo_data()): ?>
            <form method="post" data-confirm="Permanently remove all DEMO financial & booking rows? Real data will NOT be touched.">
                <?= csrf_field() ?><input type="hidden" name="action" value="clear_demo">
                <button class="btn btn-danger btn-sm fw-bold"><i class="fa-solid fa-trash me-1"></i>Clear Demo Data</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
