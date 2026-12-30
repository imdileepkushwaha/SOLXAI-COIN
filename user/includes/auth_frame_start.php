<?php
/**
 * Shared member auth frame. Expects $company, $logoUrl, $favUrl, $pageTitle.
 * Optional: $authBackHref, $authBackLabel, $authEyebrow, $authHeading, $authLead, $authIcon, $portalLocked.
 */
if (stripos((string) $company, 'yuvan') !== false) {
    $company = 'SOLXAI Coin';
}
$authBackHref = $authBackHref ?? '../index.php';
$authBackLabel = $authBackLabel ?? 'Back to home';
$authEyebrow = $authEyebrow ?? 'Member access';
$authHeading = $authHeading ?? 'Welcome back';
$authLead = $authLead ?? 'Sign in to your SOLXAI dashboard.';
$authIcon = $authIcon ?? 'login';
$portalLocked = !empty($portalLocked);
$authIcons = [
    'login' => '<path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/>',
    'forgot' => '<circle cx="8" cy="15" r="4"/><path d="M10.85 12.15L19 4"/><path d="M18 5l2 2"/><path d="M15 8l2 2"/>',
    'reset' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>',
    'expired' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
];
?>
<!DOCTYPE html>
<html lang="en" class="theme-dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e($company) ?></title>
    <?php if (!empty($favUrl)): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <script>
    (function () {
        try {
            var saved = localStorage.getItem('solxai-public-theme');
            if (saved === 'light') document.documentElement.classList.remove('theme-dark');
            else document.documentElement.classList.add('theme-dark');
        } catch (e) {}
    })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Orbitron:wght@700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/user.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/user.css') ?>">
    <link rel="stylesheet" href="assets/css/auth-solxai.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/auth-solxai.css') ?>">
    <link rel="stylesheet" href="../assets/css/process-loader.css?v=<?= (int) @filemtime(__DIR__ . '/../../assets/css/process-loader.css') ?>">
</head>
<body class="uauth-body<?= $portalLocked ? ' is-maintenance' : '' ?>" data-theme-key="solxai-public-theme">
<section class="uauth"<?= $portalLocked ? ' aria-hidden="true"' : '' ?>>
    <aside class="uauth-hero">
        <a href="../index.php" class="uauth-logo" aria-label="<?= e($company) ?> home">
            <?php if (!empty($logoUrl)): ?>
            <span class="uauth-mark"><img src="<?= e($logoUrl) ?>" alt=""></span>
            <?php endif; ?>
            <span class="uauth-word"><b>SOLX</b><i>AI</i></span>
        </a>

        <div class="uauth-hero-copy">
            <?php if (!empty($logoUrl)): ?>
            <div class="uauth-coin" aria-hidden="true">
                <span class="uauth-orbit"></span>
                <span class="uauth-mark uauth-mark-lg"><img src="<?= e($logoUrl) ?>" alt=""></span>
            </div>
            <?php endif; ?>
            <div class="uauth-hero-kicker"><span></span> Smart Mining · Strong Team · Bright Future</div>
            <h1>Mining today, win tomorrow with <em>SOLXAI Coin</em></h1>
            <p>Track your mining package, referral income and ranking rewards from one secure dashboard.</p>
            <div class="uauth-steps">
                <div><b>50M</b><small>Total supply</small></div>
                <div><b>30×24</b><small>Mining hours</small></div>
                <div><b>22</b><small>Income days / mo</small></div>
            </div>
        </div>

        <small class="uauth-hero-foot">&copy; <?= date('Y') ?> <?= e($company) ?></small>
    </aside>

    <main class="uauth-form">
        <div class="uauth-tools">
            <a href="<?= e($authBackHref) ?>" class="uauth-back">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                <?= e($authBackLabel) ?>
            </a>
            <button type="button" class="uauth-theme" id="ulogThemeToggle" aria-label="Switch to light mode"></button>
        </div>
        <div class="uauth-panel">
            <a href="../index.php" class="uauth-logo uauth-logo-form" aria-label="<?= e($company) ?> home">
                <?php if (!empty($logoUrl)): ?>
                <span class="uauth-mark"><img src="<?= e($logoUrl) ?>" alt=""></span>
                <?php endif; ?>
                <span class="uauth-word"><b>SOLX</b><i>AI</i></span>
            </a>
            <div class="uauth-card">
            <div class="uauth-badge<?= $authIcon === 'expired' ? ' is-warn' : '' ?>" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $authIcons[$authIcon] ?? $authIcons['login'] ?></svg>
            </div>
            <div class="uauth-kicker"><?= e($authEyebrow) ?></div>
            <h2><?= e($authHeading) ?></h2>
            <p class="uauth-lead"><?= e($authLead) ?></p>
