<?php
/**
 * Public website header. Set $pageTitle, $pageDescription, $lpBodyClass, $lpExtraCss before including.
 */
$company = $company ?? setting('company_name', 'SOLXAI Coin');
if (stripos($company, 'yuvan') !== false) {
    $company = 'SOLXAI Coin';
}
$logoUrl = $logoUrl ?? company_logo_url();
$favUrl = $favUrl ?? company_favicon_url();
$lpBodyClass = $lpBodyClass ?? 'lp';
$lpPage = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$lpHome = $lpPage === 'index.php' ? '' : 'index.php';
$lpOnContact = $lpPage === 'contact.php';
$lpOnHome = $lpPage === 'index.php';
$lpNav = [
    'coin' => 'Coin',
    'packages' => 'Packages',
    'how-it-works' => 'How it works',
    'roadmap' => 'Roadmap',
    'faq' => 'FAQs',
];
$lpNavIcons = [
    'coin' => 'fa-coins',
    'roadmap' => 'fa-route',
    'packages' => 'fa-microchip',
    'how-it-works' => 'fa-list-check',
    'faq' => 'fa-circle-question',
];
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
            var saved = localStorage.getItem('solxai-public-theme');
            if (saved === 'light') document.documentElement.classList.remove('theme-dark');
            else document.documentElement.classList.add('theme-dark');
        } catch (e) {}
    })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Orbitron:wght@600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/landing.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/landing.css') ?>">
    <?php if (!empty($lpExtraCss)): ?>
    <link rel="stylesheet" href="<?= e($lpExtraCss) ?>?v=<?= (int) @filemtime(__DIR__ . '/../' . ltrim($lpExtraCss, '/')) ?>">
    <?php endif; ?>
</head>
<body class="<?= e($lpBodyClass) ?>">
    <header class="public-sticky">
        <nav class="public-nav" id="lpHeader" aria-label="Primary">
            <div class="sx-nav-inner">
                <a href="<?= $lpOnHome ? '#home' : 'index.php' ?>" class="public-brand" aria-label="<?= e($company) ?> home">
                    <?php if ($logoUrl): ?>
                    <span class="sx-brand-mark"><img src="<?= e($logoUrl) ?>" alt=""></span>
                    <?php endif; ?>
                    <span class="sx-wordmark"><b>SOLX</b><i>AI</i></span>
                </a>
                <div class="public-links">
                    <?php foreach ($lpNav as $id => $label): ?>
                    <a href="<?= e($lpHome) ?>#<?= e($id) ?>" data-nav="<?= e($id) ?>"><?= e($label) ?></a>
                    <?php endforeach; ?>
                    <a href="contact.php"<?= $lpOnContact ? ' data-active aria-current="page"' : '' ?>>Contact</a>
                </div>
                <div class="public-nav-actions">
                    <button type="button" class="theme-public" id="lpThemeToggle" aria-label="Switch to light mode">
                        <i class="fa-regular fa-sun" aria-hidden="true"></i>
                    </button>
                    <a class="sx-nav-login" href="user/login.php"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>Log in</a>
                    <a class="public-login" href="user/register.php">Get started <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                </div>
            </div>
            <div class="v19-nav-chips" aria-label="Page sections">
                <a href="<?= $lpOnHome ? '#home' : 'index.php' ?>" data-nav="home"><i class="fa-solid fa-house" aria-hidden="true"></i>Home</a>
                <?php foreach ($lpNav as $id => $label): ?>
                <a href="<?= e($lpHome) ?>#<?= e($id) ?>" data-nav="<?= e($id) ?>"><i class="fa-solid <?= e($lpNavIcons[$id] ?? 'fa-circle') ?>" aria-hidden="true"></i><?= e($label) ?></a>
                <?php endforeach; ?>
                <a href="contact.php"<?= $lpOnContact ? ' data-active aria-current="page"' : '' ?>><i class="fa-solid fa-headset" aria-hidden="true"></i>Contact</a>
            </div>
        </nav>
        <div class="lp-scroll-progress" id="lpScrollProgress" aria-hidden="true"><i></i></div>
    </header>

    <div class="public-home">
