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

<?php else: ?>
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
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
