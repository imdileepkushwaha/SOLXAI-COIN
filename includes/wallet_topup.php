<?php
/**
 * Topup Wallet fund requests (user Add Money → admin approve).
 */

require_once __DIR__ . '/wallet.php';
require_once __DIR__ . '/payment.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/usdt_wallet.php';

function wallet_topup_payment_modes(): array
{
    $enabled = usdt_enabled_networks();
    return $enabled ?: usdt_networks();
}

function wallet_topup_is_usdt_mode(string $mode): bool
{
    return usdt_network_from_label($mode) !== '';
}

function wallet_topup_credit_amount(array $req): float
{
    $usdt = (float) ($req['amount_usdt'] ?? 0);
    if ($usdt > 0) {
        return $usdt;
    }
    $amount = (float) ($req['amount'] ?? 0);
    if (wallet_topup_is_usdt_mode((string) ($req['payment_mode'] ?? ''))) {
        return $amount;
    }
    return inr_to_usdt($amount);
}

function wallet_topup_ensure_requests_table(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    wallet_ensure_schema($pdo);
    if (function_exists('app_ensure_wide_money_columns')) {
        app_ensure_wide_money_columns($pdo);
    }
    if (function_exists('crypto_ensure_schema')) {
        crypto_ensure_schema($pdo);
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS wallet_topup_requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                member_id INT NOT NULL,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                payment_mode VARCHAR(30) NOT NULL DEFAULT 'UPI',
                utr_reference VARCHAR(100) NOT NULL DEFAULT '',
                payment_proof VARCHAR(255) NULL,
                note TEXT NULL,
                status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                admin_note TEXT NULL,
                processed_by INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                processed_at DATETIME NULL,
                INDEX idx_wtr_member (member_id),
                INDEX idx_wtr_status (status),
                INDEX idx_wtr_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    $done = true;
}

/**
 * @return array{ok:bool,error:?string,path:?string}
 */
function wallet_topup_store_proof(array $file, int $memberId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Please upload payment proof image.', 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Proof upload failed. Please try again.', 'path' => null];
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Payment proof must be under 3MB.', 'path' => null];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG or WebP images are allowed.', 'path' => null];
    }
    if (@getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'Invalid image file.', 'path' => null];
    }

    $uploadDir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'wallet-topup';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return ['ok' => false, 'error' => 'Could not create upload folder.', 'path' => null];
    }

    $name = 'topup_m' . $memberId . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $dest = $uploadDir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Could not save payment proof.', 'path' => null];
    }

    return ['ok' => true, 'error' => null, 'path' => 'uploads/wallet-topup/' . $name];
}

function wallet_topup_proof_url(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    $path = str_replace('\\', '/', $path);
    if (str_starts_with($path, 'uploads/')) {
        return '../' . $path;
    }
    return $path;
}

/**
 * @return array{ok:bool,error:?string,id:?int}
 */
function wallet_topup_submit_request(
    PDO $pdo,
    int $memberId,
    float $amount,
    string $paymentMode,
    string $utr,
    ?string $proofPath,
    ?string $note = null
): array {
    if (!feature_enabled('feature_wallet_topup_enabled')) {
        return ['ok' => false, 'error' => 'Wallet topup is disabled for this client.', 'id' => null];
    }
    wallet_topup_ensure_requests_table($pdo);
    crypto_ensure_schema($pdo);

    $amount = function_exists('app_parse_money') ? app_parse_money($amount) : round((float) $amount, 2);
    $modes = wallet_topup_payment_modes();
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a valid amount.', 'id' => null];
    }
    $minDeposit = usdt_min_deposit();
    if ($amount + 0.00001 < $minDeposit) {
        return ['ok' => false, 'error' => 'Minimum deposit amount is ' . rtrim(rtrim(number_format($minDeposit, 2, '.', ''), '0'), '.') . ' USDT.', 'id' => null];
    }
    $hardMax = function_exists('app_money_request_max') ? app_money_request_max() : 0.0;
    if ($hardMax > 0 && $amount > $hardMax + 0.00001) {
        return ['ok' => false, 'error' => 'Amount is too large.', 'id' => null];
    }
    $network = usdt_network_from_label($paymentMode);
    if ($network === '' || !isset($modes[$network])) {
        return ['ok' => false, 'error' => 'Select a valid USDT network.', 'id' => null];
    }
    if (!company_usdt_wallet_active($pdo, $network)) {
        return ['ok' => false, 'error' => 'Select a USDT network that has an active company wallet.', 'id' => null];
    }
    $paymentMode = usdt_network_label($network);

    $utr = trim($utr);
    if ($utr === '') {
        return ['ok' => false, 'error' => 'Enter the USDT transaction hash.', 'id' => null];
    }
    if (!usdt_tx_hash_ok($utr, $network)) {
        return ['ok' => false, 'error' => $network === 'SOLANA' ? 'Enter a valid Solana transaction signature.' : 'Enter a valid BEP20 transaction hash.', 'id' => null];
    }
    if ($proofPath === null || $proofPath === '') {
        return ['ok' => false, 'error' => 'Upload the USDT transfer screenshot.', 'id' => null];
    }

    $uniq = payment_utr_assert_unique($pdo, $utr);
    if (!$uniq['ok']) {
        return ['ok' => false, 'error' => $uniq['error'], 'id' => null];
    }

    try {
        $usdt = round($amount, 2);
        $pdo->prepare("
            INSERT INTO wallet_topup_requests
                (member_id, amount, amount_usdt, usdt_rate, payment_mode, utr_reference, payment_proof, note, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ")->execute([
            $memberId,
            $usdt,
            $usdt,
            1,
            $paymentMode,
            $utr,
            $proofPath,
            $note !== null && $note !== '' ? $note : null,
        ]);
        $requestId = (int) $pdo->lastInsertId();
        require_once __DIR__ . '/member_mail.php';
        member_mail_deposit($pdo, $memberId, 'submitted', $usdt);
        return ['ok' => true, 'error' => null, 'id' => $requestId];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not submit request. Please try again.', 'id' => null];
    }
}

/**
 * @return list<array>
 */
function wallet_topup_member_requests(PDO $pdo, int $memberId, int $limit = 50): array
{
    wallet_topup_ensure_requests_table($pdo);
    $stmt = $pdo->prepare('SELECT * FROM wallet_topup_requests WHERE member_id = ? ORDER BY id DESC LIMIT ' . (int) $limit);
    $stmt->execute([$memberId]);
    return $stmt->fetchAll() ?: [];
}

function wallet_topup_pending_count(PDO $pdo): int
{
    wallet_topup_ensure_requests_table($pdo);
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM wallet_topup_requests WHERE status = 'pending'")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function wallet_topup_member_pending_sum(PDO $pdo, int $memberId): float
{
    wallet_topup_ensure_requests_table($pdo);
    try {
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN amount_usdt > 0 THEN amount_usdt ELSE amount END),0) FROM wallet_topup_requests WHERE member_id = ? AND status = 'pending'");
        $stmt->execute([$memberId]);
        return (float) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0.0;
    }
}

/**
 * @return array{ok:bool,message:string}
 */
function wallet_topup_approve_request(PDO $pdo, int $requestId, int $adminId, ?string $adminNote = null): array
{
    wallet_topup_ensure_requests_table($pdo);

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT * FROM wallet_topup_requests WHERE id = ? AND status = 'pending' FOR UPDATE");
        $stmt->execute([$requestId]);
        $req = $stmt->fetch();
        if (!$req) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Request not found or already processed.'];
        }

        $inrAmount = (float) $req['amount'];
        $amount = wallet_topup_credit_amount($req);
        $usdtDeposit = wallet_topup_is_usdt_mode((string) ($req['payment_mode'] ?? ''));
        $memberId = (int) $req['member_id'];
        $utr = trim((string) ($req['utr_reference'] ?? ''));
        $mode = (string) ($req['payment_mode'] ?? '');
        if ($mode !== 'Cash' && $utr !== '') {
            $uniq = payment_utr_assert_unique($pdo, $utr, [
                'exclude_source' => 'wallet_topup',
                'exclude_id' => $requestId,
            ]);
            if (!$uniq['ok']) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => $uniq['error'] ?: 'Duplicate transaction hash. Reject this request.'];
            }
        }
        $credit = wallet_credit(
            $pdo,
            $memberId,
            'topup',
            $amount,
            'topup_request',
            $requestId,
            $usdtDeposit
                ? ('Deposit #' . $requestId . ' approved · ' . strip_tags(currency($amount)))
                : ('Deposit #' . $requestId . ' approved · ' . inr_money($inrAmount) . ' → ' . strip_tags(currency($amount))),
            $adminId > 0 ? $adminId : null
        );
        if (!$credit['ok']) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => $credit['error'] ?: 'Could not credit Main Wallet.'];
        }

        $pdo->prepare("
            UPDATE wallet_topup_requests
            SET status = 'approved', admin_note = ?, processed_by = ?, processed_at = NOW()
            WHERE id = ? AND status = 'pending'
        ")->execute([$adminNote, $adminId > 0 ? $adminId : null, $requestId]);

        $pdo->commit();
        require_once __DIR__ . '/member_mail.php';
        member_mail_deposit($pdo, $memberId, 'approved', $amount);
        return ['ok' => true, 'message' => $usdtDeposit
            ? ('Approved. ' . strip_tags(currency($amount)) . ' credited to Main Wallet.')
            : ('Approved. ' . inr_money($inrAmount) . ' converted to ' . strip_tags(currency($amount)) . ' and credited to Main Wallet.')];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => 'Approval failed. Please try again.'];
    }
}

/**
 * @return array{ok:bool,message:string}
 */
function wallet_topup_reject_request(PDO $pdo, int $requestId, int $adminId, ?string $adminNote = null): array
{
    wallet_topup_ensure_requests_table($pdo);
    $note = ($adminNote !== null && trim($adminNote) !== '') ? trim($adminNote) : 'Rejected by admin';

    $upd = $pdo->prepare("
        UPDATE wallet_topup_requests
        SET status = 'rejected', admin_note = ?, processed_by = ?, processed_at = NOW()
        WHERE id = ? AND status = 'pending'
    ");
    $upd->execute([$note, $adminId > 0 ? $adminId : null, $requestId]);
    if ($upd->rowCount() < 1) {
        return ['ok' => false, 'message' => 'Request not found or already processed.'];
    }
    $reqStmt = $pdo->prepare('SELECT member_id, amount FROM wallet_topup_requests WHERE id = ? LIMIT 1');
    $reqStmt->execute([$requestId]);
    $req = $reqStmt->fetch();
    if ($req) {
        require_once __DIR__ . '/member_mail.php';
        member_mail_deposit($pdo, (int) $req['member_id'], 'rejected', (float) $req['amount'], $note);
    }
    return ['ok' => true, 'message' => 'Topup request rejected.'];
}

/**
 * Pay package amount from Topup Wallet and activate/upgrade a member (self or sponsored).
 * Payer is the logged-in sponsor/user whose topup wallet is debited.
 *
 * @return array{ok:bool,error:?string,package:?array,mode:?string}
 */
function wallet_topup_pay_and_activate(PDO $pdo, array $payer, array $target, int $packageId): array
{
    require_once __DIR__ . '/activation.php';

    if (!feature_enabled('feature_wallet_topup_enabled')) {
        return ['ok' => false, 'error' => 'Wallet topup activation is disabled for this client.', 'package' => null, 'mode' => null];
    }
    if (!feature_enabled('feature_package_enabled')) {
        return ['ok' => false, 'error' => 'Package activation is disabled for this client.', 'package' => null, 'mode' => null];
    }

    $payerId = (int) ($payer['id'] ?? 0);
    $targetId = (int) ($target['id'] ?? 0);
    if ($payerId <= 0 || $targetId <= 0) {
        return ['ok' => false, 'error' => 'Invalid member.', 'package' => null, 'mode' => null];
    }
    if (($payer['status'] ?? '') === 'blocked' || ($target['status'] ?? '') === 'blocked') {
        return ['ok' => false, 'error' => 'Account is blocked.', 'package' => null, 'mode' => null];
    }

    // Self OR direct sponsor may pay
    $isSelf = ($payerId === $targetId);
    $isSponsor = ((int) ($target['sponsor_id'] ?? 0) === $payerId);
    if (!$isSelf && !$isSponsor) {
        return ['ok' => false, 'error' => 'You can only activate yourself or members you sponsored.', 'package' => null, 'mode' => null];
    }

    $stmt = $pdo->prepare("SELECT * FROM packages WHERE id = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$packageId]);
    $pkg = $stmt->fetch();
    if (!$pkg) {
        return ['ok' => false, 'error' => 'Selected package is not available.', 'package' => null, 'mode' => null];
    }

    $isUpgrade = !empty($target['package_id']);
    $payAmount = (float) $pkg['amount'];
    $mode = 'activation';

    if (!$isUpgrade) {
        $joinError = activation_join_package_error($pdo, $packageId);
        if ($joinError !== null) {
            return ['ok' => false, 'error' => $joinError, 'package' => null, 'mode' => null];
        }
    }

    if ($isUpgrade) {
        if ($isSelf) {
            $fromPkg = activation_member_package($pdo, $target);
            if (!$fromPkg) {
                return ['ok' => false, 'error' => 'Current package not found.', 'package' => null, 'mode' => null];
            }
            if ((float) $pkg['amount'] <= (float) $fromPkg['amount'] + 0.009) {
                return ['ok' => false, 'error' => 'Select a higher package to upgrade.', 'package' => null, 'mode' => null];
            }
            $payAmount = activation_diff_amount($fromPkg, $pkg);
            $mode = 'upgrade';
        } else {
            return ['ok' => false, 'error' => 'This member is already activated.', 'package' => null, 'mode' => null];
        }
    }

    if ($payAmount <= 0) {
        return ['ok' => false, 'error' => 'Invalid payable amount.', 'package' => null, 'mode' => null];
    }

    $bal = wallet_balance($pdo, $payerId, 'topup');
    if ($bal + 0.00001 < $payAmount) {
        return [
            'ok' => false,
            'error' => 'Insufficient Main Wallet balance. Need ' . strip_tags(currency($payAmount)) . ', available ' . strip_tags(currency($bal)) . '.',
            'package' => null,
            'mode' => null,
        ];
    }

    $debitNote = ($mode === 'upgrade' ? 'Upgrade' : 'Activate') . ' ' . ($target['member_id'] ?? '') . ' via Main Wallet';
    $debit = wallet_debit($pdo, $payerId, 'topup', $payAmount, 'activation', $packageId, $debitNote);
    if (!$debit['ok']) {
        return ['ok' => false, 'error' => $debit['error'] ?: 'Could not debit Main Wallet.', 'package' => null, 'mode' => null];
    }

    try {
        if ($mode === 'upgrade') {
            $result = activation_apply_upgrade($pdo, $target, $packageId, null);
        } else {
            $result = activation_apply($pdo, $target, $packageId);
        }
    } catch (Throwable $e) {
        wallet_credit($pdo, $payerId, 'topup', $payAmount, 'activation_refund', $packageId, 'Refund: activation failed');
        return ['ok' => false, 'error' => 'Activation failed. Amount refunded to Main Wallet.', 'package' => null, 'mode' => null];
    }

    if (!$result['ok']) {
        wallet_credit(
            $pdo,
            $payerId,
            'topup',
            $payAmount,
            'activation_refund',
            $packageId,
            'Refund: ' . ($result['error'] ?? 'activation failed')
        );
        return ['ok' => false, 'error' => $result['error'] ?? 'Activation failed.', 'package' => null, 'mode' => null];
    }

    require_once __DIR__ . '/member_mail.php';
    $pkgName = (string) (($result['package']['name'] ?? $pkg['name'] ?? 'package'));
    member_mail_activation($pdo, $targetId, $mode === 'upgrade' ? 'upgraded' : 'activated', $pkgName);

    return [
        'ok' => true,
        'error' => null,
        'package' => $result['package'] ?? $pkg,
        'mode' => $mode,
    ];
}
