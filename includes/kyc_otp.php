<?php
/**
 * Optional KYC email / phone OTP. This is contact verification for KYC, not login 2FA.
 */

function kyc_otp_enabled(): bool
{
    return function_exists('feature_enabled')
        && feature_enabled('feature_kyc_enabled')
        && feature_enabled('feature_kyc_otp_enabled', false);
}

function kyc_otp_ensure(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS member_kyc_otp (
                id INT AUTO_INCREMENT PRIMARY KEY,
                member_id INT NOT NULL,
                channel ENUM('email','phone') NOT NULL,
                destination VARCHAR(190) NOT NULL,
                code_hash VARCHAR(255) NOT NULL,
                attempts INT NOT NULL DEFAULT 0,
                sent_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL,
                verified_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_member_channel (member_id, channel),
                KEY idx_kyc_otp_member (member_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore during setup
    }
    $done = true;
}

function kyc_otp_row(PDO $pdo, int $memberId, string $channel): ?array
{
    kyc_otp_ensure($pdo);
    $stmt = $pdo->prepare('SELECT * FROM member_kyc_otp WHERE member_id = ? AND channel = ? LIMIT 1');
    $stmt->execute([$memberId, $channel]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function kyc_otp_mask(string $channel, string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return 'Not on file';
    }
    if ($channel === 'email') {
        $parts = explode('@', $value, 2);
        $name = $parts[0];
        $domain = $parts[1] ?? '';
        $keep = max(1, min(2, strlen($name)));
        return substr($name, 0, $keep) . str_repeat('*', max(2, strlen($name) - $keep)) . ($domain !== '' ? '@' . $domain : '');
    }
    $digits = preg_replace('/\D+/', '', $value) ?? '';
    if (strlen($digits) < 4) {
        return '****';
    }
    return str_repeat('*', max(4, strlen($digits) - 4)) . substr($digits, -4);
}

function kyc_otp_destination(array $member, string $channel): string
{
    if ($channel === 'email') {
        return strtolower(trim((string) ($member['email'] ?? '')));
    }
    return preg_replace('/\D+/', '', (string) ($member['phone'] ?? '')) ?? '';
}

function kyc_otp_verified(PDO $pdo, int $memberId, string $channel, array $member): bool
{
    $dest = kyc_otp_destination($member, $channel);
    if ($dest === '') {
        return false;
    }
    $row = kyc_otp_row($pdo, $memberId, $channel);
    if (!$row || empty($row['verified_at'])) {
        return false;
    }
    return strcasecmp((string) $row['destination'], $dest) === 0;
}

function kyc_otp_ready(PDO $pdo, array $member): bool
{
    if (!kyc_otp_enabled()) {
        return true;
    }
    $id = (int) ($member['id'] ?? 0);
    return kyc_otp_verified($pdo, $id, 'email', $member)
        && kyc_otp_verified($pdo, $id, 'phone', $member);
}

function kyc_otp_status_label(PDO $pdo, array $member, string $channel): string
{
    return kyc_otp_verified($pdo, (int) $member['id'], $channel, $member) ? 'approved' : 'not_submitted';
}

/**
 * @return array{ok:bool,error?:string,preview?:string,wait?:int}
 */
function kyc_otp_send(PDO $pdo, array $member, string $channel): array
{
    if (!in_array($channel, ['email', 'phone'], true)) {
        return ['ok' => false, 'error' => 'Choose email or phone.'];
    }
    $memberId = (int) $member['id'];
    $dest = kyc_otp_destination($member, $channel);
    if ($channel === 'email' && ($dest === '' || !filter_var($dest, FILTER_VALIDATE_EMAIL))) {
        return ['ok' => false, 'error' => 'Add a valid email on your profile before verifying.'];
    }
    if ($channel === 'phone' && strlen($dest) < 10) {
        return ['ok' => false, 'error' => 'Add a valid phone number on your profile before verifying.'];
    }
    if (kyc_otp_verified($pdo, $memberId, $channel, $member)) {
        return ['ok' => false, 'error' => 'This contact is already verified.'];
    }

    $existing = kyc_otp_row($pdo, $memberId, $channel);
    if ($existing && !empty($existing['sent_at'])) {
        $wait = 60 - (time() - strtotime((string) $existing['sent_at']));
        if ($wait > 0) {
            return ['ok' => false, 'error' => 'Please wait ' . $wait . ' seconds before requesting another code.', 'wait' => $wait];
        }
    }

    $code = (string) random_int(100000, 999999);
    $hash = password_hash($code, PASSWORD_DEFAULT);
    kyc_otp_ensure($pdo);
    $pdo->prepare('
        INSERT INTO member_kyc_otp (member_id, channel, destination, code_hash, attempts, sent_at, expires_at, verified_at)
        VALUES (?, ?, ?, ?, 0, NOW(), DATE_ADD(NOW(), INTERVAL 10 MINUTE), NULL)
        ON DUPLICATE KEY UPDATE
            destination = VALUES(destination),
            code_hash = VALUES(code_hash),
            attempts = 0,
            sent_at = NOW(),
            expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE),
            verified_at = NULL
    ')->execute([$memberId, $channel, $dest, $hash]);

    require_once __DIR__ . '/messaging.php';
    $company = setting('company_name', 'Yuvan Crypto Trading');
    $text = $company . ' KYC code: ' . $code . '. Valid for 10 minutes.';
    $sent = false;
    $sendError = '';

    if ($channel === 'email') {
        $sent = messaging_send_email($dest, $company . ' KYC verification code', $text, (string) ($member['full_name'] ?? 'Member'));
        if (!$sent) {
            $sendError = 'Email could not be sent. Check SMTP / mail settings.';
        }
    } else {
        $phoneSend = messaging_send_phone($dest, $text);
        $sent = !empty($phoneSend['ok']);
        $sendError = (string) ($phoneSend['error'] ?? 'Phone OTP could not be sent. Enable SMS or WhatsApp API.');
    }

    $preview = '';
    if (!$sent && function_exists('request_from_loopback') && request_from_loopback()) {
        $preview = $code;
        $sent = true;
        $sendError = '';
    }

    if (!$sent) {
        return ['ok' => false, 'error' => $sendError !== '' ? $sendError : 'OTP could not be sent.'];
    }

    $out = ['ok' => true];
    if ($preview !== '') {
        $out['preview'] = $preview;
    }
    return $out;
}

/**
 * @return array{ok:bool,error?:string}
 */
function kyc_otp_verify(PDO $pdo, array $member, string $channel, string $code): array
{
    if (!in_array($channel, ['email', 'phone'], true)) {
        return ['ok' => false, 'error' => 'Choose email or phone.'];
    }
    $code = preg_replace('/\D+/', '', $code) ?? '';
    if (!preg_match('/^[0-9]{6}$/', $code)) {
        return ['ok' => false, 'error' => 'Enter the 6-digit code.'];
    }
    $memberId = (int) $member['id'];
    $dest = kyc_otp_destination($member, $channel);
    $row = kyc_otp_row($pdo, $memberId, $channel);
    if (!$row) {
        return ['ok' => false, 'error' => 'Send a code first.'];
    }
    if (strcasecmp((string) $row['destination'], $dest) !== 0) {
        return ['ok' => false, 'error' => 'Contact details changed. Send a new code.'];
    }
    if (strtotime((string) $row['expires_at']) < time()) {
        return ['ok' => false, 'error' => 'This code has expired. Send a new one.'];
    }
    if ((int) $row['attempts'] >= 5) {
        return ['ok' => false, 'error' => 'Too many wrong attempts. Send a new code.'];
    }
    if (!password_verify($code, (string) $row['code_hash'])) {
        $pdo->prepare('UPDATE member_kyc_otp SET attempts = attempts + 1 WHERE id = ?')->execute([(int) $row['id']]);
        return ['ok' => false, 'error' => 'Incorrect code. Try again.'];
    }
    $pdo->prepare('UPDATE member_kyc_otp SET verified_at = NOW(), attempts = 0 WHERE id = ?')->execute([(int) $row['id']]);
    return ['ok' => true];
}
