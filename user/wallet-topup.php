<?php
$pageTitle = 'Main Wallet';
require_once __DIR__ . '/../includes/wallet_topup.php';
require_once __DIR__ . '/../includes/utility.php';
require_once __DIR__ . '/includes/auth.php';
require_user();
feature_guard_user_page('wallet-topup');

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

$next = (string) ($_GET['next'] ?? '');
if (!in_array($next, ['shop', 'checkout'], true)) {
    $next = '';
}
if (isset($_GET['add'])) {
    header('Location: add-money.php' . ($next !== '' ? '?next=' . rawurlencode($next) : ''));
    exit;
}

wallet_topup_ensure_requests_table($pdo);
$uid = (int) $user['id'];
$balances = wallet_get_balances($pdo, $uid);
$balance = (float) ($balances['topup'] ?? 0);
$pendingSum = wallet_topup_member_pending_sum($pdo, $uid);
$requests = wallet_topup_member_requests($pdo, $uid, 100000);
$pendingCount = 0;
foreach ($requests as $rq) {
    if (($rq['status'] ?? '') === 'pending') {
        $pendingCount++;
    }
}
[$requests, $reqPage, $reqPages] = list_slice($requests);
$lTotal = wallet_ledger_count($pdo, $uid, 'topup');
$lPages = list_page_count($lTotal);
$lpage = list_page_clamp($lTotal, null, 'lpage');
$ledgerRows = wallet_ledger_rows($pdo, $uid, 'topup', list_per_page(), ($lpage - 1) * list_per_page());
$types = wallet_user_types();

$quickIcons = [
    'income' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>',
    'topup' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>',
    'shopping' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6h15l-1.5 9h-12z"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M6 6L5 3H2"/></svg>',
];
$quickTone = ['income' => 'green', 'topup' => 'blue', 'shopping' => 'purple'];
$featWalletActivate = feature_module_allowed('wallet_activate');
$featProducts = feature_module_allowed('products');
$addMoneyHref = 'add-money.php' . ($next !== '' ? '?next=' . rawurlencode($next) : '');

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
?>
<div class="up-page-head">
    <div>
        <h1>Main Wallet</h1>
        <p>Add money by scanning the company USDT wallet. Admin approval credits your Main Wallet.</p>
    </div>
    <div class="up-head-actions">
        <a href="<?= e($addMoneyHref) ?>" class="up-btn up-btn-primary">Add Money</a>
        <a href="wallet-transfer.php?from=topup<?= $next !== '' ? '&next=' . rawurlencode($next) : '' ?>" class="up-btn up-btn-outline">Transfer</a>
        <?php if ($featProducts): ?>
        <a href="<?= e(product_shop_activation_cta_href($pdo, $user)) ?>" class="up-btn up-btn-outline">Buy Products</a>
        <?php endif; ?>
        <?php if ($featWalletActivate): ?>
        <a href="wallet-topup-activate.php" class="up-btn up-btn-outline">Activate Member</a>
        <?php endif; ?>
        <a href="wallet.php" class="up-btn up-btn-outline">All Wallets</a>
    </div>
</div>

<?php if ($flash): ?>
    <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>
<?php if (($next === 'shop' || $next === 'checkout') && feature_module_allowed('products')): ?>
<div class="up-alert up-alert-ok">
    Shop flow: <a href="<?= e($addMoneyHref) ?>">add money</a> → after approval,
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
            <span class="wal-stat-label">Pending requests</span>
            <strong><?= currency($pendingSum) ?></strong>
            <small><?= (int) $pendingCount ?> awaiting approval</small>
        </div>
    </article>
    <article class="wal-stat g-purple">
        <span class="wal-stat-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 1l4 4-4 4"/><path d="M3 11V9a4 4 0 014-4h14"/><path d="M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 01-4 4H3"/></svg>
        </span>
        <div class="wal-stat-copy">
            <span class="wal-stat-label">Quick use</span>
            <strong style="font-size:1.05rem">Activate · Shop</strong>
            <small>Activate downline or transfer</small>
        </div>
    </article>
</div>

<div class="wal-quick">
    <?php foreach ($types as $key => $t): ?>
        <a href="<?= e($t['page']) ?>" class="wal-quick-card tone-<?= e($quickTone[$key] ?? 'blue') ?><?= $key === 'topup' ? ' is-on' : '' ?>">
            <span class="wal-quick-ico" aria-hidden="true"><?= $quickIcons[$key] ?? $quickIcons['topup'] ?></span>
            <span class="wal-quick-meta">
                <span class="wal-quick-label"><?= e($t['label']) ?></span>
                <strong><?= wallet_money((string) $key, (float) ($balances[$key] ?? 0)) ?></strong>
            </span>
            <span class="wal-quick-go" aria-hidden="true">→</span>
        </a>
    <?php endforeach; ?>
</div>

<section class="wal-panel" style="margin-bottom:1rem">
    <div class="wal-banner is-blue">
        <div class="wal-banner-main">
            <span class="wal-banner-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
            </span>
            <div>
                <span class="wal-kicker">Fund wallet</span>
                <h2>Add money requests</h2>
            </div>
        </div>
        <div class="wal-banner-actions">
            <a href="<?= e($addMoneyHref) ?>" class="up-btn">Add Money</a>
        </div>
    </div>
    <div class="wal-table-wrap">
        <table class="wal-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Network</th>
                    <th>Tx hash</th>
                    <th>Proof</th>
                    <th>Status</th>
                    <th>Admin note</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$requests): ?>
                <tr><td colspan="8" class="wal-empty">No deposit requests yet. Open <strong>Add Money</strong> to submit one.</td></tr>
            <?php else: foreach ($requests as $r):
                $st = (string) ($r['status'] ?? 'pending');
                $proofUrl = wallet_topup_proof_url($r['payment_proof'] ?? null);
                ?>
                <tr>
                    <td><?= (int) $r['id'] ?></td>
                    <td><?= e(app_datetime($r['created_at'], 'd M Y, h:i A')) ?></td>
                    <td><strong><?= currency(wallet_topup_credit_amount($r)) ?></strong><?php if (!wallet_topup_is_usdt_mode((string) ($r['payment_mode'] ?? ''))): ?><br><small><?= inr_money((float) $r['amount']) ?></small><?php endif; ?></td>
                    <td><?= e($r['payment_mode'] ?? '—') ?></td>
                    <td><?= e($r['utr_reference'] ?? '—') ?></td>
                    <td>
                        <?php if ($proofUrl): ?>
                            <a href="<?= e($proofUrl) ?>" target="_blank" rel="noopener">View</a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                    <td><span class="wal-badge is-<?= e($st) ?>"><?= e(ucfirst($st)) ?></span></td>
                    <td><?= e($r['admin_note'] ?: '—') ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        <?php list_pager($reqPage, $reqPages); ?>
    </div>
</section>

<section class="wal-panel">
    <div class="wal-banner is-navy">
        <div class="wal-banner-main">
            <span class="wal-banner-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6"/></svg>
            </span>
            <div>
                <span class="wal-kicker">Ledger</span>
                <h2>Deposit ledger</h2>
            </div>
        </div>
    </div>
    <div class="wal-table-wrap">
        <table class="wal-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Particular</th>
                    <th>Note</th>
                    <th>Credit</th>
                    <th>Debit</th>
                    <th>Balance</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$ledgerRows): ?>
                <tr><td colspan="6" class="wal-empty">No ledger entries yet.</td></tr>
            <?php else: foreach ($ledgerRows as $row):
                $isCredit = ($row['direction'] ?? '') === 'credit';
                ?>
                <tr>
                    <td><?= e(app_datetime($row['created_at'], 'd M Y, h:i A')) ?></td>
                    <td><?= e(wallet_ledger_particular($row)) ?></td>
                    <td><?= e($row['note'] ?: '—') ?></td>
                    <td class="is-in"><?= $isCredit ? currency((float) $row['amount']) : '—' ?></td>
                    <td class="is-out"><?= !$isCredit ? currency((float) $row['amount']) : '—' ?></td>
                    <td><?= currency((float) $row['balance_after']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        <?php list_pager($lpage, $lPages, null, 'lpage'); ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
