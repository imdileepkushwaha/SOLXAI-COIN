<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/wallet.php';
$pageTitle = 'Recent Main Wallet funds';

wallet_ensure_schema($pdo);

$nameQ = trim((string) ($_GET['name'] ?? ''));
$memberIdQ = trim((string) ($_GET['member_id'] ?? ''));
$noteQ = trim((string) ($_GET['note'] ?? ''));
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
$amountMin = trim((string) ($_GET['amount_min'] ?? ''));
$amountMax = trim((string) ($_GET['amount_max'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = list_per_page();

if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = '';
}
if ($dateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = '';
}

$where = [
    "l.wallet_type = 'topup'",
    "l.direction = 'credit'",
    "l.ref_type = 'admin_credit'",
];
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
if ($noteQ !== '') {
    $where[] = 'l.note LIKE ?';
    $params[] = '%' . $noteQ . '%';
}
if ($dateFrom !== '') {
    $where[] = 'DATE(l.created_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'DATE(l.created_at) <= ?';
    $params[] = $dateTo;
}
if ($amountMin !== '' && is_numeric($amountMin)) {
    $where[] = 'l.amount >= ?';
    $params[] = round((float) $amountMin, 2);
} else {
    $amountMin = '';
}
if ($amountMax !== '' && is_numeric($amountMax)) {
    $where[] = 'l.amount <= ?';
    $params[] = round((float) $amountMax, 2);
} else {
    $amountMax = '';
}

$whereSql = implode(' AND ', $where);
$hasFilter = $nameQ !== '' || $memberIdQ !== '' || $noteQ !== '' || $dateFrom !== '' || $dateTo !== '' || $amountMin !== '' || $amountMax !== '';

$rows = [];
$total = 0;
$totalPages = 1;
try {
    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM wallet_ledger l
        INNER JOIN members m ON m.id = l.member_id
        WHERE $whereSql
    ");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare("
        SELECT l.id, l.amount, l.balance_after, l.note, l.created_at,
               m.id AS member_db_id, m.member_id, m.username, m.full_name,
               a.full_name AS admin_name, a.username AS admin_username
        FROM wallet_ledger l
        INNER JOIN members m ON m.id = l.member_id
        LEFT JOIN admins a ON a.id = l.created_by
        WHERE $whereSql
        ORDER BY l.id DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll() ?: [];
} catch (Throwable $e) {
    $rows = [];
    $total = 0;
    $totalPages = 1;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="panel mw-funds-page">
    <div class="panel-header members-toolbar">
        <div>
            <h2>Recent Main Wallet funds</h2>
            <p class="members-sub">Showing <?= count($rows) ?> of <?= number_format($total) ?> admin fund sends</p>
        </div>
        <a href="wallets.php" class="btn btn-outline btn-sm">Back to Wallets</a>
    </div>

    <div class="panel-body members-filters">
        <form class="members-filter-form mw-filter" method="get">
            <div class="form-group">
                <label for="fund_name">Name</label>
                <div class="search-field">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" name="name" id="fund_name" value="<?= e($nameQ) ?>" placeholder="Member name">
                </div>
            </div>
            <div class="form-group">
                <label for="fund_member_id">Member ID</label>
                <div class="search-field">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" name="member_id" id="fund_member_id" value="<?= e($memberIdQ) ?>" placeholder="Member ID or username">
                </div>
            </div>
            <div class="form-group">
                <label for="fund_note">Note</label>
                <input type="text" name="note" id="fund_note" value="<?= e($noteQ) ?>" placeholder="Fund note">
            </div>
            <div class="form-group">
                <label for="fund_date_from">From date</label>
                <input type="date" name="date_from" id="fund_date_from" value="<?= e($dateFrom) ?>">
            </div>
            <div class="form-group">
                <label for="fund_date_to">To date</label>
                <input type="date" name="date_to" id="fund_date_to" value="<?= e($dateTo) ?>">
            </div>
            <div class="form-group">
                <label for="fund_amount_min">Min amount</label>
                <input type="number" name="amount_min" id="fund_amount_min" min="0" step="0.01" value="<?= e($amountMin) ?>" placeholder="0.00">
            </div>
            <div class="form-group">
                <label for="fund_amount_max">Max amount</label>
                <input type="number" name="amount_max" id="fund_amount_max" min="0" step="0.01" value="<?= e($amountMax) ?>" placeholder="0.00">
            </div>
            <div class="tpin-filter-actions">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="wallet-funds.php" class="btn btn-outline">Reset</a>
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
            <strong><?= $hasFilter ? 'No matching funds' : 'No Main Wallet funds yet' ?></strong>
            <p><?= $hasFilter ? 'Try different filters or reset the list.' : 'Admin fund sends to Main Wallet will appear here.' ?></p>
            <?php if ($hasFilter): ?>
                <a href="wallet-funds.php" class="btn btn-primary btn-sm">Clear filters</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Member</th>
                        <th>Amount</th>
                        <th>Balance after</th>
                        <th>Note</th>
                        <th>Admin</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $fund):
                        $adminLabel = trim((string) ($fund['admin_name'] ?? ''));
                        if ($adminLabel === '') {
                            $adminLabel = trim((string) ($fund['admin_username'] ?? ''));
                        }
                        if ($adminLabel === '') {
                            $adminLabel = 'Admin';
                        }
                    ?>
                    <tr>
                        <td><?= !empty($fund['created_at']) ? e(app_datetime($fund['created_at'], 'd M Y H:i')) : '—' ?></td>
                        <td>
                            <strong><a href="member-view.php?id=<?= (int) $fund['member_db_id'] ?>"><?= e($fund['full_name']) ?></a></strong><br>
                            <small><?= e($fund['member_id']) ?> · @<?= e($fund['username']) ?></small>
                        </td>
                        <td><?= currency((float) $fund['amount']) ?></td>
                        <td><?= currency((float) $fund['balance_after']) ?></td>
                        <td><?= e($fund['note'] ?: '—') ?></td>
                        <td><?= e($adminLabel) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php list_pager($page, $totalPages); ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
