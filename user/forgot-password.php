<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/password-reset.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

ensure_password_resets_table($pdo);

$company = setting('company_name', 'Yuvan Crypto Trading');
$logoUrl = company_logo_url();
$favUrl = company_favicon_url();
$error = '';
$done = false;
$devLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');

    $wait = $login === '' ? 0 : pw_reset_throttle_wait($pdo, 'pwreset', $login);
    if ($login === '') {
        $error = 'Enter your username, email, or Member ID.';
    } elseif ($wait > 0) {
        $error = 'Too many reset requests. Please try again after ' . $wait . ' minute(s).';
    } else {
        $member = pw_reset_find_member($pdo, $login);

        if ($member) {
            $token = pw_reset_create_token($pdo, (int) $member['id']);
            $url = pw_reset_url($token);
            if ($url !== '') {
                pw_reset_send_mail($member, $url);
            }

            if ($url !== '' && pw_reset_is_local()) {
                $_SESSION['pw_reset_dev_link'] = $url;
            }

            try {
                log_activity('password_reset_request', 'Reset requested for member #' . (int) $member['id']);
            } catch (Throwable $e) {
                // ignore
            }
        }

        $done = true;
        $devLink = (string) ($_SESSION['pw_reset_dev_link'] ?? '');
        unset($_SESSION['pw_reset_dev_link']);
    }
}
$pageTitle = 'Forgot password';
$authBackHref = 'login.php';
$authBackLabel = 'Back to sign in';
$authEyebrow = 'Account recovery';
$authHeading = $done ? 'Check your inbox' : 'Forgot password?';
$authLead = $done
    ? 'Follow the link in your email to set a new password.'
    : 'Enter your member ID, username, or email and we will send you a reset link.';
$authIcon = 'forgot';
require __DIR__ . '/includes/auth_frame_start.php';
?>
                <?php if ($error): ?>
                    <div class="up-alert up-alert-err"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if ($done): ?>
                    <div class="uauth-fields">
                        <div class="up-alert up-alert-ok">
                            If an account matches, a password reset link has been sent to the registered email. The link expires in 1 hour.
                        </div>
                        <?php if ($devLink !== ''): ?>
                            <div class="uauth-dev">
                                <strong>Local / mail unavailable</strong>
                                <p>Use this one-time link to continue:</p>
                                <a href="<?= e($devLink) ?>"><?= e($devLink) ?></a>
                            </div>
                        <?php endif; ?>
                        <a href="login.php" class="uauth-submit">
                            <span>Back to sign in</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                        </a>
                    </div>
                <?php else: ?>
                    <form method="post" class="uauth-fields" autocomplete="off" data-loader-text="Sending reset link…">
                        <div class="uauth-field">
                            <label for="login">Username / Email / Member ID</label>
                            <div class="uauth-input">
                                <span class="uauth-ico" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                                </span>
                                <input type="text" id="login" name="login" value="<?= e($_POST['login'] ?? '') ?>" placeholder="Your account details" required autofocus>
                            </div>
                        </div>
                        <button type="submit" class="uauth-submit">
                            <span>Send reset link</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                        </button>
                    </form>
                <?php endif; ?>

                <p class="uauth-note">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    Reset link works once and expires in one hour
                </p>
                <p class="uauth-alt">Remembered it? <a href="login.php">Sign in</a></p>
<?php
require __DIR__ . '/includes/auth_frame_end.php';
require __DIR__ . '/includes/auth_frame_scripts.php';

