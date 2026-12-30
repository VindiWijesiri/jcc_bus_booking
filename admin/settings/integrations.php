<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('settings.manage');

$pageTitle = 'DirectPay & Text.lk SMS Config';
$tab = $_GET['tab'] ?? 'directpay';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_directpay') {
            $fields = ['directpay_mode','directpay_merchant_id','directpay_currency','directpay_sandbox_url','directpay_live_url','directpay_sandbox_sdk','directpay_live_sdk'];
            foreach ($fields as $f) {
                if (isset($_POST[$f])) set_setting($f, trim((string)$_POST[$f]), 'directpay');
            }
            if (!empty($_POST['directpay_api_key'])) {
                set_setting('directpay_api_key', trim((string)$_POST['directpay_api_key']), 'directpay');
            }
            if (!empty($_POST['directpay_secret_key'])) {
                set_setting('directpay_secret_key', trim((string)$_POST['directpay_secret_key']), 'directpay');
            }
            // Mirror enabled state into legacy key for compatibility
            set_setting('payment_gateway_mode', get_setting('directpay_mode', 'disabled'), 'payment');
            set_setting('payment_gateway_name', 'DirectPay Sri Lanka', 'payment');

            audit_log('update_directpay_config', 'settings', null, null, ['mode' => $_POST['directpay_mode'] ?? '']);
            set_flash('success', 'DirectPay card payment settings saved to MySQL.');
            redirect('admin/settings/integrations.php?tab=directpay');
        }

        if ($action === 'save_sms') {
            set_setting('sms_enabled', isset($_POST['sms_enabled']) ? '1' : '0', 'sms');
            set_setting('sms_api_url', trim((string)($_POST['sms_api_url'] ?? 'https://app.text.lk/api/v3/sms/send')), 'sms');
            set_setting('sms_sender_id', substr(trim((string)($_POST['sms_sender_id'] ?? 'JCCExpress')), 0, 11), 'sms');
            set_setting('sms_tpl_pending', trim((string)($_POST['sms_tpl_pending'] ?? '')), 'sms');
            set_setting('sms_tpl_confirmed', trim((string)($_POST['sms_tpl_confirmed'] ?? '')), 'sms');
            if (!empty($_POST['sms_api_token'])) {
                set_setting('sms_api_token', trim((string)$_POST['sms_api_token']), 'sms');
            }
            audit_log('update_textlk_sms_config', 'settings', null, null, ['enabled' => isset($_POST['sms_enabled']) ? 1 : 0, 'sender' => $_POST['sms_sender_id'] ?? '']);
            set_flash('success', 'Text.lk SMS configuration saved to MySQL.');
            redirect('admin/settings/integrations.php?tab=sms');
        }

        if ($action === 'save_email') {
            set_setting('admin_email_notifications', isset($_POST['admin_email_notifications']) ? '1' : '0', 'email');
            set_setting('day_end_email_enabled', isset($_POST['day_end_email_enabled']) ? '1' : '0', 'email');
            $emails = trim((string)($_POST['admin_notify_emails'] ?? MailController::DEFAULT_ADMIN_EMAILS));
            set_setting('admin_notify_emails', $emails !== '' ? $emails : MailController::DEFAULT_ADMIN_EMAILS, 'email');
            set_setting('smtp_from_email', trim((string)($_POST['smtp_from_email'] ?? 'info@jcc.lk')) ?: 'info@jcc.lk', 'email');
            set_setting('smtp_host', trim((string)($_POST['smtp_host'] ?? '')), 'email');
            set_setting('smtp_port', trim((string)($_POST['smtp_port'] ?? '587')), 'email');
            set_setting('smtp_username', trim((string)($_POST['smtp_username'] ?? '')), 'email');
            set_setting('smtp_encryption', trim((string)($_POST['smtp_encryption'] ?? 'tls')), 'email');
            if (!empty($_POST['smtp_password'])) {
                set_setting('smtp_password', (string)$_POST['smtp_password'], 'email');
            }
            if (get_setting('day_end_cron_token', '') === '') {
                set_setting('day_end_cron_token', bin2hex(random_bytes(16)), 'email');
            }
            audit_log('update_email_dayend_config', 'settings', null, null, ['emails' => $emails]);
            set_flash('success', 'Admin notification & Day-End PDF email settings saved.');
            redirect('admin/settings/integrations.php?tab=email');
        }

        if ($action === 'test_email') {
            $res = MailController::sendToAdmins(
                'JCC.LK Test Notification Email',
                '<h3>JCC.LK Email Notifications Active</h3><p>This is a test confirmation that notifications and Day-End PDF reports are configured to deliver from <strong>info@jcc.lk</strong> to: <strong>' . e(implode(', ', MailController::getAdminRecipients())) . '</strong>.</p>'
            );
            $summary = [];
            foreach ($res as $addr => $ok) $summary[] = "$addr: " . ($ok ? 'SENT' : 'FAILED');
            set_flash(in_array(true, $res, true) ? 'success' : 'warning', 'Test email result — ' . implode(' | ', $summary));
            redirect('admin/settings/integrations.php?tab=email');
        }

        if ($action === 'send_day_end_now') {
            $d = trim((string)($_POST['report_date'] ?? date('Y-m-d')));
            $res = DayEndReportService::sendDayEndEmail($d, true);
            $summary = [];
            foreach ($res['results'] ?? [] as $addr => $ok) $summary[] = "$addr: " . ($ok ? 'SENT' : 'FAILED');
            set_flash(!empty($res['ok']) ? 'success' : 'warning', "Day-End report ($d, {$res['attachment']}) — " . implode(' | ', $summary));
            redirect('admin/settings/integrations.php?tab=email');
        }

        if ($action === 'test_sms') {
            $phone = trim((string)($_POST['test_phone'] ?? ''));
            $msg = trim((string)($_POST['test_message'] ?? 'Test SMS from JCC Express via Text.lk API v3.'));
            $res = SmsController::send($phone, $msg, 'test');
            if ($res['ok']) {
                set_flash('success', 'Test SMS sent successfully to ' . $phone . ' (HTTP ' . ($res['http_code'] ?? 200) . ').');
            } else {
                set_flash('danger', 'Test SMS failed: ' . ($res['error'] ?? 'Unknown error'));
            }
            redirect('admin/settings/integrations.php?tab=sms');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$dpMode = get_setting('directpay_mode', 'disabled');
$dpHasKey = trim(get_setting('directpay_api_key', '')) !== '';
$dpHasSecret = trim(get_setting('directpay_secret_key', '')) !== '';
$smsEnabled = get_setting('sms_enabled', '0') === '1';
$smsHasToken = trim(get_setting('sms_api_token', '')) !== '';

$smsLogs = db()->query('SELECT * FROM sms_logs ORDER BY id DESC LIMIT 30')->fetchAll();
$dpLogs = db()->query('SELECT * FROM payment_gateway_logs ORDER BY id DESC LIMIT 30')->fetchAll();

require dirname(__DIR__) . '/includes/header.php';
?>
<ul class="nav nav-tabs mb-4">
    <li class="nav-item"><a class="nav-link <?= $tab==='directpay'?'active fw-bold':'' ?>" href="?tab=directpay"><i class="fa-solid fa-credit-card me-1 text-primary"></i>DirectPay Card Payments</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='sms'?'active fw-bold':'' ?>" href="?tab=sms"><i class="fa-solid fa-comment-sms me-1 text-success"></i>Text.lk SMS Gateway</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='email'?'active fw-bold':'' ?>" href="?tab=email"><i class="fa-solid fa-envelope-open-text me-1 text-warning"></i>Email &amp; Day-End PDF</a></li>
</ul>

<?php if ($tab === 'directpay'): ?>
<div class="row g-4">
    <div class="col-lg-7">
        <form method="post" class="erp-panel">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_directpay">
            <div class="erp-panel-header">
                <h6>DirectPay Sri Lanka Configuration</h6>
                <span class="badge bg-<?= $dpMode==='live'?'success':($dpMode==='sandbox'?'warning text-dark':'secondary') ?>"><?= e(strtoupper($dpMode)) ?></span>
            </div>
            <div class="erp-panel-body row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Gateway Mode</label>
                    <select name="directpay_mode" class="form-select">
                        <option value="disabled" <?= $dpMode==='disabled'?'selected':'' ?>>Disabled (Cash Only)</option>
                        <option value="sandbox" <?= $dpMode==='sandbox'?'selected':'' ?>>Sandbox (Testing)</option>
                        <option value="live" <?= $dpMode==='live'?'selected':'' ?>>Live (Production)</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Currency</label>
                    <input type="text" name="directpay_currency" class="form-control" value="<?= e(get_setting('directpay_currency', 'LKR')) ?>" readonly>
                </div>
                <div class="col-md-12">
                    <label class="form-label small fw-semibold">DirectPay Merchant ID</label>
                    <input type="text" name="directpay_merchant_id" class="form-control" value="<?= e(get_setting('directpay_merchant_id', '')) ?>" placeholder="e.g. DP00123">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">API Key <?= $dpHasKey ? '<span class="text-success">(Saved)</span>' : '' ?></label>
                    <input type="password" name="directpay_api_key" class="form-control" placeholder="<?= $dpHasKey ? 'Leave blank to keep existing key' : 'Enter DirectPay API key' ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Secret / Signing Key <?= $dpHasSecret ? '<span class="text-success">(Saved)</span>' : '' ?></label>
                    <input type="password" name="directpay_secret_key" class="form-control" placeholder="<?= $dpHasSecret ? 'Leave blank to keep existing secret' : 'Enter Secret Key' ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Sandbox API URL</label>
                    <input type="url" name="directpay_sandbox_url" class="form-control form-control-sm" value="<?= e(get_setting('directpay_sandbox_url', 'https://dev.directpay.lk/v1/mpg/api/external')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Live API URL</label>
                    <input type="url" name="directpay_live_url" class="form-control form-control-sm" value="<?= e(get_setting('directpay_live_url', 'https://pay.directpay.lk/v1/mpg/api/external')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Sandbox SDK JS URL</label>
                    <input type="url" name="directpay_sandbox_sdk" class="form-control form-control-sm" value="<?= e(get_setting('directpay_sandbox_sdk', 'https://cdn.directpay.lk/dev/v1/directpayCardPayment.js')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Live SDK JS URL</label>
                    <input type="url" name="directpay_live_sdk" class="form-control form-control-sm" value="<?= e(get_setting('directpay_live_sdk', 'https://cdn.directpay.lk/v1/directpayCardPayment.js')) ?>">
                </div>
                <div class="col-12">
                    <div class="p-3 bg-light rounded border small">
                        <strong>Server Callback URL (<code>_responseUrl</code>):</strong><br>
                        <code class="user-select-all"><?= e(DirectPayController::callbackUrl()) ?></code>
                        <div class="text-muted mt-1">Register this URL in your DirectPay merchant portal. Payments are marked <strong>Paid</strong> only after verified server-side callback.</div>
                    </div>
                </div>
                <div class="col-12 text-end">
                    <button type="submit" class="btn btn-primary fw-bold px-4">Save DirectPay Settings</button>
                </div>
            </div>
        </form>
    </div>
    <div class="col-lg-5">
        <div class="erp-panel">
            <div class="erp-panel-header"><h6>Recent DirectPay Callback Logs</h6></div>
            <div class="table-responsive" style="max-height:460px">
                <table class="table table-erp table-sm mb-0">
                    <thead><tr><th>Time</th><th>Ref</th><th>Status</th><th>Sig</th></tr></thead>
                    <tbody>
                        <?php foreach ($dpLogs as $dl): ?>
                            <tr>
                                <td class="small"><?= e($dl['created_at']) ?></td>
                                <td class="small fw-semibold"><?= e($dl['booking_ref'] ?: '—') ?></td>
                                <td><span class="badge bg-<?= strtoupper($dl['status'] ?? '')==='SUCCESS'?'success':'warning text-dark' ?>"><?= e($dl['status'] ?: '—') ?></span></td>
                                <td><?= $dl['signature_valid'] === 1 ? '<span class="text-success">✓</span>' : ($dl['signature_valid'] === 0 ? '<span class="text-danger">✗</span>' : '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$dpLogs): ?><tr><td colspan="4" class="text-center py-4 text-muted small">No DirectPay callbacks received yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php elseif ($tab === 'sms'): ?>
<div class="row g-4">
    <div class="col-lg-7">
        <form method="post" class="erp-panel mb-4">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_sms">
            <div class="erp-panel-header">
                <h6>Text.lk SMS API v3 Configuration</h6>
                <span class="badge bg-<?= $smsEnabled?'success':'secondary' ?>"><?= $smsEnabled?'ENABLED':'DISABLED' ?></span>
            </div>
            <div class="erp-panel-body row g-3">
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="sms_enabled" id="smsEn" <?= $smsEnabled?'checked':'' ?>>
                        <label class="form-check-label fw-semibold" for="smsEn">Automatically send SMS to customers after bookings &amp; confirmations</label>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Text.lk API URL</label>
                    <input type="url" name="sms_api_url" class="form-control" value="<?= e(get_setting('sms_api_url', 'https://app.text.lk/api/v3/sms/send')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Approved Sender ID (max 11 chars)</label>
                    <input type="text" name="sms_sender_id" maxlength="11" class="form-control" value="<?= e(get_setting('sms_sender_id', 'JCCExpress')) ?>" required>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Text.lk Bearer API Token <?= $smsHasToken ? '<span class="text-success">(Saved)</span>' : '' ?></label>
                    <input type="password" name="sms_api_token" class="form-control" placeholder="<?= $smsHasToken ? 'Leave blank to keep existing API token' : 'Paste your Text.lk API v3 token' ?>">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">SMS Template — Booking Created (Cash / Pending)</label>
                    <textarea name="sms_tpl_pending" class="form-control form-control-sm" rows="3"><?= e(get_setting('sms_tpl_pending')) ?></textarea>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">SMS Template — Booking Confirmed &amp; Paid (DirectPay Card / Cash Paid)</label>
                    <textarea name="sms_tpl_confirmed" class="form-control form-control-sm" rows="3"><?= e(get_setting('sms_tpl_confirmed')) ?></textarea>
                    <div class="form-text">Placeholders: <code>{name}</code> <code>{ref}</code> <code>{bus}</code> <code>{reg}</code> <code>{date}</code> <code>{time}</code> <code>{from}</code> <code>{to}</code> <code>{seats}</code> <code>{total}</code> <code>{ticket_url}</code></div>
                </div>
                <div class="col-12 text-end">
                    <button type="submit" class="btn btn-success fw-bold px-4">Save Text.lk Settings</button>
                </div>
            </div>
        </form>
    </div>

    <div class="col-lg-5">
        <form method="post" class="erp-panel mb-4 border-success">
            <?= csrf_field() ?><input type="hidden" name="action" value="test_sms">
            <div class="erp-panel-header bg-success-subtle"><h6>Send Test SMS (Text.lk)</h6></div>
            <div class="erp-panel-body row g-2">
                <div class="col-12"><label class="form-label small fw-semibold">Mobile Number (e.g. 0783970039)</label><input type="tel" name="test_phone" class="form-control form-control-sm" placeholder="07X XXX XXXX" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Message</label><input type="text" name="test_message" class="form-control form-control-sm" value="Test SMS from JCC Express via Text.lk API v3." required></div>
                <div class="col-12"><button type="submit" class="btn btn-success btn-sm w-100 fw-bold"><i class="fa-solid fa-paper-plane me-1"></i>Send Test SMS Now</button></div>
            </div>
        </form>

        <div class="erp-panel">
            <div class="erp-panel-header"><h6>SMS Delivery Log (Latest 30)</h6></div>
            <div class="table-responsive" style="max-height:360px">
                <table class="table table-erp table-sm mb-0">
                    <thead><tr><th>Time</th><th>To</th><th>Event</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($smsLogs as $sl): ?>
                            <tr>
                                <td class="small"><?= e($sl['created_at']) ?></td>
                                <td class="small fw-semibold"><?= e($sl['recipient']) ?></td>
                                <td class="small"><?= e($sl['trigger_event']) ?></td>
                                <td><span class="badge bg-<?= $sl['status']==='sent'?'success':($sl['status']==='skipped'?'secondary':'danger') ?>" title="<?= e($sl['error_message'] ?? '') ?>"><?= e(strtoupper($sl['status'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$smsLogs): ?><tr><td colspan="4" class="text-center py-4 text-muted small">No SMS logs yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php elseif ($tab === 'email'):
    $notifyOn = get_setting('admin_email_notifications', '1') === '1';
    $dayEndOn = get_setting('day_end_email_enabled', '1') === '1';
    $adminEmailsVal = get_setting('admin_notify_emails', MailController::DEFAULT_ADMIN_EMAILS);
    $cronToken = get_setting('day_end_cron_token', '');
    if ($cronToken === '') {
        $cronToken = bin2hex(random_bytes(16));
        set_setting('day_end_cron_token', $cronToken, 'email');
    }
    $smtpHasPass = trim(get_setting('smtp_password', '')) !== '';
?>
<div class="row g-4">
    <div class="col-lg-7">
        <form method="post" class="erp-panel">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_email">
            <div class="erp-panel-header">
                <h6><i class="fa-solid fa-envelope text-primary me-2"></i>Admin Email Notifications &amp; Day-End PDF</h6>
                <span class="badge bg-<?= $notifyOn ? 'success' : 'secondary' ?>"><?= $notifyOn ? 'AUTO ACTIVE' : 'PAUSED' ?></span>
            </div>
            <div class="erp-panel-body row g-3">
                <div class="col-12">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" name="admin_email_notifications" id="chkNotifyMail" <?= $notifyOn ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="chkNotifyMail">Auto-email ALL admin notifications (bookings, enquiries, maintenance, alerts)</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="day_end_email_enabled" id="chkDayEndMail" <?= $dayEndOn ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="chkDayEndMail">Auto-send nightly Day-End Executive Report PDF via Cron</label>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Recipient Admin Emails (comma-separated)</label>
                    <input type="text" name="admin_notify_emails" class="form-control fw-semibold" value="<?= e($adminEmailsVal) ?>" required>
                    <div class="form-text">Default: <code>info@jcc.lk, jayathissapvt@gmail.com</code></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Sender Email (From)</label>
                    <input type="email" name="smtp_from_email" class="form-control" value="<?= e(get_setting('smtp_from_email', 'info@jcc.lk')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">SMTP Host (Optional — leave blank for cPanel mail())</label>
                    <input type="text" name="smtp_host" class="form-control" value="<?= e(get_setting('smtp_host', '')) ?>" placeholder="e.g. mail.jcc.lk">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">SMTP Port</label>
                    <input type="number" name="smtp_port" class="form-control" value="<?= e(get_setting('smtp_port', '587')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Encryption</label>
                    <select name="smtp_encryption" class="form-select">
                        <option value="tls" <?= get_setting('smtp_encryption','tls')==='tls'?'selected':'' ?>>TLS</option>
                        <option value="ssl" <?= get_setting('smtp_encryption','tls')==='ssl'?'selected':'' ?>>SSL</option>
                        <option value="none" <?= get_setting('smtp_encryption','tls')==='none'?'selected':'' ?>>None</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">SMTP Username</label>
                    <input type="text" name="smtp_username" class="form-control" value="<?= e(get_setting('smtp_username', '')) ?>" placeholder="info@jcc.lk">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">SMTP Password <?= $smtpHasPass ? '<span class="text-success">(Saved)</span>' : '' ?></label>
                    <input type="password" name="smtp_password" class="form-control" placeholder="<?= $smtpHasPass ? 'Leave blank to keep existing password' : 'Enter SMTP password if using PHPMailer' ?>">
                </div>
                <div class="col-12 text-end">
                    <button type="submit" class="btn btn-primary fw-bold px-4">Save Email &amp; Day-End Settings</button>
                </div>
            </div>
        </form>
    </div>

    <div class="col-lg-5">
        <div class="erp-panel mb-4 border-primary">
            <div class="erp-panel-header bg-primary-subtle"><h6><i class="fa-solid fa-file-pdf text-danger me-1"></i>Day-End Report Actions</h6></div>
            <div class="erp-panel-body">
                <form method="post" class="d-grid gap-2 mb-3">
                    <?= csrf_field() ?><input type="hidden" name="action" value="send_day_end_now">
                    <label class="form-label small fw-semibold mb-0">Select Date</label>
                    <input type="date" name="report_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    <button type="submit" class="btn btn-primary btn-sm fw-bold"><i class="fa-solid fa-paper-plane me-1"></i>Send Day-End Report Email Now</button>
                </form>
                <div class="d-flex gap-2">
                    <a href="<?= e(url('admin/reports/day-end-pdf.php?date=' . date('Y-m-d'))) ?>" target="_blank" class="btn btn-outline-danger btn-sm flex-grow-1 fw-semibold"><i class="fa-solid fa-file-pdf me-1"></i>Preview Today's PDF</a>
                    <form method="post" class="flex-grow-1 m-0">
                        <?= csrf_field() ?><input type="hidden" name="action" value="test_email">
                        <button type="submit" class="btn btn-outline-success btn-sm w-100 fw-semibold"><i class="fa-solid fa-envelope-circle-check me-1"></i>Send Test Email</button>
                    </form>
                </div>
                <div class="small text-muted mt-3">Last auto-sent date: <strong><?= e(get_setting('day_end_last_sent_date', 'Never')) ?></strong></div>
            </div>
        </div>

        <div class="erp-panel">
            <div class="erp-panel-header"><h6><i class="fa-solid fa-clock me-1 text-warning"></i>cPanel Nightly Cron Setup (23:55)</h6></div>
            <div class="erp-panel-body small">
                <p class="text-muted mb-2">Add this command once in <strong>cPanel &rarr; Cron Jobs</strong> to auto-send the Day-End PDF every night at 11:55 PM:</p>
                <pre class="bg-dark text-warning p-2 rounded mb-2" style="font-size:.74rem;white-space:pre-wrap">55 23 * * * /usr/local/bin/php /home/azharbio/jcc.lk/cron/day-end-report.php</pre>
                <p class="text-muted mb-1">Or trigger via secured URL:</p>
                <pre class="bg-light text-dark border p-2 rounded mb-0" style="font-size:.72rem;white-space:pre-wrap">https://www.jcc.lk/cron/day-end-report.php?token=<?= e($cronToken) ?></pre>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
