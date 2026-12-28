<?php
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$info = $_SESSION['reg_success'] ?? null;
if (!$info || empty($info['member_id'])) {
    header('Location: register.php');
    exit;
}

$company = setting('company_name', 'Yuvan Crypto Trading');
$logoUrl = company_logo_url();
$favUrl = company_favicon_url();
$fullName = trim(($info['name_title'] ?? '') . ' ' . ($info['full_name'] ?? ''));
$memberId = (string) ($info['member_id'] ?? '');
$password = (string) ($info['password'] ?? '');
$initial = mb_strtoupper(mb_substr((string) ($info['full_name'] ?? 'U'), 0, 1));
?>
<!DOCTYPE html>
<html lang="en" class="theme-dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration Successful | <?= e($company) ?></title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <script>
    (function () {
        try {
            var saved = localStorage.getItem('yuvan-public-theme');
            if (saved === 'light') document.documentElement.classList.remove('theme-dark');
            else document.documentElement.classList.add('theme-dark');
        } catch (e) {}
    })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/user.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/user.css') ?>">
    <link rel="stylesheet" href="assets/css/auth.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/auth.css') ?>">
</head>
<body class="urs-body">
<div class="urs-page">
    <header class="urs-top">
        <a href="../index.php" class="urs-brand" aria-label="<?= e($company) ?> home">
            <?php if ($logoUrl): ?>
            <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
            <?php else: ?>
            <span><?= e($company) ?></span>
            <?php endif; ?>
        </a>
        <button type="button" class="urs-theme" id="ulogThemeToggle" aria-label="Switch to light mode"></button>
    </header>

    <main class="urs-card">
        <div class="urs-check" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
                <polyline points="20 6 9 17 4 12"/>
            </svg>
        </div>

        <p class="urs-kicker">Account created</p>
        <h1>Welcome aboard</h1>
        <p class="urs-lead">Your account is ready. Save these details and sign in to continue.</p>

        <div class="urs-hello">
            <span class="urs-avatar" aria-hidden="true"><?= e($initial) ?></span>
            <div>
                <strong><?= e($fullName) ?></strong>
                <small>You are ready to join the network</small>
            </div>
        </div>

        <dl class="urs-details">
            <div>
                <dt>Member ID</dt>
                <dd>
                    <span id="ursMemberId"><?= e($memberId) ?></span>
                    <button type="button" class="urs-copy" data-copy-text="<?= e($memberId) ?>" data-label="Copy member ID" title="Copy member ID" aria-label="Copy member ID">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
                    </button>
                </dd>
            </div>
            <div>
                <dt>Password</dt>
                <dd>
                    <?php if ($password !== ''): ?>
                    <span id="ursPassword"><?= e($password) ?></span>
                    <button type="button" class="urs-copy" data-copy-text="<?= e($password) ?>" data-label="Copy password" title="Copy password" aria-label="Copy password">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
                    </button>
                    <?php else: ?>
                    <span class="urs-muted">Not available. Register again or use Forgot Password on login.</span>
                    <?php endif; ?>
                </dd>
            </div>
        </dl>

        <p class="urs-note">Save your Member ID and password. You will need them to sign in.</p>

        <a href="login.php" class="urs-login">
            <span>Go to Login</span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
        </a>

        <p class="urs-foot">&copy; <?= date('Y') ?> <?= e($company) ?></p>
    </main>
</div>
<script src="assets/js/user.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/user.js') ?>"></script>
<script src="assets/js/auth.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/auth.js') ?>"></script>
</body>
</html>
