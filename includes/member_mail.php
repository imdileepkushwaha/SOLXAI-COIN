<?php
/**
 * Member email notices. Sends only when SMTP is enabled and configured.
 * Failures never interrupt the member or admin action.
 */

require_once __DIR__ . '/messaging.php';

function member_mail_base_url(): string
{
    if (function_exists('app_trusted_url')) {
        $base = app_trusted_url();
        if ($base !== '') {
            return $base;
        }
    }
    return defined('APP_URL') ? rtrim((string) APP_URL, '/') : '';
}

function member_mail_login_url(): string
{
    $base = member_mail_base_url();
    return $base !== '' ? $base . clean_app_path('/user/login.php') : '';
}

/** @return array<string,mixed>|null */
function member_mail_member(PDO $pdo, int $memberId): ?array
{
    if ($memberId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, member_id, username, email, full_name, status FROM members WHERE id = ? LIMIT 1');
    $stmt->execute([$memberId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function member_mail_notify(PDO $pdo, int $memberId, string $subject, string $body): bool
{
    try {
        if (!messaging_smtp_ready()) {
            return false;
        }
        $member = member_mail_member($pdo, $memberId);
        if (!$member) {
            return false;
        }
        $email = trim((string) ($member['email'] ?? ''));
        $name = trim((string) ($member['full_name'] ?? 'Member')) ?: 'Member';
        return member_mail_send_address($email, $name, $subject, $body);
    } catch (Throwable $e) {
        return false;
    }
}

function member_mail_send_address(string $email, string $name, string $subject, string $body): bool
{
    try {
        if (!messaging_smtp_ready()) {
            return false;
        }
        $company = setting('company_name', 'Yuvan Crypto Trading');
        $name = trim($name) !== '' ? trim($name) : 'Member';
        return messaging_send_email($email, $company . ' — ' . $subject, $body, $name);
    } catch (Throwable $e) {
        return false;
    }
}

function member_mail_welcome(PDO $pdo, int $memberId, string $plainPassword = ''): bool
{
    $member = member_mail_member($pdo, $memberId);
    if (!$member) {
        return false;
    }
    $lines = [
        'Thank you for joining ' . setting('company_name', 'Yuvan Crypto Trading') . '.',
        '',
        'Your member account is ready.',
        'Member ID: ' . (string) ($member['member_id'] ?? ''),
        'Username: ' . (string) ($member['username'] ?? ''),
    ];
    if ($plainPassword !== '') {
        $lines[] = 'Password: ' . $plainPassword;
        $lines[] = 'Please change this password after your first login.';
    }
    $login = member_mail_login_url();
    if ($login !== '') {
        $lines[] = '';
        $lines[] = 'Sign in: ' . $login;
    }
    $lines[] = '';
    $lines[] = 'Activate your trading plan from the member panel after you add USDT to your Main Wallet.';
    return member_mail_notify($pdo, $memberId, 'Thank you for registering', implode("\n", $lines));
}

function member_mail_password_changed(PDO $pdo, int $memberId): bool
{
    return member_mail_notify(
        $pdo,
        $memberId,
        'Password updated',
        "Your member password was changed successfully.\n\nIf you did not make this change, contact support immediately."
    );
}

function member_mail_deposit(PDO $pdo, int $memberId, string $event, float $amount, string $note = ''): bool
{
    $money = function_exists('currency') ? strip_tags(currency($amount)) : number_format($amount, 2) . ' USDT';
    if ($event === 'approved') {
        $subject = 'Add Money approved';
        $body = "Your Add Money request of {$money} was approved.\nThe amount is now in your Main Wallet.";
    } elseif ($event === 'rejected') {
        $subject = 'Add Money rejected';
        $body = "Your Add Money request of {$money} was rejected.";
    } else {
        $subject = 'Add Money request received';
        $body = "We received your Add Money request of {$money}.\nAdmin will review the USDT transfer and credit your Main Wallet after approval.";
    }
    if ($note !== '') {
        $body .= "\nNote: " . $note;
    }
    return member_mail_notify($pdo, $memberId, $subject, $body);
}

function member_mail_activation(PDO $pdo, int $memberId, string $event, string $packageName = '', string $note = ''): bool
{
    $pkg = $packageName !== '' ? $packageName : 'your trading plan';
    if ($event === 'activated') {
        $subject = 'Account activated';
        $body = "Your account is activated on {$pkg}.";
    } elseif ($event === 'upgraded') {
        $subject = 'Plan upgraded';
        $body = "Your trading plan is upgraded to {$pkg}.";
    } elseif ($event === 'rejected') {
        $subject = 'Activation request rejected';
        $body = 'Your activation / upgrade request was rejected.';
    } else {
        $subject = 'Activation request received';
        $body = 'We received your activation / upgrade request. Admin will verify it shortly.';
    }
    if ($note !== '') {
        $body .= "\nNote: " . $note;
    }
    return member_mail_notify($pdo, $memberId, $subject, $body);
}

function member_mail_withdrawal(PDO $pdo, int $memberId, string $event, float $amount, string $note = ''): bool
{
    $money = function_exists('currency') ? strip_tags(currency($amount)) : number_format($amount, 2) . ' USDT';
    if ($event === 'approved') {
        $subject = 'Withdrawal approved';
        $body = "Your withdrawal request of {$money} was approved. Payout will follow.";
    } elseif ($event === 'paid') {
        $subject = 'Withdrawal paid';
        $body = "Your withdrawal of {$money} has been paid.";
    } elseif ($event === 'rejected') {
        $subject = 'Withdrawal rejected';
        $body = "Your withdrawal request of {$money} was rejected.";
    } else {
        $subject = 'Withdrawal request received';
        $body = "We received your withdrawal request of {$money}. Admin will review it shortly.";
    }
    if ($note !== '') {
        $body .= "\nNote: " . $note;
    }
    return member_mail_notify($pdo, $memberId, $subject, $body);
}

function member_mail_kyc(PDO $pdo, int $memberId, string $event, string $docLabel, string $note = ''): bool
{
    if ($event === 'approved') {
        $subject = 'KYC approved';
        $body = $docLabel . ' was approved.';
    } elseif ($event === 'rejected') {
        $subject = 'KYC rejected';
        $body = $docLabel . ' was rejected. Please submit the details again.';
    } else {
        $subject = 'KYC submitted';
        $body = $docLabel . ' was submitted for admin approval.';
    }
    if ($note !== '') {
        $body .= "\nNote: " . $note;
    }
    return member_mail_notify($pdo, $memberId, $subject, $body);
}

function member_mail_support(PDO $pdo, int $memberId, string $ticketNo, string $subjectLine): bool
{
    return member_mail_notify(
        $pdo,
        $memberId,
        'Support ticket received',
        "We received your support ticket {$ticketNo}.\nSubject: {$subjectLine}\nOur team will reply in the member panel."
    );
}

function member_mail_award(PDO $pdo, int $memberId, string $rewardName, string $note = ''): bool
{
    $reward = trim($rewardName) !== '' ? trim($rewardName) : 'an award';
    $body = "Congratulations. You have achieved {$reward}. Open Awards & Rewards in the member panel to view it.";
    if ($note !== '') {
        $body .= "\nNote: " . $note;
    }
    return member_mail_notify($pdo, $memberId, 'Award achieved', $body);
}

function member_mail_p2p(PDO $pdo, int $fromId, int $toId, float $amount, string $walletLabel): bool
{
    $money = function_exists('wallet_money_text')
        ? wallet_money_text($amount)
        : (function_exists('currency') ? strip_tags(currency($amount)) : number_format($amount, 2) . ' USDT');
    $from = member_mail_member($pdo, $fromId);
    $to = member_mail_member($pdo, $toId);
    $fromCode = (string) ($from['member_id'] ?? '');
    $toCode = (string) ($to['member_id'] ?? '');
    member_mail_notify($pdo, $fromId, 'P2P transfer sent', "You sent {$money} from {$walletLabel} to {$toCode}.");
    return member_mail_notify($pdo, $toId, 'P2P transfer received', "You received {$money} in {$walletLabel} from {$fromCode}.");
}

function member_mail_p2p_reversed(PDO $pdo, int $fromId, int $toId, float $amount, string $walletLabel, string $note = ''): bool
{
    $money = function_exists('wallet_money_text')
        ? wallet_money_text($amount)
        : (function_exists('currency') ? strip_tags(currency($amount)) : number_format($amount, 2) . ' USDT');
    $from = member_mail_member($pdo, $fromId);
    $to = member_mail_member($pdo, $toId);
    $fromCode = (string) ($from['member_id'] ?? '');
    $toCode = (string) ($to['member_id'] ?? '');
    $tail = $note !== '' ? "\nNote: " . $note : '';
    member_mail_notify($pdo, $fromId, 'P2P transfer reversed', "Your P2P transfer of {$money} to {$toCode} was reversed. The amount is back in {$walletLabel}.{$tail}");
    return member_mail_notify($pdo, $toId, 'P2P transfer reversed', "The P2P amount of {$money} received from {$fromCode} was reversed from {$walletLabel}.{$tail}");
}

function member_mail_wallet_transfer(PDO $pdo, int $memberId, string $fromLabel, string $toLabel, float $amount): bool
{
    $money = function_exists('wallet_money_text')
        ? wallet_money_text($amount)
        : (function_exists('currency') ? strip_tags(currency($amount)) : number_format($amount, 2) . ' USDT');
    return member_mail_notify(
        $pdo,
        $memberId,
        'Wallet transfer completed',
        "{$money} was moved from {$fromLabel} to {$toLabel}."
    );
}

function member_mail_fund(PDO $pdo, int $memberId, float $amount, string $note = ''): bool
{
    $money = function_exists('currency') ? strip_tags(currency($amount)) : number_format($amount, 2) . ' USDT';
    $body = "{$money} was added to your Main Wallet.";
    if ($note !== '') {
        $body .= "\nNote: " . $note;
    }
    return member_mail_notify($pdo, $memberId, 'Main Wallet credited', $body);
}

function member_mail_support_reply(PDO $pdo, int $memberId, string $ticketNo, string $subjectLine): bool
{
    return member_mail_notify(
        $pdo,
        $memberId,
        'Support ticket reply',
        "Admin replied to your support ticket {$ticketNo}.\nSubject: {$subjectLine}\nOpen the ticket in the member panel to read the reply."
    );
}

function member_mail_txn_password(PDO $pdo, int $memberId, bool $created): bool
{
    $action = $created ? 'created' : 'updated';
    return member_mail_notify(
        $pdo,
        $memberId,
        'Transaction password ' . $action,
        "Your transaction password was {$action} successfully.\n\nIf you did not make this change, contact support immediately."
    );
}

function member_mail_email_changed(PDO $pdo, int $memberId, string $oldEmail, string $newEmail): bool
{
    $member = member_mail_member($pdo, $memberId);
    if (!$member) {
        return false;
    }
    $name = trim((string) ($member['full_name'] ?? 'Member')) ?: 'Member';
    $body = "The email address on your member account was changed.\nNew email: {$newEmail}\n\nIf you did not make this change, contact support immediately.";
    $sent = false;
    if ($oldEmail !== '' && strcasecmp($oldEmail, $newEmail) !== 0) {
        $sent = member_mail_send_address($oldEmail, $name, 'Email address changed', $body) || $sent;
    }
    return member_mail_notify($pdo, $memberId, 'Email address changed', $body) || $sent;
}

function member_mail_tpin(PDO $pdo, int $fromId, int $toId): bool
{
    $from = member_mail_member($pdo, $fromId);
    $to = member_mail_member($pdo, $toId);
    $fromCode = (string) ($from['member_id'] ?? '');
    $toCode = (string) ($to['member_id'] ?? '');
    member_mail_notify($pdo, $fromId, 'T-Pin transferred', "You transferred a T-Pin to {$toCode}.");
    return member_mail_notify($pdo, $toId, 'T-Pin received', "You received a T-Pin from {$fromCode}.");
}
