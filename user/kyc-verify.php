<?php
$pageTitle = 'KYC Contact Verify';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/kyc.php';
require_once __DIR__ . '/../includes/kyc_otp.php';
require_user();
feature_guard_user_page('kyc-verify');

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

if (!kyc_otp_enabled()) {
    header('Location: kyc-pan.php');
    exit;
}

$memberId = (int) $user['id'];
$errors = [];
$okMsg = '';
$preview = '';
$channel = strtolower(trim((string) ($_POST['channel'] ?? $_GET['channel'] ?? 'email')));
if (!in_array($channel, ['email', 'phone'], true)) {
    $channel = 'email';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'send') {
            $res = kyc_otp_send($pdo, $user, $channel);
            if (!empty($res['ok'])) {
                $okMsg = $channel === 'email'
                    ? 'A 6-digit code was sent to your email.'
                    : 'A 6-digit code was sent to your phone.';
                if (!empty($res['preview'])) {
                    $preview = (string) $res['preview'];
                    $okMsg = 'Local test code generated. Messaging is not configured on this machine.';
                }
            } else {
                $errors[] = $res['error'] ?? 'Could not send the code.';
            }
        } elseif ($action === 'verify') {
            $res = kyc_otp_verify($pdo, $user, $channel, (string) ($_POST['code'] ?? ''));
            if (!empty($res['ok'])) {
                flash('success', $channel === 'email' ? 'Email verified.' : 'Phone verified.');
                header('Location: kyc-verify.php');
                exit;
            }
            $errors[] = $res['error'] ?? 'Could not verify the code.';
        }
    }
}

$user = current_user($pdo, true) ?: $user;
$allDocs = kyc_get_all($pdo, $memberId);
$emailOk = kyc_otp_verified($pdo, $memberId, 'email', $user);
$phoneOk = kyc_otp_verified($pdo, $memberId, 'phone', $user);
$ready = $emailOk && $phoneOk;
$kycCheckCurrent = $channel === 'phone' ? 'phone' : 'email';

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
?>
<div class="up-page-head">
    <div>
        <span class="up-page-kicker">Identity verification</span>
        <h1>Verify email &amp; phone</h1>
        <p>Confirm the contact details on your account before submitting PAN or Aadhaar.</p>
    </div>
    <a href="profile.php" class="up-btn up-btn-outline">Back to Profile</a>
</div>

<?php if ($flash): ?>
    <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>
<?php foreach ($errors as $err): ?>
    <div class="up-alert up-alert-err"><?= e($err) ?></div>
<?php endforeach; ?>
<?php if ($okMsg !== ''): ?>
    <div class="up-alert up-alert-ok"><?= e($okMsg) ?></div>
<?php endif; ?>
<?php if ($preview !== ''): ?>
    <div class="up-alert up-alert-info">Local preview code: <strong><?= e($preview) ?></strong></div>
<?php endif; ?>
<?php if ($ready): ?>
    <div class="up-alert up-alert-ok">Email and phone are verified. You can submit KYC documents now.</div>
<?php endif; ?>

<div class="kyc">
    <aside class="kyc-side">
        <div class="kyc-side-card">
            <div class="kyc-side-head">
                <div class="kyc-side-head-main">
                    <span class="kyc-side-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15l2 2 4-4"/></svg>
                    </span>
                    <div>
                        <span class="kyc-side-kicker">KYC checklist</span>
                        <h2>Documents</h2>
                    </div>
                </div>
            </div>
            <?php require __DIR__ . '/includes/kyc-checklist.php'; ?>
        </div>
    </aside>

    <section class="kyc-main">
        <div class="kyc-form-card">
            <div class="kyc-form-head">
                <div class="up-panel-head-main">
                    <span class="up-panel-head-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.92V21a2 2 0 01-2.18 2 19.8 19.8 0 01-8.63-3.07 19.5 19.5 0 01-6-6A19.8 19.8 0 013 5.18 2 2 0 015 3h4.09a2 2 0 012 1.72c.12.86.3 1.7.54 2.5a2 2 0 01-.45 2.11L9.91 10.09a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.8.24 1.64.42 2.5.54A2 2 0 0122 16.92z"/></svg>
                    </span>
                    <div>
                        <span class="up-panel-kicker">Contact check</span>
                        <h2><?= $channel === 'phone' ? 'Phone OTP' : 'Email OTP' ?></h2>
                        <p>Codes expire in 10 minutes. This check is only for KYC.</p>
                    </div>
                </div>
                <span class="kyc-status-pill <?= ($channel === 'phone' ? $phoneOk : $emailOk) ? 'is-ok' : 'is-muted' ?>">
                    <?= ($channel === 'phone' ? $phoneOk : $emailOk) ? 'Verified' : 'Pending' ?>
                </span>
            </div>

            <div class="kyc-form-body">
                <div class="kyc-otp-tabs">
                    <a href="kyc-verify.php?channel=email" class="kyc-otp-tab<?= $channel === 'email' ? ' is-on' : '' ?>">Email<?= $emailOk ? ' · verified' : '' ?></a>
                    <a href="kyc-verify.php?channel=phone" class="kyc-otp-tab<?= $channel === 'phone' ? ' is-on' : '' ?>">Phone<?= $phoneOk ? ' · verified' : '' ?></a>
                </div>

                <div class="kyc-otp-dest">
                    <small><?= $channel === 'phone' ? 'Phone on file' : 'Email on file' ?></small>
                    <strong><?= e(kyc_otp_mask($channel, kyc_otp_destination($user, $channel))) ?></strong>
                    <a href="edit-profile.php">Update contact</a>
                </div>

                <?php if ($channel === 'phone' ? $phoneOk : $emailOk): ?>
                    <div class="up-alert up-alert-ok">This <?= $channel === 'phone' ? 'phone number' : 'email' ?> is verified.</div>
                    <?php if ($ready): ?>
                        <div class="up-actions">
                            <a href="kyc-pan.php" class="up-btn up-btn-primary">Continue to PAN</a>
                            <a href="kyc-aadhar.php" class="up-btn up-btn-outline">Aadhaar KYC</a>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <form method="post" class="kyc-otp-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="channel" value="<?= e($channel) ?>">
                        <input type="hidden" name="action" value="send">
                        <button type="submit" class="up-btn up-btn-outline">Send code</button>
                    </form>
                    <form method="post" class="kyc-otp-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="channel" value="<?= e($channel) ?>">
                        <input type="hidden" name="action" value="verify">
                        <div class="up-field">
                            <label for="kyc_otp_code">6-digit code</label>
                            <input type="text" id="kyc_otp_code" name="code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="000000" required>
                        </div>
                        <div class="up-actions">
                            <button type="submit" class="up-btn up-btn-primary">Verify</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
