<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/wallet.php';
$pageTitle = 'Member Wallets';

wallet_ensure_schema($pdo);

$errors = [];
$nameQ = trim((string) ($_GET['name'] ?? ''));
$memberIdQ = trim((string) ($_GET['member_id'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = list_per_page();
$offset = ($page - 1) * $perPage;
$mainWalletOn = wallet_enabled('topup');
$sendMemberCode = trim((string) ($_GET['send'] ?? ''));
$sendMember = null;
$formMemberCode = $sendMemberCode;
$formAmount = '';
$formNote = '';

$findMemberByCode = static function (string $code) use ($pdo): ?array {
    $code = trim($code);
    if ($code === '') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, member_id, username, full_name, status, topup_wallet_balance FROM members WHERE member_id = ? OR username = ? LIMIT 1');
    $stmt->execute([$code, $code]);
    $row = $stmt->fetch();
    if ($row) {
        return $row;
    }
    $stmt = $pdo->prepare('SELECT id, member_id, username, full_name, status, topup_wallet_balance FROM members WHERE UPPER(member_id) = UPPER(?) OR UPPER(username) = UPPER(?) LIMIT 1');
    $stmt->execute([$code, $code]);
    $row = $stmt->fetch();
    return $row ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_main_fund') {
    $formMemberCode = trim((string) ($_POST['member_code'] ?? ''));
    $formAmount = trim((string) ($_POST['amount'] ?? ''));
    $formNote = trim((string) ($_POST['note'] ?? ''));
    $amount = round((float) $formAmount, 2);

    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    } elseif (!$mainWalletOn) {
        $errors[] = 'Main Wallet is disabled.';
    } elseif ($formMemberCode === '') {
        $errors[] = 'Enter a Member ID.';
    } elseif ($amount <= 0) {
        $errors[] = 'Enter a valid amount.';
    } elseif ($amount > 100000) {
        $errors[] = 'Amount cannot be more than 100000 USDT.';
    } else {
        $sendMember = $findMemberByCode($formMemberCode);
        if (!$sendMember) {
            $errors[] = 'Member not found.';
        } elseif (($sendMember['status'] ?? '') === 'blocked') {
            $errors[] = 'This member is blocked.';
        } else {
            $adminId = (int) ($_SESSION['admin_id'] ?? 0);
            $note = $formNote !== '' ? $formNote : 'Admin fund to Main Wallet';
            $res = wallet_credit(
                $pdo,
                (int) $sendMember['id'],
                'topup',
                $amount,
                'admin_credit',
                null,
                $note,
                $adminId > 0 ? $adminId : null,
                false
            );
            if ($res['ok']) {
                require_once __DIR__ . '/../includes/member_mail.php';
                member_mail_fund($pdo, (int) $sendMember['id'], $amount, $note);
                log_activity(
                    'wallet_main_fund',
                    'Sent ' . $amount . ' USDT to Main Wallet of ' . $sendMember['member_id']
                );
                flash(
                    'success',
                    strip_tags(currency($amount)) . ' sent to ' . $sendMember['member_id'] . ' Main Wallet. New balance: ' . strip_tags(currency((float) $res['balance'])) . '.'
                );
                header('Location: wallets.php');
                exit;
            }
            $errors[] = $res['error'] ?? 'Could not send fund.';
        }
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && $sendMember === null && $sendMemberCode !== '') {
    $sendMember = $findMemberByCode($sendMemberCode);
    if ($sendMember) {
        $formMemberCode = (string) $sendMember['member_id'];
    }
} elseif ($sendMember === null && $formMemberCode !== '') {
    $sendMember = $findMemberByCode($formMemberCode);
}

$where = ['1=1'];
$params = [];
if ($nameQ !== '') {
    $where[] = 'm.full_name LIKE ?';
    $params[] = '%' . $nameQ . '%';
}
if ($memberIdQ !== '') {
    $where[] = '(m.member_id LIKE ? OR m.username LIKE ?)';
    $like = '%' . $memberIdQ . '%';
    $params[] = $like;
    $params[] = $like;
}
$hasFilter = $nameQ !== '' || $memberIdQ !== '';
$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM members m WHERE $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT m.id, m.member_id, m.username, m.full_name, m.email, m.phone, m.status,
           m.wallet_balance, m.topup_wallet_balance, m.shopping_wallet_balance
    FROM members m
    WHERE $whereSql
    ORDER BY m.id DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$memberCount = (int) $pdo->query('SELECT COUNT(*) FROM members')->fetchColumn();

$types = wallet_types();
$enabledTypes = wallet_types_enabled();
$sumByKey = [];
foreach (array_keys($enabledTypes) as $ek) {
    $sumByKey[$ek] = wallet_sum_all($pdo, $ek);
}
$statTone = [
    'income' => 'is-green',
    'topup' => 'is-blue',
    'shopping' => 'is-purple',
];
$statIco = [
    'income' => '<path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>',
    'topup' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
    'shopping' => '<path d="M6 6h15l-1.5 9h-12z"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M6 6L5 3H2"/>',
];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mw-page">
    <div class="mw-stats">
        <?php foreach ($enabledTypes as $ek => $emeta): ?>
        <article class="mw-stat <?= e($statTone[$ek] ?? 'is-slate') ?>">
            <span class="mw-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><?= $statIco[$ek] ?? $statIco['topup'] ?></svg>
            </span>
            <div>
                <span class="mw-stat-label"><?= e($emeta['label']) ?></span>
                <strong><?= wallet_money((string) $ek, (float) ($sumByKey[$ek] ?? 0)) ?></strong>
            </div>
        </article>
        <?php endforeach; ?>
        <article class="mw-stat is-slate">
            <span class="mw-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
            </span>
            <div>
                <span class="mw-stat-label">Members</span>
                <strong><?= number_format($memberCount) ?></strong>
            </div>
        </article>
    </div>

    <div class="panel mw-panel">
        <div class="panel-header members-toolbar">
            <div>
                <h2>Member Wallet Balances</h2>
                <p class="members-sub">Showing <?= count($rows) ?> of <?= number_format($total) ?> members</p>
            </div>
            <div class="mw-head-actions">
                <?php if (wallet_enabled('topup')): ?>
                <a href="wallet-topup-requests.php" class="btn btn-outline btn-sm">Topup Requests</a>
                <?php endif; ?>
                <a href="wallet-funds.php" class="btn btn-outline btn-sm">Recent Funds</a>
            </div>
        </div>

        <div class="panel-body members-filters">
            <form class="members-filter-form mw-filter" method="get">
                <div class="form-group">
                    <label for="wallet_name">Name</label>
                    <div class="search-field">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" name="name" id="wallet_name" value="<?= e($nameQ) ?>" placeholder="Member name">
                    </div>
                </div>
                <div class="form-group">
                    <label for="wallet_member_id">Member ID</label>
                    <div class="search-field">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" name="member_id" id="wallet_member_id" value="<?= e($memberIdQ) ?>" placeholder="Member ID or username">
                    </div>
                </div>
                <div class="tpin-filter-actions">
                    <button type="submit" class="btn btn-primary">Search</button>
                    <a href="wallets.php" class="btn btn-outline">Reset</a>
                </div>
            </form>
        </div>

        <?php if (!$rows): ?>
            <div class="act-empty">
                <div class="act-empty-visual" aria-hidden="true">
                    <span class="act-empty-ring"></span>
                    <span class="act-empty-ico">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
                    </span>
                </div>
                <strong><?= $hasFilter ? 'No matching members' : 'No members yet' ?></strong>
                <p><?= $hasFilter ? 'Try a different name or member ID.' : 'Member wallets will appear here after registrations.' ?></p>
                <?php if ($hasFilter): ?>
                    <a href="wallets.php" class="btn btn-primary btn-sm">Clear search</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="mw-list" role="list">
                <?php foreach ($rows as $r):
                    $balMap = wallet_get_balances($pdo, (int) $r['id']);
                    $totalBal = 0.0;
                    foreach (array_keys($enabledTypes) as $ek) {
                        $totalBal += wallet_base_value((string) $ek, (float) ($balMap[$ek] ?? 0));
                    }
                    $toneClass = [
                        'green' => 'is-income',
                        'blue' => 'is-topup',
                        'purple' => 'is-shop',
                        'orange' => 'is-upgrade',
                        'slate' => 'is-slate',
                    ];
                    $initial = strtoupper(substr((string) ($r['full_name'] ?: '?'), 0, 1));
                    $memberStatus = (string) ($r['status'] ?? '');
                    $isTarget = $sendMember && (int) $sendMember['id'] === (int) $r['id'];
                    $statusClass = in_array($memberStatus, ['active', 'inactive', 'blocked'], true) ? $memberStatus : 'inactive';
                ?>
                <article class="mw-row is-<?= e($statusClass) ?><?= $isTarget ? ' is-target' : '' ?>" role="listitem">
                    <div class="mw-row-top">
                        <div class="mw-row-member">
                            <span class="mw-avatar" aria-hidden="true"><?= e($initial) ?></span>
                            <div class="mw-row-meta">
                                <div class="mw-row-title">
                                    <a class="mw-name" href="member-view.php?id=<?= (int) $r['id'] ?>"><?= e($r['full_name']) ?></a>
                                    <?= status_badge($memberStatus) ?>
                                    <?php if ($isTarget): ?>
                                        <span class="mw-target-pill">Selected</span>
                                    <?php endif; ?>
                                </div>
                                <span class="mw-codes">
                                    <em><?= e($r['member_id']) ?></em>
                                    <span>@<?= e($r['username']) ?></span>
                                </span>
                            </div>
                        </div>
                        <div class="mw-row-side">
                            <div class="mw-row-total">
                                <span>Total balance</span>
                                <strong><?= currency($totalBal) ?></strong>
                            </div>
                            <div class="mw-row-actions">
                                <?php if ($mainWalletOn && $memberStatus !== 'blocked'): ?>
                                <a href="wallets.php?send=<?= urlencode((string) $r['member_id']) ?>#send-main-fund" class="btn btn-primary btn-sm" data-mw-send
                                   data-member-id="<?= e((string) $r['member_id']) ?>"
                                   data-name="<?= e((string) $r['full_name']) ?>"
                                   data-username="<?= e((string) $r['username']) ?>"
                                   data-balance="<?= e(strip_tags(currency(wallet_balance($pdo, (int) $r['id'], 'topup')))) ?>">Send Fund</a>
                                <?php endif; ?>
                                <a href="member-view.php?id=<?= (int) $r['id'] ?>" class="btn btn-outline btn-sm">View</a>
                            </div>
                        </div>
                    </div>

                    <div class="mw-bals">
                        <?php foreach ($enabledTypes as $ek => $emeta):
                            $walletLabel = (string) ($emeta['label'] ?? $emeta['short'] ?? $ek);
                            $tone = (string) ($emeta['tone'] ?? 'slate');
                        ?>
                        <div class="mw-bal <?= e($toneClass[$tone] ?? 'is-slate') ?>">
                            <span title="<?= e($walletLabel) ?>"><?= e($walletLabel) ?></span>
                            <strong><?= wallet_money((string) $ek, (float) ($balMap[$ek] ?? 0)) ?></strong>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php list_pager($page, $totalPages); ?>
        <?php endif; ?>
    </div>
</div>

<?php
$fundModalOpen = $sendMemberCode !== '' || !empty($errors);
$fundBalanceLabel = $sendMember ? strip_tags(currency(wallet_balance($pdo, (int) $sendMember['id'], 'topup'))) : '';
?>
<div class="mw-fund-modal" id="send-main-fund" <?= $fundModalOpen ? '' : 'hidden' ?>>
    <div class="mw-fund-backdrop" aria-hidden="true"></div>
    <div class="mw-fund-dialog" role="dialog" aria-modal="true" aria-labelledby="mwFundTitle">
        <div class="mw-fund-head">
            <div>
                <h2 id="mwFundTitle">Send Fund</h2>
                <p>Amount goes to the member Main Wallet. They can use it to purchase a trading plan.</p>
            </div>
            <button type="button" class="mw-fund-x" data-mw-fund-close aria-label="Close">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L6 18M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="mw-fund-body">
            <?php foreach ($errors as $err): ?>
                <div class="alert alert-error"><?= e($err) ?></div>
            <?php endforeach; ?>
            <?php if (!$mainWalletOn): ?>
                <div class="alert alert-error">Main Wallet is disabled, so fund cannot be sent.</div>
            <?php else: ?>
                <div class="mw-send-member" id="mwSendMember" <?= $sendMember ? '' : 'hidden' ?>>
                    <div>
                        <strong id="mwSendName"><?= $sendMember ? e($sendMember['full_name']) : '' ?></strong>
                        <span id="mwSendMeta"><?= $sendMember ? e($sendMember['member_id'] . ' · @' . $sendMember['username']) : '' ?></span>
                    </div>
                    <div>
                        <small>Main Wallet</small>
                        <strong id="mwSendBal"><?= e($fundBalanceLabel) ?></strong>
                    </div>
                </div>
                <form method="post" action="wallets.php" class="mw-send-form" id="mwSendForm" onsubmit="return confirm('Send this amount to the member Main Wallet?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="send_main_fund">
                    <div class="form-group">
                        <label for="send_member_code">Member ID *</label>
                        <input type="text" name="member_code" id="send_member_code" required value="<?= e($formMemberCode) ?>" placeholder="e.g. YCT396062" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="send_amount">Amount (USDT) *</label>
                        <input type="number" name="amount" id="send_amount" min="0.01" step="0.01" max="100000" required value="<?= e($formAmount) ?>" placeholder="7.50">
                    </div>
                    <div class="form-group">
                        <label for="send_note">Note</label>
                        <input type="text" name="note" id="send_note" maxlength="200" value="<?= e($formNote) ?>" placeholder="Optional note">
                    </div>
                    <div class="mw-fund-actions">
                        <button type="button" class="btn btn-outline" data-mw-fund-close>Close</button>
                        <button type="submit" class="btn btn-primary">Send to Main Wallet</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('send-main-fund');
    if (!modal) return;

    var memberBox = document.getElementById('mwSendMember');
    var nameEl = document.getElementById('mwSendName');
    var metaEl = document.getElementById('mwSendMeta');
    var balEl = document.getElementById('mwSendBal');
    var codeInput = document.getElementById('send_member_code');
    var amountInput = document.getElementById('send_amount');

    function setMember(data) {
        if (!memberBox || !codeInput) return;
        if (!data || !data.memberId) {
            memberBox.hidden = true;
            return;
        }
        codeInput.value = data.memberId;
        if (nameEl) nameEl.textContent = data.name || '';
        if (metaEl) metaEl.textContent = data.memberId + (data.username ? ' · @' + data.username : '');
        if (balEl) balEl.textContent = data.balance || '';
        memberBox.hidden = false;
    }

    function openModal(data) {
        if (data) {
            setMember(data);
            if (amountInput) amountInput.value = '';
            var noteInput = document.getElementById('send_note');
            if (noteInput) noteInput.value = '';
        }
        modal.hidden = false;
        document.body.classList.add('mw-fund-open');
        var focusEl = amountInput && codeInput && codeInput.value ? amountInput : codeInput;
        if (focusEl) focusEl.focus();
    }

    function closeModal() {
        modal.hidden = true;
        document.body.classList.remove('mw-fund-open');
        var url = new URL(window.location.href);
        url.searchParams.delete('send');
        url.hash = '';
        window.history.replaceState(null, '', url.pathname + url.search);
    }

    if (!modal.hidden) {
        document.body.classList.add('mw-fund-open');
    } else if (window.location.hash === '#send-main-fund') {
        var cleanUrl = new URL(window.location.href);
        cleanUrl.hash = '';
        window.history.replaceState(null, '', cleanUrl.pathname + cleanUrl.search);
    }

    document.querySelectorAll('[data-mw-send]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            openModal({
                memberId: btn.getAttribute('data-member-id') || '',
                name: btn.getAttribute('data-name') || '',
                username: btn.getAttribute('data-username') || '',
                balance: btn.getAttribute('data-balance') || ''
            });
            var url = new URL(window.location.href);
            url.searchParams.set('send', btn.getAttribute('data-member-id') || '');
            url.hash = 'send-main-fund';
            window.history.replaceState(null, '', url.pathname + url.search + url.hash);
        });
    });

    modal.querySelectorAll('[data-mw-fund-close]').forEach(function (btn) {
        btn.addEventListener('click', closeModal);
    });

})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
