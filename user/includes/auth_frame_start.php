<?php
/**
 * Shared member auth frame. Expects $company, $logoUrl, $favUrl, $pageTitle.
 * Optional: $authBackHref, $authBackLabel, $authEyebrow, $authHeading, $authLead, $portalLocked.
 */
$authBackHref = $authBackHref ?? '../index.php';
$authBackLabel = $authBackLabel ?? 'Back to home';
$authEyebrow = $authEyebrow ?? 'Member access';
$authHeading = $authHeading ?? 'Member sign in';
$authLead = $authLead ?? 'Sign in to your member workspace.';
$portalLocked = !empty($portalLocked);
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
            var saved = localStorage.getItem('yuvan-public-theme');
            if (saved === 'light') document.documentElement.classList.remove('theme-dark');
            else document.documentElement.classList.add('theme-dark');
        } catch (e) {}
    })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/user.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/user.css') ?>">
    <link rel="stylesheet" href="assets/css/auth.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/auth.css') ?>">
    <link rel="stylesheet" href="../assets/css/process-loader.css?v=<?= (int) @filemtime(__DIR__ . '/../../assets/css/process-loader.css') ?>">
</head>
<body class="ulog-body uauth-body<?= $portalLocked ? ' is-maintenance' : '' ?>">
<div class="uauth-bar" role="status">
    <b>LIVE MEMBER PORTAL</b>
    <span>· USDT wallet deposits, trading plans, and admin-reviewed withdrawals</span>
</div>
<section class="uauth"<?= $portalLocked ? ' aria-hidden="true"' : '' ?>>
    <div class="uauth-hero">
        <a href="../index.php" class="uauth-logo" aria-label="<?= e($company) ?> home">
            <?php if (!empty($logoUrl)): ?>
            <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
            <?php else: ?>
            <span class="uauth-logo-fallback"><?= e($company) ?></span>
            <?php endif; ?>
        </a>
        <div class="uauth-hero-copy">
            <div class="uauth-hero-kicker">YUVAN member portal</div>
            <h1>One network.<br><em>A clearer member journey.</em></h1>
            <p>Register through a referral link, choose the indicated placement and track approval from a role-based workspace.</p>
            <div class="uauth-steps">
                <div><b>01</b><small>Referral link</small></div>
                <div><b>02</b><small>Admin review</small></div>
                <div><b>03</b><small>Member access</small></div>
            </div>
        </div>
        <small class="uauth-hero-foot">YUVAN · MEMBER PORTAL</small>
    </div>
    <div class="uauth-form">
        <div class="uauth-panel">
            <a href="../index.php" class="uauth-logo uauth-logo-form" aria-label="<?= e($company) ?> home">
                <?php if (!empty($logoUrl)): ?>
                <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
                <?php else: ?>
                <span class="uauth-logo-fallback"><?= e($company) ?></span>
                <?php endif; ?>
            </a>
            <div class="uauth-tools">
                <a href="<?= e($authBackHref) ?>" class="uauth-back">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                    <?= e($authBackLabel) ?>
                </a>
                <button type="button" class="uauth-theme" id="ulogThemeToggle" aria-label="Switch to light mode"></button>
            </div>
            <div class="uauth-kicker"><?= e($authEyebrow) ?></div>
            <h2><?= e($authHeading) ?></h2>
            <p class="uauth-lead"><?= e($authLead) ?></p>
