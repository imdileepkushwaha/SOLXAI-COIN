<?php
require_once __DIR__ . '/config/database.php';

$company = setting('company_name', 'SOLXAI Coin');
if (stripos($company, 'yuvan') !== false) {
    $company = 'SOLXAI Coin';
}
$formEnabled = setting('contact_form_enabled', '1') === '1';

$contact = [
    'person' => setting('contact_person', ''),
    'phone' => setting('contact_phone'),
    'whatsapp' => preg_replace('/\D+/', '', (string) setting('contact_whatsapp')),
    'email' => setting('contact_email', setting('support_email', '')),
    'alt_phone' => setting('contact_alt_phone'),
    'address' => setting('contact_address'),
    'city' => setting('contact_city'),
    'state' => setting('contact_state'),
    'country' => setting('contact_country', ''),
    'pincode' => setting('contact_pincode'),
    'map_url' => setting('contact_map_url'),
    'facebook' => setting('contact_facebook'),
    'instagram' => setting('contact_instagram'),
    'twitter' => setting('contact_twitter'),
    'youtube' => setting('contact_youtube'),
    'telegram' => setting('contact_telegram'),
];

$fullAddress = trim(implode(', ', array_filter([
    $contact['address'],
    $contact['city'],
    $contact['state'],
    $contact['pincode'],
    $contact['country'],
])));

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $formEnabled) {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));

    if ($name === '') {
        $errors[] = 'Name is required.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Valid email is required.';
    }
    if ($message === '' || strlen($message) < 10) {
        $errors[] = 'Message must be at least 10 characters.';
    }

    if (!$errors) {
        try {
            $pdo->prepare('INSERT INTO contact_inquiries (name, email, phone, subject, message, status, ip_address) VALUES (?,?,?,?,?,?,?)')
                ->execute([
                    $name,
                    $email,
                    $phone !== '' ? $phone : null,
                    $subject !== '' ? $subject : null,
                    $message,
                    'new',
                    $_SERVER['REMOTE_ADDR'] ?? null,
                ]);
            $success = true;
        } catch (Throwable $e) {
            $errors[] = 'Could not send your message. Please try again later.';
        }
    }
}

$social = array_filter([
    'Facebook' => $contact['facebook'],
    'Instagram' => $contact['instagram'],
    'Twitter' => $contact['twitter'],
    'YouTube' => $contact['youtube'],
    'Telegram' => $contact['telegram'],
]);

$pageTitle = 'Contact Us | ' . $company;
$pageDescription = 'Contact ' . $company . ' — phone, WhatsApp, email, or send a message.';
$lpBodyClass = 'lp lp-contact';
$lpExtraCss = 'assets/css/contact.css';
$socialIcons = [
    'Facebook' => 'fa-facebook-f',
    'Instagram' => 'fa-instagram',
    'Twitter' => 'fa-x-twitter',
    'YouTube' => 'fa-youtube',
    'Telegram' => 'fa-telegram',
];

$channels = [];
if ($contact['person']) {
    $channels[] = ['Contact person', $contact['person'], '', 'fa-solid fa-user', 'violet', false];
}
if ($contact['phone']) {
    $channels[] = ['Phone', $contact['phone'], 'tel:' . preg_replace('/\s+/', '', $contact['phone']), 'fa-solid fa-phone', 'gold', false];
}
if ($contact['whatsapp']) {
    $channels[] = ['WhatsApp', 'Chat with support', 'https://wa.me/' . $contact['whatsapp'], 'fa-brands fa-whatsapp', 'green', true];
}
if ($contact['email']) {
    $channels[] = ['Email', $contact['email'], 'mailto:' . $contact['email'], 'fa-solid fa-envelope', 'blue', false];
}
if ($contact['alt_phone']) {
    $channels[] = ['Alternate', $contact['alt_phone'], 'tel:' . preg_replace('/\s+/', '', $contact['alt_phone']), 'fa-solid fa-mobile-screen', 'pink', false];
}
if ($fullAddress) {
    $channels[] = ['Address', $fullAddress, (string) $contact['map_url'], 'fa-solid fa-location-dot', 'violet', true];
}

$topics = ['Mining', 'Referrals', 'Ranking', 'Goa tour', 'Account support'];
$subjectValue = (string) ($_POST['subject'] ?? '');

require __DIR__ . '/includes/site_header.php';
?>
    <main>
        <section class="sx-hero ct-hero">
            <div class="sx-wrap ct-hero-inner">
                <span class="sx-pill"><span></span> Contact us</span>
                <h1>Talk to the team at <span><?= e($company) ?></span></h1>
                <p class="sx-lede">Reach <?= e($contact['person'] ?: 'our team') ?> with questions on mining packages, referral income, rewards or support.</p>
            </div>
        </section>

        <section class="ct-body">
            <div class="sx-wrap">
                <?php if ($channels): ?>
                <div class="ct-channels">
                    <?php foreach ($channels as [$label, $value, $href, $icon, $tone, $external]):
                        $tag = $href !== '' ? 'a' : 'div'; ?>
                    <<?= $tag ?> class="ct-channel tone-<?= e($tone) ?>"<?= $href !== '' ? ' href="' . e($href) . '"' . ($external ? ' target="_blank" rel="noopener"' : '') : '' ?>>
                        <span class="sx-icon <?= e($tone) ?>"><i class="<?= e($icon) ?>" aria-hidden="true"></i></span>
                        <span class="ct-channel-text">
                            <small><?= e($label) ?></small>
                            <b><?= e($value) ?></b>
                            <?php if ($label === 'Address' && $href !== ''): ?><em>Open in Maps</em><?php endif; ?>
                        </span>
                    </<?= $tag ?>>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="ct-layout">
                    <aside class="ct-side">
                        <div class="ct-brand">
                            <?php if ($logoUrl): ?>
                            <span class="sx-brand-mark ct-coin"><img src="<?= e($logoUrl) ?>" alt=""></span>
                            <?php endif; ?>
                            <div>
                                <h2>How can we help?</h2>
                                <p>Send us a message and our support team will get back to you.</p>
                            </div>
                        </div>

                        <ol class="ct-steps">
                            <li><span>1</span><div><b>Choose a topic</b><small>Tell us what your question is about.</small></div></li>
                            <li><span>2</span><div><b>Describe your query</b><small>Add your member ID if you have one.</small></div></li>
                            <li><span>3</span><div><b>Get a reply</b><small>Our team will contact you by email or phone.</small></div></li>
                        </ol>

                        <div class="ct-links">
                            <a href="index.php#packages" class="ct-link tone-violet">
                                <span class="sx-icon violet"><i class="fa-solid fa-microchip" aria-hidden="true"></i></span>
                                <span><b>Mining packages</b><small>Compare packages and daily rewards</small></span>
                                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                            </a>
                            <a href="user/support.php" class="ct-link tone-blue">
                                <span class="sx-icon blue"><i class="fa-solid fa-headset" aria-hidden="true"></i></span>
                                <span><b>Member support</b><small>Log in to open and track a ticket</small></span>
                                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                            </a>
                            <a href="index.php#faq" class="ct-link tone-gold">
                                <span class="sx-icon gold"><i class="fa-solid fa-circle-question" aria-hidden="true"></i></span>
                                <span><b>Read the FAQ</b><small>Quick answers about the plan</small></span>
                                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                            </a>
                        </div>

                        <?php if ($social): ?>
                        <div class="ct-social">
                            <small>Follow us</small>
                            <div>
                                <?php foreach ($social as $label => $url): ?>
                                <a href="<?= e($url) ?>" target="_blank" rel="noopener" aria-label="<?= e($label) ?>" title="<?= e($label) ?>"><i class="fa-brands <?= e($socialIcons[$label]) ?>" aria-hidden="true"></i></a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </aside>

                    <section class="ct-panel" aria-labelledby="contact-form-title">
                        <div class="ct-panel-head">
                            <span class="sx-icon gold"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i></span>
                            <div>
                                <h2 id="contact-form-title">Send a message</h2>
                                <p>Fields marked <i>*</i> are required.</p>
                            </div>
                        </div>

                        <?php if (!$formEnabled): ?>
                            <div class="ct-state">
                                <span class="sx-icon blue"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></span>
                                <h3>Contact form is unavailable</h3>
                                <p>Contact form is currently disabled. Please use phone or email.</p>
                            </div>
                        <?php elseif ($success): ?>
                            <div class="ct-state" role="status">
                                <span class="sx-icon green"><i class="fa-solid fa-check" aria-hidden="true"></i></span>
                                <h3>Message sent</h3>
                                <p>Thank you! Your message has been sent. Our team will contact you soon.</p>
                                <a href="contact.php" class="sx-btn sx-btn-gold">Send another message</a>
                            </div>
                        <?php else: ?>
                            <?php if ($errors): ?>
                            <div class="ct-alert" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= e(implode(' ', $errors)) ?></span></div>
                            <?php endif; ?>
                            <form method="post" class="ct-form">
                                <div class="ct-topics" role="group" aria-label="Quick topics">
                                    <?php foreach ($topics as $topic): ?>
                                    <button type="button" data-topic="<?= e($topic) ?>" aria-pressed="<?= $subjectValue === $topic ? 'true' : 'false' ?>"><?= e($topic) ?></button>
                                    <?php endforeach; ?>
                                </div>
                                <div class="ct-grid">
                                    <label class="ct-field">
                                        <span>Your name <i>*</i></span>
                                        <span class="ct-input"><i class="fa-regular fa-user" aria-hidden="true"></i>
                                            <input type="text" name="name" value="<?= e($_POST['name'] ?? '') ?>" placeholder="Full name" maxlength="100" autocomplete="name" required></span>
                                    </label>
                                    <label class="ct-field">
                                        <span>Email <i>*</i></span>
                                        <span class="ct-input"><i class="fa-regular fa-envelope" aria-hidden="true"></i>
                                            <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" placeholder="you@email.com" maxlength="150" autocomplete="email" required></span>
                                    </label>
                                    <label class="ct-field">
                                        <span>Phone</span>
                                        <span class="ct-input"><i class="fa-solid fa-phone" aria-hidden="true"></i>
                                            <input type="tel" name="phone" value="<?= e($_POST['phone'] ?? '') ?>" placeholder="Mobile number" maxlength="30" autocomplete="tel"></span>
                                    </label>
                                    <label class="ct-field">
                                        <span>Subject</span>
                                        <span class="ct-input"><i class="fa-solid fa-tag" aria-hidden="true"></i>
                                            <input type="text" name="subject" id="ctSubject" value="<?= e($subjectValue) ?>" placeholder="What is this about?" maxlength="200"></span>
                                    </label>
                                </div>
                                <label class="ct-field">
                                    <span>Message <i>*</i></span>
                                    <span class="ct-input ct-area"><i class="fa-regular fa-comment-dots" aria-hidden="true"></i>
                                        <textarea name="message" rows="6" placeholder="Write your message (at least 10 characters)" minlength="10" required><?= e($_POST['message'] ?? '') ?></textarea></span>
                                </label>
                                <div class="ct-submit">
                                    <p><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Never share your password in a message.</p>
                                    <button type="submit" class="sx-btn sx-btn-gold">Send message <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                                </div>
                            </form>
                            <script>
                            (function () {
                                var subject = document.getElementById('ctSubject');
                                var chips = document.querySelectorAll('[data-topic]');
                                function sync() {
                                    chips.forEach(function (c) { c.setAttribute('aria-pressed', c.dataset.topic === subject.value ? 'true' : 'false'); });
                                }
                                chips.forEach(function (c) {
                                    c.addEventListener('click', function () {
                                        subject.value = subject.value === c.dataset.topic ? '' : c.dataset.topic;
                                        sync();
                                    });
                                });
                                subject.addEventListener('input', sync);
                            })();
                            </script>
                        <?php endif; ?>
                    </section>
                </div>
            </div>
        </section>
    </main>
<?php require __DIR__ . '/includes/site_footer.php';
