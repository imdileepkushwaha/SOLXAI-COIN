<?php
require_once __DIR__ . '/config/database.php';

$company = setting('company_name', 'Yuvan Crypto Trading');
$logoUrl = company_logo_url();
$pageTitle = $company . ' — Member & Network Portal';
$pageDescription = $company . ' — referral registration, binary network structure, member services, and administrator-reviewed account activation.';
require __DIR__ . '/includes/site_header.php';

$publicTiers = [
    ['name' => 'Starter', 'pair' => '$5.00'],
    ['name' => 'Basic', 'pair' => '$10.00'],
    ['name' => 'Silver', 'pair' => '$20.00'],
    ['name' => 'Emerald', 'pair' => '$40.00'],
    ['name' => 'Gold', 'pair' => '$80.00'],
    ['name' => 'Diamond', 'pair' => '$160.00'],
];
$cutoffs = [
    ['label' => '12:01 AM – 06:00 AM', 'note' => 'Early window · 1 pair maximum'],
    ['label' => '06:00 AM – 12:00 PM', 'note' => 'Morning window · 1 pair maximum'],
    ['label' => '12:01 PM – 06:00 PM', 'note' => 'Afternoon window · 1 pair maximum'],
    ['label' => '06:01 PM – 12:00 AM', 'note' => 'Evening window · 1 pair maximum'],
];
$tickerItems = [
    'Binary genealogy',
    'Cutoff mechanics',
    'Liability audit',
    'Carry-forward volume',
    'Pair limits',
    'Sponsor paths',
    'Auditable ledger',
    'Member records',
];
?>
        <section id="home" class="public-hero">
            <div class="public-hero-grid">
                <div class="public-copy">
                    <div class="public-eyebrow"><span></span> YUVAN · MEMBER &amp; NETWORK PORTAL</div>
                    <h1>Explore the network.<br><span>Understand every move.</span></h1>
                    <p class="public-lede">A clear member portal for referral registration, binary network structure, member services and administrator-reviewed account activation.</p>
                    <div class="public-actions">
                        <a class="btn btn-primary btn-lg" href="user/login.php">Enter member workspace <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                        <a class="btn btn-outline-light btn-lg" href="#study-model">Explore the network</a>
                    </div>
                    <div class="public-proof">
                        <div><b>01</b><span>Member portal</span></div>
                        <div><b>06</b><span>Configurable tiers</span></div>
                        <div><b>24/7</b><span>Web access</span></div>
                    </div>
                    <div class="public-disclaimer"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> <span>Deposits, plan activation, and withdrawals are reviewed in the member portal before balances move. New here? <a href="user/register.php">Create a member ID</a>.</span></div>
                </div>
                <div class="public-art">
                    <div class="welcome-art-wrap" id="lpPoster">
                        <div class="welcome-orbit orbit-one"></div>
                        <div class="welcome-orbit orbit-two"></div>
                        <div class="home-float-card home-float-top">
                            <span class="home-float-icon"><i class="fa-solid fa-diagram-project" aria-hidden="true"></i></span>
                            <span><small>NETWORK MODEL</small><b>Binary intelligence</b></span>
                            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                        </div>
                        <img class="welcome-poster" src="assets/img/yuvan-welcome-poster.webp" alt="<?= e($company) ?> welcome artwork" width="720" height="900">
                        <div class="art-caption"><span class="art-spark"></span> YUVAN NETWORK PORTAL <span>MEMBER PORTAL</span></div>
                        <div class="home-float-card home-float-bottom">
                            <span class="home-float-icon mint"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
                            <span><small>DATA ENVIRONMENT</small><b>Secure · Role-based</b></span>
                            <i class="fa-solid fa-check" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="v19-ticker" aria-hidden="true">
            <div class="v19-ticker-track">
                <?php for ($loop = 0; $loop < 2; $loop++): ?>
                    <?php foreach ($tickerItems as $item): ?>
                    <span><i class="fa-solid fa-wand-magic-sparkles"></i><?= e($item) ?></span>
                    <?php endforeach; ?>
                <?php endfor; ?>
            </div>
        </div>

        <section id="study-model" class="public-section">
            <div class="section-heading">
                <span class="public-eyebrow">THE STUDY WORKSPACE</span>
                <h2>A clear member journey,<br><em>with accountable review.</em></h2>
                <p>Understand how referrals, placement selection, registration approval and member administration work together.</p>
            </div>
            <div class="feature-grid">
                <article class="public-feature">
                    <div class="feature-icon purple"><i class="fa-solid fa-diagram-project" aria-hidden="true"></i></div>
                    <h3>Binary genealogy</h3>
                    <p>Inspect left and right placement, sponsor paths and progressive network expansion.</p>
                </article>
                <article class="public-feature">
                    <div class="feature-icon cyan"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></div>
                    <h3>Cutoff mechanics</h3>
                    <p>Review cutoff intervals, pair limits, carry-forward and unmatched volume.</p>
                </article>
                <article class="public-feature">
                    <div class="feature-icon gold"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i></div>
                    <h3>Liability audit</h3>
                    <p>Trace every allocation to source records and compare modeled liabilities.</p>
                </article>
                <article class="public-feature">
                    <div class="feature-icon pink"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i></div>
                    <h3>Review requests</h3>
                    <p>Submit withdrawal requests and inspect the administrator's review workflow.</p>
                </article>
            </div>
        </section>

        <section id="tiers" class="public-section tier-section">
            <div class="section-heading">
                <span class="public-eyebrow">CONFIGURABLE ASSUMPTIONS</span>
                <h2>Available study tiers</h2>
                <p>Package names and values are administrator-configured. Confirm all commercial terms and disclosures before enabling any live financial activity.</p>
            </div>
            <div class="tier-grid">
                <?php foreach ($publicTiers as $i => $tier): ?>
                <article class="tier-card tier-<?= (int) $i ?>">
                    <span class="tier-index"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
                    <h3><?= e($tier['name']) ?></h3>
                    <b><?= e($tier['pair']) ?></b>
                    <small>Pair value</small>
                    <div class="tier-line"></div>
                    <span>Study configuration</span>
                </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section id="cutoff-study" class="public-section cutoff-section">
            <div class="section-heading">
                <span class="public-eyebrow">DAILY MATCHING WINDOWS</span>
                <h2>Four checkpoints.<br><em>One clear timeline.</em></h2>
                <p>The system exposes daily matching windows for controlled pair review.</p>
            </div>
            <div class="cutoff-grid">
                <?php foreach ($cutoffs as $i => $slot): ?>
                <article class="cutoff-card">
                    <span>WINDOW 0<?= (int) ($i + 1) ?></span>
                    <i class="fa-regular fa-clock" aria-hidden="true"></i>
                    <b><?= e($slot['label']) ?></b>
                    <small><?= e($slot['note']) ?></small>
                </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section id="how-it-works" class="public-section how-section">
            <div class="section-heading">
                <span class="public-eyebrow">A CLEAR REVIEW PROCESS</span>
                <h2>From referral to reviewed<br><em>study records.</em></h2>
                <p>Every step is visible in the member workflow. A referral does not activate an account automatically.</p>
            </div>
            <div class="how-grid">
                <article class="public-feature how-card">
                    <span class="how-step">01</span>
                    <div class="feature-icon purple"><i class="fa-solid fa-link" aria-hidden="true"></i></div>
                    <h3>Open a referral</h3>
                    <p>A member shares a unique link with the sponsor and preferred left or right side already attached.</p>
                </article>
                <article class="public-feature how-card">
                    <span class="how-step">02</span>
                    <div class="feature-icon cyan"><i class="fa-solid fa-user-pen" aria-hidden="true"></i></div>
                    <h3>Submit registration</h3>
                    <p>The applicant provides profile and login details. The new ID is created and can then sign in to the member area.</p>
                </article>
                <article class="public-feature how-card">
                    <span class="how-step">03</span>
                    <div class="feature-icon gold"><i class="fa-solid fa-user-shield" aria-hidden="true"></i></div>
                    <h3>Admin approval</h3>
                    <p>An administrator checks activation, deposits, and chooses an available placement in the binary tree when review is required.</p>
                </article>
                <article class="public-feature how-card">
                    <span class="how-step">04</span>
                    <div class="feature-icon pink"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></div>
                    <h3>Explore the model</h3>
                    <p>Members can access their network, activity history and member reports.</p>
                </article>
            </div>
        </section>

        <section id="workspace-tools" class="public-section tools-section">
            <div class="section-heading">
                <span class="public-eyebrow">ONE STUDY PORTAL · DISTINCT WORKSPACES</span>
                <h2>Tools for every part<br><em>of the model.</em></h2>
                <p>Role-based workspaces keep member information separate from administrator controls.</p>
            </div>
            <div class="tools-grid">
                <article class="public-feature tool-feature">
                    <div class="feature-icon purple"><i class="fa-solid fa-diagram-project" aria-hidden="true"></i></div>
                    <h3>Network explorer</h3>
                    <p>View sponsor relationships, left and right legs, team depth and progressive genealogy branches.</p>
                    <span class="tool-tag">MEMBER + ADMIN</span>
                </article>
                <article class="public-feature tool-feature">
                    <div class="feature-icon cyan"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></div>
                    <h3>Review queue</h3>
                    <p>Keep deposit, activation, and withdrawal requests separate until an administrator confirms approval.</p>
                    <span class="tool-tag">ADMIN CONTROL</span>
                </article>
                <article class="public-feature tool-feature">
                    <div class="feature-icon gold"><i class="fa-solid fa-book-open" aria-hidden="true"></i></div>
                    <h3>Activity ledger</h3>
                    <p>Trace wallet entries, liabilities and credits with their descriptive records.</p>
                    <span class="tool-tag">AUDITABLE</span>
                </article>
                <article class="public-feature tool-feature">
                    <div class="feature-icon pink"><i class="fa-solid fa-chart-pie" aria-hidden="true"></i></div>
                    <h3>Reports &amp; analytics</h3>
                    <p>Compare member counts, package distributions, sponsor activity and transaction summaries.</p>
                    <span class="tool-tag">REPORTING</span>
                </article>
                <article class="public-feature tool-feature">
                    <div class="feature-icon cyan"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></div>
                    <h3>Role-based access</h3>
                    <p>Member and administrator portals use separate login routes and server-checked permissions.</p>
                    <span class="tool-tag">ACCESS CONTROL</span>
                </article>
                <article class="public-feature tool-feature">
                    <div class="feature-icon purple"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i></div>
                    <h3>Member data controls</h3>
                    <p>Administrators manage member records, KYC, and account status from the admin workspace.</p>
                    <span class="tool-tag">ADMIN CONTROL</span>
                </article>
            </div>
        </section>

        <section id="responsible-study" class="public-section responsible-section">
            <div class="responsible-panel">
                <div class="responsible-icon"><i class="fa-solid fa-shield-heart" aria-hidden="true"></i></div>
                <div>
                    <span class="public-eyebrow">IMPORTANT · MEMBER NOTICE</span>
                    <h2>Review the terms<br><em>before you deposit.</em></h2>
                    <p>This portal accepts USDT deposits by wallet QR scan, and records plan and network income according to administrator settings. Displayed figures follow live wallet records. Withdrawals require a valid address and administrator approval.</p>
                    <div class="responsible-points">
                        <span><i class="fa-solid fa-check" aria-hidden="true"></i> USDT deposits reviewed</span>
                        <span><i class="fa-solid fa-check" aria-hidden="true"></i> Admin-reviewed payouts</span>
                        <span><i class="fa-solid fa-check" aria-hidden="true"></i> Plan terms shown in wallet</span>
                    </div>
                </div>
            </div>
        </section>

        <section id="study-faq" class="public-section faq-section">
            <div class="section-heading">
                <span class="public-eyebrow">QUICK GUIDE</span>
                <h2>Frequently asked<br><em>questions.</em></h2>
            </div>
            <div class="faq-grid">
                <article class="faq-card">
                    <span class="faq-mark purple" aria-hidden="true">01</span>
                    <div class="faq-copy">
                        <h3>Is this a real investment or payment platform?</h3>
                        <p>Yes. Members scan the company USDT wallet, send USDT, and receive the same USDT credit after review. They can then activate a plan and request a withdrawal. Payouts stay pending until an administrator approves them.</p>
                    </div>
                </article>
                <article class="faq-card">
                    <span class="faq-mark cyan" aria-hidden="true">02</span>
                    <div class="faq-copy">
                        <h3>Can a referral sign up immediately access the member area?</h3>
                        <p>Yes. After registration, the member ID can sign in. Activation, deposits, and withdrawals still go through administrator review.</p>
                    </div>
                </article>
                <article class="faq-card">
                    <span class="faq-mark gold" aria-hidden="true">03</span>
                    <div class="faq-copy">
                        <h3>Why are there separate member and admin login URLs?</h3>
                        <p>Each portal has its own entry point and role validation. A member account cannot sign in through the administrator portal.</p>
                    </div>
                </article>
                <article class="faq-card">
                    <span class="faq-mark pink" aria-hidden="true">04</span>
                    <div class="faq-copy">
                        <h3>Can member data be cleared?</h3>
                        <p>Member records, KYC, and wallet requests are managed by an authenticated administrator. A member account cannot clear application data.</p>
                    </div>
                </article>
            </div>
        </section>
<?php
require_once __DIR__ . '/includes/website.php';
website_render_popup_sequence($pdo);
require __DIR__ . '/includes/site_footer.php';
