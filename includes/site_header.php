<?php
/**
 * Public website header. Set $pageTitle, $pageDescription, $lpBodyClass, $lpExtraCss before including.
 */
$company = $company ?? setting('company_name', 'Yuvan Crypto Trading');
$logoUrl = $logoUrl ?? company_logo_url();
$favUrl = $favUrl ?? company_favicon_url();
$lpBodyClass = $lpBodyClass ?? 'lp';
$lpPage = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$lpHome = $lpPage === 'index.php' ? '' : 'index.php';
$lpOnContact = $lpPage === 'contact.php';
$lpOnHome = $lpPage === 'index.php';
?>
<!DOCTYPE html>
<html lang="en" class="theme-dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? $company) ?></title>
    <?php if (!empty($pageDescription)): ?><meta name="description" content="<?= e($pageDescription) ?>"><?php endif; ?>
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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/landing.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/landing.css') ?>">
    <?php if (!empty($lpExtraCss)): ?>
    <link rel="stylesheet" href="<?= e($lpExtraCss) ?>?v=<?= (int) @filemtime(__DIR__ . '/../' . ltrim($lpExtraCss, '/')) ?>">
    <?php endif; ?>
</head>
<body class="<?= e($lpBodyClass) ?>">
    <div class="public-sticky">
        <div class="prelaunch-bar" role="status">
            <b>LIVE MEMBER PORTAL</b>
            <span>· USDT wallet deposits, trading plans, and admin-reviewed withdrawals</span>
        </div>
        <nav class="public-nav" id="lpHeader" aria-label="Primary">
            <a href="<?= $lpOnHome ? '#home' : 'index.php' ?>" class="public-brand" aria-label="<?= e($company) ?> home">
                <?php if ($logoUrl): ?>
                <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
                <?php else: ?>
                <span class="public-brand-fallback"><?= e($company) ?></span>
                <?php endif; ?>
            </a>
            <div class="public-links">
                <a href="<?= e($lpHome) ?>#study-model" data-nav="study-model">Network</a>
                <a href="<?= e($lpHome) ?>#how-it-works" data-nav="how-it-works">How it works</a>
                <a href="<?= e($lpHome) ?>#tiers" data-nav="tiers">Packages</a>
                <a href="<?= e($lpHome) ?>#workspace-tools" data-nav="workspace-tools">Tools</a>
                <a href="<?= e($lpHome) ?>#study-faq" data-nav="study-faq">FAQs</a>
                <a href="contact.php"<?= $lpOnContact ? ' data-active aria-current="page"' : '' ?>>Contact</a>
            </div>
            <div class="public-nav-actions">
                <button type="button" class="theme-public" id="lpThemeToggle" aria-label="Switch to light mode">
                    <i class="fa-regular fa-sun" aria-hidden="true"></i>
                </button>
                <a class="public-login" href="user/login.php">Member Login <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
            <div class="v19-nav-chips" aria-label="Page sections">
                <a href="<?= $lpOnHome ? '#home' : 'index.php' ?>" data-nav="home">Home</a>
                <a href="<?= e($lpHome) ?>#study-model" data-nav="study-model">Network</a>
                <a href="<?= e($lpHome) ?>#how-it-works" data-nav="how-it-works">Process</a>
                <a href="<?= e($lpHome) ?>#tiers" data-nav="tiers">Packages</a>
                <a href="<?= e($lpHome) ?>#workspace-tools" data-nav="workspace-tools">Tools</a>
                <a href="<?= e($lpHome) ?>#study-faq" data-nav="study-faq">FAQs</a>
                <a href="contact.php"<?= $lpOnContact ? ' data-active' : '' ?>>Contact</a>
            </div>
        </nav>
        <div class="lp-scroll-progress" id="lpScrollProgress" aria-hidden="true"><i></i></div>
    </div>

    <div class="public-home">
