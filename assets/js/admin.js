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

    // Keep Admin Sidebar scroll position strictly fixed across page navigations
    var SB_KEY = 'jcc_erp_sidebar_scroll';
    function saveSidebarScroll() {
        if (!sidebar) return;
        try {
            sessionStorage.setItem(SB_KEY, String(Math.round(sidebar.scrollTop || 0)));
        } catch (e) {}
    }
    function restoreSidebarScroll() {
        if (!sidebar) return;
        try {
            var y = parseInt(sessionStorage.getItem(SB_KEY) || '0', 10);
            if (y > 0) sidebar.scrollTop = y;
        } catch (e) {}
    }
    if (sidebar) {
        restoreSidebarScroll();
        sidebar.addEventListener('scroll', saveSidebarScroll, { passive: true });
        sidebar.addEventListener('click', function (e) {
            if (e.target.closest('a[href]')) {
                saveSidebarScroll();
            }
        }, true);
        window.addEventListener('pagehide', saveSidebarScroll);
        window.addEventListener('beforeunload', saveSidebarScroll);
        window.addEventListener('load', restoreSidebarScroll, { once: true });
    }

    // Confirm dangerous actions
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-confirm]');
        if (btn && !window.confirm(btn.dataset.confirm)) {
            e.preventDefault();
        }
    });

    var logoutConfirm = document.getElementById('logoutConfirm');
    if (logoutConfirm) {
        function closeLogout() {
            logoutConfirm.classList.remove('is-open');
        }
        document.addEventListener('click', function (e) {
            var link = e.target.closest('a[href*="logout.php"]');
            if (!link || link.closest('#logoutConfirm')) return;
            e.preventDefault();
            logoutConfirm.classList.add('is-open');
        });
        logoutConfirm.querySelectorAll('[data-logout-cancel]').forEach(function (btn) {
            btn.addEventListener('click', closeLogout);
        });
        logoutConfirm.addEventListener('click', function (e) {
            if (e.target === logoutConfirm) closeLogout();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeLogout();
        });
    }

    // Universal Admin Data Table Search + Rows-per-Page + Prev/Next Pagination
    function pageWindow(cur, total) {
        if (total <= 7) {
            var arr = [];
            for (var i = 1; i <= total; i++) arr.push(i);
            return arr;
        }
        var list = [1];
        if (cur > 3) list.push('...');
        var s = Math.max(2, cur - 1);
        var e = Math.min(total - 1, cur + 1);
        for (var j = s; j <= e; j++) list.push(j);
        if (cur < total - 2) list.push('...');
        list.push(total);
        return list;
    }

    function enhanceAdminTable(table) {
        if (table.dataset.dtEnhanced === '1') return;
        if (table.hasAttribute('data-no-datatable')) return;
        if (table.closest('.modal')) return;
        const tbody = table.tBodies && table.tBodies[0];
        if (!tbody) return;

        const rows = Array.from(tbody.querySelectorAll(':scope > tr'));
        if (rows.length <= 1) return;
        // Skip tables whose only rows are full-width empty notices
        if (rows.length === 1 && rows[0].cells.length === 1 && rows[0].cells[0].colSpan > 1) return;

        table.dataset.dtEnhanced = '1';

        const defaultSize = parseInt(table.dataset.pageSize || '15', 10) || 15;
        const wrap = table.closest('.table-responsive') || table;
        const parent = wrap.parentElement;
        if (!parent) return;

        // Precompute searchable lowercase text per row
        const rowSearch = new Map();
        rows.forEach(function (tr) {
            rowSearch.set(tr, (tr.innerText || tr.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase());
        });

        // Build toolbar
        const toolbar = document.createElement('div');
        toolbar.className = 'erp-tbl-toolbar no-print';
        toolbar.innerHTML =
            '<div class="erp-tbl-search">' +
                '<i class="fa-solid fa-magnifying-glass"></i>' +
                '<input type="search" class="form-control form-control-sm" placeholder="Filter table rows...">' +
            '</div>' +
            '<div class="erp-tbl-meta">' +
                '<span class="badge bg-secondary-subtle text-secondary rounded-pill px-2 erp-tbl-count">' + rows.length + ' rows</span>' +
                '<label class="mb-0 fw-semibold d-inline-flex align-items-center gap-1">Rows:' +
                    '<select class="form-select form-select-sm erp-tbl-size" style="width:auto">' +
                        '<option value="10">10</option>' +
                        '<option value="15">15</option>' +
                        '<option value="25">25</option>' +
                        '<option value="50">50</option>' +
                        '<option value="100">100</option>' +
                        '<option value="99999">All</option>' +
                    '</select>' +
                '</label>' +
            '</div>';

        // Build pagination footer
        const pager = document.createElement('div');
        pager.className = 'erp-tbl-pager no-print';
        pager.innerHTML =
            '<div class="small text-muted fw-semibold erp-tbl-info"></div>' +
            '<div class="erp-pager-btns" role="navigation" aria-label="Table pages"></div>';

        // Empty filter notice
        const emptyRow = document.createElement('tr');
        const colCount = (table.tHead && table.tHead.rows[0]) ? table.tHead.rows[0].cells.length : (rows[0].cells.length || 1);
        emptyRow.className = 'd-none erp-tbl-empty';
        emptyRow.innerHTML = '<td colspan="' + colCount + '" class="text-center text-muted py-4 small"><i class="fa-solid fa-magnifying-glass me-1"></i>No matching rows found.</td>';
        tbody.appendChild(emptyRow);

        parent.insertBefore(toolbar, wrap);
        if (wrap.nextSibling) {
            parent.insertBefore(pager, wrap.nextSibling);
        } else {
            parent.appendChild(pager);
        }

        const searchEl = toolbar.querySelector('input[type="search"]');
        const sizeEl = toolbar.querySelector('.erp-tbl-size');
        const countEl = toolbar.querySelector('.erp-tbl-count');
        const infoEl = pager.querySelector('.erp-tbl-info');
        const btnsEl = pager.querySelector('.erp-pager-btns');

        if (sizeEl) {
            const matchOpt = Array.from(sizeEl.options).some(o => o.value === String(defaultSize));
            sizeEl.value = matchOpt ? String(defaultSize) : '15';
        }

        let filtered = rows.slice();
        let page = 1;

        function render() {
            const pageSize = parseInt(sizeEl ? sizeEl.value : '15', 10) || 15;
            const total = filtered.length;
            const totalPages = Math.max(1, Math.ceil(total / pageSize));
            if (page > totalPages) page = totalPages;
            if (page < 1) page = 1;

            const startIdx = (page - 1) * pageSize;
            const endIdx = Math.min(startIdx + pageSize, total);

            rows.forEach(function (tr) { tr.style.display = 'none'; });
            for (var i = startIdx; i < endIdx; i++) {
                filtered[i].style.display = '';
            }
            emptyRow.classList.toggle('d-none', total > 0);

            if (countEl) {
                countEl.textContent = total === rows.length ? (total + ' rows') : (total + ' / ' + rows.length + ' rows');
            }
            if (infoEl) {
                infoEl.textContent = total === 0
                    ? 'Showing 0 rows'
                    : 'Showing ' + (startIdx + 1) + '–' + endIdx + ' of ' + total + ' rows (Page ' + page + ' of ' + totalPages + ')';
            }

            btnsEl.innerHTML = '';

            // Prev button
            const prevBtn = document.createElement('button');
            prevBtn.type = 'button';
            prevBtn.className = 'erp-pager-btn';
            prevBtn.disabled = page <= 1;
            prevBtn.innerHTML = '<i class="fa-solid fa-chevron-left" style="font-size:.66rem"></i> Prev';
            prevBtn.addEventListener('click', function () {
                if (page > 1) { page--; render(); }
            });
            btnsEl.appendChild(prevBtn);

            // Numbered page buttons
            pageWindow(page, totalPages).forEach(function (item) {
                if (item === '...') {
                    const sp = document.createElement('span');
                    sp.className = 'erp-pager-ellipsis';
                    sp.textContent = '…';
                    btnsEl.appendChild(sp);
                    return;
                }
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'erp-pager-btn' + (item === page ? ' is-active' : '');
                b.textContent = String(item);
                b.addEventListener('click', function () {
                    page = item;
                    render();
                });
                btnsEl.appendChild(b);
            });

            // Next button
            const nextBtn = document.createElement('button');
            nextBtn.type = 'button';
            nextBtn.className = 'erp-pager-btn';
            nextBtn.disabled = page >= totalPages;
            nextBtn.innerHTML = 'Next <i class="fa-solid fa-chevron-right" style="font-size:.66rem"></i>';
            nextBtn.addEventListener('click', function () {
                if (page < totalPages) { page++; render(); }
            });
            btnsEl.appendChild(nextBtn);
        }

        searchEl.addEventListener('input', function () {
            const q = (searchEl.value || '').trim().toLowerCase();
            filtered = q ? rows.filter(tr => (rowSearch.get(tr) || '').includes(q)) : rows.slice();
            page = 1;
            render();
        });

        sizeEl.addEventListener('change', function () {
            page = 1;
            render();
        });

        render();
    }

    function initAdminTables() {
        document.querySelectorAll('.erp-content table').forEach(enhanceAdminTable);
    }

    // Collapsible Sidebar Groups + Quick Menu Search
    function initCollapsibleSidebar() {
        const sections = document.querySelectorAll('#erpSidebarNav .erp-nav-section');
        if (!sections.length) return;
        let collapsed = {};
        try {
            collapsed = JSON.parse(localStorage.getItem('jcc_erp_sb_collapsed') || '{}') || {};
        } catch (e) { collapsed = {}; }

        sections.forEach(function (sec) {
            const key = sec.dataset.group || '';
            const hasActive = !!sec.querySelector('.erp-nav-link.active');
            // Always auto-expand the section containing the current active page
            if (collapsed[key] && !hasActive) {
                sec.classList.add('is-collapsed');
            }
            const btn = sec.querySelector('.erp-nav-toggle');
            if (btn) {
                btn.addEventListener('click', function () {
                    sec.classList.toggle('is-collapsed');
                    collapsed[key] = sec.classList.contains('is-collapsed');
                    try { localStorage.setItem('jcc_erp_sb_collapsed', JSON.stringify(collapsed)); } catch (e) {}
                });
            }
        });

        const searchInput = document.getElementById('erpMenuSearch');
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                sections.forEach(function (sec) {
                    const links = sec.querySelectorAll('.erp-nav-link');
                    if (q === '') {
                        sec.style.display = '';
                        links.forEach(a => { a.style.display = ''; });
                        const key = sec.dataset.group || '';
                        const hasActive = !!sec.querySelector('.erp-nav-link.active');
                        sec.classList.toggle('is-collapsed', !!(collapsed[key] && !hasActive));
                        return;
                    }
                    let hits = 0;
                    links.forEach(function (a) {
                        const match = (a.textContent || '').toLowerCase().includes(q);
                        a.style.display = match ? '' : 'none';
                        if (match) hits++;
                    });
                    sec.style.display = hits > 0 ? '' : 'none';
                    if (hits > 0) sec.classList.remove('is-collapsed');
                });
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initAdminTables();
            initCollapsibleSidebar();
        });
    } else {
        initAdminTables();
        initCollapsibleSidebar();
    }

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
