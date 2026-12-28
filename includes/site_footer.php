<?php
$lpCompany = $company ?? setting('company_name', 'Yuvan Crypto Trading');
$lpLogo = $logoUrl ?? company_logo_url();
$lpPhone = (string) setting('contact_phone', '');
$lpWhatsapp = preg_replace('/\D+/', '', (string) setting('contact_whatsapp', ''));
$lpEmail = (string) setting('contact_email', setting('support_email', ''));
$lpSocialIcons = [
    'Facebook' => '<i class="fa-brands fa-facebook-f" aria-hidden="true"></i>',
    'Instagram' => '<i class="fa-brands fa-instagram" aria-hidden="true"></i>',
    'Twitter' => '<i class="fa-brands fa-x-twitter" aria-hidden="true"></i>',
    'YouTube' => '<i class="fa-brands fa-youtube" aria-hidden="true"></i>',
    'Telegram' => '<i class="fa-brands fa-telegram" aria-hidden="true"></i>',
];
$lpSocial = [];
foreach ([
    'Facebook' => 'contact_facebook',
    'Instagram' => 'contact_instagram',
    'Twitter' => 'contact_twitter',
    'YouTube' => 'contact_youtube',
    'Telegram' => 'contact_telegram',
] as $label => $key) {
    $url = trim((string) setting($key, ''));
    if ($url !== '') {
        $lpSocial[] = ['label' => $label, 'url' => $url, 'icon' => $lpSocialIcons[$label]];
    }
}
$lpFooterPage = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$lpFooterHome = $lpFooterPage === 'index.php' ? '' : 'index.php';
?>
        <section id="about-yuvan" class="public-footer">
            <div class="public-footer-panel">
                <div class="public-footer-brand">
                    <?php if ($lpLogo): ?>
                    <img src="<?= e($lpLogo) ?>" alt="<?= e($lpCompany) ?>">
                    <?php endif; ?>
                    <p>A member and network management portal for referrals, binary structure, and administrator-reviewed account activity.</p>
                    <?php if ($lpSocial): ?>
                    <div class="public-footer-social" aria-label="Social media">
                        <?php foreach ($lpSocial as $item): ?>
                        <a href="<?= e($item['url']) ?>" target="_blank" rel="noopener" aria-label="<?= e($item['label']) ?>" title="<?= e($item['label']) ?>"><?= $item['icon'] ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <nav class="public-footer-col" aria-label="Explore">
                    <h2>Explore</h2>
                    <a href="<?= e($lpFooterHome) ?>#study-model">Network</a>
                    <a href="<?= e($lpFooterHome) ?>#tiers">Packages</a>
                    <a href="<?= e($lpFooterHome) ?>#study-faq">FAQs</a>
                    <a href="contact.php">Contact</a>
                </nav>
                <nav class="public-footer-col" aria-label="Portals">
                    <h2>Portals</h2>
                    <a href="user/login.php">Member login</a>
                    <a href="user/register.php">Create member ID</a>
                    <a href="admin/login.php">Admin</a>
                </nav>
                <div class="public-footer-cta">
                    <span class="public-eyebrow">MEMBER ACCESS</span>
                    <h2>Open your workspace</h2>
                    <p>Sign in to manage referrals, wallets, and network records.</p>
                    <div class="public-footer-actions">
                        <a class="public-login" href="user/login.php">Open member workspace <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                        <a class="public-footer-link" href="user/register.php">Create member ID</a>
                    </div>
                </div>
            </div>
            <div class="public-footer-meta">
                <small>&copy; <?= date('Y') ?> <?= e($lpCompany) ?> · Member portal</small>
                <nav aria-label="Footer contact">
                    <?php if ($lpPhone !== ''): ?><a href="tel:<?= e(preg_replace('/\s+/', '', $lpPhone)) ?>"><?= e($lpPhone) ?></a><?php endif; ?>
                    <?php if ($lpWhatsapp !== ''): ?><a href="https://wa.me/<?= e($lpWhatsapp) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
                    <?php if ($lpEmail !== ''): ?><a href="mailto:<?= e($lpEmail) ?>"><?= e($lpEmail) ?></a><?php endif; ?>
                    <a href="contact.php">Contact</a>
                </nav>
            </div>
        </section>
    </div>
    <button type="button" class="lp-top" id="lpBackTop" aria-label="Back to top">
        <svg viewBox="0 0 48 48" aria-hidden="true">
            <circle class="lp-top-track" cx="24" cy="24" r="22"></circle>
            <circle class="lp-top-bar" cx="24" cy="24" r="22"></circle>
        </svg>
        <i class="fa-solid fa-arrow-up" aria-hidden="true"></i>
    </button>
    <script src="assets/js/landing.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/landing.js') ?>"></script>
</body>
</html>
