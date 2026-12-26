/* JCC.LK ERP Admin Scripts */
(function () {
    'use strict';

    // Mobile sidebar toggle
    const sidebar = document.getElementById('erpSidebar');
    const backdrop = document.getElementById('erpBackdrop');
    const toggleBtn = document.getElementById('sidebarToggle');

    function closeSidebar() {
        sidebar?.classList.remove('show');
        backdrop?.classList.remove('show');
    }
    toggleBtn?.addEventListener('click', function () {
        sidebar?.classList.toggle('show');
        backdrop?.classList.toggle('show');
    });
    backdrop?.addEventListener('click', closeSidebar);

    // Confirm dangerous actions
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-confirm]');
        if (btn && !window.confirm(btn.dataset.confirm)) {
            e.preventDefault();
        }
    });

    // Reusable drag-and-drop vertical reorder helper
    window.initSortableList = function (listEl, endpoint, extraPayload) {
        if (!listEl) return;
        let dragEl = null;

        listEl.querySelectorAll('.draggable-item').forEach(function (item) {
            item.setAttribute('draggable', 'true');
            item.addEventListener('dragstart', function () {
                dragEl = item;
                item.classList.add('dragging');
            });
            item.addEventListener('dragend', function () {
                item.classList.remove('dragging');
                dragEl = null;
                const ids = Array.from(listEl.querySelectorAll('.draggable-item')).map(el => el.dataset.id);
                // Update visible order badges immediately
                listEl.querySelectorAll('.order-badge').forEach((b, i) => b.textContent = (i + 1));
                fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                    },
                    body: JSON.stringify(Object.assign({ ids: ids }, extraPayload || {}))
                }).then(r => r.json()).then(res => {
                    if (!res.ok) alert(res.error || 'Could not save order.');
                }).catch(() => alert('Network error while saving order.'));
            });
            item.addEventListener('dragover', function (e) {
                e.preventDefault();
                if (!dragEl || dragEl === item) return;
                const rect = item.getBoundingClientRect();
                const after = (e.clientY - rect.top) > (rect.height / 2);
                listEl.insertBefore(dragEl, after ? item.nextSibling : item);
            });
        });
    };
})();
