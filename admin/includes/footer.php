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
<script src="<?= e(url('assets/js/admin.js?v=4')) ?>"></script>
<script src="<?= e(url('assets/js/theme-lang.js')) ?>"></script>
<script src="<?= e(url('assets/js/preserve-scroll.js?v=1')) ?>"></script>
<script src="<?= e(url('assets/js/popup.js?v=1')) ?>"></script>
<script src="https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit" async defer></script>
<script>
(function(){
    const NOTIF_API = '<?= e(url('api/notifications.php')) ?>';
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    function setUnreadBadge(cnt) {
        const n = Math.max(0, parseInt(cnt || 0, 10) || 0);
        const badge = document.getElementById('notifBadge');
        const hCnt = document.getElementById('notifHeaderCount');
        if (badge) { badge.textContent = String(n); badge.classList.toggle('d-none', n === 0); }
        if (hCnt) hCnt.textContent = String(n);
    }
    async function notifPost(action, id) {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('csrf_token', CSRF);
        if (id !== undefined) fd.append('id', String(id));
        const r = await fetch(NOTIF_API, { method: 'POST', body: fd, credentials: 'same-origin' });
        return r.json();
    }
    document.getElementById('markAllReadBtn')?.addEventListener('click', async function(){
        const d = await notifPost('mark_all_read');
        if (d.ok) {
            setUnreadBadge(0);
            document.querySelectorAll('#notifList .notif-row').forEach(row => {
                row.classList.remove('bg-primary-subtle', 'bg-opacity-10', 'is-unread');
                row.classList.add('opacity-75');
                row.querySelector('.notif-mark-read')?.remove();
            });
        }
    });
    document.querySelectorAll('.notif-mark-read').forEach(btn => {
        btn.addEventListener('click', async function(e){
            e.stopPropagation();
            const d = await notifPost('mark_read', this.dataset.id);
            if (d.ok) {
                setUnreadBadge(d.unread_count);
                const row = this.closest('.notif-row');
                if (row) {
                    row.classList.remove('bg-primary-subtle', 'bg-opacity-10', 'is-unread');
                    row.classList.add('opacity-75');
                }
                this.remove();
            }
        });
    });
    document.querySelectorAll('.notif-delete').forEach(btn => {
        btn.addEventListener('click', async function(e){
            e.stopPropagation();
            const d = await notifPost('delete', this.dataset.id);
            if (d.ok) {
                setUnreadBadge(d.unread_count);
                this.closest('.notif-row')?.remove();
            }
        });
    });
    document.querySelectorAll('.notif-open-link').forEach(a => {
        a.addEventListener('click', async function(e){
            const row = this.closest('.notif-row');
            const href = this.getAttribute('href') || '#';
            if (row && row.classList.contains('is-unread')) {
                e.preventDefault();
                const d = await notifPost('mark_read', this.dataset.id);
                if (d.ok) {
                    setUnreadBadge(d.unread_count);
                    row.classList.remove('bg-primary-subtle', 'bg-opacity-10', 'is-unread');
                    row.classList.add('opacity-75');
                    row.querySelector('.notif-mark-read')?.remove();
                }
                if (href && href !== '#') window.location.href = href;
            }
        });
    });
})();
</script>
<?php if (!empty($extraScripts)): ?><?= $extraScripts ?><?php endif; ?>
</body>
</html>
