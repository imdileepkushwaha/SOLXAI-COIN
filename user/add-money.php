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


$walletHref = 'wallet-topup.php' . ($next !== '' ? '?next=' . rawurlencode($next) : '');
$chipModes = $activeNetworks ?: $modes;
$quickAmounts = array_values(array_filter([100, 250, 500, 1000], static fn ($v) => $v >= $minDeposit));

$utrErr = false;
foreach ($errors as $err) {
    if (stripos($err, 'UTR') !== false || stripos($err, 'hash') !== false || stripos($err, 'reference') !== false) {
        $utrErr = true;
        break;
    }
}

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
?>
<link rel="stylesheet" href="assets/css/add-money.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/add-money.css') ?>">

<div class="up-page-head">
    <div>
        <span class="up-page-kicker">Main Wallet deposit</span>
        <h1>Add Money</h1>
        <p>Send USDT to the company wallet, then share your transaction hash and screenshot for approval.</p>
    </div>
    <div class="up-head-actions">
        <a href="<?= e($walletHref) ?>" class="up-btn up-btn-primary">Main Wallet</a>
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
            <small>Available to use</small>
        </div>
    </article>
    <article class="wal-stat g-orange">
        <span class="wal-stat-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
        </span>
        <div class="wal-stat-copy">
            <span class="wal-stat-label">Pending approval</span>
            <strong><?= currency($pendingSum) ?></strong>
            <small>Awaiting admin approval</small>
        </div>
    </article>
</div>

<div class="am" id="amPage">
    <ol class="am-steps">
        <li><b>1</b><span><strong>Scan &amp; send</strong><small>Transfer USDT to the company wallet</small></span></li>
        <li><b>2</b><span><strong>Submit proof</strong><small>Add the tx hash and screenshot</small></span></li>
        <li><b>3</b><span><strong>Get credited</strong><small>Balance updates after approval</small></span></li>
    </ol>

    <form method="post" enctype="multipart/form-data" class="am-grid" id="amForm">
        <input type="hidden" name="action" value="add_money">
        <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>

        <section class="am-card am-pay">
            <div class="wal-banner am-card-head">
                <div class="wal-banner-main">
                    <span class="wal-banner-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M14 14h3v3h-3zM21 14v.01M14 21h.01M18 21h3v-3"/></svg></span>
                    <div>
                        <span class="wal-kicker">Step 1</span>
                        <h2>Send USDT</h2>
                        <p>Scan the QR code or copy the wallet address.</p>
                    </div>
                </div>
            </div>

            <div class="am-nets" role="radiogroup" aria-label="USDT network">
                <?php foreach ($chipModes as $k => $label): ?>
                    <label class="am-net<?= $form['payment_mode'] === $k ? ' is-on' : '' ?>">
                        <input type="radio" name="payment_mode" value="<?= e($k) ?>" <?= $form['payment_mode'] === $k ? 'checked' : '' ?> data-am-mode>
                        <span class="am-coin" aria-hidden="true">₮</span>
                        <span class="am-net-text">
                            <strong><?= e($label) ?></strong>
                            <small><?= $k === 'BEP20' ? 'BNB Smart Chain' : ($k === 'SOLANA' ? 'Solana' : 'USDT network') ?></small>
                        </span>
                        <span class="am-tick" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l5 5 9-10"/></svg></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <?php if (!$payWallets): ?>
                <div class="am-nowallet">
                    <span aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M14 14h3v3h-3zM21 14v.01M14 21h.01M18 21h3v-3"/></svg></span>
                    <strong>Deposit wallet not available</strong>
                    <p>The company USDT wallet has not been added yet. Please contact support before sending funds.</p>
                </div>
            <?php else: ?>
                <?php foreach ($payWallets as $walletRow):
                    $net = strtoupper((string) ($walletRow['network'] ?? ''));
                    $addr = trim((string) ($walletRow['address'] ?? ''));
                    $qrUrl = usdt_qr_url($walletRow['qr_code'] ?? null);
                    ?>
                    <div class="am-wallet" data-am-wallet="<?= e($net) ?>">
                        <div class="am-qr">
                            <?php if ($qrUrl): ?>
                                <img src="<?= e($qrUrl) ?>" alt="USDT wallet QR">
                            <?php else: ?>
                                <div data-usdt-qr="<?= e($addr) ?>"></div>
                            <?php endif; ?>
                        </div>
                        <span class="am-qr-cap">Scan to pay USDT</span>
                        <div class="am-addr">
                            <small><?= e(usdt_network_label($net)) ?> address</small>
                            <code><?= e($addr) ?></code>
                            <button type="button" class="am-copy" data-am-copy="<?= e($addr) ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>
                                <span>Copy address</span>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($payWallets): ?>
            <div class="am-warn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
                <p>Send only <strong data-am-net-label><?= e($chipModes[$form['payment_mode']] ?? 'USDT BEP20') ?></strong> to this address. Funds sent on another network can be lost.</p>
            </div>
            <?php endif; ?>
        </section>

        <section class="am-card am-details">
            <div class="wal-banner am-card-head">
                <div class="wal-banner-main">
                    <span class="wal-banner-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg></span>
                    <div>
                        <span class="wal-kicker">Step 2</span>
                        <h2>Payment details</h2>
                        <p>Enter the same amount you transferred.</p>
                    </div>
                </div>
            </div>

            <?php if ($errors): ?>
            <div class="am-alert" role="alert" id="amError">
                <?php foreach ($errors as $err): ?>
                    <p><?= e($err) ?></p>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="am-field">
                <label for="amount">Amount</label>
                <div class="am-input am-amount">
                    <input type="number" name="amount" id="amount" min="<?= e((string) $minDeposit) ?>" step="0.01" inputmode="decimal" required value="<?= e((string) $form['amount']) ?>" placeholder="0.00">
                    <span>USDT</span>
                </div>
                <?php if ($quickAmounts): ?>
                <div class="am-quick">
                    <?php foreach ($quickAmounts as $qa): ?>
                        <button type="button" data-am-quick="<?= (int) $qa ?>"><?= number_format($qa) ?></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <small class="am-hint">Minimum deposit <?= e(number_format($minDeposit, 2)) ?> USDT.</small>
            </div>

            <div class="am-field<?= $utrErr ? ' has-error' : '' ?>">
                <label for="utr_reference">Transaction hash</label>
                <div class="am-input am-hash">
                    <input type="text" name="utr_reference" id="utr_reference" maxlength="120" required autocomplete="off" spellcheck="false" value="<?= e($form['utr_reference']) ?>" placeholder="0x…"<?= $utrErr ? ' aria-invalid="true"' : '' ?>>
                    <button type="button" class="am-paste" data-am-paste hidden>Paste</button>
                </div>
                <small class="am-hint" data-am-hash-hint>64-character hash from your wallet. It can start with 0x.</small>
            </div>

            <div class="am-field">
                <label for="payment_proof">Payment proof</label>
                <label class="am-upload" for="payment_proof" data-am-upload>
                    <input type="file" name="payment_proof" id="payment_proof" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                    <span class="am-upload-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        <img alt="" data-am-preview hidden>
                    </span>
                    <span class="am-upload-text">
                        <strong data-am-file>Upload transfer screenshot</strong>
                        <small data-am-file-meta>JPG, PNG or WebP · max 3MB</small>
                    </span>
                    <span class="am-browse" data-am-browse>Browse</span>
                </label>
            </div>

            <div class="am-field">
                <label for="note">Note <em>(optional)</em></label>
                <div class="am-input">
                    <input type="text" name="note" id="note" maxlength="200" value="<?= e($form['note']) ?>" placeholder="Any remark for admin">
                </div>
            </div>

            <div class="am-actions">
                <a href="<?= e($walletHref) ?>" class="am-btn am-btn-line">Cancel</a>
                <button type="submit" class="am-btn am-btn-gold">
                    Submit Request
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </button>
            </div>
        </section>
    </form>

    <section class="am-card am-history">
        <div class="wal-banner am-card-head">
            <div class="wal-banner-main">
                <span class="wal-banner-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                <div>
                    <span class="wal-kicker">History</span>
                    <h2>Recent deposit requests</h2>
                    <p>Your latest 5 deposit requests.</p>
                </div>
            </div>
            <div class="wal-banner-actions">
                <a href="<?= e($walletHref) ?>" class="up-btn up-btn-outline">View all</a>
            </div>
        </div>

        <?php if (!$recentRequests): ?>
            <div class="am-empty">
                <span aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg></span>
                <strong>No deposit requests yet</strong>
                <p>Your submitted deposits will show up here.</p>
            </div>
        <?php else: ?>
            <ul class="am-list">
                <?php foreach ($recentRequests as $rq):
                    $st = (string) ($rq['status'] ?? 'pending');
                    $hash = trim((string) ($rq['utr_reference'] ?? ''));
                    $short = strlen($hash) > 18 ? substr($hash, 0, 8) . '…' . substr($hash, -6) : $hash;
                    ?>
                    <li class="am-row">
                        <span class="am-row-ico is-<?= e($st) ?>" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M6 13l6 6 6-6"/></svg></span>
                        <div class="am-row-main">
                            <strong><?= currency(wallet_topup_credit_amount($rq)) ?></strong>
                            <small>#<?= (int) $rq['id'] ?> · <?= e((string) ($rq['payment_mode'] ?? '—')) ?></small>
                        </div>
                        <code class="am-row-hash" title="<?= e($hash) ?>"><?= e($short !== '' ? $short : '—') ?></code>
                        <span class="am-row-date"><?= e(app_datetime($rq['created_at'], 'd M Y, h:i A')) ?></span>
                        <span class="am-badge is-<?= e($st) ?>"><?= e(ucfirst($st)) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<script>
(function () {
    var root = document.getElementById('amPage');
    if (!root) return;
    var amount = document.getElementById('amount');
    var utr = document.getElementById('utr_reference');
    var proof = document.getElementById('payment_proof');
    var netLabel = root.querySelector('[data-am-net-label]');
    var hashHint = root.querySelector('[data-am-hash-hint]');

    function syncMode() {
        var checked = root.querySelector('[data-am-mode]:checked');
        var mode = checked ? checked.value : 'BEP20';
        root.querySelectorAll('.am-net').forEach(function (chip) {
            chip.classList.toggle('is-on', chip.querySelector('input').checked);
        });
        root.querySelectorAll('[data-am-wallet]').forEach(function (card) {
            card.hidden = card.getAttribute('data-am-wallet') !== mode;
        });
        if (checked && netLabel) netLabel.textContent = checked.closest('.am-net').querySelector('strong').textContent;
        if (utr) utr.placeholder = mode === 'SOLANA' ? 'Solana signature' : '0x…';
        if (hashHint) hashHint.textContent = mode === 'SOLANA'
            ? 'Solana transaction signature from your wallet.'
            : '64-character hash from your wallet. It can start with 0x.';
    }
    root.querySelectorAll('[data-am-mode]').forEach(function (el) { el.addEventListener('change', syncMode); });
    syncMode();

    function copyText(value) {
        if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(value);
        return new Promise(function (resolve, reject) {
            var t = document.createElement('textarea');
            t.value = value;
            t.style.position = 'fixed';
            t.style.opacity = '0';
            document.body.appendChild(t);
            t.select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(t);
            ok ? resolve() : reject();
        });
    }
    root.querySelectorAll('[data-am-copy]').forEach(function (btn) {
        var label = btn.querySelector('span');
        btn.addEventListener('click', function () {
            copyText(btn.getAttribute('data-am-copy') || '').then(function () {
                label.textContent = 'Copied!';
                btn.classList.add('is-copied');
                setTimeout(function () { label.textContent = 'Copy address'; btn.classList.remove('is-copied'); }, 1400);
            }).catch(function () {});
        });
    });

    var quick = root.querySelectorAll('[data-am-quick]');
    function syncQuick() {
        quick.forEach(function (b) {
            b.classList.toggle('is-on', amount.value !== '' && Number(amount.value) === Number(b.getAttribute('data-am-quick')));
        });
    }
    quick.forEach(function (b) {
        b.addEventListener('click', function () {
            amount.value = b.getAttribute('data-am-quick');
            amount.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });
    amount.addEventListener('input', syncQuick);
    syncQuick();

    var paste = root.querySelector('[data-am-paste]');
    if (paste && navigator.clipboard && navigator.clipboard.readText && window.isSecureContext) {
        paste.hidden = false;
        paste.addEventListener('click', function () {
            navigator.clipboard.readText().then(function (t) {
                utr.value = (t || '').trim().slice(0, 120);
                utr.focus();
            }).catch(function () { utr.focus(); });
        });
    }

    var box = root.querySelector('[data-am-upload]');
    var nameEl = root.querySelector('[data-am-file]');
    var metaEl = root.querySelector('[data-am-file-meta]');
    var browse = root.querySelector('[data-am-browse]');
    var preview = root.querySelector('[data-am-preview]');
    var url = null;
    function syncFile() {
        var f = proof.files && proof.files[0];
        if (url) { URL.revokeObjectURL(url); url = null; }
        box.classList.toggle('has-file', !!f);
        box.classList.toggle('is-big', !!f && f.size > 3 * 1024 * 1024);
        if (f) {
            nameEl.textContent = f.name;
            var size = f.size >= 1048576 ? (f.size / 1048576).toFixed(2) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB';
            metaEl.textContent = f.size > 3 * 1024 * 1024 ? size + ' · File is larger than 3MB' : size + ' · Ready to submit';
            browse.textContent = 'Change';
            if (/^image\//.test(f.type)) {
                url = URL.createObjectURL(f);
                preview.src = url;
                preview.hidden = false;
            } else {
                preview.hidden = true;
            }
        } else {
            nameEl.textContent = 'Upload transfer screenshot';
            metaEl.textContent = 'JPG, PNG or WebP · max 3MB';
            browse.textContent = 'Browse';
            preview.hidden = true;
            preview.removeAttribute('src');
        }
    }
    proof.addEventListener('change', syncFile);
    ['dragenter', 'dragover'].forEach(function (ev) {
        box.addEventListener(ev, function (e) { e.preventDefault(); box.classList.add('is-drag'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
        box.addEventListener(ev, function (e) { e.preventDefault(); box.classList.remove('is-drag'); });
    });
    box.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files.length) {
            var dt = new DataTransfer();
            dt.items.add(e.dataTransfer.files[0]);
            proof.files = dt.files;
            syncFile();
        }
    });

    var errBox = document.getElementById('amError');
    if (errBox) {
        try { errBox.scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch (e) {}
        if (utr.getAttribute('aria-invalid') === 'true') setTimeout(function () { utr.focus({ preventScroll: true }); }, 80);
    }
})();
</script>
<?php usdt_qr_scripts('../assets/js'); ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
