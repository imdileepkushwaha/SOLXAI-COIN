<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/schema_setup.php';

if (!empty($_SESSION['admin_id'])) {
    session_enforce_idle('admin', 'login.php');
    header('Location: index.php');
    exit;
}

$error = '';
$flash = get_flash();

try {
    $schema = mlm_schema_status($pdo);
    $needsSetup = !$schema['complete'];
} catch (Throwable $e) {
    $needsSetup = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $waitMin = $username !== '' ? login_throttle_wait_minutes($pdo, 'admin', $username) : 0;
    if ($username === '' || $password === '') {
        $error = 'Username and password are required.';
    } elseif ($waitMin > 0) {
        $error = login_throttle_message($waitMin);
    } else {
        try {
            $stmt = $pdo->prepare('SELECT * FROM admins WHERE username = ? AND status = ? LIMIT 1');
            $stmt->execute([$username, 'active']);
            $admin = $stmt->fetch();
        } catch (Throwable $e) {
            $admin = false;
            $error = 'System is not ready. Please contact support.';
            $needsSetup = true;
        }

        if (empty($error) && $admin && password_verify($password, $admin['password'])) {
            $blockReason = admin_login_block_reason($admin);
            if (!client_license_ok()) {
                $error = client_license_message() ?: 'Access is temporarily unavailable. Please contact support.';
            } elseif ($blockReason !== '') {
                $error = $blockReason;
            } else {
                login_throttle_clear($pdo, 'admin', $username);
                login_event_log($pdo, 'admin', $username, true);
                session_login_regenerate();
                site_url_learn($pdo);
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_name'] = $admin['full_name'];
                $_SESSION['admin_username'] = $admin['username'];
                session_touch('admin');

                $pdo->prepare('UPDATE admins SET last_login = NOW() WHERE id = ?')->execute([$admin['id']]);
                log_activity('login', 'Admin logged in');

                header('Location: index.php');
                exit;
            }
        }
        if (empty($error)) {
            login_throttle_fail($pdo, 'admin', $username);
            login_event_log($pdo, 'admin', $username, false);
            $error = 'Invalid username or password.';
        }
    }
}

try {
    $company = setting('company_name', 'SOLXAI Coin');
} catch (Throwable $e) {
    $company = 'SOLXAI Coin';
    $needsSetup = true;
}
if (stripos((string) $company, 'yuvan') !== false) {
    $company = 'SOLXAI Coin';
}
$logoUrl = function_exists('company_logo_url') ? company_logo_url() : null;
$favUrl = function_exists('company_favicon_url') ? company_favicon_url() : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin Login | <?= e($company) ?></title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Orbitron:wght@600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin-login.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin-login.css') ?>">
    <link rel="stylesheet" href="../assets/css/process-loader.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/process-loader.css') ?>">
</head>
<body class="adm">
<div class="adm-bg" aria-hidden="true">
    <span class="adm-ring adm-ring-1"></span>
    <span class="adm-ring adm-ring-2"></span>
    <span class="adm-floor"></span>
</div>

<header class="adm-top">
    <a href="../index.php" class="adm-back" aria-label="Back to website">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
        <span>Back to website</span>
    </a>
    <span class="adm-status"><i aria-hidden="true"></i> Secure admin access</span>
</header>

<main class="adm-stage">
    <section class="adm-card">
        <div class="adm-emblem" aria-hidden="true">
            <span class="adm-mark">
                <?php if ($logoUrl): ?>
                <img src="<?= e($logoUrl) ?>" alt="">
                <?php else: ?>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <?php endif; ?>
            </span>
        </div>

        <div class="adm-head">
            <div class="adm-word" role="img" aria-label="<?= e($company) ?>"><b>SOLX</b><i>AI</i></div>
            <span class="adm-tag">Admin Panel</span>
            <h1>Welcome back, Admin</h1>
            <p>Sign in to manage members, packages and payouts.</p>
        </div>

        <?php if (!empty($flash)): ?>
            <div class="adm-alert adm-alert-<?= e($flash['type'] === 'success' ? 'success' : ($flash['type'] === 'error' ? 'error' : 'info')) ?>" role="status"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <?php if ($error): ?><div class="adm-alert adm-alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

        <?php if (!empty($needsSetup)): ?>
        <div class="adm-alert adm-alert-info" role="status">
            System is not ready yet. Please contact support if you cannot sign in.
        </div>
        <?php endif; ?>

        <form method="post" autocomplete="off" class="adm-form" data-loader-text="Signing you in…">
            <div class="adm-field">
                <label for="username">Username</label>
                <div class="adm-input">
                    <span class="adm-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    </span>
                    <input type="text" id="username" name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="Enter username" autocapitalize="none" spellcheck="false" required autofocus>
                </div>
            </div>

            <div class="adm-field">
                <label for="password">Password</label>
                <div class="adm-input password-field">
                    <span class="adm-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                    </span>
                    <input type="password" id="password" name="password" placeholder="Enter password" required>
                    <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" title="Show password">
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
                <small class="adm-caps" id="admCaps" hidden>Caps Lock is on</small>
            </div>

            <button type="submit" class="adm-submit">
                <span>Sign in</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
            </button>
        </form>

        <p class="adm-help">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
            Authorized administrators only. Activity is logged.
        </p>
    </section>
</main>

<footer class="adm-foot">&copy; <?= date('Y') ?> <?= e($company) ?>. All rights reserved.</footer>

<script>
document.querySelectorAll('[data-password-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
        const wrap = btn.closest('.password-field');
        const input = wrap && wrap.querySelector('input');
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.classList.toggle('is-visible', show);
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        btn.setAttribute('title', show ? 'Hide password' : 'Show password');
    });
});
(function () {
    const pass = document.getElementById('password');
    const caps = document.getElementById('admCaps');
    const check = (ev) => { if (ev.getModifierState) caps.hidden = !ev.getModifierState('CapsLock'); };
    pass.addEventListener('keyup', check);
    pass.addEventListener('keydown', check);
    pass.addEventListener('blur', () => { caps.hidden = true; });
})();
</script>
<script src="../assets/js/process-loader.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/process-loader.js') ?>"></script>
</body>
</html>
