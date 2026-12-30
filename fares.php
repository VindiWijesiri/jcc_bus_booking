<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Bus Fares – ' . EXPRESS_NAME;
$showExpressNav = true;
$buses = BusModel::allBuses(false);
$selectedBusId = isset($_GET['bus_id']) ? (int)$_GET['bus_id'] : 1;
$selectedBus = BusModel::findBus($selectedBusId) ?: ($buses[0] ?? null);
$stages = $selectedBus ? BusModel::fareStages((int)$selectedBus['id']) : [];

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=9')) ?>" rel="stylesheet">
<style>
.fare-stage-pill { display: inline-block; min-width: 28px; text-align: center; }
@media (max-width: 767.98px) {
    .jcc-tbl-toolbar {
        flex-wrap: nowrap !important;
        gap: 0.5rem !important;
        padding: 0.65rem 0.75rem !important;
    }
    .jcc-tbl-search { flex: 1 1 auto; min-width: 0; }
    #fareStagesTable thead { display: none; }
    #fareStagesTable,
    #fareStagesTable tbody {
        display: block;
        width: 100%;
    }
    #fareStagesTable tbody tr {
        display: grid;
        grid-template-columns: 38px minmax(0, 1fr) auto;
        grid-template-rows: auto auto;
        grid-template-areas:
            "stage en amt"
            "stage si amt";
        column-gap: 0.65rem;
        row-gap: 0.12rem;
        align-items: center;
        padding: 0.72rem 0.85rem;
        border-bottom: 1px solid #E2E8F0;
    }
    #fareStagesTable tbody tr td {
        border: 0 !important;
        padding: 0 !important;
        background: transparent !important;
    }
    #fareStagesTable tbody td.fare-col-stage {
        grid-area: stage;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .fare-stage-pill {
        width: 32px;
        height: 32px;
        border-radius: 10px;
        background: #0B1F3A;
        color: #F5C542;
        font-size: 0.8rem;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    #fareStagesTable tbody td.fare-col-en {
        grid-area: en;
        font-size: 0.9rem;
        line-height: 1.25;
        color: #0B1F3A;
        overflow-wrap: anywhere;
    }
    #fareStagesTable tbody td.fare-col-si {
        grid-area: si;
        font-size: 0.78rem;
        line-height: 1.25;
        color: #64748B;
        overflow-wrap: anywhere;
    }
    #fareStagesTable tbody td.fare-col-amt {
        grid-area: amt;
        font-size: 0.94rem;
        font-weight: 800;
        white-space: nowrap;
        text-align: right;
        color: #1D4ED8 !important;
        padding-left: 0.4rem !important;
    }
    .fare-lkr-mob {
        font-size: 0.68rem;
        font-weight: 700;
        opacity: 0.78;
    }
    #fareTableCard {
        margin-bottom: 4.5rem;
    }
    .jcc-tbl-pager {
        flex-direction: column;
        gap: 0.5rem;
        text-align: center;
        padding: 0.75rem !important;
    }
    .jcc-pager-btns {
        flex-wrap: wrap;
        justify-content: center;
    }
    html[data-theme="dark"] #fareStagesTable tbody tr { border-bottom-color: #1F2937 !important; }
    html[data-theme="dark"] .fare-stage-pill { background: #1D4ED8 !important; color: #FFFFFF !important; }
    html[data-theme="dark"] #fareStagesTable tbody td.fare-col-en { color: #F8FAFC !important; }
    html[data-theme="dark"] #fareStagesTable tbody td.fare-col-si { color: #94A3B8 !important; }
    html[data-theme="dark"] #fareStagesTable tbody td.fare-col-amt { color: #F5C542 !important; }
}
</style>

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/fares-banner.jpg')) ?>" alt="Official Bus Fares">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Approved Fare Structure
        </span>
        <h1>Official Bus Fares</h1>
        <p class="jcc-about-hero-lead">Transparent, stage-based pricing across every registered Jayathissa Lanka Express route. Calculate your exact ticket fare in English or Sinhala before you book.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('booking.php' . ($selectedBus && $selectedBus['status']==='active' ? '?bus_id='.(int)$selectedBus['id'] : ''))) ?>" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-ticket me-2"></i>Book Seats Online
            </a>
            <a href="<?= e(url('search.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-magnifying-glass me-2"></i>Search Journeys
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-calculator"></i>Formula: Destination − Boarding Stage</span>
            <span><i class="fa-solid fa-language"></i>English &amp; Sinhala Stop Names</span>
            <span><i class="fa-solid fa-coins"></i>All Fares in LKR</span>
        </div>
    </div>
</section>

<!-- BUS SELECTOR, CALCULATOR & STAGE TABLE -->
<section class="jcc-about-band-alt">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <span class="jcc-intro-badge mb-2"><span class="jcc-intro-badge-dot"></span>Select Bus</span>
                <h2 class="section-title display-heading mb-0">Fare Tables by Coach</h2>
            </div>
            <div class="jcc-exp-bus-tabs">
                <?php foreach ($buses as $b):
                    $isActive = ($selectedBus && (int)$selectedBus['id'] === (int)$b['id']);
                ?>
                    <a class="jcc-exp-bus-tab<?= $isActive ? ' is-active' : '' ?>" href="<?= e(url('fares.php?bus_id=' . (int)$b['id'])) ?>">
                        <strong><?= e($b['bus_code']) ?></strong>
                        <span><?= e($b['registration_no']) ?></span>
                        <?php if ($b['status'] === 'coming_soon'): ?><span class="badge bg-warning text-dark ms-1">Soon</span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($selectedBus): ?>
            <?php if (!$stages): ?>
                <div class="jcc-exp-panel p-5 text-center">
                    <div class="jcc-value-icon mx-auto mb-3"><i class="fa-solid fa-clock"></i></div>
                    <h4 class="fw-bold" style="color:var(--jcc-navy)"><?= e($selectedBus['service_name']) ?> (<?= e($selectedBus['registration_no']) ?>)</h4>
                    <p class="text-muted mb-4 mx-auto" style="max-width:34rem">Official approved fare stages for this service have not been published yet. Please check back soon or call <?= e(get_setting('company_phone', COMPANY_PHONE)) ?>.</p>
                    <a href="<?= e(url('contact.php?subject=' . urlencode('Fare Inquiry: ' . $selectedBus['service_name']))) ?>" class="btn btn-jcc-gold px-4">Request Launch Notification</a>
                </div>
            <?php else: ?>
                <!-- Interactive Fare Calculator -->
                <div class="jcc-exp-panel jcc-exp-panel-gold mb-4">
                    <div class="jcc-exp-panel-head">
                        <div>
                            <h5 class="mb-0"><i class="fa-solid fa-calculator text-warning me-2"></i>Fare Stage Calculator</h5>
                            <small class="text-muted"><?= e($selectedBus['service_name']) ?> &bull; <?= e($selectedBus['registration_no']) ?></small>
                        </div>
                        <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2"><?= count($stages) ?> Stages</span>
                    </div>
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Boarding Stop</label>
                            <select id="calcFrom" class="form-select">
                                <?php foreach ($stages as $s): ?>
                                    <option value="<?= (float)$s['fare_amount'] ?>" data-id="<?= (int)$s['id'] ?>"><?= (int)$s['stage_order'] ?>. <?= e($s['stop_name_en']) ?><?= $s['stop_name_si'] ? ' — ' . e($s['stop_name_si']) : '' ?> (LKR <?= e(format_money($s['fare_amount'])) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Destination Stop</label>
                            <select id="calcTo" class="form-select">
                                <?php foreach ($stages as $idx => $s): ?>
                                    <option value="<?= (float)$s['fare_amount'] ?>" data-id="<?= (int)$s['id'] ?>" <?= $idx === count($stages)-1 ? 'selected' : '' ?>><?= (int)$s['stage_order'] ?>. <?= e($s['stop_name_en']) ?><?= $s['stop_name_si'] ? ' — ' . e($s['stop_name_si']) : '' ?> (LKR <?= e(format_money($s['fare_amount'])) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <div class="jcc-exp-fare-box">
                                <div>
                                    <small>Ticket Fare</small>
                                    <div id="calcResult" class="jcc-exp-fare-amt tabular-nums">LKR 0.00</div>
                                </div>
                                <a id="calcBookBtn" href="<?= e(url('booking.php?bus_id=' . (int)$selectedBus['id'])) ?>" class="btn btn-jcc-gold btn-sm px-3 fw-bold">Book</a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Full Fare Stage Table (Paginated with Prev / Next) -->
                <div class="jcc-exp-schedule-card" id="fareTableCard">
                    <div class="jcc-exp-bus-head d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                        <div>
                            <h5 class="fw-bold mb-0" style="font-family:var(--jcc-display);color:#fff"><?= e($selectedBus['service_name']) ?> — <?= count($stages) ?> Fare Stages</h5>
                            <div class="small" style="color:rgba(226,232,240,.8)"><i class="fa-solid fa-route text-warning me-1"></i><?= e($selectedBus['main_route_label']) ?></div>
                        </div>
                        <span class="badge bg-warning text-dark px-3 py-2"><?= e($selectedBus['registration_no']) ?></span>
                    </div>

                    <!-- Search & Per-Page Toolbar -->
                    <div class="jcc-tbl-toolbar">
                        <div class="jcc-tbl-search">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="search" id="fareSearchInput" class="form-control form-control-sm" placeholder="Filter stop (English or Sinhala)...">
                        </div>
                        <div class="d-flex align-items-center gap-2 small">
                            <label for="farePageSize" class="text-muted fw-semibold mb-0">Rows:</label>
                            <select id="farePageSize" class="form-select form-select-sm" style="width:auto">
                                <option value="10">10</option>
                                <option value="15" selected>15</option>
                                <option value="25">25</option>
                                <option value="50">50</option>
                                <option value="999">All</option>
                            </select>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-jcc table-hover table-striped mb-0 align-middle" id="fareStagesTable">
                            <thead>
                                <tr>
                                    <th style="width:76px">Stage</th>
                                    <th>Stop Name (English)</th>
                                    <th>Stop Name (Sinhala)</th>
                                    <th class="text-end">Stage Fare (LKR)</th>
                                </tr>
                            </thead>
                            <tbody id="fareTableBody">
                                <?php foreach ($stages as $st): ?>
                                    <tr data-search="<?= e(strtolower($st['stage_order'] . ' ' . $st['stop_name_en'] . ' ' . ($st['stop_name_si'] ?? ''))) ?>">
                                        <td class="fw-bold fare-col-stage"><span class="fare-stage-pill"><?= (int)$st['stage_order'] ?></span></td>
                                        <td class="fw-semibold fare-col-en"><?= e($st['stop_name_en']) ?></td>
                                        <td class="fare-col-si"><?= e($st['stop_name_si'] ?? '—') ?></td>
                                        <td class="text-end tabular-nums fw-bold text-primary fare-col-amt">
                                            <span class="fare-lkr-mob d-md-none">LKR </span><?= e(format_money($st['fare_amount'])) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <div id="fareNoMatch" class="text-center text-muted py-4 small d-none">
                            <i class="fa-solid fa-magnifying-glass me-1"></i>No fare stages matched your search.
                        </div>
                    </div>

                    <!-- Pagination Footer (Previous / Page Numbers / Next) -->
                    <div class="jcc-tbl-pager">
                        <div class="small text-muted fw-semibold" id="farePageInfo">Showing 1–15 of <?= count($stages) ?> stages</div>
                        <div class="jcc-pager-btns" id="farePagerBtns" role="navigation" aria-label="Fare table pages"></div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php
$busIdForJs = (int)($selectedBus['id'] ?? 1);
$bookingBase = url('booking.php');
$extraScripts = <<<JS
<script>
(function(){
    const fromEl = document.getElementById('calcFrom');
    const toEl = document.getElementById('calcTo');
    const resEl = document.getElementById('calcResult');
    const btnEl = document.getElementById('calcBookBtn');
    const base = {$busIdForJs};
    const bUrl = '{$bookingBase}';
    if (!fromEl || !toEl || !resEl) return;
    function update(){
        const f = parseFloat(fromEl.value || 0);
        const t = parseFloat(toEl.value || 0);
        const diff = Math.abs(t - f);
        resEl.textContent = diff > 0 ? 'LKR ' + JCCMoney.formatFixed(diff) : 'Select different';
        if (btnEl) {
            const fId = fromEl.selectedOptions[0]?.dataset.id || '';
            const tId = toEl.selectedOptions[0]?.dataset.id || '';
            btnEl.href = bUrl + '?bus_id=' + base + '&from_stage=' + fId + '&to_stage=' + tId;
        }
    }
    fromEl.addEventListener('change', update);
    toEl.addEventListener('change', update);
    update();
})();

// Paginated Fare Stages Table (Prev / Page Numbers / Next + Search + Rows)
(function(){
    const tbody = document.getElementById('fareTableBody');
    const searchEl = document.getElementById('fareSearchInput');
    const sizeEl = document.getElementById('farePageSize');
    const infoEl = document.getElementById('farePageInfo');
    const pagerEl = document.getElementById('farePagerBtns');
    const noMatchEl = document.getElementById('fareNoMatch');
    const cardEl = document.getElementById('fareTableCard');
    if (!tbody || !pagerEl) return;

    const allRows = Array.from(tbody.querySelectorAll('tr'));
    let filtered = allRows.slice();
    let page = 1;

    function pageWindow(cur, total) {
        if (total <= 7) return Array.from({length: total}, (_, i) => i + 1);
        const list = [1];
        if (cur > 3) list.push('...');
        const start = Math.max(2, cur - 1);
        const end = Math.min(total - 1, cur + 1);
        for (let i = start; i <= end; i++) list.push(i);
        if (cur < total - 2) list.push('...');
        list.push(total);
        return list;
    }

    function render(scrollTop) {
        const pageSize = parseInt(sizeEl?.value || '15', 10) || 15;
        const total = filtered.length;
        const totalPages = Math.max(1, Math.ceil(total / pageSize));
        if (page > totalPages) page = totalPages;
        if (page < 1) page = 1;

        const startIdx = (page - 1) * pageSize;
        const endIdx = Math.min(startIdx + pageSize, total);

        allRows.forEach(r => r.style.display = 'none');
        for (let i = startIdx; i < endIdx; i++) {
            filtered[i].style.display = '';
        }

        if (noMatchEl) noMatchEl.classList.toggle('d-none', total > 0);
        if (infoEl) {
            infoEl.textContent = total === 0
                ? 'Showing 0 stages'
                : 'Showing ' + (startIdx + 1) + '–' + endIdx + ' of ' + total + ' stages (Page ' + page + ' of ' + totalPages + ')';
        }

        pagerEl.innerHTML = '';

        // Previous Button
        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.className = 'jcc-pager-btn';
        prevBtn.disabled = page <= 1;
        prevBtn.innerHTML = '<i class="fa-solid fa-chevron-left" style="font-size:.7rem"></i> Prev';
        prevBtn.addEventListener('click', () => { page--; render(true); });
        pagerEl.appendChild(prevBtn);

        // Numbered Page Buttons
        pageWindow(page, totalPages).forEach(item => {
            if (item === '...') {
                const sp = document.createElement('span');
                sp.className = 'jcc-pager-ellipsis';
                sp.textContent = '…';
                pagerEl.appendChild(sp);
                return;
            }
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'jcc-pager-btn' + (item === page ? ' is-active' : '');
            b.textContent = String(item);
            b.addEventListener('click', () => { page = item; render(true); });
            pagerEl.appendChild(b);
        });

        // Next Button
        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.className = 'jcc-pager-btn';
        nextBtn.disabled = page >= totalPages;
        nextBtn.innerHTML = 'Next <i class="fa-solid fa-chevron-right" style="font-size:.7rem"></i>';
        nextBtn.addEventListener('click', () => { page++; render(true); });
        pagerEl.appendChild(nextBtn);

        if (scrollTop && cardEl) {
            // Stay at the exact same scroll position when paging
        }
    }

    searchEl?.addEventListener('input', () => {
        const q = (searchEl.value || '').trim().toLowerCase();
        filtered = q ? allRows.filter(r => (r.dataset.search || '').includes(q)) : allRows.slice();
        page = 1;
        render(false);
    });

    sizeEl?.addEventListener('change', () => {
        page = 1;
        render(false);
    });

    render(false);
})();
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
