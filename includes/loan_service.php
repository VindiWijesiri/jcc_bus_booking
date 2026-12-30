<?php
/**
 * Loan calculations, schema upgrades, payments, and dashboard reminders.
 */

function loan_ensure_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $pdo = db();
    $add = static function (string $table, string $column, string $definition) use ($pdo): void {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);
        if ((int)$stmt->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    };
    $add('loans', 'bank_account_id', 'INT UNSIGNED NULL AFTER `bus_id`');
    $add('loans', 'provider_type', "VARCHAR(20) NOT NULL DEFAULT 'bank' AFTER `lender`");
    $add('loans', 'interest_type', "VARCHAR(20) NOT NULL DEFAULT 'fixed' AFTER `interest_rate`");
    $add('loans', 'end_date', 'DATE NULL AFTER `start_date`');
    $add('loans', 'payment_day', 'TINYINT UNSIGNED NULL AFTER `end_date`');
    $add('loans', 'term_count', 'INT UNSIGNED NULL AFTER `installment_amount`');
    $add('loans', 'opening_installments_paid', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER `remaining_principal`');
    $add('loans', 'opening_amount_paid', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `opening_installments_paid`');
    $add('loan_installments', 'installment_no', 'INT UNSIGNED NULL AFTER `loan_id`');
    $add('loan_installments', 'bank_account_id', 'INT UNSIGNED NULL AFTER `payment_method`');
    $add('loan_installments', 'receipt_path', 'VARCHAR(255) NULL AFTER `reference`');
    try {
        $pdo->exec("ALTER TABLE loans MODIFY payment_frequency ENUM('monthly','weekly','quarterly','yearly','other') NOT NULL DEFAULT 'monthly'");
    } catch (Throwable $e) {
    }
    $idx = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?'
    );
    $idx->execute(['loan_installments', 'uk_loan_inst_no']);
    if ((int)$idx->fetchColumn() === 0) {
        try {
            $pdo->exec('ALTER TABLE loan_installments ADD UNIQUE KEY uk_loan_inst_no (loan_id, installment_no)');
        } catch (Throwable $e) {
        }
    }
}

function loan_periods_per_year(string $frequency): int
{
    return match ($frequency) {
        'weekly' => 52,
        'quarterly' => 4,
        'yearly' => 1,
        default => 12,
    };
}

function loan_add_period(string $date, string $frequency, int $steps = 1): string
{
    $dt = new DateTime($date);
    match ($frequency) {
        'weekly' => $dt->modify(($steps >= 0 ? '+' : '') . $steps . ' week'),
        'quarterly' => $dt->modify(($steps >= 0 ? '+' : '') . ($steps * 3) . ' month'),
        'yearly' => $dt->modify(($steps >= 0 ? '+' : '') . $steps . ' year'),
        default => $dt->modify(($steps >= 0 ? '+' : '') . $steps . ' month'),
    };
    return $dt->format('Y-m-d');
}

function loan_first_due(string $start, string $frequency, ?int $paymentDay): string
{
    if ($paymentDay && in_array($frequency, ['monthly', 'quarterly', 'yearly', 'other'], true)) {
        $dt = new DateTime($start);
        $day = min(max(1, $paymentDay), (int)$dt->format('t'));
        $candidate = $dt->format('Y-m-') . str_pad((string)$day, 2, '0', STR_PAD_LEFT);
        if ($candidate < $start) {
            $candidate = loan_add_period($candidate, $frequency === 'yearly' ? 'yearly' : 'monthly');
        }
        return $candidate;
    }
    return $start;
}

function loan_term_count(array $loan): int
{
    if (!empty($loan['term_count'])) {
        return max(1, (int)$loan['term_count']);
    }
    $start = (string)($loan['start_date'] ?? '');
    $end = (string)($loan['end_date'] ?? '');
    $freq = (string)($loan['payment_frequency'] ?? 'monthly');
    if ($start !== '' && $end !== '' && $end >= $start) {
        $a = new DateTime($start);
        $b = new DateTime($end);
        $days = max(0, (int)$a->diff($b)->days);
        return match ($freq) {
            'weekly' => max(1, (int)round($days / 7)),
            'quarterly' => max(1, (int)round($days / 91)),
            'yearly' => max(1, (int)round($days / 365)),
            default => max(1, ($a->diff($b)->y * 12) + $a->diff($b)->m),
        };
    }
    $principal = (float)($loan['principal_amount'] ?? 0);
    $installment = (float)($loan['installment_amount'] ?? 0);
    if ($principal > 0 && $installment > 0 && $installment < $principal) {
        return max(1, (int)ceil($principal / $installment));
    }
    return 1;
}

function loan_month_gap(string $from, string $to): int
{
    if ($from === '' || $to === '') {
        return 0;
    }
    $a = new DateTime($from);
    $b = new DateTime($to);
    $sign = $b >= $a ? 1 : -1;
    $diff = $a->diff($b);
    return $sign * (($diff->y * 12) + $diff->m);
}

/**
 * @param array<int, array<string, mixed>> $payments
 * @return array<string, mixed>
 */
function loan_figures(array $loan, array $payments = []): array
{
    $n = loan_term_count($loan);
    $principal = round((float)$loan['principal_amount'], 2);
    $rate = (float)($loan['interest_rate'] ?? 0);
    $freq = (string)($loan['payment_frequency'] ?? 'monthly');
    $type = (string)($loan['interest_type'] ?? 'fixed');
    $ppy = loan_periods_per_year($freq);
    $periodRate = $ppy > 0 ? ($rate / 100) / $ppy : 0.0;

    if ($type === 'reducing' && $periodRate > 0) {
        $pow = pow(1 + $periodRate, $n);
        $calculated = $principal * $periodRate * $pow / ($pow - 1);
        $interest = ($calculated * $n) - $principal;
    } elseif ($type === 'reducing') {
        $calculated = $n > 0 ? $principal / $n : $principal;
        $interest = 0.0;
    } else {
        $interest = $principal * ($rate / 100) * ($n / $ppy);
        $calculated = $n > 0 ? ($principal + $interest) / $n : $principal;
    }
    $installment = (float)($loan['installment_amount'] ?? 0) > 0
        ? (float)$loan['installment_amount']
        : $calculated;
    if ($type === 'reducing' && (float)($loan['installment_amount'] ?? 0) > 0) {
        $interest = max(0, ($installment * $n) - $principal);
    }
    $interest = round($interest, 2);
    $installment = round($installment, 2);
    $calculated = round($calculated, 2);
    $repayment = round($principal + $interest, 2);

    $paidCount = (int)($loan['opening_installments_paid'] ?? 0) + count($payments);
    $amountPaid = round((float)($loan['opening_amount_paid'] ?? 0) + array_sum(array_map(static fn($p) => (float)$p['total_paid'], $payments)), 2);
    $principalPaid = round(array_sum(array_map(static fn($p) => (float)$p['principal_portion'], $payments)), 2);
    $interestPaid = round(array_sum(array_map(static fn($p) => (float)$p['interest_portion'], $payments)), 2);
    $outstandingPrincipal = round((float)($loan['remaining_principal'] ?? $principal), 2);
    $outstanding = round(max(0, $repayment - $amountPaid), 2);
    $remainingCount = max(0, $n - $paidCount);

    $start = (string)($loan['start_date'] ?? '');
    $end = (string)($loan['end_date'] ?? '');
    if ($end === '' && $start !== '') {
        $end = loan_add_period(loan_first_due($start, $freq, isset($loan['payment_day']) ? (int)$loan['payment_day'] : null), $freq, max(0, $n - 1));
    }
    $today = date('Y-m-d');
    $nextDue = (string)($loan['next_due_date'] ?? '');
    if ($nextDue === '' && $start !== '') {
        $nextDue = loan_add_period(loan_first_due($start, $freq, isset($loan['payment_day']) ? (int)$loan['payment_day'] : null), $freq, $paidCount);
    }
    $progress = $repayment > 0 ? min(100, round(($amountPaid / $repayment) * 100, 1)) : 0.0;

    return [
        'term' => $n,
        'principal' => $principal,
        'interest' => $interest,
        'repayment' => $repayment,
        'installment' => $installment,
        'calculated_installment' => $calculated,
        'period_rate' => $periodRate,
        'paid_count' => $paidCount,
        'remaining_count' => $remainingCount,
        'amount_paid' => $amountPaid,
        'principal_paid' => $principalPaid,
        'interest_paid' => $interestPaid,
        'outstanding_principal' => $outstandingPrincipal,
        'outstanding' => $outstanding,
        'next_due' => $nextDue,
        'final_date' => $end,
        'duration_months' => ($start !== '' && $end !== '') ? max(0, loan_month_gap($start, $end)) : $n,
        'months_done' => $start !== '' ? max(0, loan_month_gap($start, $today)) : 0,
        'months_left' => $end !== '' ? max(0, loan_month_gap($today, $end)) : $remainingCount,
        'progress' => $progress,
    ];
}

function loan_next_split(array $loan, array $figures): array
{
    $type = (string)($loan['interest_type'] ?? 'fixed');
    $balance = (float)$figures['outstanding_principal'];
    $emi = (float)$figures['installment'];
    if ($type === 'reducing') {
        $interest = round($balance * (float)$figures['period_rate'], 2);
        $principal = round(min(max(0, $emi - $interest), $balance), 2);
    } else {
        $interest = $figures['term'] > 0 ? round($figures['interest'] / $figures['term'], 2) : 0.0;
        $principal = round(min(max(0, $emi - $interest), $balance), 2);
    }
    if ($figures['remaining_count'] <= 1) {
        $principal = round($balance, 2);
    }
    return ['principal' => $principal, 'interest' => $interest, 'total' => round($principal + $interest, 2)];
}

function loan_refresh_statuses(): void
{
    loan_ensure_schema();
    $pdo = db();
    $pdo->exec("UPDATE loans SET status = 'settled' WHERE status IN ('active','overdue') AND remaining_principal <= 0");
    $pdo->exec("UPDATE loans SET status = 'overdue' WHERE status = 'active' AND remaining_principal > 0 AND next_due_date IS NOT NULL AND next_due_date < CURDATE()");
    $pdo->exec("UPDATE loans SET status = 'active' WHERE status = 'overdue' AND remaining_principal > 0 AND (next_due_date IS NULL OR next_due_date >= CURDATE())");
}

function loan_payments(int $loanId): array
{
    $stmt = db()->prepare('SELECT * FROM loan_installments WHERE loan_id = ? ORDER BY installment_no ASC, payment_date ASC, id ASC');
    $stmt->execute([$loanId]);
    return $stmt->fetchAll();
}

function loan_summary(array $rows): array
{
    $sum = [
        'active' => 0, 'settled' => 0, 'principal' => 0.0, 'interest' => 0.0, 'repayment' => 0.0,
        'paid_count' => 0, 'remaining_count' => 0, 'amount_paid' => 0.0, 'outstanding' => 0.0,
        'monthly_commit' => 0.0, 'upcoming' => 0, 'overdue' => 0,
    ];
    $today = date('Y-m-d');
    $limit = date('Y-m-d', strtotime('+10 days'));
    foreach ($rows as $row) {
        $fig = $row['figures'];
        if ($row['status'] === 'settled') {
            $sum['settled']++;
        } else {
            $sum['active']++;
            $sum['outstanding'] += (float)$fig['outstanding'];
            $sum['monthly_commit'] += (float)$fig['installment'];
            $due = (string)$fig['next_due'];
            if ($due !== '' && $due < $today) {
                $sum['overdue']++;
            } elseif ($due !== '' && $due <= $limit) {
                $sum['upcoming']++;
            }
        }
        $sum['principal'] += (float)$fig['principal'];
        $sum['interest'] += (float)$fig['interest'];
        $sum['repayment'] += (float)$fig['repayment'];
        $sum['paid_count'] += (int)$fig['paid_count'];
        $sum['remaining_count'] += (int)$fig['remaining_count'];
        $sum['amount_paid'] += (float)$fig['amount_paid'];
    }
    return $sum;
}

function loan_alerts(): array
{
    loan_refresh_statuses();
    $loans = db()->query('SELECT * FROM loans ORDER BY next_due_date ASC, id ASC')->fetchAll();
    $today = date('Y-m-d');
    $limit = date('Y-m-d', strtotime('+10 days'));
    $alerts = [];
    foreach ($loans as $loan) {
        $payments = loan_payments((int)$loan['id']);
        $fig = loan_figures($loan, $payments);
        $kind = null;
        if ($loan['status'] === 'settled') {
            if (!empty($loan['updated_at']) && strtotime((string)$loan['updated_at']) >= strtotime('-14 days')) {
                $kind = 'completed';
            }
        } else {
            $due = (string)$fig['next_due'];
            if ($due === $today) {
                $kind = 'today';
            } elseif ($due !== '' && $due < $today) {
                $kind = 'overdue';
            } elseif ($due !== '' && $due <= $limit) {
                $kind = 'upcoming';
            }
        }
        if ($kind === null) {
            continue;
        }
        $alerts[] = [
            'kind' => $kind,
            'loan' => $loan,
            'figures' => $fig,
        ];
    }
    $order = ['overdue' => 0, 'today' => 1, 'upcoming' => 2, 'completed' => 3];
    usort($alerts, static fn($a, $b) => ($order[$a['kind']] <=> $order[$b['kind']]) ?: strcmp((string)$a['figures']['next_due'], (string)$b['figures']['next_due']));
    return $alerts;
}

function loan_collect_input(array $src, ?array $existing = null): array
{
    $principal = parse_money($src['principal_amount'] ?? 0);
    if ($principal <= 0) {
        throw new RuntimeException('Loan amount must be greater than zero.');
    }
    $freq = (string)($src['payment_frequency'] ?? 'monthly');
    if (!in_array($freq, ['monthly', 'weekly', 'quarterly', 'yearly', 'other'], true)) {
        $freq = 'monthly';
    }
    $provider = (string)($src['provider_type'] ?? 'bank');
    if (!in_array($provider, ['bank', 'institution', 'individual', 'other'], true)) {
        $provider = 'other';
    }
    $interestType = (string)($src['interest_type'] ?? 'fixed');
    if (!in_array($interestType, ['fixed', 'reducing'], true)) {
        $interestType = 'fixed';
    }
    $start = trim((string)($src['start_date'] ?? ''));
    if ($start === '') {
        throw new RuntimeException('Loan start date is required.');
    }
    $end = trim((string)($src['end_date'] ?? '')) ?: null;
    if ($end !== null && $end < $start) {
        throw new RuntimeException('Loan end date cannot be before the start date.');
    }
    $lender = trim((string)($src['lender'] ?? ''));
    if ($lender === '') {
        throw new RuntimeException('Loan provider is required.');
    }
    $code = strtoupper(trim((string)($src['loan_code'] ?? '')));
    if ($code === '') {
        $code = $existing['loan_code'] ?? generate_ref('LN');
    }
    $day = trim((string)($src['payment_day'] ?? ''));
    $paymentDay = $day === '' ? null : min(31, max(1, (int)$day));
    $term = trim((string)($src['term_count'] ?? ''));
    $draft = [
        'loan_code' => $code,
        'lender' => $lender,
        'provider_type' => $provider,
        'purpose' => trim((string)($src['purpose'] ?? '')) ?: 'General finance',
        'bus_id' => !empty($src['bus_id']) ? (int)$src['bus_id'] : null,
        'bank_account_id' => !empty($src['bank_account_id']) ? (int)$src['bank_account_id'] : null,
        'principal_amount' => $principal,
        'interest_rate' => round((float)($src['interest_rate'] ?? 0), 2),
        'interest_type' => $interestType,
        'start_date' => $start,
        'end_date' => $end,
        'payment_day' => $paymentDay,
        'installment_amount' => parse_money($src['installment_amount'] ?? 0),
        'term_count' => $term === '' ? null : max(1, (int)$term),
        'payment_frequency' => $freq,
        'notes' => trim((string)($src['notes'] ?? '')) ?: null,
        'opening_installments_paid' => max(0, (int)($src['opening_installments_paid'] ?? 0)),
        'opening_amount_paid' => parse_money($src['opening_amount_paid'] ?? 0),
    ];
    $fig = loan_figures($draft);
    if ($draft['installment_amount'] <= 0) {
        $draft['installment_amount'] = $fig['installment'];
    }
    if ($draft['term_count'] === null) {
        $draft['term_count'] = $fig['term'];
    }
    if ($draft['end_date'] === null) {
        $draft['end_date'] = $fig['final_date'] ?: null;
    }
    $postedRemaining = trim((string)($src['remaining_principal'] ?? ''));
    $draft['remaining_principal'] = $postedRemaining === '' ? $principal : min($principal, parse_money($postedRemaining));
    $draft['next_due_date'] = trim((string)($src['next_due_date'] ?? '')) ?: loan_first_due($start, $freq, $paymentDay);
    return $draft;
}

function loan_save(array $src, ?int $id = null): int
{
    loan_ensure_schema();
    $existing = null;
    if ($id) {
        $stmt = db()->prepare('SELECT * FROM loans WHERE id = ?');
        $stmt->execute([$id]);
        $existing = $stmt->fetch();
        if (!$existing) {
            throw new RuntimeException('Loan not found.');
        }
    }
    $data = loan_collect_input($src, $existing ?: null);
    $dup = db()->prepare('SELECT id FROM loans WHERE loan_code = ? AND id <> ?');
    $dup->execute([$data['loan_code'], $id ?? 0]);
    if ($dup->fetch()) {
        throw new RuntimeException('That loan reference number is already in use.');
    }
    if ($data['remaining_principal'] <= 0) {
        $status = 'settled';
    } elseif ($data['next_due_date'] < date('Y-m-d')) {
        $status = 'overdue';
    } else {
        $status = 'active';
    }
    $params = [
        $data['loan_code'], $data['lender'], $data['provider_type'], $data['purpose'], $data['bus_id'], $data['bank_account_id'],
        $data['principal_amount'], $data['interest_rate'], $data['interest_type'], $data['start_date'], $data['end_date'], $data['payment_day'],
        $data['installment_amount'], $data['term_count'], $data['payment_frequency'], $data['next_due_date'], $data['remaining_principal'],
        $data['opening_installments_paid'], $data['opening_amount_paid'], $status, $data['notes'],
    ];
    if ($id) {
        db()->prepare(
            'UPDATE loans SET loan_code=?, lender=?, provider_type=?, purpose=?, bus_id=?, bank_account_id=?,
             principal_amount=?, interest_rate=?, interest_type=?, start_date=?, end_date=?, payment_day=?,
             installment_amount=?, term_count=?, payment_frequency=?, next_due_date=?, remaining_principal=?,
             opening_installments_paid=?, opening_amount_paid=?, status=?, notes=? WHERE id=?'
        )->execute([...$params, $id]);
        audit_log('update_loan', 'loans', $id, ['code' => $existing['loan_code']], ['code' => $data['loan_code']]);
        return $id;
    }
    db()->prepare(
        'INSERT INTO loans (loan_code, lender, provider_type, purpose, bus_id, bank_account_id,
         principal_amount, interest_rate, interest_type, start_date, end_date, payment_day,
         installment_amount, term_count, payment_frequency, next_due_date, remaining_principal,
         opening_installments_paid, opening_amount_paid, status, notes, is_demo)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)'
    )->execute($params);
    $newId = (int)db()->lastInsertId();
    audit_log('create_loan', 'loans', $newId, null, ['code' => $data['loan_code'], 'principal' => $data['principal_amount']]);
    return $newId;
}

function loan_record_payment(array $src): void
{
    loan_ensure_schema();
    $loanId = (int)($src['loan_id'] ?? 0);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM loans WHERE id = ? FOR UPDATE');
        $stmt->execute([$loanId]);
        $loan = $stmt->fetch();
        if (!$loan) {
            throw new RuntimeException('Loan not found.');
        }
        if ($loan['status'] === 'settled' || (float)$loan['remaining_principal'] <= 0) {
            throw new RuntimeException('This loan is already settled.');
        }
        $payments = loan_payments($loanId);
        $fig = loan_figures($loan, $payments);
        $split = loan_next_split($loan, $fig);
        $principal = parse_money($src['principal_portion'] ?? $split['principal']);
        $interest = parse_money($src['interest_portion'] ?? $split['interest']);
        $total = round($principal + $interest, 2);
        if ($total <= 0) {
            throw new RuntimeException('Installment total must be greater than zero.');
        }
        if ($principal - (float)$loan['remaining_principal'] > 0.009) {
            throw new RuntimeException('Principal portion cannot exceed the outstanding principal.');
        }
        $nextNo = (int)($loan['opening_installments_paid'] ?? 0) + count($payments) + 1;
        $postedNo = (int)($src['installment_no'] ?? 0);
        $installmentNo = $postedNo > 0 ? $postedNo : $nextNo;
        $exists = $pdo->prepare('SELECT id FROM loan_installments WHERE loan_id = ? AND installment_no = ?');
        $exists->execute([$loanId, $installmentNo]);
        if ($exists->fetch()) {
            throw new RuntimeException('Installment number ' . $installmentNo . ' is already recorded for this loan.');
        }
        $date = trim((string)($src['payment_date'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $method = (string)($src['payment_method'] ?? 'bank');
        if (!in_array($method, ['cash', 'bank', 'cheque'], true)) {
            $method = 'bank';
        }
        $paidFrom = !empty($src['paid_from_account']) ? (int)$src['paid_from_account'] : null;
        if (in_array($method, ['bank', 'cheque'], true) && !$paidFrom) {
            throw new RuntimeException('Choose the bank account this installment was paid from.');
        }
        $receipt = null;
        if (!empty($_FILES['receipt']['name'])) {
            $receipt = handle_upload('receipt', 'loan-receipts', ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
        }
        $pdo->prepare(
            'INSERT INTO loan_installments
             (loan_id, installment_no, payment_date, total_paid, principal_portion, interest_portion, payment_method, bank_account_id, reference, receipt_path, notes, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $loanId, $installmentNo, $date, $total, $principal, $interest, $method, $paidFrom,
            trim((string)($src['reference'] ?? '')) ?: null, $receipt, trim((string)($src['notes'] ?? '')) ?: null,
            current_user()['id'] ?? null,
        ]);
        $instId = (int)$pdo->lastInsertId();
        $newRem = round(max(0, (float)$loan['remaining_principal'] - $principal), 2);
        $nextDue = loan_add_period((string)($loan['next_due_date'] ?: $date), (string)$loan['payment_frequency']);
        $newStatus = $newRem <= 0 ? 'settled' : ($nextDue < date('Y-m-d') ? 'overdue' : 'active');
        $pdo->prepare('UPDATE loans SET remaining_principal = ?, next_due_date = ?, status = ? WHERE id = ?')
            ->execute([$newRem, $newStatus === 'settled' ? null : $nextDue, $newStatus, $loanId]);

        if ($interest > 0) {
            $intCatId = (int)$pdo->query("SELECT id FROM expense_categories WHERE slug = 'loan-interest' LIMIT 1")->fetchColumn() ?: 9;
            $pdo->prepare(
                'INSERT INTO expenses (expense_ref, expense_date, category_id, bus_id, description, amount, payment_method, status, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            )->execute([
                generate_ref('INT'), $date, $intCatId, $loan['bus_id'],
                'Loan interest ' . $loan['loan_code'] . ' installment ' . $installmentNo,
                $interest, $method, 'approved', current_user()['id'] ?? null,
            ]);
        }
        $desc = 'Loan installment ' . $loan['loan_code'] . ' #' . $installmentNo;
        if ($method === 'cash') {
            FinanceModel::recordCashTx('cash_expense', 'out', $total, $date, $desc, $loan['bus_id'] ? (int)$loan['bus_id'] : null, 'loan_installments', $instId);
        } else {
            $pdo->prepare(
                'INSERT INTO bank_ledger_entries
                 (entry_ref, bank_account_id, entry_date, direction, amount, bus_id, source_module, source_id, cheque_no, description, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                'LN-' . $instId, $paidFrom, $date, 'out', $total,
                $loan['bus_id'] ? (int)$loan['bus_id'] : null,
                'loan_installments', $instId,
                $method === 'cheque' ? (trim((string)($src['reference'] ?? '')) ?: null) : null,
                mb_substr($desc, 0, 255),
                current_user()['id'] ?? null,
            ]);
        }
        $pdo->commit();
        audit_log('pay_loan_installment', 'loans', $loanId, null, [
            'installment_no' => $installmentNo,
            'principal' => $principal,
            'interest' => $interest,
            'method' => $method,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function loan_schedule(array $loan, array $payments, array $figures): array
{
    $paid = [];
    foreach ($payments as $payment) {
        if ($payment['installment_no'] !== null) {
            $paid[(int)$payment['installment_no']] = $payment;
        }
    }
    $balance = (float)$figures['principal'];
    $rows = [];
    $due = loan_first_due((string)$loan['start_date'], (string)$loan['payment_frequency'], isset($loan['payment_day']) ? (int)$loan['payment_day'] : null);
    $opening = (int)($loan['opening_installments_paid'] ?? 0);
    for ($i = 1; $i <= (int)$figures['term']; $i++) {
        $type = (string)($loan['interest_type'] ?? 'fixed');
        if ($type === 'reducing') {
            $interest = round($balance * (float)$figures['period_rate'], 2);
            $principal = round(min(max(0, (float)$figures['installment'] - $interest), $balance), 2);
        } else {
            $interest = (int)$figures['term'] > 0 ? round($figures['interest'] / $figures['term'], 2) : 0.0;
            $principal = round(min(max(0, (float)$figures['installment'] - $interest), $balance), 2);
        }
        if ($i === (int)$figures['term']) {
            $principal = round($balance, 2);
        }
        $isOpening = $i <= $opening;
        $payment = $paid[$i] ?? null;
        $rows[] = [
            'no' => $i,
            'due' => $due,
            'principal' => $principal,
            'interest' => $interest,
            'total' => round($principal + $interest, 2),
            'payment' => $payment,
            'state' => ($payment || $isOpening) ? 'paid' : ($due < date('Y-m-d') ? 'overdue' : 'pending'),
        ];
        $balance = round(max(0, $balance - $principal), 2);
        $due = loan_add_period($due, (string)$loan['payment_frequency']);
    }
    return $rows;
}
