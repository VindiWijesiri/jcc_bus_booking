    </main>
    <footer class="px-4 py-3 border-top bg-white small text-muted d-flex flex-wrap justify-content-between gap-2 no-print">
        <span>&copy; <?= date('Y') ?> <?= e(COMPANY_NAME) ?> — Enterprise Management System</span>
        <span>All monetary amounts stored as exact DECIMAL(15,2) LKR</span>
    </footer>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="<?= e(url('assets/js/money-format.js')) ?>"></script>
<script src="<?= e(url('assets/js/admin.js')) ?>"></script>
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
