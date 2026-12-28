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
    $company = setting('company_name', 'Yuvan Crypto Trading');
} catch (Throwable $e) {
    $company = 'Yuvan Crypto Trading';
    $needsSetup = true;
}
$logoUrl = function_exists('company_logo_url') ? company_logo_url() : null;
$favUrl = function_exists('company_favicon_url') ? company_favicon_url() : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | <?= e($company) ?></title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin.css') ?>">
    <link rel="stylesheet" href="../assets/css/admin-login.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin-login.css') ?>">
    <link rel="stylesheet" href="../assets/css/process-loader.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/process-loader.css') ?>">
</head>
<body class="admin-login">
<div class="admin-login-bg" aria-hidden="true"></div>

<div class="admin-login-shell">
    <aside class="admin-login-brand">
        <?php if ($logoUrl): ?>
        <div class="admin-login-logo-wrap">
            <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
        </div>
        <?php else: ?>
        <div class="admin-login-fallback" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19V5"/><path d="M4 19h16"/><path d="M8 15l3-4 3 2 5-7"/></svg>
        </div>
        <?php endif; ?>
        <p class="admin-login-kicker">Admin Panel</p>
        <h1><?= e($company) ?></h1>
        <p class="admin-login-lead">Manage members, trading plans, USDT deposits, ROI and USDT payouts from one secure dashboard.</p>
        <div class="admin-login-pills">
            <span>USDT wallets</span>
            <span>Trading plans</span>
            <span>Daily ROI</span>
        </div>
    </aside>

    <main class="admin-login-panel">
        <div class="admin-login-card">
            <div class="admin-login-card-head">
                <span class="admin-login-badge">Client Admin</span>
                <h2>Welcome back</h2>
                <p>Sign in to continue to your dashboard</p>
            </div>

            <?php if (!empty($flash)): ?>
                <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : ($flash['type'] === 'error' ? 'error' : 'info')) ?> admin-login-alert"><?= e($flash['message']) ?></div>
            <?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error admin-login-alert"><?= e($error) ?></div><?php endif; ?>

            <?php if (!empty($needsSetup)): ?>
            <div class="alert alert-info admin-login-alert">
                System is not ready yet. Please contact support if you cannot sign in.
            </div>
            <?php endif; ?>

            <form method="post" autocomplete="off" class="admin-login-form" data-loader-text="Signing you in…">
                <div class="admin-login-field">
                    <label for="username">Username</label>
                    <div class="admin-login-input">
                        <span class="admin-login-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </span>
                        <input type="text" id="username" name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="Enter username" required autofocus>
                    </div>
                </div>

                <div class="admin-login-field">
                    <label for="password">Password</label>
                    <div class="admin-login-input password-field">
                        <span class="admin-login-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                        </span>
                        <input type="password" id="password" name="password" placeholder="Enter password" required>
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" title="Show password">
                            <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="admin-login-submit">
                    <span>Sign in</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                </button>
            </form>
            <p class="admin-login-foot">&copy; <?= date('Y') ?> <?= e($company) ?></p>
        </div>
    </main>
</div>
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
</script>
<script src="../assets/js/process-loader.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/process-loader.js') ?>"></script>
</body>
</html>
