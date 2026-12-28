<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/crypto.php';
require_once __DIR__ . '/../includes/usdt_wallet.php';
require_once __DIR__ . '/../includes/wallet_topup.php';
require_superadmin();
$pageTitle = 'USDT & ROI';
crypto_ensure_schema($pdo);
company_usdt_wallets_ensure($pdo);
wallet_topup_ensure_requests_table($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $roiOn = isset($_POST['feature_roi_income']) ? '1' : '0';
    $minDeposit = round(max(0.01, (float) ($_POST['usdt_min_deposit'] ?? 1)), 2);
    $alertAmt = round(max(0, (float) ($_POST['wd_alert_amount'] ?? 500)), 2);
    feature_save($pdo, 'feature_roi_income', $roiOn);
    feature_save($pdo, 'usdt_min_deposit', (string) $minDeposit);
    feature_save($pdo, 'wd_alert_amount', (string) $alertAmt);
    feature_save($pdo, 'currency', 'USDT');
    feature_save($pdo, 'currency_symbol', 'USDT');
    foreach (array_keys(usdt_networks()) as $net) {
        feature_save($pdo, 'usdt_net_' . strtolower($net), isset($_POST['usdt_net_' . strtolower($net)]) ? '1' : '0');
    }
    log_superadmin_activity('crypto_save', 'Updated USDT deposit / ROI settings');
    flash('success', 'Crypto trading settings saved.');
    header('Location: crypto.php');
    exit;
}

require __DIR__ . '/includes/header.php';
$roiOn = feature_enabled('feature_roi_income', true);
$flash = get_flash();
$lastRoi = roi_last_run($pdo);
$minWd = (float) setting('min_withdrawal', '10');
$minDeposit = usdt_min_deposit();
$alertAmt = (float) setting('wd_alert_amount', '500');
$logoUrl = function_exists('company_logo_url') ? company_logo_url() : null;
$activeWallets = company_usdt_wallets($pdo, true);
$pendingDeposits = wallet_topup_pending_count($pdo);
?>
<?php if ($flash): ?>
<div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>

<section class="sa-crypto-hero">
    <div class="sa-crypto-hero-copy">
        <span class="sa-crypto-kicker">Crypto trading</span>
        <h1>USDT &amp; ROI</h1>
        <p>Members scan the company USDT wallet and deposit USDT. Daily ROI is paid from active trading plans.</p>
        <div class="sa-crypto-hero-meta">
            <span>Currency USDT</span>
            <span class="<?= $roiOn ? 'is-on' : 'is-off' ?>">ROI <?= $roiOn ? 'enabled' : 'paused' ?></span>
        </div>
    </div>
    <?php if ($logoUrl): ?>
    <div class="sa-crypto-hero-logo">
        <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
    </div>
    <?php endif; ?>
</section>

<div class="sa-crypto-stats">
    <article class="sa-crypto-stat is-blue">
        <span>Active wallets</span>
        <strong><?= count($activeWallets) ?></strong>
        <small>Company deposit addresses</small>
    </article>
    <article class="sa-crypto-stat is-magenta">
        <span>Daily ROI</span>
        <strong><?= $roiOn ? 'On' : 'Off' ?></strong>
        <small><?= $roiOn ? 'Plans pay from next day' : 'ROI closing is paused' ?></small>
    </article>
    <article class="sa-crypto-stat is-gold">
        <span>Min deposit</span>
        <strong><?= e(number_format($minDeposit, 2)) ?> USDT</strong>
        <small>Add Money request floor</small>
    </article>
    <article class="sa-crypto-stat is-navy">
        <span>Last ROI run</span>
        <strong><?= $lastRoi ? e((string) $lastRoi['roi_date']) : '—' ?></strong>
        <small><?= $lastRoi ? ((int) $lastRoi['members_paid'] . ' members · ' . number_format((float) $lastRoi['total_amount'], 2) . ' USDT') : 'No closing yet' ?></small>
    </article>
</div>

<form method="post" class="sa-crypto-layout" id="saCryptoForm">
    <section class="sa-panel sa-crypto-card">
        <div class="sa-panel-head">
            <div>
                <h2>USDT deposit rules</h2>
                <p>Members send USDT to the company wallet. Credit is 1:1 after admin approval.</p>
            </div>
        </div>
        <div class="sa-panel-body">
            <label class="sa-crypto-label" for="usdt_min_deposit">Minimum deposit (USDT)</label>
            <div class="sa-crypto-rate">
                <input type="number" step="0.01" min="0.01" name="usdt_min_deposit" id="usdt_min_deposit" value="<?= e((string) $minDeposit) ?>" required>
                <em>USDT</em>
            </div>
            <p class="sa-crypto-hint">Pending deposit requests: <?= (int) $pendingDeposits ?>. Add or disable company wallets from Client Admin → USDT Wallets.</p>

            <label class="sa-crypto-label" for="wd_alert_amount">Withdrawal review alert (USDT)</label>
            <div class="sa-crypto-rate">
                <input type="number" step="0.01" min="0" name="wd_alert_amount" id="wd_alert_amount" value="<?= e((string) $alertAmt) ?>">
                <em>USDT</em>
            </div>
            <p class="sa-crypto-hint">Requests at or above this amount are flagged for admin review.</p>

            <div class="sa-crypto-preview" style="margin-top:1rem">
                <?php foreach (usdt_networks() as $net => $label): ?>
                <label class="sa-switch <?= usdt_network_enabled($net) ? 'is-on' : '' ?>" style="margin-bottom:0.6rem">
                    <span class="sa-switch-copy">
                        <strong><?= e($label) ?></strong>
                        <small>Allow member deposits on this network</small>
                    </span>
                    <span class="sa-switch-control">
                        <input type="checkbox" name="usdt_net_<?= e(strtolower($net)) ?>" value="1" <?= usdt_network_enabled($net) ? 'checked' : '' ?>>
                        <span class="sa-switch-track" aria-hidden="true"><span class="sa-switch-thumb"></span></span>
                    </span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="sa-panel sa-crypto-card">
        <div class="sa-panel-head">
            <div>
                <h2>Daily ROI</h2>
                <p>Admin runs ROI Closing. Income credits the Withdrawal Wallet.</p>
            </div>
        </div>
        <div class="sa-panel-body">
            <label class="sa-switch sa-crypto-switch <?= $roiOn ? 'is-on' : '' ?>" for="feature_roi_income" data-crypto-switch>
                <span class="sa-switch-copy">
                    <strong>Enable daily ROI income</strong>
                    <small>Starts the day after plan activation and stops after validity or capping.</small>
                </span>
                <span class="sa-switch-control">
                    <input type="checkbox" name="feature_roi_income" id="feature_roi_income" value="1" <?= $roiOn ? 'checked' : '' ?>>
                    <span class="sa-switch-track" aria-hidden="true"><span class="sa-switch-thumb"></span></span>
                    <span class="sa-switch-state" data-crypto-switch-state><?= $roiOn ? 'ON' : 'OFF' ?></span>
                </span>
            </label>

            <ol class="sa-crypto-steps">
                <li><span>1</span><div><strong>USDT deposit</strong><small>User scans the company wallet QR</small></div></li>
                <li><span>2</span><div><strong>USDT credit</strong><small>Admin approval credits the same USDT amount</small></div></li>
                <li><span>3</span><div><strong>Plan activate</strong><small>Main Wallet buys the trading plan</small></div></li>
                <li><span>4</span><div><strong>ROI + withdraw</strong><small>Daily profit, then USDT payout · min <?= e(number_format($minWd, 2)) ?> USDT</small></div></li>
            </ol>
        </div>
    </section>

    <div class="sa-crypto-actions">
        <p>Currency stays <strong>USDT</strong>. Deposits and payouts use the same USDT amount.</p>
        <button type="submit" class="sa-crypto-save">Save settings</button>
    </div>
</form>

<script>
(function () {
    var sw = document.querySelector('[data-crypto-switch]');
    var swState = document.querySelector('[data-crypto-switch-state]');
    var roiBox = document.getElementById('feature_roi_income');
    function refreshSwitch() {
        if (!sw || !roiBox) return;
        sw.classList.toggle('is-on', roiBox.checked);
        if (swState) swState.textContent = roiBox.checked ? 'ON' : 'OFF';
    }
    if (roiBox) roiBox.addEventListener('change', refreshSwitch);
    refreshSwitch();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
