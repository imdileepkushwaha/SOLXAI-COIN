<?php
$pageTitle = 'Add Money';
require_once __DIR__ . '/../includes/wallet_topup.php';
require_once __DIR__ . '/../includes/utility.php';
require_once __DIR__ . '/includes/auth.php';
require_user();
feature_guard_user_page('add-money');

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

wallet_topup_ensure_requests_table($pdo);
$uid = (int) $user['id'];
$errors = [];

$form = [
    'amount' => $_POST['amount'] ?? '',
    'payment_mode' => $_POST['payment_mode'] ?? 'BEP20',
    'utr_reference' => $_POST['utr_reference'] ?? '',
    'note' => $_POST['note'] ?? '',
];
$modes = wallet_topup_payment_modes();
$formNetwork = usdt_network_from_label((string) $form['payment_mode']);
if ($formNetwork === '' || !isset($modes[$formNetwork])) {
    $form['payment_mode'] = 'BEP20';
} else {
    $form['payment_mode'] = $formNetwork;
}

$next = (string) ($_GET['next'] ?? $_POST['next'] ?? '');
if (!in_array($next, ['shop', 'checkout'], true)) {
    $next = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_money') {
    $amount = function_exists('app_parse_money') ? app_parse_money($_POST['amount'] ?? 0) : (float) ($_POST['amount'] ?? 0);
    $mode = (string) ($_POST['payment_mode'] ?? 'BEP20');
    $utr = trim((string) ($_POST['utr_reference'] ?? ''));
    $note = trim((string) ($_POST['note'] ?? ''));
    $proofPath = null;

    $up = wallet_topup_store_proof($_FILES['payment_proof'] ?? [], $uid);
    if (!$up['ok']) {
        $errors[] = $up['error'] ?? 'Proof upload failed.';
    } else {
        $proofPath = $up['path'];
    }

    if (!$errors) {
        $res = wallet_topup_submit_request($pdo, $uid, $amount, $mode, $utr, $proofPath, $note !== '' ? $note : null);
        if ($res['ok']) {
            flash('success', 'Deposit request submitted. After admin approval, USDT will be credited to your Main Wallet.');
            header('Location: wallet-topup.php' . ($next !== '' ? '?next=' . rawurlencode($next) : ''));
            exit;
        }
        if ($proofPath) {
            $orphan = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $proofPath);
            if (is_file($orphan)) {
                @unlink($orphan);
            }
        }
        $errors[] = $res['error'] ?? 'Could not submit request.';
    }

    $form['amount'] = $_POST['amount'] ?? '';
    $form['payment_mode'] = usdt_network_from_label($mode) ?: 'BEP20';
    if ($form['payment_mode'] !== 'BEP20') {
        $form['payment_mode'] = 'BEP20';
    }
    $form['utr_reference'] = $utr;
    $form['note'] = $note;
}

$balances = wallet_get_balances($pdo, $uid);
$balance = (float) ($balances['topup'] ?? 0);
$pendingSum = wallet_topup_member_pending_sum($pdo, $uid);
$minDeposit = usdt_min_deposit();
$recentRequests = wallet_topup_member_requests($pdo, $uid, 5);

$payWallets = company_usdt_wallets($pdo, true);
$activeNetworks = [];
foreach ($payWallets as $walletRow) {
    $net = strtoupper((string) ($walletRow['network'] ?? ''));
    if (isset($modes[$net])) {
        $activeNetworks[$net] = $modes[$net];
    }
}
if ($activeNetworks && !isset($activeNetworks[$form['payment_mode']])) {
    $form['payment_mode'] = (string) array_key_first($activeNetworks);
}

$modeHints = [
    'BEP20' => 'Scan BEP20',
];
$modeIcons = [
    'BEP20' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/></svg>',
];

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
?>
<div class="up-page-head">
    <div>
        <h1>Add Money</h1>
        <p>Scan the company USDT wallet, send USDT, then submit the transaction hash and screenshot.</p>
    </div>
    <div class="up-head-actions">
        <a href="wallet-topup.php<?= $next !== '' ? '?next=' . rawurlencode($next) : '' ?>" class="up-btn up-btn-outline">Main Wallet</a>
        <a href="wallet.php" class="up-btn up-btn-outline">All Wallets</a>
    </div>
</div>

<?php if ($flash): ?>
    <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>
<?php if (($next === 'shop' || $next === 'checkout') && feature_module_allowed('products')): ?>
<div class="up-alert up-alert-ok">
    Shop flow: submit Add Money here → after approval,
    <?= $next === 'checkout' ? '<a href="purchase-checkout.php?step=payment">complete payment</a>' : '<a href="purchase-product.php">buy products</a>' ?>.
</div>
<?php endif; ?>

<div class="wal-stats">
    <article class="wal-stat g-blue">
        <span class="wal-stat-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
        </span>
        <div class="wal-stat-copy">
            <span class="wal-stat-label">Main Balance</span>
            <strong><?= currency($balance) ?></strong>
            <small>Available after approval</small>
        </div>
    </article>
    <article class="wal-stat g-orange">
        <span class="wal-stat-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
        </span>
        <div class="wal-stat-copy">
            <span class="wal-stat-label">Pending requests</span>
            <strong><?= currency($pendingSum) ?></strong>
            <small>Awaiting admin approval</small>
        </div>
    </article>
</div>

<section class="wal-panel wal-add-page" id="walAddMoneyPage">
    <div class="wal-banner is-blue">
        <div class="wal-banner-main">
            <span class="wal-banner-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
            </span>
            <div>
                <span class="wal-kicker">Fund wallet</span>
                <h2>Deposit USDT</h2>
            </div>
        </div>
    </div>

    <form method="post" enctype="multipart/form-data" class="wal-form-body" id="walAddMoneyForm">
        <input type="hidden" name="action" value="add_money">
        <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>

        <?php if ($errors): ?>
        <div class="wal-dialog-alert" role="alert" id="walAddMoneyError">
            <?php foreach ($errors as $err): ?>
                <p><?= e($err) ?></p>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="up-form-grid">
            <div class="up-field full">
                <label>USDT network</label>
                <div class="wal-mode-grid" data-wal-mode-grid>
                    <?php
                    $chipModes = $activeNetworks ?: $modes;
                    foreach ($chipModes as $k => $label):
                    ?>
                        <label class="wal-mode-chip<?= $form['payment_mode'] === $k ? ' is-on' : '' ?>">
                            <input type="radio" name="payment_mode" value="<?= e($k) ?>" <?= $form['payment_mode'] === $k ? 'checked' : '' ?> data-wal-mode>
                            <span class="wal-mode-ico" aria-hidden="true"><?= $modeIcons[$k] ?? '' ?></span>
                            <span class="wal-mode-text">
                                <strong><?= e($label) ?></strong>
                                <small><?= e($modeHints[$k] ?? 'Scan wallet') ?></small>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="wal-pay-split" data-wal-pay-split>
            <div class="wal-pay-side">
                <div class="wal-pay-section-title">Scan company USDT wallet</div>
                <div class="wal-upi-grid">
                    <?php if (!$payWallets): ?>
                        <div class="wal-upi-empty">No company USDT wallet added yet. Ask admin to add a wallet address.</div>
                    <?php else: ?>
                        <?php foreach ($payWallets as $walletRow):
                            $net = strtoupper((string) ($walletRow['network'] ?? ''));
                            $addr = trim((string) ($walletRow['address'] ?? ''));
                            $qrUrl = usdt_qr_url($walletRow['qr_code'] ?? null);
                            ?>
                            <div class="wal-upi-card" data-wal-wallet="<?= e($net) ?>">
                                <div class="wal-upi-qr-wrap">
                                    <?php if ($qrUrl): ?>
                                        <img src="<?= e($qrUrl) ?>" alt="USDT wallet QR" class="wal-pay-qr">
                                    <?php else: ?>
                                        <div class="wal-pay-qr" data-usdt-qr="<?= e($addr) ?>"></div>
                                    <?php endif; ?>
                                    <span>Scan to pay USDT</span>
                                </div>
                                <div class="wal-upi-id">
                                    <small><?= e(usdt_network_label($net)) ?></small>
                                    <strong><?= e($addr) ?></strong>
                                    <button type="button" class="wal-bank-copy" data-wal-copy="<?= e($addr) ?>">Copy address</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="wal-form-side">
                <div class="wal-pay-section-title">Payment details</div>
                <div class="up-form-grid wal-form-grid">
                    <div class="up-field full">
                        <label for="amount">Amount (USDT)</label>
                        <input type="number" name="amount" id="amount" min="<?= e((string) $minDeposit) ?>" step="0.01" required value="<?= e((string) $form['amount']) ?>" placeholder="Enter USDT amount">
                        <small>Minimum <?= e(number_format($minDeposit, 2)) ?> USDT. Send the same USDT amount to the scanned wallet.</small>
                    </div>
                    <?php
                    $utrErr = false;
                    foreach ($errors as $err) {
                        if (stripos($err, 'UTR') !== false || stripos($err, 'hash') !== false || stripos($err, 'reference') !== false) {
                            $utrErr = true;
                            break;
                        }
                    }
                    ?>
                    <div class="up-field full<?= $utrErr ? ' has-error' : '' ?>" data-wal-utr-wrap>
                        <label for="utr_reference">Transaction hash</label>
                        <input type="text" name="utr_reference" id="utr_reference" maxlength="120" required value="<?= e($form['utr_reference']) ?>" placeholder="64-character tx hash"<?= $utrErr ? ' aria-invalid="true"' : '' ?>>
                        <small>BEP20 hash is 64 characters and can start with 0x.</small>
                    </div>
                    <div class="up-field full" data-wal-proof-wrap>
                        <label>Payment proof</label>
                        <label class="wal-upbox">
                            <input type="file" name="payment_proof" id="payment_proof" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                            <span class="wal-upbox-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            </span>
                            <span class="wal-upbox-text">
                                <strong>Upload USDT transfer screenshot</strong>
                                <span>JPG, PNG or WebP · max 3MB</span>
                                <span data-wal-file-name class="wal-upbox-file"></span>
                            </span>
                        </label>
                    </div>
                    <div class="up-field full">
                        <label for="note">Note (optional)</label>
                        <input type="text" name="note" id="note" maxlength="200" value="<?= e($form['note']) ?>" placeholder="Optional remark">
                    </div>
                </div>
                <div class="wal-add-actions">
                    <a href="wallet-topup.php<?= $next !== '' ? '?next=' . rawurlencode($next) : '' ?>" class="up-btn up-btn-outline">Cancel</a>
                    <button type="submit" class="up-btn up-btn-primary">Submit Request</button>
                </div>
            </div>
        </div>
    </form>
</section>

<section class="wal-panel" style="margin-top:1rem">
    <div class="wal-banner is-navy">
        <div class="wal-banner-main">
            <span class="wal-banner-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
            </span>
            <div>
                <span class="wal-kicker">Tracking</span>
                <h2>Recent deposit requests</h2>
            </div>
        </div>
        <div class="wal-banner-actions">
            <a href="wallet-topup.php" class="up-btn">View all</a>
        </div>
    </div>
    <div class="wal-table-wrap">
        <table class="wal-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Amount</th>
                    <th>Network</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$recentRequests): ?>
                <tr><td colspan="5" class="wal-empty">No deposit requests yet.</td></tr>
            <?php else: foreach ($recentRequests as $rq): ?>
                <tr>
                    <td><?= (int) $rq['id'] ?></td>
                    <td><strong><?= currency(wallet_topup_credit_amount($rq)) ?></strong></td>
                    <td><?= e((string) ($rq['payment_mode'] ?? '—')) ?></td>
                    <td><span class="wal-badge is-<?= e((string) ($rq['status'] ?? 'pending')) ?>"><?= e(ucfirst((string) ($rq['status'] ?? 'pending'))) ?></span></td>
                    <td><?= e(app_datetime($rq['created_at'], 'd M Y, h:i A')) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
(function () {
    var root = document.getElementById('walAddMoneyPage');
    if (!root) return;
    var modeInputs = root.querySelectorAll('[data-wal-mode]');
    var chips = root.querySelectorAll('.wal-mode-chip');
    var utrInput = document.getElementById('utr_reference');
    var proofInput = document.getElementById('payment_proof');
    var fileName = root.querySelector('[data-wal-file-name]');

    function currentMode() {
        var checked = root.querySelector('[data-wal-mode]:checked');
        return checked ? checked.value : 'BEP20';
    }

    function syncMode() {
        var mode = currentMode();
        chips.forEach(function (chip) {
            var inp = chip.querySelector('input');
            chip.classList.toggle('is-on', !!(inp && inp.checked));
        });
        root.querySelectorAll('[data-wal-wallet]').forEach(function (card) {
            card.hidden = card.getAttribute('data-wal-wallet') !== mode;
        });
        if (utrInput) utrInput.required = true;
        if (proofInput) proofInput.required = true;
    }

    modeInputs.forEach(function (el) {
        el.addEventListener('change', syncMode);
    });
    root.querySelectorAll('[data-wal-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var value = btn.getAttribute('data-wal-copy') || '';
            if (!value || !navigator.clipboard) return;
            navigator.clipboard.writeText(value).then(function () {
                var prev = btn.textContent;
                btn.textContent = 'Copied';
                btn.classList.add('is-copied');
                setTimeout(function () {
                    btn.textContent = prev;
                    btn.classList.remove('is-copied');
                }, 1200);
            });
        });
    });
    if (proofInput && fileName) {
        var upbox = proofInput.closest('.wal-upbox');
        proofInput.addEventListener('change', function () {
            var name = proofInput.files && proofInput.files[0] ? proofInput.files[0].name : '';
            fileName.textContent = name;
            if (upbox) upbox.classList.toggle('has-file', !!name);
        });
    }
    syncMode();
    var errBox = document.getElementById('walAddMoneyError');
    if (errBox && utrInput) {
        try { errBox.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } catch (e) {}
        setTimeout(function () { try { utrInput.focus(); } catch (e2) {} }, 80);
    }
})();
</script>
<?php usdt_qr_scripts('../assets/js'); ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
