<?php
/**
 * JCC.LK - Non-Operating / Maintenance Expense Model
 *
 * Implements:
 *  - Idempotent offline-first sync via unique `client_tx_id`
 *  - Mandatory funding source routing (Bank Account, Previous Trip Revenue,
 *    Credit / Loan, Cheque, Cash in Hand)
 *  - Atomic synchronization across:
 *      maintenance_expenses, expenses, maintenance_records,
 *      cash_transactions, bank_ledger_entries, daily_operations (cash_remaining),
 *      supplier_payables, cheque_payments, audit_logs
 *  - Secure photo handling (multipart upload OR base64 data URI from IndexedDB)
 *  - Immutable audit accountability (Issued By, Authorized By, Terminal ID, Timestamp)
 */

declare(strict_types=1);

class MaintenanceExpenseModel
{
    public const CATEGORY_NAME = 'Non-Operating Day / Maintenance';
    public const CATEGORY_SLUG = 'non-operating-maintenance';

    public const SUB_CATEGORIES = [
        'Liner Replacement',
        'Servicing',
        'Spare Parts',
        'Repairs',
        'Brake & Suspension',
        'Engine & Gearbox',
        'Electrical & Battery',
        'Bodywork & Paint',
        'Tyres & Alignment',
        'Oil & Lubricants',
        'Other Maintenance',
    ];

    public const FUNDING_SOURCES = [
        'cash_in_hand'          => 'Cash in Hand',
        'bank_account'          => 'Bank Account',
        'previous_trip_revenue' => 'Previous Trip Revenue',
        'credit_loan'           => 'Credit / Loan',
        'cheque'                => 'Cheque',
    ];

    public const CHEQUE_STATUSES = [
        'issued'  => 'Issued',
        'cleared' => 'Cleared',
        'pending' => 'Pending',
    ];

    /**
     * Resolve the expense_categories ID for "Non-Operating Day / Maintenance".
     */
    public static function ensureCategoryId(): int
    {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT id FROM expense_categories WHERE slug = ? LIMIT 1');
        $stmt->execute([self::CATEGORY_SLUG]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }
        $ins = $pdo->prepare(
            'INSERT INTO expense_categories (name, slug, description, is_system)
             VALUES (?, ?, ?, 1)'
        );
        $ins->execute([
            self::CATEGORY_NAME,
            self::CATEGORY_SLUG,
            'Expenses incurred on non-operating days: liner replacements, spare parts, servicing, and repairs',
        ]);
        return (int)$pdo->lastInsertId();
    }

    /**
     * Whether Item Photo is configured as mandatory by an administrator.
     */
    public static function isItemPhotoRequired(): bool
    {
        return get_setting('maint_item_photo_required', '0') === '1';
    }

    /**
     * Save a photo from either $_FILES[$field] or a base64 data URI string.
     */
    public static function savePhoto(?string $fileField, ?string $base64Data, string $prefix): ?string
    {
        // 1. Standard multipart upload
        if ($fileField !== null && !empty($_FILES[$fileField]) && ($_FILES[$fileField]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            return handle_upload($fileField, 'maintenance', ['jpg', 'jpeg', 'png', 'webp', 'pdf'], 8 * 1024 * 1024);
        }

        // 2. Base64 data URI from offline-first IndexedDB sync queue
        if ($base64Data !== null && trim($base64Data) !== '') {
            if (!preg_match('#^data:(image/(jpeg|jpg|png|webp)|application/pdf);base64,(.+)$#si', trim($base64Data), $m)) {
                throw new RuntimeException("Invalid {$prefix} photo format.");
            }
            $mime = strtolower($m[1]);
            $ext = match ($mime) {
                'image/jpeg', 'image/jpg' => 'jpg',
                'image/png'               => 'png',
                'image/webp'              => 'webp',
                'application/pdf'         => 'pdf',
                default                   => 'jpg',
            };
            $raw = base64_decode($m[3], true);
            if ($raw === false || $raw === '') {
                throw new RuntimeException("Corrupted {$prefix} photo payload.");
            }
            if (strlen($raw) > 8 * 1024 * 1024) {
                throw new RuntimeException(ucfirst($prefix) . ' photo exceeds 8 MB limit.');
            }
            // Verify real MIME bytes via finfo
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->buffer($raw) ?: '';
            $allowed = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
            if (!in_array($detected, $allowed, true)) {
                throw new RuntimeException("Uploaded {$prefix} file content is not a valid image or PDF.");
            }

            $targetDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'maintenance';
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }
            $filename = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $dest = $targetDir . DIRECTORY_SEPARATOR . $filename;
            if (file_put_contents($dest, $raw) === false) {
                throw new RuntimeException("Failed to store {$prefix} photo on server.");
            }
            return 'uploads/maintenance/' . $filename;
        }

        return null;
    }

    /**
     * Live bank account balances (Opening + Deposits + Bank Ledger Net).
     *
     * @return list<array<string,mixed>>
     */
    public static function bankBalances(): array
    {
        $pdo = db();
        $rows = $pdo->query('SELECT * FROM bank_accounts WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
        foreach ($rows as &$r) {
            $id = (int)$r['id'];
            $depStmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM bank_deposits WHERE bank_account_id = ?');
            $depStmt->execute([$id]);
            $deposits = (float)$depStmt->fetchColumn();

            $ledStmt = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END),0) FROM bank_ledger_entries WHERE bank_account_id = ?");
            $ledStmt->execute([$id]);
            $ledgerNet = (float)$ledStmt->fetchColumn();

            $r['total_deposits'] = $deposits;
            $r['ledger_net'] = $ledgerNet;
            $r['current_balance'] = (float)$r['opening_balance'] + $deposits + $ledgerNet;
        }
        unset($r);
        return $rows;
    }

    /**
     * Recent daily operations eligible as "Previous Trip Revenue" source.
     *
     * @return list<array<string,mixed>>
     */
    public static function eligibleTrips(int $limit = 60): array
    {
        $stmt = db()->prepare(
            "SELECT o.id, o.operation_ref, o.operation_date, o.trip_number,
                    o.total_income, o.banked_amount, o.cash_remaining, o.status,
                    b.bus_code, b.registration_no
             FROM daily_operations o
             JOIN buses b ON b.id = o.bus_id
             WHERE o.status IN ('approved','submitted')
             ORDER BY o.operation_date DESC, o.id DESC
             LIMIT " . max(1, min(200, $limit))
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Fetch one maintenance expense with linked cheque, payable, bank, trip, and audit history.
     */
    public static function findById(int $id): ?array
    {
        $stmt = db()->prepare(
            'SELECT me.*, b.bus_code, b.registration_no AS bus_reg,
                    ba.bank_name, ba.account_number,
                    cp.cheque_number, cp.issue_date AS cheque_issue_date, cp.payee_name AS cheque_payee,
                    cp.bank_branch AS cheque_bank_branch, cp.cheque_status, cp.cheque_photo_path AS cheque_reg_photo,
                    sp.payable_ref, sp.paid_amount AS payable_paid, sp.balance_amount AS payable_balance, sp.status AS payable_status,
                    u.full_name AS created_by_name
             FROM maintenance_expenses me
             JOIN buses b ON b.id = me.bus_id
             LEFT JOIN bank_accounts ba ON ba.id = me.bank_account_id
             LEFT JOIN cheque_payments cp ON cp.id = me.cheque_id
             LEFT JOIN supplier_payables sp ON sp.id = me.payable_id
             LEFT JOIN users u ON u.id = me.created_by
             WHERE me.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Fetch one maintenance expense by client_tx_id (used for offline idempotency).
     */
    public static function findByClientTxId(string $clientTxId): ?array
    {
        $stmt = db()->prepare('SELECT id FROM maintenance_expenses WHERE client_tx_id = ? LIMIT 1');
        $stmt->execute([$clientTxId]);
        $id = $stmt->fetchColumn();
        return $id ? self::findById((int)$id) : null;
    }

    /**
     * Atomically save & synchronize a Non-Operating / Maintenance Expense across all accounting modules.
     *
     * @return array{ok:bool, duplicate:bool, expense:array<string,mixed>, message:string}
     */
    public static function syncExpense(array $data, array $user): array
    {
        $pdo = db();

        $clientTxId = trim((string)($data['client_tx_id'] ?? ''));
        if ($clientTxId === '') {
            $clientTxId = 'cli-' . bin2hex(random_bytes(16));
        }
        $clientTxId = substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', $clientTxId), 0, 80);

        // 1. DUPLICATE / IDEMPOTENCY CHECK
        $existing = self::findByClientTxId($clientTxId);
        if ($existing) {
            audit_log('duplicate_sync_ignored', 'maintenance_expenses', $existing['id'], null, [
                'client_tx_id' => $clientTxId,
                'expense_ref'  => $existing['expense_ref'],
            ]);
            return [
                'ok'        => true,
                'duplicate' => true,
                'expense'   => $existing,
                'message'   => "Already synchronized as {$existing['expense_ref']} (duplicate prevented).",
            ];
        }

        // 2. VALIDATE CORE MANDATORY FIELDS
        $busId = (int)($data['bus_id'] ?? 0);
        $bus = $busId > 0 ? BusModel::findBus($busId) : null;
        if (!$bus) {
            throw new RuntimeException('Please select a valid vehicle.');
        }

        $subCategory = trim((string)($data['sub_category'] ?? 'Repairs'));
        if ($subCategory === '') {
            $subCategory = 'Repairs';
        }
        $subCategory = mb_substr($subCategory, 0, 80);

        $amount = parse_money($data['amount'] ?? 0);
        if ($amount <= 0) {
            throw new RuntimeException('Expense amount must be greater than LKR 0.00.');
        }

        $expDate = trim((string)($data['expense_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expDate)) {
            throw new RuntimeException('Invalid expense date.');
        }
        $expTime = trim((string)($data['expense_time'] ?? date('H:i:s')));
        if (preg_match('/^\d{2}:\d{2}$/', $expTime)) {
            $expTime .= ':00';
        }
        if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $expTime)) {
            $expTime = date('H:i:s');
        }

        $fundingSource = trim((string)($data['funding_source'] ?? ''));
        if (!array_key_exists($fundingSource, self::FUNDING_SOURCES)) {
            throw new RuntimeException('Funding source selection is mandatory.');
        }

        $supplier = mb_substr(trim((string)($data['supplier_payee'] ?? '')), 0, 150);
        $description = trim((string)($data['description'] ?? ''));
        $dueDate = trim((string)($data['due_date'] ?? ''));
        if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
            $dueDate = '';
        }

        // 3. CONDITIONAL FUNDING SOURCE VALIDATION
        $bankAccountId = !empty($data['bank_account_id']) ? (int)$data['bank_account_id'] : null;
        $linkedOpId = !empty($data['linked_operation_id']) ? (int)$data['linked_operation_id'] : null;
        $linkedTripLabel = null;

        if ($fundingSource === 'bank_account') {
            if (!$bankAccountId) {
                throw new RuntimeException('Please select a Bank Account for bank-funded expenses.');
            }
            $baChk = $pdo->prepare('SELECT id FROM bank_accounts WHERE id = ? AND is_active = 1 LIMIT 1');
            $baChk->execute([$bankAccountId]);
            if (!$baChk->fetch()) {
                throw new RuntimeException('Selected bank account does not exist or is inactive.');
            }
        }

        if ($fundingSource === 'previous_trip_revenue') {
            if (!$linkedOpId) {
                throw new RuntimeException('Please select the Previous Trip / Cash Drawer Batch to link this expense.');
            }
            $opChk = $pdo->prepare('SELECT id, operation_ref, operation_date, trip_number FROM daily_operations WHERE id = ? LIMIT 1');
            $opChk->execute([$linkedOpId]);
            $opRow = $opChk->fetch();
            if (!$opRow) {
                throw new RuntimeException('Selected previous trip record was not found.');
            }
            $linkedTripLabel = $opRow['operation_ref'] . ' (' . $opRow['operation_date'] . ' · ' . $opRow['trip_number'] . ')';
        }

        if ($fundingSource === 'credit_loan' && $supplier === '') {
            throw new RuntimeException('Supplier / Lender Name is required for Credit / Loan expenses.');
        }

        $chequeNo = '';
        $chequeDate = '';
        $chequePayee = '';
        $chequeBankBranch = '';
        $chequeStatus = 'issued';

        if ($fundingSource === 'cheque') {
            $chequeNo = mb_substr(trim((string)($data['cheque_number'] ?? '')), 0, 60);
            $chequeDate = trim((string)($data['cheque_issue_date'] ?? ''));
            $chequePayee = mb_substr(trim((string)($data['cheque_payee'] ?? $supplier)), 0, 150);
            $chequeBankBranch = mb_substr(trim((string)($data['cheque_bank_branch'] ?? '')), 0, 180);
            $chequeStatus = strtolower(trim((string)($data['cheque_status'] ?? 'issued')));

            if ($chequeNo === '') {
                throw new RuntimeException('Cheque Number is mandatory when Cheque is selected.');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $chequeDate)) {
                throw new RuntimeException('Valid Cheque Issue Date is mandatory.');
            }
            if ($chequePayee === '') {
                throw new RuntimeException('Payee / Given To is mandatory for Cheque payments.');
            }
            if ($chequeBankBranch === '') {
                throw new RuntimeException('Bank / Branch is mandatory for Cheque payments.');
            }
            if (!array_key_exists($chequeStatus, self::CHEQUE_STATUSES)) {
                $chequeStatus = 'issued';
            }
            if ($supplier === '') {
                $supplier = $chequePayee;
            }
        }

        // 4. PROCESS PHOTO ATTACHMENTS (secure server storage)
        $itemPhotoPath = self::savePhoto('item_photo', $data['item_photo_b64'] ?? null, 'item');
        $billPhotoPath = self::savePhoto('bill_photo', $data['bill_photo_b64'] ?? null, 'bill');
        $chequePhotoPath = self::savePhoto('cheque_photo', $data['cheque_photo_b64'] ?? null, 'cheque');

        if (self::isItemPhotoRequired() && !$itemPhotoPath) {
            throw new RuntimeException('Item / Spare Part photo is currently configured as MANDATORY by Admin.');
        }
        if ($fundingSource === 'cheque' && !$chequePhotoPath) {
            throw new RuntimeException('Cheque Photo upload is MANDATORY when Cheque is selected as the funding source.');
        }

        // 5. IMMUTABLE AUDIT ACCOUNTABILITY (server-enforced, never editable by ordinary users)
        $issuedBy = get_setting('maint_issued_by_default', 'Jayathissa Lanka Enterprises (Pvt) Ltd.');
        $authorizedBy = get_setting('maint_authorized_by_default', 'N.A.P.C.M. Jayathissa');
        $terminalId = mb_substr(preg_replace('/[^a-zA-Z0-9_\-:.]/', '', trim((string)($data['terminal_id'] ?? ''))), 0, 80);
        if ($terminalId === '') {
            $terminalId = 'JCC-WEB-' . strtoupper(substr(md5((string)($_SERVER['REMOTE_ADDR'] ?? '0')), 0, 6));
        }

        $expRef = trim((string)($data['expense_ref'] ?? ''));
        if ($expRef === '' || strlen($expRef) > 40) {
            $expRef = generate_ref('NME');
        }
        // Guarantee unique expense_ref
        $refChk = $pdo->prepare('SELECT COUNT(*) FROM maintenance_expenses WHERE expense_ref = ?');
        $refChk->execute([$expRef]);
        if ((int)$refChk->fetchColumn() > 0) {
            $expRef = generate_ref('NME');
        }

        $fullDesc = trim(self::CATEGORY_NAME . ' — ' . $subCategory . ($description !== '' ? ': ' . $description : '') . ' [' . $bus['registration_no'] . ']');
        $catId = self::ensureCategoryId();
        $userId = isset($user['id']) ? (int)$user['id'] : null;
        $nowSql = date('Y-m-d H:i:s');

        $expPaymentMethod = match ($fundingSource) {
            'bank_account'          => 'bank',
            'cheque'                => 'cheque',
            'credit_loan'           => 'bank',
            'cash_in_hand'          => 'cash',
            'previous_trip_revenue' => 'cash',
        };

        // 6. ATOMIC MULTI-MODULE SYNCHRONIZATION TRANSACTION
        $vendorTypeGuess = match (true) {
            str_contains(strtolower($subCategory), 'oil') || str_contains(strtolower($subCategory), 'lubricant') => 'oil_kade',
            str_contains(strtolower($subCategory), 'battery') || str_contains(strtolower($subCategory), 'electrical') => 'battery_shop',
            str_contains(strtolower($subCategory), 'spare') || str_contains(strtolower($subCategory), 'liner') => 'spare_parts',
            str_contains(strtolower($subCategory), 'fuel') => 'fuel_station',
            str_contains(strtolower($subCategory), 'servicing') || str_contains(strtolower($subCategory), 'repair') => 'garage',
            default => 'other',
        };
        $vendorId = !empty($data['vendor_id'])
            ? (int)$data['vendor_id']
            : ($supplier !== '' ? VendorModel::findOrCreateByName($supplier, $vendorTypeGuess, $userId) : null);

        $pdo->beginTransaction();
        try {
            // (A) Master maintenance_expenses record
            $ins = $pdo->prepare(
                'INSERT INTO maintenance_expenses
                 (client_tx_id, expense_ref, bus_id, vendor_id, vehicle_reg, expense_category, sub_category,
                  description, supplier_payee, amount, expense_date, expense_time, funding_source,
                  bank_account_id, linked_operation_id, linked_trip_label, due_date,
                  item_photo_path, bill_photo_path, cheque_photo_path,
                  sync_status, sync_attempts, synced_at,
                  issued_by, authorized_by, terminal_id, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $ins->execute([
                $clientTxId, $expRef, $busId, $vendorId, (string)$bus['registration_no'],
                self::CATEGORY_NAME, $subCategory,
                $description !== '' ? $description : null, $supplier !== '' ? $supplier : null,
                $amount, $expDate, $expTime, $fundingSource,
                $bankAccountId, $linkedOpId, $linkedTripLabel, $dueDate !== '' ? $dueDate : null,
                $itemPhotoPath, $billPhotoPath, $chequePhotoPath,
                'synced', max(1, (int)($data['sync_attempts'] ?? 1)), $nowSql,
                $issuedBy, $authorizedBy, $terminalId, $userId,
            ]);
            $meId = (int)$pdo->lastInsertId();

            // (B) Fleet Expense Log (`expenses`)
            $expLogStmt = $pdo->prepare(
                'INSERT INTO expenses
                 (expense_ref, expense_date, category_id, bus_id, operation_id, description, amount, payment_method, vendor, receipt_path, status, created_by, approved_by, is_demo)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,0)'
            );
            $expLogStmt->execute([
                $expRef, $expDate, $catId, $busId,
                $fundingSource === 'previous_trip_revenue' ? $linkedOpId : null,
                mb_substr($fullDesc, 0, 255), $amount, $expPaymentMethod,
                $supplier !== '' ? $supplier : null,
                $billPhotoPath ?: ($itemPhotoPath ?: $chequePhotoPath),
                'approved', $userId, $userId,
            ]);
            $cloudExpenseId = (int)$pdo->lastInsertId();

            // (C) Vehicle Maintenance History (`maintenance_records`)
            $mrStmt = $pdo->prepare(
                'INSERT INTO maintenance_records
                 (bus_id, repair_date, repair_type, description, garage_name, cost, invoice_no, invoice_path, status, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?)'
            );
            $mrStmt->execute([
                $busId, $expDate, 'Non-Op: ' . $subCategory,
                $description !== '' ? $description : ($subCategory . ' (' . self::FUNDING_SOURCES[$fundingSource] . ')'),
                $supplier !== '' ? $supplier : null, $amount, $expRef,
                $billPhotoPath ?: $itemPhotoPath, 'completed', $userId,
            ]);
            $maintRecordId = (int)$pdo->lastInsertId();

            $cashTxId = null;
            $bankLedgerId = null;
            $payableId = null;
            $chequeId = null;

            // (D) Funding-source-specific accounting ledger entries
            if ($fundingSource === 'cash_in_hand' || $fundingSource === 'previous_trip_revenue') {
                $cashDesc = $fundingSource === 'previous_trip_revenue'
                    ? "Non-Op Maint. $expRef ({$bus['bus_code']}) from Trip $linkedTripLabel"
                    : "Non-Op Maint. $expRef ({$bus['bus_code']}): $subCategory";
                FinanceModel::recordCashTx(
                    'cash_expense', 'out', $amount, $expDate,
                    mb_substr($cashDesc, 0, 255), $busId, 'maintenance_expenses', $meId
                );
                $cidStmt = $pdo->prepare("SELECT id FROM cash_transactions WHERE source_module='maintenance_expenses' AND source_id=? LIMIT 1");
                $cidStmt->execute([$meId]);
                $fetchedCid = $cidStmt->fetchColumn();
                $cashTxId = $fetchedCid ? (int)$fetchedCid : null;

                if ($fundingSource === 'previous_trip_revenue' && $linkedOpId) {
                    // Deduct from the linked trip's cash_remaining for accurate Trip Revenue Reconciliation
                    // (NEVER alters total_income!)
                    $pdo->prepare(
                        'UPDATE daily_operations
                         SET cash_remaining = cash_remaining - ?,
                             notes = CONCAT(COALESCE(notes, ""), IF(COALESCE(notes, "")="", "", "\n"), ?)
                         WHERE id = ?'
                    )->execute([
                        $amount,
                        "[Reconciled $expDate] Non-Op Maint. $expRef: LKR " . number_format($amount, 2) . " ($subCategory)",
                        $linkedOpId,
                    ]);
                }
            }

            if ($fundingSource === 'bank_account' && $bankAccountId) {
                $bankRef = 'BNK-' . $expRef;
                $bStmt = $pdo->prepare(
                    'INSERT INTO bank_ledger_entries
                     (entry_ref, bank_account_id, entry_date, direction, amount, bus_id, source_module, source_id, description, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?)'
                );
                $bStmt->execute([
                    $bankRef, $bankAccountId, $expDate, 'out', $amount, $busId,
                    'maintenance_expenses', $meId,
                    mb_substr("Non-Op Maint. $expRef ({$bus['bus_code']}): $subCategory", 0, 255),
                    $userId,
                ]);
                $bankLedgerId = (int)$pdo->lastInsertId();
            }

            if ($fundingSource === 'credit_loan') {
                $payRef = 'PAY-' . $expRef;
                $pStmt = $pdo->prepare(
                    'INSERT INTO supplier_payables
                     (payable_ref, supplier_name, bus_id, vendor_id, source_module, source_id, original_amount, paid_amount, balance_amount, due_date, status, notes, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
                );
                $pStmt->execute([
                    $payRef, $supplier, $busId, $vendorId, 'maintenance_expenses', $meId,
                    $amount, 0.00, $amount, $dueDate !== '' ? $dueDate : null,
                    'open', mb_substr("$subCategory ({$bus['registration_no']}) - $description", 0, 255),
                    $userId,
                ]);
                $payableId = (int)$pdo->lastInsertId();
            }

            if ($fundingSource === 'cheque') {
                $cStmt = $pdo->prepare(
                    'INSERT INTO cheque_payments
                     (cheque_number, issue_date, payee_name, bank_branch, bank_account_id, amount, cheque_status, cheque_photo_path, bus_id, vendor_id, source_module, source_id, cleared_at, notes, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                );
                $cStmt->execute([
                    $chequeNo, $chequeDate, $chequePayee, $chequeBankBranch,
                    $bankAccountId, $amount, $chequeStatus, (string)$chequePhotoPath,
                    $busId, $vendorId, 'maintenance_expenses', $meId,
                    $chequeStatus === 'cleared' ? $nowSql : null,
                    mb_substr("Non-Op Maint. $expRef ({$bus['bus_code']}): $subCategory", 0, 255),
                    $userId,
                ]);
                $chequeId = (int)$pdo->lastInsertId();

                // If cheque is already cleared AND a company bank account is linked, reflect outflow in bank ledger
                if ($chequeStatus === 'cleared' && $bankAccountId) {
                    $bStmt = $pdo->prepare(
                        'INSERT INTO bank_ledger_entries
                         (entry_ref, bank_account_id, entry_date, direction, amount, bus_id, source_module, source_id, cheque_no, description, created_by)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)'
                    );
                    $bStmt->execute([
                        'BNK-' . $expRef, $bankAccountId, $expDate, 'out', $amount, $busId,
                        'cheque_payments', $chequeId, $chequeNo,
                        mb_substr("Cleared Cheque #$chequeNo ($chequePayee) - $expRef", 0, 255),
                        $userId,
                    ]);
                    $bankLedgerId = (int)$pdo->lastInsertId();
                }
            }

            // (E) Write back accounting cross-references
            $pdo->prepare(
                'UPDATE maintenance_expenses
                 SET cloud_expense_id = ?, maintenance_record_id = ?, cash_tx_id = ?,
                     bank_ledger_id = ?, payable_id = ?, cheque_id = ?
                 WHERE id = ?'
            )->execute([$cloudExpenseId, $maintRecordId, $cashTxId, $bankLedgerId, $payableId, $chequeId, $meId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // (F) Audit trail
        audit_log('create_and_sync', 'maintenance_expenses', $meId, null, [
            'expense_ref'    => $expRef,
            'client_tx_id'   => $clientTxId,
            'vehicle_reg'    => $bus['registration_no'],
            'sub_category'   => $subCategory,
            'amount'         => $amount,
            'funding_source' => $fundingSource,
            'issued_by'      => $issuedBy,
            'authorized_by'  => $authorizedBy,
            'terminal_id'    => $terminalId,
            'cheque_number'  => $chequeNo ?: null,
            'linked_trip'    => $linkedTripLabel,
        ]);

        $saved = self::findById($meId) ?? [];
        return [
            'ok'        => true,
            'duplicate' => false,
            'expense'   => $saved,
            'message'   => "Expense $expRef saved & synchronized across all accounting ledgers.",
        ];
    }

    /**
     * Update Cheque Status and keep bank_ledger_entries synchronized.
     */
    public static function updateChequeStatus(int $chequeId, string $newStatus, ?int $bankAccountId, array $user): array
    {
        if (!array_key_exists($newStatus, self::CHEQUE_STATUSES)) {
            throw new RuntimeException('Invalid cheque status.');
        }
        $pdo = db();
        $stmt = $pdo->prepare('SELECT * FROM cheque_payments WHERE id = ? LIMIT 1');
        $stmt->execute([$chequeId]);
        $cp = $stmt->fetch();
        if (!$cp) {
            throw new RuntimeException('Cheque record not found.');
        }
        $oldStatus = $cp['cheque_status'];
        $targetBankId = $bankAccountId ?: ($cp['bank_account_id'] ? (int)$cp['bank_account_id'] : null);

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE cheque_payments SET cheque_status = ?, bank_account_id = ?, cleared_at = ? WHERE id = ?'
            )->execute([
                $newStatus, $targetBankId,
                $newStatus === 'cleared' ? date('Y-m-d H:i:s') : null,
                $chequeId,
            ]);

            if ($newStatus === 'cleared' && $targetBankId) {
                $chk = $pdo->prepare("SELECT id FROM bank_ledger_entries WHERE source_module='cheque_payments' AND source_id=? AND direction='out' LIMIT 1");
                $chk->execute([$chequeId]);
                $existingLed = $chk->fetchColumn();
                if (!$existingLed) {
                    $bRef = 'CHQ-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
                    $pdo->prepare(
                        'INSERT INTO bank_ledger_entries
                         (entry_ref, bank_account_id, entry_date, direction, amount, bus_id, source_module, source_id, cheque_no, description, created_by)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?)'
                    )->execute([
                        $bRef, $targetBankId, date('Y-m-d'), 'out', (float)$cp['amount'],
                        $cp['bus_id'] ? (int)$cp['bus_id'] : null, 'cheque_payments', $chequeId,
                        $cp['cheque_number'],
                        mb_substr("Cleared Cheque #{$cp['cheque_number']} ({$cp['payee_name']})", 0, 255),
                        $user['id'] ?? null,
                    ]);
                    $ledId = (int)$pdo->lastInsertId();
                    if ($cp['source_module'] === 'maintenance_expenses') {
                        $pdo->prepare('UPDATE maintenance_expenses SET bank_ledger_id = ? WHERE id = ?')->execute([$ledId, (int)$cp['source_id']]);
                    }
                }
            } elseif ($newStatus !== 'cleared') {
                // Reverse bank ledger outflow if reverted from cleared to pending/issued
                $pdo->prepare("DELETE FROM bank_ledger_entries WHERE source_module='cheque_payments' AND source_id=?")->execute([$chequeId]);
                if ($cp['source_module'] === 'maintenance_expenses') {
                    $pdo->prepare('UPDATE maintenance_expenses SET bank_ledger_id = NULL WHERE id = ?')->execute([(int)$cp['source_id']]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        audit_log('update_cheque_status', 'cheque_payments', $chequeId, ['status' => $oldStatus], ['status' => $newStatus, 'bank_account_id' => $targetBankId]);
        return ['ok' => true, 'cheque_id' => $chequeId, 'status' => $newStatus];
    }

    /**
     * Record a partial or full payment against a Supplier Credit / Payable.
     */
    public static function recordPayablePayment(int $payableId, float $payAmount, string $method, ?int $bankAccountId, string $payDate, array $user): array
    {
        if ($payAmount <= 0) {
            throw new RuntimeException('Payment amount must be greater than zero.');
        }
        $pdo = db();
        $stmt = $pdo->prepare('SELECT * FROM supplier_payables WHERE id = ? LIMIT 1');
        $stmt->execute([$payableId]);
        $sp = $stmt->fetch();
        if (!$sp) {
            throw new RuntimeException('Supplier payable record not found.');
        }
        $bal = (float)$sp['balance_amount'];
        if ($payAmount > $bal + 0.01) {
            throw new RuntimeException('Payment exceeds remaining balance (LKR ' . number_format($bal, 2) . ').');
        }
        $newPaid = round((float)$sp['paid_amount'] + $payAmount, 2);
        $newBal = max(0.0, round((float)$sp['original_amount'] - $newPaid, 2));
        $newStatus = $newBal <= 0.009 ? 'settled' : 'partial';

        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE supplier_payables SET paid_amount = ?, balance_amount = ?, status = ? WHERE id = ?')
                ->execute([$newPaid, $newBal, $newStatus, $payableId]);

            if ($method === 'cash') {
                FinanceModel::recordCashTx(
                    'cash_expense', 'out', $payAmount, $payDate,
                    "Supplier Payable Settlement {$sp['payable_ref']} ({$sp['supplier_name']})",
                    $sp['bus_id'] ? (int)$sp['bus_id'] : null,
                    'supplier_payables_pmt', (int)round(microtime(true) * 100) % 2000000000
                );
            } elseif ($method === 'bank' && $bankAccountId) {
                $bRef = 'SPL-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
                $pdo->prepare(
                    'INSERT INTO bank_ledger_entries
                     (entry_ref, bank_account_id, entry_date, direction, amount, bus_id, source_module, source_id, description, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $bRef, $bankAccountId, $payDate, 'out', $payAmount,
                    $sp['bus_id'] ? (int)$sp['bus_id'] : null,
                    'supplier_payables_pmt', (int)round(microtime(true) * 100) % 2000000000,
                    mb_substr("Supplier Settlement {$sp['payable_ref']} ({$sp['supplier_name']})", 0, 255),
                    $user['id'] ?? null,
                ]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        audit_log('settle_supplier_payable', 'supplier_payables', $payableId, ['balance' => $bal], [
            'paid' => $payAmount, 'new_balance' => $newBal, 'status' => $newStatus, 'method' => $method,
        ]);
        return ['ok' => true, 'payable_id' => $payableId, 'new_balance' => $newBal, 'status' => $newStatus];
    }

    /**
     * Filterable report query supporting all 7 requested filter dimensions.
     *
     * @return list<array<string,mixed>>
     */
    public static function filteredExpenses(array $filters = []): array
    {
        $sql = 'SELECT me.*, b.bus_code, b.registration_no AS bus_reg,
                       ba.bank_name, ba.account_number,
                       cp.cheque_number, cp.issue_date AS cheque_issue_date, cp.payee_name AS cheque_payee,
                       cp.bank_branch AS cheque_bank_branch, cp.cheque_status,
                       sp.payable_ref, sp.paid_amount AS payable_paid, sp.balance_amount AS payable_balance, sp.status AS payable_status,
                       u.full_name AS created_by_name
                FROM maintenance_expenses me
                JOIN buses b ON b.id = me.bus_id
                LEFT JOIN bank_accounts ba ON ba.id = me.bank_account_id
                LEFT JOIN cheque_payments cp ON cp.id = me.cheque_id
                LEFT JOIN supplier_payables sp ON sp.id = me.payable_id
                LEFT JOIN users u ON u.id = me.created_by
                WHERE 1=1';
        $params = [];

        if (!empty($filters['bus_id'])) {
            $sql .= ' AND me.bus_id = ?';
            $params[] = (int)$filters['bus_id'];
        }
        if (!empty($filters['sub_category'])) {
            $sql .= ' AND me.sub_category = ?';
            $params[] = trim((string)$filters['sub_category']);
        }
        if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_from'])) {
            $sql .= ' AND me.expense_date >= ?';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_to'])) {
            $sql .= ' AND me.expense_date <= ?';
            $params[] = $filters['date_to'];
        }
        if (!empty($filters['funding_source']) && array_key_exists((string)$filters['funding_source'], self::FUNDING_SOURCES)) {
            $sql .= ' AND me.funding_source = ?';
            $params[] = $filters['funding_source'];
        }
        if (!empty($filters['supplier'])) {
            $sql .= ' AND (me.supplier_payee LIKE ? OR cp.payee_name LIKE ?)';
            $like = '%' . trim((string)$filters['supplier']) . '%';
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($filters['cheque_status']) && array_key_exists((string)$filters['cheque_status'], self::CHEQUE_STATUSES)) {
            $sql .= ' AND cp.cheque_status = ?';
            $params[] = $filters['cheque_status'];
        }
        if (!empty($filters['sync_status']) && in_array((string)$filters['sync_status'], ['synced', 'pending', 'failed'], true)) {
            $sql .= ' AND me.sync_status = ?';
            $params[] = $filters['sync_status'];
        }

        $sql .= ' ORDER BY me.expense_date DESC, me.expense_time DESC, me.id DESC';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
