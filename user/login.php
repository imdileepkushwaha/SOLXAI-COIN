<?php
require_once __DIR__ . '/includes/auth.php';

unset($_SESSION['reg_success']);

$maintenanceOn = is_maintenance_mode();
$licenseBlocked = !client_license_ok();
$wasSignedOut = false;

if (($maintenanceOn || $licenseBlocked) && !empty($_SESSION['user_id'])) {
    user_logout_session();
    $wasSignedOut = true;
    if (empty($_SESSION['flash'])) {
        flash('error', $licenseBlocked
            ? (client_license_message() ?: 'Access is temporarily unavailable. Please contact support.')
            : ops_maintenance_message());
    }
}

if (!$maintenanceOn && !$licenseBlocked && !empty($_SESSION['user_id'])) {
    session_enforce_idle('user', 'login.php');
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($licenseBlocked || !client_license_ok()) {
        $error = client_license_message() ?: 'Access is temporarily unavailable. Please contact support.';
        $licenseBlocked = true;
    } elseif ($maintenanceOn || is_maintenance_mode()) {
        clear_setting_cache('maintenance_mode');
        $error = ops_maintenance_message();
        $maintenanceOn = true;
    } else {
        $login = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';

        $waitMin = $login !== '' ? login_throttle_wait_minutes($pdo, 'user', $login) : 0;
        if ($login === '' || $password === '') {
            $error = 'Member ID and password are required.';
        } elseif ($waitMin > 0) {
            $error = login_throttle_message($waitMin);
        } else {
            $stmt = $pdo->prepare('
                SELECT * FROM members
                WHERE member_id = ?
                LIMIT 1
            ');
            $stmt->execute([$login]);
            $member = $stmt->fetch();

            clear_setting_cache('maintenance_mode');
            if (!client_license_ok()) {
                $error = client_license_message() ?: 'Access is temporarily unavailable. Please contact support.';
                $licenseBlocked = true;
            } elseif (is_maintenance_mode()) {
                $error = ops_maintenance_message();
                $maintenanceOn = true;
            } elseif ($member && password_verify($password, $member['password'])) {
                if (($member['status'] ?? '') === 'blocked') {
                    $error = 'Your account has been blocked. Contact support.';
                } else {
                    login_throttle_clear($pdo, 'user', $login);
                    login_event_log($pdo, 'user', $login, true);
                    session_login_regenerate();
                    $_SESSION['user_id'] = (int) $member['id'];
                    $_SESSION['user_name'] = $member['full_name'];
                    $_SESSION['user_code'] = $member['member_id'];
                    session_touch('user');
                    header('Location: index.php');
                    exit;
                }
            } else {
                login_throttle_fail($pdo, 'user', $login);
                login_event_log($pdo, 'user', $login, false);
                $error = 'Invalid Member ID or password.';
            }
        }
    }
}

$company = setting('company_name', 'Yuvan Crypto Trading');
$logoUrl = company_logo_url();
$favUrl = company_favicon_url();
$flash = get_flash();
$signedOutMsg = '';
$portalLocked = $maintenanceOn || $licenseBlocked;
if ($flash && $flash['type'] === 'error' && (
    stripos((string) $flash['message'], 'maintenance') !== false
    || stripos((string) $flash['message'], 'license') !== false
    || stripos((string) $flash['message'], 'suspended') !== false
    || stripos((string) $flash['message'], 'expired') !== false
)) {
    $signedOutMsg = (string) $flash['message'];
    $wasSignedOut = true;
    $flash = null;
}
$pageTitle = 'Member sign in';
$authBackHref = '../index.php';
$authBackLabel = 'Back to home';
$authEyebrow = 'Member access';
$authHeading = 'Welcome back';
$authLead = 'Sign in to access your SOLXAI dashboard.';
$authIcon = 'login';
require __DIR__ . '/includes/auth_frame_start.php';
?>
                <?php if ($flash):
                    $ftype = $flash['type'] === 'success' ? 'ok' : ($flash['type'] === 'error' ? 'err' : 'info');
                ?>
                    <div class="up-alert up-alert-<?= e($ftype) ?>"><?= e($flash['message']) ?></div>
                <?php endif; ?>

                <?php if ($error && !$portalLocked): ?>
                    <div class="up-alert up-alert-err"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" class="uauth-fields" autocomplete="off" data-loader-text="Signing you in…"<?= $portalLocked ? ' inert' : '' ?>>
                    <div class="uauth-field">
                        <label for="login">Member ID</label>
                        <div class="uauth-input">
                            <span class="uauth-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            </span>
                            <input type="text" id="login" name="login" value="<?= e($_POST['login'] ?? '') ?>" placeholder="Enter your member ID" required<?= $portalLocked ? ' disabled' : ' autofocus' ?>>
                        </div>
                    </div>

                    <div class="uauth-field">
                        <div class="uauth-label-row">
                            <label for="password">Password</label>
                            <a href="forgot-password.php" class="uauth-forgot">Forgot password?</a>
                        </div>
                        <div class="uauth-input up-password-wrap">
                            <span class="uauth-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                            </span>
                            <input type="password" id="password" name="password" placeholder="Enter your password" required<?= $portalLocked ? ' disabled' : '' ?>>
                            <button type="button" class="up-eye" data-password-toggle aria-label="Show password"<?= $portalLocked ? ' disabled' : '' ?>>
                                <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="uauth-submit"<?= $portalLocked ? ' disabled' : '' ?>>
                        <span>Sign in</span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                    </button>
                </form>

                <p class="uauth-note">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    Secure session · Auto sign-out when idle
                </p>
                <?php if (ops_registration_open()): ?>
                <p class="uauth-alt">New here? <a href="register.php">Create an account</a></p>
                <?php endif; ?>
<?php require __DIR__ . '/includes/auth_frame_end.php'; ?>

<?php if ($portalLocked): ?>
<div class="maint-overlay" role="dialog" aria-modal="true" aria-labelledby="maintTitle" data-locked="1">
    <div class="maint-backdrop" aria-hidden="true"></div>
    <div class="maint-modal">
        <div class="maint-glow" aria-hidden="true"></div>
        <div class="maint-icon-wrap" aria-hidden="true">
            <span class="maint-ring"></span>
            <span class="maint-mark">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/>
                </svg>
            </span>
        </div>
        <header class="maint-head">
            <p class="maint-kicker">Temporarily offline</p>
            <h2 id="maintTitle"><?= $licenseBlocked ? 'Access unavailable' : 'Under maintenance' ?></h2>
            <p class="maint-sub"><?= $licenseBlocked ? 'Please contact support for help' : 'Member portal is temporarily unavailable' ?></p>
        </header>
        <div class="maint-box is-warn">
            <span class="maint-box-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="16" x2="12.01" y2="17"/></svg>
            </span>
            <div>
                <strong><?= $licenseBlocked ? 'Access blocked' : 'Maintenance mode is ON' ?></strong>
                <span><?= e($licenseBlocked ? (client_license_message() ?: 'Please contact support.') : ops_maintenance_message()) ?></span>
            </div>
        </div>
        <?php if ($wasSignedOut || $signedOutMsg !== ''): ?>
        <div class="maint-box is-err">
            <span class="maint-box-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
            </span>
            <div>
                <strong>Signed out</strong>
                <span><?= e($signedOutMsg !== '' ? $signedOutMsg : ($licenseBlocked ? (client_license_message() ?: 'Access blocked.') : ops_maintenance_message())) ?></span>
            </div>
        </div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="maint-box is-err">
            <span class="maint-box-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            </span>
            <div>
                <strong>Login blocked</strong>
                <span><?= e($error) ?></span>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); }
    }, true);
    var overlay = document.querySelector('.maint-overlay');
    if (!overlay) return;
    document.querySelectorAll('.uauth-fields').forEach(function (form) {
        form.addEventListener('submit', function (e) { e.preventDefault(); e.stopPropagation(); }, true);
    });
    var observer = new MutationObserver(function () {
        if (!document.querySelector('.maint-overlay[data-locked="1"]')) {
            document.body.classList.add('is-maintenance');
            if (!document.querySelector('.maint-overlay')) document.body.appendChild(overlay);
        }
    });
    observer.observe(document.body, { childList: true, subtree: true });
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/auth_frame_scripts.php'; ?>
