<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('operations.view');

$pageTitle = 'Daily Operations';
$buses = BusModel::allBuses(false);
$routes = BusModel::allRoutes(false);
$drivers = db()->query("SELECT id, full_name FROM staff WHERE staff_type='driver' AND employment_status='active' ORDER BY full_name")->fetchAll();
$conductors = db()->query("SELECT id, full_name FROM staff WHERE staff_type='conductor' AND employment_status='active' ORDER BY full_name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save' && has_permission('operations.manage')) {
            $opDate = trim($_POST['operation_date'] ?? date('Y-m-d'));
            $busId = (int)($_POST['bus_id'] ?? 0);
            $routeId = !empty($_POST['route_id']) ? (int)$_POST['route_id'] : null;
            $driverId = !empty($_POST['driver_id']) ? (int)$_POST['driver_id'] : null;
            $condId = !empty($_POST['conductor_id']) ? (int)$_POST['conductor_id'] : null;
            $tripNo = trim($_POST['trip_number'] ?? 'Trip 1');

            $ticketInc = parse_money($_POST['ticket_income'] ?? 0);
            $otherInc  = parse_money($_POST['other_income'] ?? 0);
            $totalInc  = round($ticketInc + $otherInc, 2);

            $fuelExp   = parse_money($_POST['fuel_expense'] ?? 0);
            $driverExp = parse_money($_POST['driver_expense'] ?? 0);
            $condExp   = parse_money($_POST['conductor_expense'] ?? 0);
            $termFee   = parse_money($_POST['terminal_fee'] ?? 0);
            $maintExp  = parse_money($_POST['maintenance_expense'] ?? 0);
            $otherExp  = parse_money($_POST['other_expense'] ?? 0);
            $totalExp  = round($fuelExp + $driverExp + $condExp + $termFee + $maintExp + $otherExp, 2);

            $netProfit = round($totalInc - $totalExp, 2);
            $banked    = parse_money($_POST['banked_amount'] ?? 0);
            $cashRem   = round($totalInc - $banked - $totalExp, 2);
            $notes     = trim($_POST['notes'] ?? '');
            $status    = in_array($_POST['status'] ?? 'submitted', ['draft','submitted'], true) ? $_POST['status'] : 'submitted';
            $attachment = handle_upload('attachment', 'receipts');
            $ref = generate_ref('OP');

            $stmt = db()->prepare(
                'INSERT INTO daily_operations
                 (operation_ref, operation_date, bus_id, route_id, driver_id, conductor_id, trip_number,
                  ticket_income, other_income, total_income, fuel_expense, driver_expense, conductor_expense,
                  terminal_fee, maintenance_expense, other_expense, total_expense, net_profit, banked_amount,
                  cash_remaining, notes, attachment_path, status, submitted_by, is_demo)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)'
            );
            $stmt->execute([
                $ref, $opDate, $busId, $routeId, $driverId, $condId, $tripNo,
                $ticketInc, $otherInc, $totalInc, $fuelExp, $driverExp, $condExp,
                $termFee, $maintExp, $otherExp, $totalExp, $netProfit, $banked,
                $cashRem, $notes ?: null, $attachment, $status, current_user()['id'],
            ]);
            $opId = (int)db()->lastInsertId();
            audit_log('create_operation', 'daily_operations', $opId, null, ['ref' => $ref, 'income' => $totalInc, 'expense' => $totalExp]);
            set_flash('success', "Daily operation $ref saved (Net Profit: " . format_money($netProfit, true) . ").");
            redirect('admin/operations/index.php');
        }

        if (($action === 'approve' || $action === 'reject') && has_permission('operations.approve')) {
            $opId = (int)($_POST['operation_id'] ?? 0);
            $st = db()->prepare('SELECT * FROM daily_operations WHERE id = ? LIMIT 1');
            $st->execute([$opId]);
            $op = $st->fetch();
            if ($op) {
                $newStatus = $action === 'approve' ? 'approved' : 'rejected';
                db()->prepare('UPDATE daily_operations SET status=?, approved_by=?, approved_at=NOW() WHERE id=?')
                    ->execute([$newStatus, current_user()['id'], $opId]);

                // Sync approved operation to Cash Book (prevents duplicate entries via source_module/source_id)
                if ($newStatus === 'approved') {
                    FinanceModel::recordCashTx('cash_income', 'in', (float)$op['total_income'], $op['operation_date'], 'Operation income ' . $op['operation_ref'], (int)$op['bus_id'], 'daily_operations', $opId);
                    FinanceModel::recordCashTx('cash_expense', 'out', (float)$op['total_expense'], $op['operation_date'], 'Operation expenses ' . $op['operation_ref'], (int)$op['bus_id'], 'daily_operations', $opId);
                    if ((float)$op['banked_amount'] > 0) {
                        FinanceModel::recordCashTx('bank_deposit', 'out', (float)$op['banked_amount'], $op['operation_date'], 'Banked from operation ' . $op['operation_ref'], (int)$op['bus_id'], 'daily_operations', $opId);
                    }
                }
                audit_log($action . '_operation', 'daily_operations', $opId, ['status' => $op['status']], ['status' => $newStatus]);
                set_flash('success', "Operation {$op['operation_ref']} marked as $newStatus.");
            }
            redirect('admin/operations/index.php');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$filterBus = !empty($_GET['bus_id']) ? (int)$_GET['bus_id'] : null;
$sql = 'SELECT o.*, b.bus_code, b.registration_no, r.route_name, d.full_name AS driver_name, c.full_name AS conductor_name
        FROM daily_operations o
        INNER JOIN buses b ON b.id = o.bus_id
        LEFT JOIN routes r ON r.id = o.route_id
        LEFT JOIN staff d ON d.id = o.driver_id
        LEFT JOIN staff c ON c.id = o.conductor_id
        WHERE 1=1';
$params = [];
if ($filterBus) {
    $sql .= ' AND o.bus_id = ?';
    $params[] = $filterBus;
}
$sql .= ' ORDER BY o.operation_date DESC, o.id DESC LIMIT 100';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$operations = $stmt->fetchAll();

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex gap-2">
        <select name="bus_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All Buses</option>
            <?php foreach ($buses as $b): ?>
                <option value="<?= (int)$b['id'] ?>" <?= $filterBus===(int)$b['id']?'selected':'' ?>><?= e($b['bus_code'] . ' - ' . $b['registration_no']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php if (has_permission('operations.manage')): ?>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#opModal"><i class="fa-solid fa-plus me-1"></i>Submit Daily Operation</button>
    <?php endif; ?>
</div>

<div class="erp-panel">
    <div class="erp-panel-header">
        <h6>Daily Operations &amp; Trip History</h6>
        <span class="badge bg-light text-dark border"><?= count($operations) ?> record(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Ref / Date</th>
                    <th>Bus &amp; Trip</th>
                    <th>Crew</th>
                    <th class="text-end">Income (LKR)</th>
                    <th class="text-end">Expenses (LKR)</th>
                    <th class="text-end">Net Profit</th>
                    <th class="text-end">Banked</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($operations as $op): ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?= e($op['operation_ref']) ?> <?php if ($op['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></div>
                            <div class="small text-muted"><?= e(format_date($op['operation_date'])) ?></div>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($op['bus_code']) ?> &bull; <?= e($op['trip_number']) ?></div>
                            <div class="small text-muted"><?= e($op['registration_no']) ?></div>
                        </td>
                        <td class="small">
                            <div>D: <?= e($op['driver_name'] ?: '—') ?></div>
                            <div>C: <?= e($op['conductor_name'] ?: '—') ?></div>
                        </td>
                        <td class="text-end tabular-nums text-success fw-semibold"><?= e(format_money($op['total_income'])) ?></td>
                        <td class="text-end tabular-nums text-danger"><?= e(format_money($op['total_expense'])) ?></td>
                        <td class="text-end tabular-nums fw-bold <?= $op['net_profit']>=0?'text-primary':'text-danger' ?>"><?= e(format_money($op['net_profit'])) ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($op['banked_amount'])) ?></td>
                        <td>
                            <span class="badge bg-<?= $op['status']==='approved'?'success':($op['status']==='rejected'?'danger':($op['status']==='submitted'?'warning text-dark':'secondary')) ?>"><?= e(strtoupper($op['status'])) ?></span>
                        </td>
                        <td class="text-nowrap">
                            <?php if ($op['attachment_path']): ?>
                                <a href="<?= e(url($op['attachment_path'])) ?>" target="_blank" class="btn btn-sm btn-light border" title="Receipt"><i class="fa-solid fa-paperclip"></i></a>
                            <?php endif; ?>
                            <?php if (has_permission('operations.approve') && in_array($op['status'], ['draft','submitted'], true)): ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="operation_id" value="<?= (int)$op['id'] ?>">
                                    <button name="action" value="approve" class="btn btn-sm btn-success" title="Approve & Sync Cash Book"><i class="fa-solid fa-check"></i></button>
                                    <button name="action" value="reject" class="btn btn-sm btn-outline-danger" title="Reject"><i class="fa-solid fa-xmark"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$operations): ?><tr><td colspan="9" class="text-center py-4 text-muted">No daily operations recorded yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Operation Modal -->
<div class="modal fade" id="opModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="post" enctype="multipart/form-data" class="modal-content" id="opForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold">Submit Daily Operation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label small fw-semibold">Operation Date *</label><input type="date" name="operation_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Bus *</label><select name="bus_id" class="form-select" required><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Trip Number</label><input type="text" name="trip_number" class="form-control" value="Round Trip"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Route</label><select name="route_id" class="form-select"><option value="">— Select —</option><?php foreach ($routes as $rt): ?><option value="<?= (int)$rt['id'] ?>"><?= e($rt['route_name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Driver</label><select name="driver_id" class="form-select"><option value="">— Select —</option><?php foreach ($drivers as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['full_name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Conductor</label><select name="conductor_id" class="form-select"><option value="">— Select —</option><?php foreach ($conductors as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['full_name']) ?></option><?php endforeach; ?></select></div>

                    <div class="col-12"><hr class="my-1"><div class="small fw-bold text-success text-uppercase">Income (LKR)</div></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Ticket Income</label><input type="text" name="ticket_income" class="form-control money-input op-inc" placeholder="0.00" value="0"></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Other Income</label><input type="text" name="other_income" class="form-control money-input op-inc" placeholder="0.00" value="0"></div>

                    <div class="col-12"><hr class="my-1"><div class="small fw-bold text-danger text-uppercase">Operating Expenses (LKR)</div></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Fuel Expenses</label><input type="text" name="fuel_expense" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Driver Expenses</label><input type="text" name="driver_expense" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Conductor Expenses</label><input type="text" name="conductor_expense" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Terminal Fees</label><input type="text" name="terminal_fee" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Maintenance</label><input type="text" name="maintenance_expense" class="form-control money-input op-exp" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Other Expenses</label><input type="text" name="other_expense" class="form-control money-input op-exp" value="0"></div>

                    <div class="col-12"><hr class="my-1"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Banked Amount (Transfer)</label><input type="text" name="banked_amount" class="form-control money-input" id="opBanked" value="0"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Status</label><select name="status" class="form-select"><option value="submitted">Submit for Approval</option><option value="draft">Save as Draft</option></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Attachment (Receipt/Sheet)</label><input type="file" name="attachment" class="form-control" accept=".jpg,.jpeg,.png,.pdf"></div>
                    <div class="col-12"><label class="form-label small fw-semibold">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>

                    <div class="col-12">
                        <div class="row g-2 text-center bg-light p-2 rounded border">
                            <div class="col-3"><div class="small text-muted">Total Income</div><strong class="text-success" id="calcInc">0.00</strong></div>
                            <div class="col-3"><div class="small text-muted">Total Expense</div><strong class="text-danger" id="calcExp">0.00</strong></div>
                            <div class="col-3"><div class="small text-muted">Net Profit</div><strong class="text-primary" id="calcProf">0.00</strong></div>
                            <div class="col-3"><div class="small text-muted">Cash Remaining</div><strong id="calcCash">0.00</strong></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-bold">Save Daily Operation</button>
            </div>
        </form>
    </div>
</div>
<?php
$extraScripts = <<<'JS'
<script>
function recalcOp(){
    let inc = 0, exp = 0;
    document.querySelectorAll('.op-inc').forEach(i => inc += JCCMoney.parse(i.value));
    document.querySelectorAll('.op-exp').forEach(i => exp += JCCMoney.parse(i.value));
    const banked = JCCMoney.parse(document.getElementById('opBanked')?.value || 0);
    document.getElementById('calcInc').textContent = JCCMoney.formatFixed(inc);
    document.getElementById('calcExp').textContent = JCCMoney.formatFixed(exp);
    document.getElementById('calcProf').textContent = JCCMoney.formatFixed(inc - exp);
    document.getElementById('calcCash').textContent = JCCMoney.formatFixed(inc - exp - banked);
}
document.addEventListener('money:change', recalcOp);
</script>
JS;
require dirname(__DIR__) . '/includes/footer.php';
?>
