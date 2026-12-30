<?php
require_once __DIR__ . '/config/database.php';

$company = setting('company_name', 'SOLXAI Coin');
if (stripos($company, 'yuvan') !== false) {
    $company = 'SOLXAI Coin';
}
$logoUrl = company_logo_url();
$pageTitle = $company . ' — Smart Mining · Strong Team · Bright Future';
$pageDescription = $company . ' — 50 million total supply, mining package rewards, direct and level referral income, monthly ranking rewards and Goa tour rewards.';
require __DIR__ . '/includes/site_header.php';

$packages = [
    ['name' => 'Package 1', 'amount' => 100, 'rate' => 0.5, 'tone' => 'blue'],
    ['name' => 'Package 2', 'amount' => 250, 'rate' => 1, 'tone' => 'green'],
    ['name' => 'Package 3', 'amount' => 500, 'rate' => 2, 'tone' => 'gold'],
    ['name' => 'Package 4', 'amount' => 1000, 'rate' => 3, 'tone' => 'violet'],
];
$miningDays = 22;
$levels = [
    ['from' => 'L1', 'to' => '', 'rate' => 5, 'tone' => 'green'],
    ['from' => 'L2', 'to' => '', 'rate' => 3, 'tone' => 'blue'],
    ['from' => 'L3', 'to' => 'L5', 'rate' => 2, 'tone' => 'gold'],
    ['from' => 'L6', 'to' => 'L10', 'rate' => 1, 'tone' => 'violet'],
    ['from' => 'L11', 'to' => 'L15', 'rate' => 0.5, 'tone' => 'pink'],
];
$ranks = [
    ['name' => 'Bronze', 'business' => 1000, 'rate' => 1, 'solx' => 25, 'sol' => 0, 'tone' => 'bronze', 'icon' => 'fa-shield-halved'],
    ['name' => 'Silver', 'business' => 2500, 'rate' => 1.5, 'solx' => 100, 'sol' => 2, 'tone' => 'silver', 'icon' => 'fa-shield-halved'],
    ['name' => 'Gold', 'business' => 5000, 'rate' => 2, 'solx' => 250, 'sol' => 5, 'tone' => 'gold', 'icon' => 'fa-shield-halved'],
    ['name' => 'Emerald', 'business' => 10000, 'rate' => 3, 'solx' => 250, 'sol' => 10, 'tone' => 'emerald', 'icon' => 'fa-gem'],
    ['name' => 'Diamond', 'business' => 25000, 'rate' => 4, 'solx' => 1000, 'sol' => 25, 'tone' => 'diamond', 'icon' => 'fa-gem'],
    ['name' => 'Crown', 'business' => 50000, 'rate' => 5, 'solx' => 2500, 'sol' => 100, 'tone' => 'crown', 'icon' => 'fa-crown'],
];
$tours = [
    ['business' => 5000, 'title' => 'Goa Tour', 'detail' => '3 nights / 4 days', 'icon' => 'fa-user', 'tone' => 'green'],
    ['business' => 10000, 'title' => 'Goa Tour with Spouse', 'detail' => '3 nights / 4 days with spouse', 'icon' => 'fa-user-group', 'tone' => 'pink'],
];
$coinDetails = [
    ['Coin name', 'SOLXAI Coin', 'fa-coins', 'gold'],
    ['Coin symbol', 'SOLX', 'fa-hashtag', 'blue'],
    ['Total supply', '50 Million', 'fa-layer-group', 'violet'],
    ['Mining schedule', '30 × 24 Hours', 'fa-microchip', 'green'],
    ['Income days', $miningDays . ' days / month', 'fa-calendar-check', 'pink'],
    ['Minimum package', '$100', 'fa-wallet', 'gold'],
    ['Daily reward', '0.5% – 3%', 'fa-chart-line', 'blue'],
    ['Rank rewards', 'SOLX + SOL', 'fa-crown', 'violet'],
];
$roadmap = [
    ['Phase 01', 'Foundation', 'fa-seedling', 'gold', ['SOLXAI Coin launch', 'Member platform setup', 'Mining packages go live']],
    ['Phase 02', 'Community Growth', 'fa-users', 'blue', ['Referral and level rewards', 'Monthly ranking rewards', 'Community onboarding']],
    ['Phase 03', 'Ecosystem Expansion', 'fa-network-wired', 'violet', ['Wider SOLX utility', 'Stronger wallet tools', 'Strategic partnerships']],
    ['Phase 04', 'Global Reach', 'fa-earth-asia', 'green', ['International community', 'Exchange listing efforts', 'Long-term ecosystem growth']],
];
$tickerItems = [
    ['Total supply', '50 Million'],
    ['Mining', '30 × 24 Hours'],
    ['Income count', '22 Days'],
    ['Direct referral', '10%'],
    ['Level income', 'L1 – L15'],
    ['Ranking', 'Bronze to Crown'],
    ['Tour', 'Goa 3N / 4D'],
];
$faqs = [
    ['What is the total supply of SOLXAI Coin?', 'SOLXAI Coin has a total supply of 50 million.', 'fa-coins', 'gold', 'Supply'],
    ['How are mining package rewards counted?', 'Mining runs 30 × 24 hours, and income is counted for 22 days per month. Daily rewards range from 0.5% on the $100 package to 3% on the $1,000 package.', 'fa-microchip', 'blue', 'Mining'],
    ['How much is the direct referral reward?', 'The direct referral reward is 10%.', 'fa-user-plus', 'green', 'Referral'],
    ['How does level referral income work?', 'Level income covers 15 levels: L1 earns 5%, L2 earns 3%, L3 to L5 earn 2%, L6 to L10 earn 1%, and L11 to L15 earn 0.5%.', 'fa-sitemap', 'violet', 'Levels'],
    ['What are the monthly ranking rewards?', 'There are six ranks from Bronze ($1,000 business) to Crown ($50,000 business). Each rank pays a percentage reward plus SOLX coins, and Silver onwards also includes SOL coins.', 'fa-crown', 'gold', 'Ranking'],
    ['How do I qualify for the Goa tour?', 'Reach $5,000 in direct business for a 3 night / 4 day Goa tour, or $10,000 in direct business for the same tour with your spouse.', 'fa-plane', 'pink', 'Tour'],
];

// Decorative candlestick series for the hero terminal.
$candles = [];
$price = 150;
$seed = 7;
for ($i = 0; $i < 34; $i++) {
    $seed = ($seed * 1103515245 + 12345) % 2147483648;
    $move = (($seed >> 8) % 21) - 12;
    $open = $price;
    $close = max(40, min(190, $price + $move));
    $candles[] = [$open, $close, min($open, $close) - 6 - ($i % 4) * 2, max($open, $close) + 5 + ($i % 3) * 3];
    $price = $close;
}
$pct = static fn ($v): string => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
?>
    <main>
        <section id="home" class="sx-hero">
            <div class="sx-hero-grid sx-wrap">
                <div class="sx-hero-copy">
                    <div class="sx-pill"><span></span> Smart Mining · Strong Team · Bright Future</div>
                    <h1>Mining today, win tomorrow with <span>SOLXAI Coin</span></h1>
                    <p class="sx-lede">Start mining from $100, grow your team with referral and level income, and unlock monthly ranking and Goa tour rewards.</p>
                    <div class="sx-actions">
                        <a class="sx-btn sx-btn-gold" href="user/register.php">Start mining <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                        <a class="sx-btn sx-btn-ghost" href="#packages">View packages</a>
                    </div>
                    <dl class="sx-stats">
                        <div><dt>Total supply</dt><dd>50 Million</dd></div>
                        <div><dt>Mining</dt><dd>30 × 24 Hrs</dd></div>
                        <div><dt>Income count</dt><dd>22 Days</dd></div>
                    </dl>
                </div>

                <div class="sx-terminal" id="lpPoster">
                    <div class="sx-term-head">
                        <div class="sx-pair">
                            <?php if ($logoUrl): ?>
                            <span class="sx-brand-mark"><img src="<?= e($logoUrl) ?>" alt=""></span>
                            <?php endif; ?>
                            <div><b>SOLXAI Mining</b><small>Illustrative chart</small></div>
                        </div>
                        <span class="sx-live"><i></i> 30 × 24</span>
                    </div>
                    <svg class="sx-chart" viewBox="0 0 520 230" preserveAspectRatio="none" aria-hidden="true">
                        <defs>
                            <linearGradient id="sxArea" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0" stop-color="#1e90ff" stop-opacity=".35"/>
                                <stop offset="1" stop-color="#1e90ff" stop-opacity="0"/>
                            </linearGradient>
                        </defs>
                        <?php for ($g = 1; $g < 5; $g++): ?>
                        <line x1="0" x2="520" y1="<?= $g * 46 ?>" y2="<?= $g * 46 ?>" class="sx-gridline"/>
                        <?php endfor; ?>
                        <?php
                        $line = [];
                        foreach ($candles as $i => $c) {
                            $line[] = (12 + $i * 15) . ',' . $c[1];
                        }
                        ?>
                        <polygon points="12,230 <?= implode(' ', $line) ?> <?= 12 + (count($candles) - 1) * 15 ?>,230" fill="url(#sxArea)"/>
                        <?php foreach ($candles as $i => [$o, $c, $hi, $lo]): $x = 12 + $i * 15; ?>
                        <g class="<?= $c <= $o ? 'up' : 'down' ?>">
                            <line x1="<?= $x ?>" x2="<?= $x ?>" y1="<?= $hi ?>" y2="<?= $lo ?>"/>
                            <rect x="<?= $x - 4 ?>" y="<?= min($o, $c) ?>" width="8" height="<?= max(2, abs($c - $o)) ?>" rx="1.5"/>
                        </g>
                        <?php endforeach; ?>
                    </svg>

                    <div class="sx-calc" data-calc data-days="<?= $miningDays ?>">
                        <div class="sx-calc-top">
                            <span>Mining reward calculator</span>
                            <small><?= $miningDays ?> income days / month</small>
                        </div>
                        <div class="sx-calc-tabs" role="group" aria-label="Choose a package">
                            <?php foreach ($packages as $i => $p): ?>
                            <button type="button" data-amount="<?= $p['amount'] ?>" data-rate="<?= $p['rate'] ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>">$<?= number_format($p['amount']) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <div class="sx-calc-out" aria-live="polite">
                            <div><small>Daily rate</small><b data-out="rate">0.5%</b></div>
                            <div><small>Per day</small><b data-out="day">$0.50</b></div>
                            <div><small>Per month</small><b data-out="month">$11.00</b></div>
                        </div>
                        <a class="sx-btn sx-btn-blue" href="user/register.php">Activate package</a>
                    </div>
                </div>
            </div>
        </section>

        <div class="v19-ticker" aria-hidden="true">
            <div class="v19-ticker-track">
                <?php for ($loop = 0; $loop < 2; $loop++): ?>
                <div class="sx-ticker-group">
                    <?php foreach ($tickerItems as [$k, $v]): ?>
                    <span><i class="fa-solid fa-coins"></i><b><?= e($k) ?></b><?= e($v) ?></span>
                    <?php endforeach; ?>
                </div>
                <?php endfor; ?>
            </div>
        </div>

        <section id="coin" class="sx-section sx-wrap">
            <div class="sx-heading">
                <span class="public-eyebrow">Coin Details</span>
                <h2>Know <em>SOLXAI Coin</em></h2>
                <p>Key facts about the coin, its supply and how mining rewards work.</p>
            </div>
            <div class="sx-coin-grid">
                <div class="sx-coin-hero">
                    <?php if ($logoUrl): ?>
                    <span class="sx-brand-mark sx-coin-mark"><img src="<?= e($logoUrl) ?>" alt=""></span>
                    <?php endif; ?>
                    <h3>SOLXAI Coin</h3>
                    <span class="sx-coin-sym">SOLX</span>
                    <div class="sx-coin-supply">
                        <small>Total coin supply</small>
                        <b>50,000,000</b>
                    </div>
                    <a class="sx-btn sx-btn-gold" href="#packages">Explore mining <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                </div>
                <dl class="sx-coin-list">
                    <?php foreach ($coinDetails as [$label, $value, $icon, $tone]): ?>
                    <div class="tone-<?= e($tone) ?>">
                        <span class="sx-icon <?= e($tone) ?>"><i class="fa-solid <?= e($icon) ?>" aria-hidden="true"></i></span>
                        <dt><?= e($label) ?></dt>
                        <dd><?= e($value) ?></dd>
                    </div>
                    <?php endforeach; ?>
                </dl>
            </div>
        </section>

        <section id="packages" class="sx-section sx-band">
            <div class="sx-wrap">
            <div class="sx-heading">
                <span class="public-eyebrow">Mining Package Rewards</span>
                <h2>Choose your <em>mining package</em></h2>
                <p>Mining runs 30 × 24 hours. Income is counted for <?= $miningDays ?> days per month.</p>
            </div>
            <div class="sx-packages">
                <?php foreach ($packages as $i => $p):
                    $daily = $p['amount'] * $p['rate'] / 100; ?>
                <article class="sx-package<?= $i === 2 ? ' is-featured' : '' ?>">
                    <?php if ($i === 2): ?><span class="sx-badge">Popular</span><?php endif; ?>
                    <span class="sx-icon <?= e($p['tone']) ?> sx-num"><?= $i + 1 ?></span>
                    <h3><?= e($p['name']) ?></h3>
                    <div class="sx-price">$<?= number_format($p['amount']) ?></div>
                    <div class="sx-rate"><b><?= $pct($p['rate']) ?></b> × <?= $miningDays ?> days per month</div>
                    <ul>
                        <li><span>Daily reward</span><b>$<?= number_format($daily, 2) ?></b></li>
                        <li><span>Monthly reward</span><b>$<?= number_format($daily * $miningDays, 2) ?></b></li>
                        <li><span>Income days</span><b><?= $miningDays ?> / month</b></li>
                    </ul>
                    <a class="sx-btn <?= $i === 2 ? 'sx-btn-gold' : 'sx-btn-ghost' ?>" href="user/register.php">Choose <?= e($p['name']) ?></a>
                </article>
                <?php endforeach; ?>
            </div>
            </div>
        </section>

        <section id="referrals" class="sx-section">
            <div class="sx-wrap">
                <div class="sx-heading">
                    <span class="public-eyebrow">Referral Income</span>
                    <h2>Build a <em>strong team</em></h2>
                    <p>Earn from your direct referrals and across 15 levels of your team.</p>
                </div>
                <div class="sx-reward-split">
                    <article class="sx-card sx-direct">
                        <span class="sx-icon green"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
                        <h3>Direct Referrals Rewards</h3>
                        <div class="sx-big">10%</div>
                        <p>Earn a 10% reward on every member you refer directly.</p>
                        <a class="sx-btn sx-btn-ghost" href="user/register.php">Get your referral link <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    </article>
                    <article class="sx-card sx-levels">
                        <h3>Level Referrals Income</h3>
                        <ul>
                            <?php foreach ($levels as $l): ?>
                            <li class="tone-<?= e($l['tone']) ?>">
                                <span><em><?= e($l['from']) ?></em><?= $l['to'] ? ' to ' . e($l['to']) : '' ?></span>
                                <i style="--w: <?= $l['rate'] * 20 ?>%"></i>
                                <b><?= $pct($l['rate']) ?></b>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </article>
                </div>
            </div>
        </section>

        <section id="ranking" class="sx-section sx-band">
            <div class="sx-wrap">
            <div class="sx-heading">
                <span class="public-eyebrow">Monthly Ranking Level Rewards</span>
                <h2>Climb from Bronze to <em>Crown</em></h2>
                <p>Reach the business target to earn a percentage reward, SOLX coins and SOL coins.</p>
            </div>
            <div class="sx-ranks">
                <?php foreach ($ranks as $r): ?>
                <article class="sx-rankcard <?= e($r['tone']) ?>">
                    <h3><?= e($r['name']) ?></h3>
                    <span class="sx-rankicon"><i class="fa-solid <?= e($r['icon']) ?>" aria-hidden="true"></i></span>
                    <div class="sx-rankbiz">$<?= number_format($r['business']) ?></div>
                    <small>Business</small>
                    <div class="sx-rankrate"><?= $pct($r['rate']) ?></div>
                    <p>+ <?= number_format($r['solx']) ?> SOLX Coin</p>
                    <?php if ($r['sol']): ?><p class="sx-sol">+ <?= number_format($r['sol']) ?> SOL Coin</p><?php endif; ?>
                </article>
                <?php endforeach; ?>
            </div>
            </div>
        </section>

        <section id="tour" class="sx-section">
            <div class="sx-wrap">
                <div class="sx-heading">
                    <span class="public-eyebrow">Tour Rewards</span>
                    <h2>Win a trip to <em>Goa</em></h2>
                    <p>Hit your direct business target and enjoy a 3 night / 4 day Goa tour.</p>
                </div>
                <div class="sx-tour-grid">
                    <?php foreach ($tours as $i => $t): ?>
                    <?php if ($i === 1): ?><span class="sx-or">OR</span><?php endif; ?>
                    <article class="sx-card sx-tour tone-<?= e($t['tone']) ?>">
                        <span class="sx-icon <?= e($t['tone']) ?>"><i class="fa-solid <?= e($t['icon']) ?>" aria-hidden="true"></i></span>
                        <small>Direct business</small>
                        <div class="sx-tour-amt">$<?= number_format($t['business']) ?></div>
                        <h3><i class="fa-solid fa-plane" aria-hidden="true"></i> <?= e($t['title']) ?></h3>
                        <p><?= e($t['detail']) ?></p>
                    </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section id="how-it-works" class="sx-section sx-band">
            <div class="sx-wrap">
            <div class="sx-heading">
                <span class="public-eyebrow">How it works</span>
                <h2>Start in <em>four steps</em></h2>
            </div>
            <ol class="sx-steps">
                <li><span>01</span><h3>Create account</h3><p>Register with a referral link and get your member ID.</p></li>
                <li><span>02</span><h3>Activate package</h3><p>Choose a mining package from $100 to $1,000.</p></li>
                <li><span>03</span><h3>Earn rewards</h3><p>Receive mining rewards on 22 days every month.</p></li>
                <li><span>04</span><h3>Grow your team</h3><p>Refer members to unlock referral, ranking and tour rewards.</p></li>
            </ol>
            <div class="sx-features">
                <article class="sx-card">
                    <span class="sx-icon blue"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
                    <h3>Secure Technology</h3>
                    <p>Protected accounts, a clear wallet ledger and reviewed withdrawals.</p>
                </article>
                <article class="sx-card">
                    <span class="sx-icon violet"><i class="fa-solid fa-user-group" aria-hidden="true"></i></span>
                    <h3>Strong Community</h3>
                    <p>A team network that rewards you across 15 levels.</p>
                </article>
                <article class="sx-card">
                    <span class="sx-icon green"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></span>
                    <h3>Passive Income</h3>
                    <p>Daily mining rewards counted on 22 days each month.</p>
                </article>
                <article class="sx-card">
                    <span class="sx-icon gold"><i class="fa-solid fa-coins" aria-hidden="true"></i></span>
                    <h3>Grow Together</h3>
                    <p>Grow together and prosper together with SOLXAI.</p>
                </article>
            </div>
            </div>
        </section>

        <section id="roadmap" class="sx-section sx-roadmap">
            <div class="sx-wrap">
                <div class="sx-heading">
                    <span class="public-eyebrow">Roadmap</span>
                    <h2>Our Strategy &amp; <em>Planning Roadmap</em></h2>
                    <p>The phases guiding how we plan to build and grow the SOLXAI ecosystem.</p>
                </div>
                <ol class="sx-road">
                    <?php foreach ($roadmap as [$phase, $title, $icon, $tone, $items]): ?>
                    <li class="tone-<?= e($tone) ?>">
                        <span class="sx-road-dot"><i class="fa-solid <?= e($icon) ?>" aria-hidden="true"></i></span>
                        <div class="sx-road-card">
                            <small><?= e($phase) ?></small>
                            <h3><?= e($title) ?></h3>
                            <ul>
                                <?php foreach ($items as $item): ?>
                                <li><i class="fa-solid fa-check" aria-hidden="true"></i><?= e($item) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ol>
            </div>
        </section>

        <section id="faq" class="sx-section sx-band sx-faq">
            <div class="sx-wrap sx-faq-grid">
                <div class="sx-faq-intro">
                    <div class="sx-heading">
                        <span class="public-eyebrow">FAQ</span>
                        <h2>Got questions? <em>We have answers.</em></h2>
                        <p>Quick answers about mining, referral income, ranking rewards and the Goa tour.</p>
                    </div>
                    <div class="sx-faq-help">
                        <span class="sx-icon gold"><i class="fa-solid fa-headset" aria-hidden="true"></i></span>
                        <h3>Still have a question?</h3>
                        <p>Our support team is happy to help you with anything about the plan.</p>
                        <a class="sx-btn sx-btn-gold" href="contact.php">Contact support <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    </div>
                </div>
                <div class="sx-faq-list">
                    <?php foreach ($faqs as $i => [$q, $a, $icon, $tone, $tag]): ?>
                    <details class="tone-<?= e($tone) ?>" name="sx-faq"<?= $i === 0 ? ' open' : '' ?>>
                        <summary>
                            <span class="sx-faq-ico"><i class="fa-solid <?= e($icon) ?>" aria-hidden="true"></i></span>
                            <span class="sx-faq-q"><small><?= e($tag) ?></small><?= e($q) ?></span>
                            <span class="sx-faq-toggle"><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></span>
                        </summary>
                        <div class="sx-faq-a"><p><?= e($a) ?></p></div>
                    </details>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="sx-wrap sx-cta-wrap">
            <div class="sx-cta">
                <?php if ($logoUrl): ?>
                <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?> logo" width="220" height="220" loading="lazy">
                <?php endif; ?>
                <div>
                    <h2>Mining today, win tomorrow</h2>
                    <p>Join <?= e($company) ?> and start your mining journey. Review all plan terms before depositing, as digital assets carry risk.</p>
                </div>
                <a class="sx-btn sx-btn-gold" href="user/register.php">Create account <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
        </section>
    </main>
<?php
require_once __DIR__ . '/includes/website.php';
website_render_popup_sequence($pdo);
require __DIR__ . '/includes/site_footer.php';
