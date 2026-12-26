<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('finance.view');

$pageTitle = 'Cash Book';
$buses = BusModel::allBuses(false);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('finance.manage')) {
    require_csrf();
    try {
        $type = $_POST['tx_type'] ?? 'cash_income';
        $allowed = ['opening_balance','cash_income','cash_expense','bank_deposit','cash_withdrawal','cash_transfer'];
        if (!in_array($type, $allowed, true)) {
            throw new RuntimeException('Invalid transaction type.');
        }
        $amount = parse_money($_POST['amount'] ?? 0);
        if ($amount <= 0) {
            throw new RuntimeException('Amount must be greater than zero.');
        }
        $dir = in_array($type, ['opening_balance','cash_income','cash_withdrawal'], true) ? 'in' : 'out';
        $date = trim($_POST['tx_date'] ?? date('Y-m-d'));
        $desc = trim($_POST['description'] ?? '');
        $busId = !empty($_POST['bus_id']) ? (int)$_POST['bus_id'] : null;
        $attachment = handle_upload('attachment', 'receipts');
        $ref = generate_ref('CSH');

        db()->prepare(
            'INSERT INTO cash_transactions (tx_ref, tx_date, tx_type, direction, amount, bus_id, description, attachment_path, created_by, is_demo)
             VALUES (?,?,?,?,?,?,?,?,?,0)'
        )->execute([$ref, $date, $type, $dir, $amount, $busId, $desc, $attachment, current_user()['id']]);
        audit_log('create_cash_tx', 'cash_book', db()->lastInsertId(), null, ['ref' => $ref, 'type' => $type, 'amount' => $amount]);
        set_flash('success', "Cash book entry $ref recorded.");
        redirect('admin/finance/cash-book.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$period = $_GET['period'] ?? 'month';
$where = '1=1';
if ($period === 'daily') {
    $where = 'tx_date = CURDATE()';
} elseif ($period === 'month') {
    $where = "DATE_FORMAT(tx_date,'%Y-%m') = DATE_FORMAT(CURDATE(),'%Y-%m')";
} elseif ($period === 'year') {
    $where = 'YEAR(tx_date) = YEAR(CURDATE())';
}

$txs = db()->query("SELECT ct.*, b.bus_code FROM cash_transactions ct LEFT JOIN buses b ON b.id = ct.bus_id WHERE $where ORDER BY tx_date ASC, id ASC")->fetchAll();
$closingBalance = (float)db()->query("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END),0) FROM cash_transactions")->fetchColumn();
$running = 0.0;
$totIn = 0.0;
$totOut = 0.0;
foreach ($txs as $t) {
    if ($t['direction'] === 'in') $totIn += (float)$t['amount'];
    else $totOut += (float)$t['amount'];
}

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="kpi-card accent-green"><div class="kpi-label">Total Cash In (Period)</div><div class="kpi-value">LKR <?= e(format_money($totIn)) ?></div></div></div>
    <div class="col-md-4"><div class="kpi-card accent-red"><div class="kpi-label">Total Cash Out (Period)</div><div class="kpi-value">LKR <?= e(format_money($totOut)) ?></div></div></div>
    <div class="col-md-4"><div class="kpi-card accent-gold"><div class="kpi-label">Closing Cash in Hand</div><div class="kpi-value">LKR <?= e(format_money($closingBalance)) ?></div></div></div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="btn-group btn-group-sm">
        <a href="?period=daily" class="btn <?= $period==='daily'?'btn-primary':'btn-outline-primary' ?>">Daily</a>
        <a href="?period=month" class="btn <?= $period==='month'?'btn-primary':'btn-outline-primary' ?>">Monthly</a>
        <a href="?period=year" class="btn <?= $period==='year'?'btn-primary':'btn-outline-primary' ?>">Yearly</a>
        <a href="?period=all" class="btn <?= $period==='all'?'btn-primary':'btn-outline-primary' ?>">All</a>
    </div>
    <?php if (has_permission('finance.manage')): ?>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#cashModal"><i class="fa-solid fa-plus me-1"></i>New Cash Entry</button>
    <?php endif; ?>
</div>

<div class="erp-panel">
    <div class="erp-panel-header"><h6>Double-Entry-Aware Cash Book Ledger</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Date</th><th>Ref</th><th>Type</th><th>Description</th><th>Bus</th><th class="text-end">Cash In</th><th class="text-end">Cash Out</th><th class="text-end">Running Bal.</th></tr></thead>
            <tbody>
                <?php foreach ($txs as $t):
                    $in = $t['direction'] === 'in' ? (float)$t['amount'] : 0;
                    $out = $t['direction'] === 'out' ? (float)$t['amount'] : 0;
                    $running += ($in - $out);
                ?>
                    <tr>
                        <td><?= e(format_date($t['tx_date'])) ?></td>
                        <td class="fw-semibold"><?= e($t['tx_ref']) ?> <?php if ($t['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></td>
                        <td><span class="badge bg-light text-dark border"><?= e(ucwords(str_replace('_',' ',$t['tx_type']))) ?></span></td>
                        <td><?= e($t['description']) ?></td>
                        <td><?= e($t['bus_code'] ?: '—') ?></td>
                        <td class="text-end tabular-nums text-success fw-semibold"><?= $in > 0 ? e(format_money($in)) : '—' ?></td>
                        <td class="text-end tabular-nums text-danger"><?= $out > 0 ? e(format_money($out)) : '—' ?></td>
                        <td class="text-end tabular-nums fw-bold text-primary"><?= e(format_money($running)) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$txs): ?><tr><td colspan="8" class="text-center py-4 text-muted">No cash transactions for selected period.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="cashModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header bg-light"><h5 class="modal-title fw-bold">Add Cash Book Entry</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-md-6"><label class="form-label small fw-semibold">Date *</label><input type="date" name="tx_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Transaction Type *</label>
                    <select name="tx_type" class="form-select">
                        <option value="opening_balance">Opening Cash (IN)</option>
                        <option value="cash_income">Cash Income (IN)</option>
                        <option value="cash_withdrawal">Cash Withdrawal from Bank (IN)</option>
                        <option value="cash_expense">Cash Expense (OUT)</option>
                        <option value="bank_deposit">Bank Deposit Transfer (OUT)</option>
                        <option value="cash_transfer">Cash Transfer (OUT)</option>
                    </select>
                </div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Amount (LKR) *</label><input type="text" name="amount" class="form-control money-input" required placeholder="0.00"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Related Bus</label><select name="bus_id" class="form-select"><option value="">General</option><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code']) ?></option><?php endforeach; ?></select></div>
                <div class="col-12"><label class="form-label small fw-semibold">Description *</label><input type="text" name="description" class="form-control" required></div>
                <div class="col-12"><label class="form-label small fw-semibold">Attachment</label><input type="file" name="attachment" class="form-control" accept=".jpg,.jpeg,.png,.pdf"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold">Save Entry</button></div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
