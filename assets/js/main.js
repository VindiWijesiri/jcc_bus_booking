/* JCC.LK Public Website Scripts */
(function () {
    'use strict';

    // Confirm helpers
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-confirm]');
        if (btn && !window.confirm(btn.dataset.confirm)) {
            e.preventDefault();
        }
    });

    // Auto-dismiss alerts cleanly after 6s
    setTimeout(function () {
        document.querySelectorAll('.alert-dismissible.auto-dismiss').forEach(function (el) {
            if (window.bootstrap && bootstrap.Alert) {
                bootstrap.Alert.getOrCreateInstance(el).close();
            }
        });
    }, 6000);
})();
