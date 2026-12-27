    </main>
    <footer class="px-4 py-3 border-top bg-white small text-muted d-flex flex-wrap justify-content-between gap-2 no-print">
        <span>&copy; <?= date('Y') ?> <?= e(COMPANY_NAME) ?> — Enterprise Management System</span>
        <span>Developed by <a href="https://www.facebook.com/chandilagroups/" target="_blank" rel="noopener" class="fw-semibold text-decoration-none">Chandila</a> &bull; Exact DECIMAL(15,2) LKR</span>
    </footer>
</div>
<div class="jcc-popup-backdrop" id="logoutConfirm">
    <div class="jcc-popup-card is-warning" role="dialog" aria-modal="true" aria-labelledby="logoutConfirmTitle">
        <button type="button" class="jcc-popup-close" data-logout-cancel aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
        <div class="jcc-popup-icon"><i class="fa-solid fa-right-from-bracket"></i></div>
        <h3 class="jcc-popup-title" id="logoutConfirmTitle">Log out?</h3>
        <p class="jcc-popup-msg">You will leave the dashboard and need to sign in again.</p>
        <div class="jcc-popup-actions">
            <button type="button" class="jcc-popup-btn is-ghost" data-logout-cancel>Cancel</button>
            <a class="jcc-popup-btn" id="logoutConfirmGo" href="<?= e(url('logout.php')) ?>">Log out</a>
        </div>
    </div>
</div>
<div id="google_translate_element" aria-hidden="true"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="<?= e(url('assets/js/money-format.js')) ?>"></script>
<script src="<?= e(url('assets/js/admin.js?v=3')) ?>"></script>
<script src="<?= e(url('assets/js/theme-lang.js')) ?>"></script>
<script src="<?= e(url('assets/js/preserve-scroll.js?v=1')) ?>"></script>
<script src="<?= e(url('assets/js/popup.js?v=1')) ?>"></script>
<script src="https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit" async defer></script>
<script>
document.getElementById('markAllReadBtn')?.addEventListener('click', function(){
    const fd = new FormData();
    fd.append('action', 'mark_all_read');
    fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
    fetch('<?= e(url('api/notifications.php')) ?>', { method: 'POST', body: fd })
        .then(() => window.location.reload());
});
</script>
<?php if (!empty($extraScripts)): ?><?= $extraScripts ?><?php endif; ?>
</body>
</html>
