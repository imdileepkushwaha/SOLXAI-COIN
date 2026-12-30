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
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$errors = [];
$reset = $token !== '' ? pw_reset_find_valid($pdo, $token) : null;
$invalid = ($token === '' || !$reset);

if (!$invalid && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    $reset = pw_reset_find_valid($pdo, $token);
    if (!$reset) {
        $invalid = true;
        $errors[] = 'This reset link is invalid or has expired.';
    }

    if (!$errors && !$invalid) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE members SET password = ? WHERE id = ?')
            ->execute([$hash, (int) $reset['mid']]);
        pw_reset_mark_used($pdo, (int) $reset['reset_id']);

        require_once __DIR__ . '/../includes/member_mail.php';
        member_mail_password_changed($pdo, (int) $reset['mid']);

        try {
            log_activity('password_reset_complete', 'Password reset for member #' . (int) $reset['mid']);
        } catch (Throwable $e) {
            // ignore
        }

        flash('success', 'Password updated successfully. Please sign in.');
        header('Location: login.php');
        exit;
    }
}
$pageTitle = 'Reset password';
$authBackHref = 'login.php';
$authBackLabel = 'Back to sign in';
$authEyebrow = 'Account recovery';
$authHeading = $invalid ? 'Reset link expired' : 'Reset password';
$authLead = $invalid
    ? 'This link may have expired or already been used. Request a new one to continue.'
    : 'Choose a new password for your member account.';
$authIcon = $invalid ? 'expired' : 'reset';
require __DIR__ . '/includes/auth_frame_start.php';
?>
                <?php if ($invalid): ?>
                    <div class="up-alert up-alert-err">This password reset link is invalid or has expired.</div>
                    <div class="uauth-fields">
                        <a href="forgot-password.php" class="uauth-submit">
                            <span>Request new link</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                        </a>
                    </div>
                <?php else: ?>
                    <?php if (!empty($reset['full_name']) || !empty($reset['username'])): ?>
                    <p class="uauth-who">Hi <?= e($reset['full_name'] ?? 'Member') ?><?= !empty($reset['username']) ? ' · @' . e($reset['username']) : '' ?></p>
                    <?php endif; ?>
                    <?php foreach ($errors as $err): ?>
                        <div class="up-alert up-alert-err"><?= e($err) ?></div>
                    <?php endforeach; ?>
                    <form method="post" class="uauth-fields" autocomplete="off" data-loader-text="Updating password…">
                        <input type="hidden" name="token" value="<?= e($token) ?>">
                        <div class="uauth-field">
                            <label for="password">New password</label>
                            <div class="uauth-input up-password-wrap">
                                <span class="uauth-ico" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                                </span>
                                <input type="password" id="password" name="password" placeholder="At least 6 characters" minlength="6" autocomplete="new-password" required autofocus>
                                <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                </button>
                            </div>
                            <div class="uauth-strength" data-strength aria-live="polite">
                                <span><i></i><i></i><i></i><i></i></span>
                                <small>Strength</small>
                            </div>
                        </div>
                        <div class="uauth-field">
                            <label for="password_confirm">Confirm password</label>
                            <div class="uauth-input up-password-wrap">
                                <span class="uauth-ico" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                                </span>
                                <input type="password" id="password_confirm" name="password_confirm" placeholder="Re-enter password" autocomplete="new-password" required>
                                <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                </button>
                            </div>
                            <small class="uauth-match" data-match aria-live="polite"></small>
                        </div>
                        <button type="submit" class="uauth-submit">
                            <span>Update password</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                        </button>
                    </form>
                <?php endif; ?>

                <p class="uauth-note">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    One-time link · Secure password update
                </p>
                <p class="uauth-alt"><a href="login.php">Back to sign in</a></p>
<?php
require __DIR__ . '/includes/auth_frame_end.php';
require __DIR__ . '/includes/auth_frame_scripts.php';

