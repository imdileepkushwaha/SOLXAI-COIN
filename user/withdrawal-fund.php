<?php
$pageTitle = 'USDT Withdrawal';
require_once __DIR__ . '/../includes/withdrawal.php';
require_once __DIR__ . '/../includes/usdt_wallet.php';
require_once __DIR__ . '/../includes/kyc.php';
require_once __DIR__ . '/../includes/wallet.php';

require_once __DIR__ . '/includes/auth.php';
require_user();
feature_guard_user_page('withdrawal-fund');

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

member_usdt_payout_ensure($pdo);
$user = current_user($pdo, true) ?: $user;
$uid = (int) $user['id'];
$errors = [];
$minAmt = wd_min_amount();
$maxAmt = wd_max_amount();
$wallet = (float) $user['wallet_balance'];
$wdWalletLabel = function_exists('wallet_label') ? wallet_label('income') : 'Withdrawal Wallet';
$pendingSum = wd_pending_sum($pdo, $uid);
$available = wd_available_balance($pdo, $user);
$withdrawMax = $available;
if ($maxAmt > 0) {
    $withdrawMax = min($available, $maxAmt);
}
$prefills = wd_kyc_bank_prefills($pdo, $uid);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $prefills) {
    $formPrefillMethod = (string) ($prefills['method'] ?? '');
    $formPrefillDetails = (string) ($prefills['details'] ?? '');
} else {
    $formPrefillMethod = '';
    $formPrefillDetails = '';
}
$tdsPct = wd_tds_percent();
$feePct = wd_fee_percent();
$sampleBreak = wd_calc_breakdown($pdo, max($minAmt, 1000));
$kycGate = wd_kyc_gate_check($pdo, $uid);
$kycBlocked = !$kycGate['ok'];

$allowedMethods = wd_allowed_methods();
$defaultMethod = $allowedMethods[0] ?? 'USDT BEP20';
$savedPayoutAddress = trim((string) ($user['usdt_payout_address'] ?? ''));
$payoutLocked = $savedPayoutAddress !== '';
$form = [
    'amount' => $_POST['amount'] ?? '',
    'payment_method' => $_POST['payment_method'] ?? $defaultMethod,
    'account_details' => $_POST['account_details'] ?? '',
];
if (!in_array($form['payment_method'], $allowedMethods, true)) {
    $form['payment_method'] = $allowedMethods[0] ?? 'USDT BEP20';
}
$form['payment_method'] = 'USDT BEP20';
if ($payoutLocked) {
    $form['account_details'] = $savedPayoutAddress;
} else {
    $form['account_details'] = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    } elseif (!wd_assert_enabled()) {
        $errors[] = 'Withdrawals are disabled for this client.';
    } elseif ($kycBlocked) {
        $errors[] = $kycGate['message'];
    } else {
        $amount = function_exists('app_parse_money') ? app_parse_money($_POST['amount'] ?? 0) : (float) ($_POST['amount'] ?? 0);
        $method = 'USDT BEP20';
        $details = $payoutLocked ? $savedPayoutAddress : '';
        if (!$payoutLocked) {
            $errors[] = 'Save your USDT BEP20 wallet address in Edit Profile before requesting a withdrawal.';
        } elseif (!usdt_address_ok('BEP20', $details)) {
            $errors[] = 'Saved wallet address is not a valid USDT BEP20 address. Ask admin to update it.';
        }

        // Refresh balances under lock-ish re-read
        $user = current_user($pdo, true) ?? $user;
        $available = wd_available_balance($pdo, $user);
        $wallet = (float) $user['wallet_balance'];

        if ($amount <= 0) {
            $errors[] = 'Enter a valid withdrawal amount.';
        } elseif ($amount < $minAmt) {
            $errors[] = 'Minimum withdrawal is ' . strip_tags(currency($minAmt)) . '.';
        } elseif ($maxAmt > 0 && $amount > $maxAmt + 0.00001) {
            $errors[] = 'Maximum withdrawal per request is ' . strip_tags(currency($maxAmt)) . '.';
        } elseif ($amount > $available + 0.00001) {
            $errors[] = 'Amount exceeds available balance (wallet minus pending requests).';
        }
        if ($method === '' || !in_array($method, $allowedMethods, true)) {
            $errors[] = 'Select a valid payment method.';
        }

        if (!$errors) {
            // Re-check KYC gate at submit time
            $kycGate = wd_kyc_gate_check($pdo, $uid);
            if (!$kycGate['ok']) {
                $errors[] = $kycGate['message'];
            }
        }

        if (!$errors) {
            wd_ensure_columns($pdo);
            $break = wd_calc_breakdown($pdo, $amount);
            $pdo->beginTransaction();
            $lockStmt = $pdo->prepare('SELECT * FROM members WHERE id = ? FOR UPDATE');
            $lockStmt->execute([$uid]);
            $lockedUser = $lockStmt->fetch() ?: $user;
            if ($amount > wd_available_balance($pdo, $lockedUser) + 0.00001) {
                $pdo->rollBack();
                $errors[] = 'Amount exceeds available balance (wallet minus pending requests).';
            }
        }

        if (!$errors) {
            $risk = wd_risk_flag($pdo, $uid, (float) $break['gross'], $details);
            $pdo->prepare('INSERT INTO withdrawals (member_id, amount, tds_amount, fee_amount, other_deduction, net_amount, payment_method, account_details, status, risk_flag) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $uid,
                    $break['gross'],
                    $break['tds_amount'],
                    $break['fee_amount'],
                    $break['other_deduction'],
                    $break['net_amount'],
                    $method,
                    $details,
                    'pending',
                    $risk !== '' ? $risk : null,
                ]);
            $pdo->commit();
            require_once __DIR__ . '/../includes/member_mail.php';
            member_mail_withdrawal($pdo, $uid, 'submitted', (float) $break['gross']);
            flash('success', 'Withdrawal request submitted. Net payout after deductions: ' . strip_tags(currency($break['net_amount'])) . '. Waiting for admin approval.');
            header('Location: withdrawal-report.php');
            exit;
        }

        $form = [
            'amount' => (string) ($_POST['amount'] ?? ''),
            'payment_method' => $method,
            'account_details' => $details,
        ];
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="up-page-head">
    <div>
        <h1>USDT Withdrawal</h1>
        <p>Withdraw USDT from your <?= e($wdWalletLabel) ?> to your crypto address.</p>
    </div>
    <a href="withdrawal-report.php" class="up-btn up-btn-outline">View Report</a>
</div>

<div class="wd-stats">
    <article class="wd-stat g-green">
        <span class="wd-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg></span>
        <div>
            <span class="wd-stat-label"><?= e($wdWalletLabel) ?></span>
            <strong><?= currency($wallet) ?></strong>
        </div>
    </article>
    <article class="wd-stat g-orange">
        <span class="wd-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></span>
        <div>
            <span class="wd-stat-label">Pending Requests</span>
            <strong><?= currency($pendingSum) ?></strong>
        </div>
    </article>
    <article class="wd-stat g-blue">
        <span class="wd-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg></span>
        <div>
            <span class="wd-stat-label">Available to Withdraw</span>
            <strong><?= currency($available) ?></strong>
        </div>
    </article>
    <article class="wd-stat g-purple">
        <span class="wd-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg></span>
        <div>
            <span class="wd-stat-label">Minimum</span>
            <strong><?= currency($minAmt) ?></strong>
        </div>
    </article>
</div>

<div class="wd-layout">
    <section class="wd-card">
        <div class="wd-banner is-report">
            <div class="wd-banner-main">
                <span class="wd-banner-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><circle cx="16" cy="15" r="1.5" fill="currentColor" stroke="none"/></svg>
                </span>
                <div>
                    <span class="wd-kicker">Payout request</span>
                    <h2>Withdrawal Fund</h2>
                    <p>Enter the amount. USDT goes to the BEP20 address saved in your profile.</p>
                </div>
            </div>
        </div>
        <div class="wd-body">
            <?php foreach ($errors as $err): ?>
                <div class="up-alert up-alert-err"><?= e($err) ?></div>
            <?php endforeach; ?>

            <?php if ($kycBlocked): ?>
                <div class="up-alert up-alert-err">
                    <?= e($kycGate['message']) ?>
                    <div style="margin-top:0.5rem">
                        <a href="kyc-pan.php" class="up-btn up-btn-outline" style="display:inline-flex">Go to KYC</a>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($available < $minAmt): ?>
                <div class="up-alert up-alert-info">Available balance is below the minimum withdrawal of <?= currency($minAmt) ?>.</div>
            <?php endif; ?>

            <?php $wdFormDisabled = $available < $minAmt; ?>
            <form method="post" class="wd-form wd-form-v2<?= $wdFormDisabled ? ' is-disabled' : '' ?>" autocomplete="off" id="wdForm"<?= $kycBlocked ? ' onsubmit="return false;"' : '' ?>>
                <?= csrf_field() ?>
                <div class="wd-limits" aria-label="Withdrawal limits">
                    <div class="wd-limit">
                        <span>Available</span>
                        <strong><?= currency($available) ?></strong>
                    </div>
                    <div class="wd-limit">
                        <span>Minimum</span>
                        <strong><?= currency($minAmt) ?></strong>
                    </div>
                    <?php if ($maxAmt > 0): ?>
                    <div class="wd-limit">
                        <span>Maximum</span>
                        <strong><?= currency($maxAmt) ?></strong>
                    </div>
                    <?php endif; ?>
                </div>

                <section class="wd-step">
                    <div class="wd-step-head">
                        <span class="wd-step-num" aria-hidden="true">1</span>
                        <div>
                            <strong>Withdrawal amount</strong>
                            <small>
                                <?php if ($wdFormDisabled): ?>
                                    Available balance is below the <?= currency($minAmt) ?> minimum
                                <?php else: ?>
                                    Minimum <?= currency($minAmt) ?> · up to <?= currency($withdrawMax) ?>
                                <?php endif; ?>
                            </small>
                        </div>
                    </div>
                    <label class="wd-sr" for="amount">Amount</label>
                    <div class="wd-amount">
                        <input type="number" step="0.01" min="<?= e((string) $minAmt) ?>" max="<?= e((string) $withdrawMax) ?>"
                               id="amount" name="amount" value="<?= e($form['amount']) ?>"
                               placeholder="Enter amount" inputmode="decimal" required <?= $wdFormDisabled ? 'disabled' : '' ?>>
                        <span class="wd-amount-prefix" aria-hidden="true">USDT</span>
                        <button type="button" class="wd-amount-max" id="wdMaxBtn" <?= $wdFormDisabled ? 'disabled' : '' ?>>MAX</button>
                    </div>
                </section>

                <section class="wd-step">
                    <div class="wd-step-head">
                        <span class="wd-step-num" aria-hidden="true">2</span>
                        <div>
                            <strong>Payout wallet</strong>
                            <small>USDT is sent only to the saved BEP20 address</small>
                        </div>
                    </div>
                    <div class="wd-payout<?= $payoutLocked ? ' is-locked' : ' is-empty' ?>">
                        <div class="wd-methods" role="radiogroup" aria-label="USDT network">
                            <?php
                            $methods = [
                                'USDT BEP20' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M8 12h8"/></svg>',
                            ];
                            foreach ($methods as $opt => $ico):
                                if (!in_array($opt, $allowedMethods, true)) {
                                    continue;
                                }
                                $checked = $form['payment_method'] === $opt;
                            ?>
                                <label class="wd-method<?= $checked ? ' is-on' : '' ?>">
                                    <input type="radio" name="payment_method" value="<?= e($opt) ?>"
                                           <?= $checked ? 'checked' : '' ?>
                                           <?= $wdFormDisabled ? 'disabled' : '' ?> required>
                                    <span class="wd-method-ico" aria-hidden="true"><?= $ico ?></span>
                                    <span class="wd-method-copy">
                                        <span class="wd-method-text"><?= e($opt) ?></span>
                                        <small>BNB Smart Chain</small>
                                    </span>
                                    <span class="wd-method-check" aria-hidden="true">Selected</span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <label class="wd-address-label" for="account_details">
                            <span>Wallet address</span>
                            <?php if ($payoutLocked): ?>
                                <em>Locked</em>
                            <?php else: ?>
                                <em class="is-missing">Not saved</em>
                            <?php endif; ?>
                        </label>
                        <div class="wd-address<?= $payoutLocked ? ' is-locked' : ' is-empty' ?>">
                            <span class="wd-address-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
                            </span>
                            <textarea id="account_details" name="account_details" rows="2"
                                      placeholder="No BEP20 address saved yet"
                                      autocomplete="off" spellcheck="false"
                                      <?= $payoutLocked ? 'required' : '' ?> readonly <?= $wdFormDisabled ? 'disabled' : '' ?>><?= e($form['account_details']) ?></textarea>
                        </div>
                        <?php if ($payoutLocked): ?>
                            <p class="wd-address-note">Saved in your profile. Only admin can change this address.</p>
                        <?php else: ?>
                            <a href="edit-profile.php" class="wd-address-cta">
                                <span>
                                    <strong>Save BEP20 address</strong>
                                    <small>Add it once in Edit Profile before withdrawing</small>
                                </span>
                                <span aria-hidden="true">→</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="wd-step wd-step-review">
                    <div class="wd-step-head">
                        <span class="wd-step-num" aria-hidden="true">3</span>
                        <div>
                            <strong>Review payout</strong>
                            <small>You receive the net amount after deductions</small>
                        </div>
                    </div>
                    <div class="wd-break" id="wdBreak">
                        <div class="wd-break-row"><span>Gross request</span><strong id="wdGross">—</strong></div>
                        <div class="wd-break-row"><span>TDS (<?= e(rtrim(rtrim(number_format($tdsPct, 2, '.', ''), '0'), '.')) ?>%)</span><strong id="wdTds">—</strong></div>
                        <div class="wd-break-row"><span>Admin charges (<?= e(rtrim(rtrim(number_format($feePct, 2, '.', ''), '0'), '.')) ?>%)</span><strong id="wdFee">—</strong></div>
                        <div class="wd-break-row is-net"><span>You receive</span><strong id="wdNet">—</strong></div>
                        <p class="wd-form-note"><?= e($wdWalletLabel) ?> deducts the gross amount after approval.</p>
                    </div>
                    <div class="wd-form-actions">
                        <a href="withdrawal-report.php" class="up-btn up-btn-outline">Cancel</a>
                        <button type="submit" class="up-btn up-btn-primary wd-submit" <?= ($wdFormDisabled || $kycBlocked || !$payoutLocked) ? 'disabled' : '' ?>>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                            Submit Request
                        </button>
                    </div>
                </section>
            </form>
        </div>
    </section>

    <aside class="wd-side">
        <div class="wd-guide">
            <div class="wd-guide-head is-flow">
                <span class="wd-guide-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                </span>
                <div>
                    <span class="wd-guide-kicker">Process</span>
                    <h3>How it works</h3>
                </div>
            </div>
            <ol class="wd-timeline">
                <li>
                    <span class="wd-tl-num" aria-hidden="true">1</span>
                    <div>
                        <strong>Submit request</strong>
                        <p>Enter USDT amount, network and wallet address</p>
                    </div>
                </li>
                <li>
                    <span class="wd-tl-num" aria-hidden="true">2</span>
                    <div>
                        <strong>Pending review</strong>
                        <p>Request waits for admin approval</p>
                    </div>
                </li>
                <li>
                    <span class="wd-tl-num" aria-hidden="true">3</span>
                    <div>
                        <strong>Admin approves</strong>
                        <p><?= e($wdWalletLabel) ?> is deducted on approval</p>
                    </div>
                </li>
                <li>
                    <span class="wd-tl-num" aria-hidden="true">4</span>
                    <div>
                        <strong>Marked paid</strong>
                        <p>USDT is sent to your wallet address</p>
                    </div>
                </li>
            </ol>
        </div>

        <div class="wd-guide">
            <div class="wd-guide-head is-tips">
                <span class="wd-guide-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 18h6M10 22h4M12 2a7 7 0 017 7c0 2.38-1.19 4.47-3 5.74V17a1 1 0 01-1 1h-6a1 1 0 01-1-1v-2.26C6.19 13.47 5 11.38 5 9a7 7 0 017-7z"/></svg>
                </span>
                <div>
                    <span class="wd-guide-kicker">Helpful</span>
                    <h3>Tips</h3>
                </div>
            </div>
            <ul class="wd-tip-list">
                <li>
                    <span class="wd-tip-ico t-orange" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                    </span>
                    <div>
                        <strong>Pending locks balance</strong>
                        <p>Open requests reduce available withdraw amount</p>
                    </div>
                </li>
                <li>
                    <span class="wd-tip-ico t-blue" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
                    </span>
                    <div>
                        <strong>Correct USDT address</strong>
                        <p>Use the saved USDT BEP20 wallet address from your profile.</p>
                    </div>
                </li>
                <li>
                    <span class="wd-tip-ico t-green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                    </span>
                    <div>
                        <strong>Track every request</strong>
                        <p>Follow status anytime in Withdrawal Report</p>
                    </div>
                </li>
            </ul>
            <?php if (feature_module_allowed('kyc')): ?>
            <a href="kyc-pan.php" class="wd-guide-cta">
                <span>
                    <strong>Update KYC</strong>
                    <small>Keep PAN and Aadhaar approved before USDT payout</small>
                </span>
                <span class="wd-guide-cta-arrow" aria-hidden="true">→</span>
            </a>
            <?php endif; ?>
        </div>
    </aside>
</div>
<script>
(function () {
    var maxBtn = document.getElementById('wdMaxBtn');
    var amount = document.getElementById('amount');
    var tdsPct = <?= json_encode($tdsPct) ?>;
    var feePct = <?= json_encode($feePct) ?>;
    var otherPct = <?= json_encode((float) ($sampleBreak['other_percent'] ?? 0)) ?>;
    var otherFixed = <?= json_encode((float) ($sampleBreak['other_fixed'] ?? 0)) ?>;

    function fmt(n) {
        return (Math.max(0, n)).toFixed(2) + ' USDT';
    }
    function refreshBreak() {
        var g = parseFloat(amount && amount.value ? amount.value : '0') || 0;
        var tds = Math.round(g * tdsPct * 100) / 10000;
        tds = Math.round(tds * 100) / 100;
        var fee = Math.round(g * feePct * 100) / 10000;
        fee = Math.round(fee * 100) / 100;
        var other = Math.round((g * otherPct / 100 + otherFixed) * 100) / 100;
        var net = Math.round((g - tds - fee - other) * 100) / 100;
        var el = function (id) { return document.getElementById(id); };
        if (el('wdGross')) el('wdGross').textContent = fmt(g);
        if (el('wdTds')) el('wdTds').textContent = fmt(tds);
        if (el('wdFee')) el('wdFee').textContent = fmt(fee);
        if (el('wdNet')) el('wdNet').textContent = fmt(Math.max(0, net));
    }

    if (maxBtn && amount && !amount.disabled) {
        maxBtn.addEventListener('click', function () {
            amount.value = amount.getAttribute('max') || '';
            amount.focus();
            refreshBreak();
        });
    }
    if (amount) {
        amount.addEventListener('input', refreshBreak);
        refreshBreak();
    }
    document.querySelectorAll('.wd-method input[type="radio"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('.wd-method').forEach(function (el) {
                el.classList.toggle('is-on', el.querySelector('input') === radio && radio.checked);
            });
        });
    });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
