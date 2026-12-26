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
<div class="jcc-page-header">
    <div class="container">
        <h1>Official Bus Fares</h1>
        <p class="mb-0 opacity-75">Ticket Fare = Destination Fare Stage − Boarding Fare Stage. Select a bus below to view English &amp; Sinhala stage tables.</p>
    </div>
</div>

<div class="container py-5">
    <!-- Bus Tabs -->
    <ul class="nav nav-pills flex-wrap gap-2 mb-4">
        <?php foreach ($buses as $b): ?>
            <li class="nav-item">
                <a class="nav-link <?= ($selectedBus && (int)$selectedBus['id'] === (int)$b['id']) ? 'active bg-primary' : 'bg-white text-dark border' ?>" href="<?= e(url('fares.php?bus_id=' . (int)$b['id'])) ?>">
                    <strong><?= e($b['bus_code']) ?></strong> &bull; <?= e($b['registration_no']) ?>
                    <?php if ($b['status'] === 'coming_soon'): ?><span class="badge bg-warning text-dark ms-1">Soon</span><?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($selectedBus): ?>
        <?php if (!$stages): ?>
            <div class="jcc-card-static p-5 text-center">
                <i class="fa-solid fa-clock fa-3x text-warning mb-3"></i>
                <h4 class="fw-bold"><?= e($selectedBus['service_name']) ?> (<?= e($selectedBus['registration_no']) ?>)</h4>
                <p class="text-muted mb-0">Official approved fare stages for this service have not been published yet. Please check back soon or call <?= e(get_setting('company_phone', COMPANY_PHONE)) ?>.</p>
            </div>
        <?php else: ?>
            <!-- Interactive Fare Calculator -->
            <div class="jcc-card-static p-4 mb-4 border-top border-4 border-warning">
                <h5 class="fw-bold mb-3" style="color:var(--jcc-navy)"><i class="fa-solid fa-calculator text-warning me-2"></i>Fare Stage Calculator — <?= e($selectedBus['service_name']) ?></h5>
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
                        <div class="p-3 rounded-3 bg-light border d-flex justify-content-between align-items-center">
                            <div>
                                <div class="small text-muted">Calculated Ticket Fare</div>
                                <div id="calcResult" class="fs-4 fw-bold text-primary tabular-nums">LKR 0.00</div>
                            </div>
                            <a id="calcBookBtn" href="<?= e(url('booking.php?bus_id=' . (int)$selectedBus['id'])) ?>" class="btn btn-jcc-gold btn-sm">Book</a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Full Fare Stage Table -->
            <div class="jcc-card-static overflow-hidden">
                <div class="p-3 bg-white border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><?= e($selectedBus['service_name']) ?> — <?= count($stages) ?> Fare Stages</h6>
                    <span class="badge bg-primary-subtle text-primary"><?= e($selectedBus['registration_no']) ?></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-jcc table-hover table-striped mb-0">
                        <thead>
                            <tr>
                                <th style="width:70px">Stage</th>
                                <th>Stop Name (English)</th>
                                <th>Stop Name (Sinhala)</th>
                                <th class="text-end">Stage Fare (LKR)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stages as $st): ?>
                                <tr>
                                    <td class="fw-bold"><?= (int)$st['stage_order'] ?></td>
                                    <td class="fw-semibold"><?= e($st['stop_name_en']) ?></td>
                                    <td><?= e($st['stop_name_si'] ?? '—') ?></td>
                                    <td class="text-end tabular-nums fw-bold text-primary"><?= e(format_money($st['fare_amount'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php
$extraScripts = <<<'JS'
<script>
(function(){
    const fromEl = document.getElementById('calcFrom');
    const toEl = document.getElementById('calcTo');
    const resEl = document.getElementById('calcResult');
    if (!fromEl || !toEl || !resEl) return;
    function update(){
        const f = parseFloat(fromEl.value || 0);
        const t = parseFloat(toEl.value || 0);
        const diff = Math.abs(t - f);
        resEl.textContent = diff > 0 ? 'LKR ' + JCCMoney.formatFixed(diff) : 'Select different stops';
    }
    fromEl.addEventListener('change', update);
    toEl.addEventListener('change', update);
    update();
})();
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
