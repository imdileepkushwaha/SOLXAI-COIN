<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/schema_setup.php';

if (!empty($_SESSION['superadmin_id'])) {
    session_enforce_idle('superadmin', 'login.php');
    header('Location: index.php');
    exit;
}

$error = '';
$setupMsg = '';
$setupOk = false;
$flash = get_flash();

try {
    $schema = mlm_schema_status($pdo);
    $needsSetup = !$schema['complete'];
} catch (Throwable $e) {
    $schema = ['missing' => [], 'existing' => [], 'complete' => false];
    $needsSetup = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['run_schema_setup'])) {
        try {
            $result = mlm_run_schema_setup($pdo);
            $setupOk = $result['ok'];
            $setupMsg = $result['message']
                . ' Tables: ' . $result['tables']
                . ', Procedures: ' . $result['procedures']
                . '.';
            if ($result['created']) {
                $setupMsg .= ' Created: ' . implode(', ', $result['created']) . '.';
            }
            $schema = mlm_schema_status($pdo);
            $needsSetup = !$schema['complete'];
        } catch (Throwable $e) {
            $error = 'Setup failed: ' . $e->getMessage();
        }
    } else {
        // Light bootstrap when tables mostly exist
        try {
            feature_ensure_superadmin_table($pdo);
            feature_ensure_defaults($pdo);
        } catch (Throwable $e) {
            // ignore — setup button handles full install
        }

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        $waitMin = $username !== '' ? login_throttle_wait_minutes($pdo, 'superadmin', $username) : 0;
        if ($username === '' || $password === '') {
            $error = 'Username and password are required.';
        } elseif ($waitMin > 0) {
            $error = login_throttle_message($waitMin);
        } else {
            try {
                $stmt = $pdo->prepare('SELECT * FROM super_admins WHERE username = ? AND status = ? LIMIT 1');
                $stmt->execute([$username, 'active']);
                $sa = $stmt->fetch();
            } catch (Throwable $e) {
                $sa = false;
                $error = 'Database not ready. Run “Setup Database” first.';
            }

            if (empty($error) && $sa && password_verify($password, $sa['password'])) {
                login_throttle_clear($pdo, 'superadmin', $username);
                login_event_log($pdo, 'superadmin', $username, true);
                session_login_regenerate();
                site_url_learn($pdo);
                $_SESSION['superadmin_id'] = (int) $sa['id'];
                $_SESSION['superadmin_name'] = $sa['full_name'];
                $_SESSION['superadmin_username'] = $sa['username'];
                session_touch('superadmin');

                $pdo->prepare('UPDATE super_admins SET last_login = NOW() WHERE id = ?')->execute([$sa['id']]);
                log_superadmin_activity('login', 'Super Admin logged in');

                header('Location: index.php');
                exit;
            }
            if (empty($error)) {
                login_throttle_fail($pdo, 'superadmin', $username);
                login_event_log($pdo, 'superadmin', $username, false);
                $error = 'Invalid username or password.';
            }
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
    <title>Super Admin Login | <?= e($company) ?></title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Sora:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin.css') ?>">
    <link rel="stylesheet" href="../assets/css/superadmin.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/superadmin.css') ?>">
</head>
<body class="sa-login">
<div class="sa-login-bg" aria-hidden="true">
    <span class="sa-login-grid"></span>
    <span class="sa-login-glow sa-login-glow-a"></span>
    <span class="sa-login-glow sa-login-glow-b"></span>
    <span class="sa-login-glow sa-login-glow-c"></span>
</div>

<div class="sa-login-shell">
    <aside class="sa-login-brand">
        <?php if ($logoUrl): ?>
        <div class="sa-login-mark has-logo" aria-hidden="true"><img src="<?= e($logoUrl) ?>" alt=""></div>
        <?php else: ?>
        <div class="sa-login-mark">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/><path d="M12 12l8-4.5M12 12v9M12 12L4 7.5"/></svg>
        </div>
        <?php endif; ?>
        <p class="sa-login-kicker">Platform owner</p>
        <h1><?= e($company) ?></h1>
        <p class="sa-login-lead">Super Admin console for USDT deposits, ROI, wallets, license and what Admin &amp; User panels can use.</p>
        <ul class="sa-login-points">
            <li><span>01</span> USDT deposit and ROI</li>
            <li><span>02</span> Daily ROI control</li>
            <li><span>03</span> Wallet &amp; module switches</li>
        </ul>
    </aside>

    <main class="sa-login-panel">
        <div class="sa-login-card">
            <div class="sa-login-card-head">
                <span class="sa-login-badge">Secure access</span>
                <h2>Super Admin</h2>
                <p>Sign in to manage this install</p>
            </div>

            <?php if (!empty($flash)): ?>
                <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : 'error') ?> sa-login-alert"><?= e($flash['message']) ?></div>
            <?php endif; ?>
            <?php if ($setupMsg): ?><div class="alert alert-<?= $setupOk ? 'success' : 'error' ?> sa-login-alert"><?= e($setupMsg) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error sa-login-alert"><?= e($error) ?></div><?php endif; ?>

            <?php if ($needsSetup): ?>
            <div class="sa-setup-box">
                <form method="post" onsubmit="return confirm('Create / update all missing tables and procedures now?');">
                    <input type="hidden" name="run_schema_setup" value="1">
                    <p class="sa-setup-text">Database incomplete (<?= (int) count($schema['missing']) ?> tables missing). One click installs tables + procedures, Super Admin, and Client Admin (admin / admin123).</p>
                    <button type="submit" class="sa-setup-btn">Setup Database (Tables + Procedures)</button>
                </form>
            </div>
            <?php endif; ?>

            <form method="post" class="sa-login-form" autocomplete="off">
                <div class="sa-login-field">
                    <label for="username">Username</label>
                    <div class="sa-login-input">
                        <span class="sa-login-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </span>
                        <input type="text" id="username" name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="superadmin" required autofocus>
                    </div>
                </div>
                <div class="sa-login-field">
                    <label for="password">Password</label>
                    <div class="sa-login-input password-field">
                        <span class="sa-login-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                        </span>
                        <input type="password" id="password" name="password" placeholder="Enter password" required>
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" title="Show password">
                            <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="sa-login-submit">
                    <span>Enter console</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                </button>
            </form>

            <p class="sa-login-foot">
                <a href="../admin/login.php">Open Client Admin login</a>
                <span>&copy; <?= date('Y') ?> <?= e($company) ?></span>
            </p>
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
</body>
</html>
