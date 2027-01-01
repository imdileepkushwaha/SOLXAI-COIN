<?php
$pageTitle = 'Mining & Rewards';
require_once __DIR__ . '/includes/auth.php';
require_user();

if (!solxai_installed()) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('error', 'Your session expired. Please try again.');
    } else {
        $res = solxai_convert($pdo, (int) $_SESSION['user_id'], (float) ($_POST['solx'] ?? 0));
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    }
    header('Location: mining.php');
    exit;
}

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
$uid = (int) $user['id'];
$balances = wallet_get_balances($pdo, $uid);
$solxBal = (float) ($balances[SOLXAI_WALLET] ?? 0);
$solBal = (float) ($balances[SOLXAI_SOL_WALLET] ?? 0);
$mining = solxai_member_mining($pdo, $uid);
$today = date('Y-m-d');

$ranks = solxai_ranks($pdo, true);
$month = date('Y-m');
$teamBiz = round(solxai_team_business($pdo, $month)[$uid] ?? 0, 2);
$rank = solxai_rank_for($ranks, $teamBiz);
$nextRank = null;
foreach ($ranks as $r) {
    if ((float) $r['min_business'] > $teamBiz) {
        $nextRank = $r;
        break;
    }
}
$stmt = $pdo->prepare('SELECT * FROM solxai_rank_rewards WHERE member_id = ? ORDER BY month_key DESC LIMIT 12');
$stmt->execute([$uid]);
$rankHistory = $stmt->fetchAll() ?: [];

$tours = array_values(array_filter(solxai_tours($pdo, true), static fn ($t) => $t['end_date'] >= $today));
$stmt = $pdo->prepare('SELECT r.*, t.name AS tour_name FROM solxai_tour_rewards r JOIN solxai_tours t ON t.id = r.tour_id WHERE r.member_id = ? ORDER BY r.id DESC');
$stmt->execute([$uid]);
$myTours = $stmt->fetchAll() ?: [];

$canConvert = solxai_enabled() && setting('solxai_convert_enabled', '1') === '1' && wallet_enabled('income');
$bar = static fn (float $v, float $max): string => '<div class="sxm-bar"><span style="width:' . ($max > 0 ? min(100, round($v / $max * 100, 1)) : 0) . '%"></span></div>';
?>
<style>
.sxm-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1rem; margin-bottom: 1rem; }
.sxm-body { padding: 1.1rem 1.25rem; }
.sxm-rows { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: .85rem; margin-bottom: 1rem; }
.sxm-rows > div { padding: .6rem .75rem; border-radius: 12px; border: 1px solid var(--up-border); background: var(--sx-soft, #f8fafc); }
.sxm-rows small { display: block; opacity: .7; font-size: .78rem; }
.sxm-bar { height: 8px; border-radius: 99px; background: rgba(148,163,184,.25); overflow: hidden; margin: .5rem 0; }
.sxm-bar span { display: block; height: 100%; background: linear-gradient(135deg, #ffe08a 0%, #f2bf3c 45%, #c98a12 100%); }
.sxm-note { margin: 0; opacity: .8; font-size: .88rem; }
.sxm-body .up-btn[disabled] { opacity: .5; cursor: not-allowed; }
</style>

<div class="up-page-head">
    <div>
        <span class="up-page-kicker">SOLXAI</span>
        <h1>Mining &amp; Rewards</h1>
        <p>1 SOLX = $<?= e(number_format(solxai_price(), 2)) ?> (half dollar). Daily ROI is converted to SOLX at this price. Mining income is paid <?= e(solxai_payout_days_label()) ?>.</p>
    </div>
    <a href="income-summary.php" class="up-btn up-btn-outline">My Income</a>
</div>

<?php if ($flash): ?>
    <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>

<div class="wal-stats">
    <article class="wal-stat g-navy">
        <div class="wal-stat-copy">
            <span class="wal-stat-label">SOLX Balance</span>
            <strong><?= solxai_coin_text($solxBal) ?></strong>
            <small>≈ <?= currency(solxai_to_usd($solxBal)) ?></small>
        </div>
    </article>
    <article class="wal-stat g-purple">
        <div class="wal-stat-copy">
            <span class="wal-stat-label">SOL Balance</span>
            <strong><?= solxai_coin_text($solBal, 'SOL') ?></strong>
            <small>From rank rewards</small>
        </div>
    </article>
    <article class="wal-stat g-green">
        <div class="wal-stat-copy">
            <span class="wal-stat-label">Rank this month</span>
            <strong><?= e($rank['name'] ?? 'No rank yet') ?></strong>
            <small>Team business <?= currency($teamBiz) ?></small>
        </div>
    </article>
</div>

<div class="sxm-grid">
    <section class="wal-panel">
        <div class="wal-banner is-blue"><div class="wal-banner-main"><div><span class="wal-kicker">Mining</span><h2>My mining package</h2></div></div></div>
        <div class="sxm-body">
            <?php if (!$mining): ?>
                <p class="sxm-note">Activate a package to start mining.</p>
                <a href="activate.php" class="up-btn up-btn-primary" style="margin-top:.75rem">Activate package</a>
            <?php else:
                $total = (int) round((strtotime($mining['end_date']) - strtotime($mining['start_date'])) / 86400) + 1;
                $elapsed = max(0, min($total, (int) round((strtotime($today) - strtotime($mining['start_date'])) / 86400) + 1));
                $status = $mining['status'] === 'active' && $today < $mining['start_date'] ? 'Starting soon' : ucfirst($mining['status']);
            ?>
                <div class="sxm-rows">
                    <div><small>Package</small><strong><?= e($mining['package_name']) ?></strong></div>
                    <div><small>Amount</small><strong><?= currency((float) $mining['amount']) ?></strong></div>
                    <div><small>Daily rate</small><strong><?= e(solxai_num((float) $mining['daily_rate'])) ?>%</strong></div>
                    <div><small>Daily ROI</small><strong><?= currency(solxai_daily_roi_usd((float) $mining['amount'], (float) $mining['daily_rate'])) ?> = <?= solxai_coin_text(solxai_to_coin(solxai_daily_roi_usd((float) $mining['amount'], (float) $mining['daily_rate']))) ?></strong></div>
                    <div><small>Mined</small><strong><?= solxai_coin_text((float) $mining['mined_solx']) ?></strong></div>
                    <div><small>Status</small><strong><?= e($status) ?></strong></div>
                </div>
                <?= $bar($elapsed, $total) ?>
                <p class="sxm-note">Day <?= $elapsed ?> of <?= $total ?> · <?= e(date('d M', strtotime($mining['start_date']))) ?> to <?= e(date('d M Y', strtotime($mining['end_date']))) ?> · <?= (int) $mining['days_paid'] ?> payouts</p>
                <?php if ((float) $mining['cap_usd'] > 0): ?>
                    <?= $bar((float) $mining['mined_usd'], (float) $mining['cap_usd']) ?>
                    <p class="sxm-note">Mining cap: <?= currency((float) $mining['mined_usd']) ?> of <?= currency((float) $mining['cap_usd']) ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="wal-panel">
        <div class="wal-banner is-navy"><div class="wal-banner-main"><div><span class="wal-kicker"><?= e(date('F Y')) ?></span><h2>Monthly rank</h2></div></div></div>
        <div class="sxm-body">
            <div class="sxm-rows">
                <div><small>Team business</small><strong><?= currency($teamBiz) ?></strong></div>
                <div><small>Current rank</small><strong><?= e($rank['name'] ?? '—') ?></strong></div>
                <?php if ($rank): ?>
                <div><small>Expected reward</small><strong><?= solxai_coin_text(solxai_to_coin($teamBiz * (float) $rank['percent'] / 100) + (float) $rank['bonus_solx']) ?><?= (float) $rank['bonus_sol'] > 0 ? ' + ' . solxai_coin_text((float) $rank['bonus_sol'], 'SOL') : '' ?></strong></div>
                <?php endif; ?>
            </div>
            <?php if ($nextRank): ?>
                <?= $bar($teamBiz, (float) $nextRank['min_business']) ?>
                <p class="sxm-note"><?= currency((float) $nextRank['min_business'] - $teamBiz) ?> more team business for <?= e($nextRank['name']) ?>.</p>
            <?php endif; ?>
            <p class="sxm-note" style="margin-top:.5rem">Rank rewards are paid after the month ends.</p>
        </div>
    </section>

    <?php foreach ($tours as $t):
        $biz = solxai_direct_business($pdo, $uid, $t['start_date'], $t['end_date']);
        [$tier, $title] = solxai_tour_tier($t, $biz);
        $hasT2 = (float) $t['tier2_business'] > 0 && $t['tier2_title'] !== '';
        $target = $tier === 0 ? (float) $t['tier1_business'] : ($hasT2 ? (float) $t['tier2_business'] : (float) $t['tier1_business']);
    ?>
    <section class="wal-panel">
        <div class="wal-banner is-green"><div class="wal-banner-main"><div><span class="wal-kicker">Tour reward</span><h2><?= e($t['name']) ?></h2></div></div></div>
        <div class="sxm-body">
            <div class="sxm-rows">
                <div><small>Period</small><strong><?= e(date('d M', strtotime($t['start_date']))) ?> – <?= e(date('d M Y', strtotime($t['end_date']))) ?></strong></div>
                <div><small>Direct business</small><strong><?= currency($biz) ?></strong></div>
                <div><small>Qualified</small><strong><?= e($tier ? $title : 'Not yet') ?></strong></div>
            </div>
            <?= $bar($biz, $target) ?>
            <p class="sxm-note"><?= currency((float) $t['tier1_business']) ?>: <?= e($t['tier1_title']) ?><?= $hasT2 ? ' · ' . currency((float) $t['tier2_business']) . ': ' . e($t['tier2_title']) : '' ?></p>
        </div>
    </section>
    <?php endforeach; ?>

    <?php if ($canConvert): ?>
    <section class="wal-panel">
        <div class="wal-banner is-purple"><div class="wal-banner-main"><div><span class="wal-kicker">Convert</span><h2>SOLX to USDT</h2></div></div></div>
        <form method="post" class="sxm-body">
            <?= csrf_field() ?>
            <div class="up-field">
                <label for="solx">SOLX amount</label>
                <input type="number" id="solx" name="solx" min="0.02" step="0.01" max="<?= e(number_format($solxBal, 2, '.', '')) ?>" required>
            </div>
            <p class="sxm-note" style="margin:.5rem 0 .75rem" id="sxmPreview">Credited to <?= e(wallet_label('income')) ?>.</p>
            <button type="submit" class="up-btn up-btn-primary" <?= $solxBal <= 0 ? 'disabled' : '' ?>>Convert</button>
        </form>
    </section>
    <?php endif; ?>
</div>

<?php if ($rankHistory || $myTours): ?>
<section class="wal-panel">
    <div class="wal-banner is-navy"><div class="wal-banner-main"><div><span class="wal-kicker">History</span><h2>My rewards</h2></div></div></div>
    <div class="wal-table-wrap">
        <table class="wal-table">
            <thead><tr><th>Period</th><th>Reward</th><th>Business</th><th>Details</th></tr></thead>
            <tbody>
            <?php foreach ($rankHistory as $h): ?>
                <tr>
                    <td><?= e(date('M Y', strtotime($h['month_key'] . '-01'))) ?></td>
                    <td><?= e($h['rank_name']) ?> rank</td>
                    <td><?= currency((float) $h['business']) ?></td>
                    <td><?= solxai_coin_text((float) $h['percent_solx'] + (float) $h['bonus_solx']) ?><?= (float) $h['bonus_sol'] > 0 ? ' + ' . solxai_coin_text((float) $h['bonus_sol'], 'SOL') : '' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php foreach ($myTours as $h): ?>
                <tr>
                    <td><?= e($h['tour_name']) ?></td>
                    <td><?= e($h['title']) ?></td>
                    <td><?= currency((float) $h['business']) ?></td>
                    <td><?= e(ucfirst($h['status'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($canConvert): ?>
<script>
(function () {
    var input = document.getElementById('solx'), out = document.getElementById('sxmPreview'), price = <?= json_encode(solxai_price()) ?>;
    input.addEventListener('input', function () {
        var v = parseFloat(input.value) || 0;
        out.textContent = 'You will receive ' + (v * price).toFixed(2) + ' USDT.';
    });
})();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
