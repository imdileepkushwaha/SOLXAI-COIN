<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/activation.php';

$pageTitle = 'Activations';
activation_ensure_requests_table($pdo);

$adminId = (int) ($_SESSION['admin_id'] ?? 0);

/**
 * Keep current list filters in query string (for redirects / pagination).
 * @return array<string, string>
 */
function activations_filter_qs(array $extra = []): array
{
    $qs = [];
    $status = (string) ($_GET['status'] ?? '');
    if ($status !== '') {
        $qs['status'] = $status;
    }
    $reqId = trim((string) ($_GET['req_id'] ?? ''));
    if ($reqId !== '') {
        $qs['req_id'] = $reqId;
    }
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $qs['q'] = $q;
    }
    $dateFrom = trim((string) ($_GET['date_from'] ?? ''));
    if ($dateFrom !== '') {
        $qs['date_from'] = $dateFrom;
    }
    $dateTo = trim((string) ($_GET['date_to'] ?? ''));
    if ($dateTo !== '') {
        $qs['date_to'] = $dateTo;
    }
    $type = trim((string) ($_GET['type'] ?? ''));
    if ($type !== '') {
        $qs['type'] = $type;
    }
    foreach ($extra as $k => $v) {
        if ($v === null || $v === '') {
            unset($qs[$k]);
        } else {
            $qs[$k] = (string) $v;
        }
    }
    return $qs;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    $note = trim((string) ($_POST['admin_note'] ?? ''));

    if ($action === 'approve') {
        $result = activation_approve_request($pdo, $id, $adminId, $note);
        if ($result['ok']) {
            log_activity('activation_approve', "Approved activation request #$id");
            flash('success', $result['message']);
        } else {
            flash('error', $result['message']);
        }
    } elseif ($action === 'reject') {
        $result = activation_reject_request($pdo, $id, $adminId, $note !== '' ? $note : 'Rejected by admin');
        if ($result['ok']) {
            log_activity('activation_reject', "Rejected activation request #$id");
            flash('success', $result['message']);
        } else {
            flash('error', $result['message']);
        }
    }

    $qs = activations_filter_qs();
    if (!empty($_GET['page'])) {
        $qs['page'] = (string) (int) $_GET['page'];
    }
    $redir = 'activations.php';
    if ($qs) {
        $redir .= '?' . http_build_query($qs);
    }
    header('Location: ' . $redir);
    exit;
}

$statusFilter = (string) ($_GET['status'] ?? 'pending');
if ($statusFilter === '') {
    $statusFilter = 'all';
}
if (!in_array($statusFilter, ['all', 'pending', 'approved', 'rejected'], true)) {
    $statusFilter = 'pending';
}

$typeFilter = (string) ($_GET['type'] ?? '');
if (!in_array($typeFilter, ['', 'activation', 'upgrade'], true)) {
    $typeFilter = '';
}

$reqIdFilter = trim((string) ($_GET['req_id'] ?? ''));
$nameFilter = trim((string) ($_GET['q'] ?? ''));
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));

if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = '';
}
if ($dateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = '';
}

$where = ['1=1'];
$params = [];

if ($statusFilter !== 'all') {
    $where[] = 'r.status = ?';
    $params[] = $statusFilter;
}

if ($typeFilter !== '') {
    $where[] = 'COALESCE(r.request_type, \'activation\') = ?';
    $params[] = $typeFilter;
}

if ($reqIdFilter !== '' && ctype_digit($reqIdFilter)) {
    $where[] = 'r.id = ?';
    $params[] = (int) $reqIdFilter;
}

if ($nameFilter !== '') {
    $like = '%' . $nameFilter . '%';
    $where[] = '(m.full_name LIKE ? OR m.member_id LIKE ? OR m.username LIKE ? OR m.email LIKE ? OR m.phone LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}

if ($dateFrom !== '') {
    $where[] = 'DATE(r.created_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'DATE(r.created_at) <= ?';
    $params[] = $dateTo;
}

$whereSql = implode(' AND ', $where);

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = list_per_page();
$offset = ($page - 1) * $perPage;

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM activation_requests r
    JOIN members m ON m.id = r.member_id
    WHERE $whereSql
");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$stmt = $pdo->prepare("
    SELECT r.*, m.full_name, m.member_id AS mid, m.email, m.phone, m.package_id AS current_package_id,
           p.name AS package_name, fp.name AS from_package_name
    FROM activation_requests r
    JOIN members m ON m.id = r.member_id
    LEFT JOIN packages p ON p.id = r.package_id
    LEFT JOIN packages fp ON fp.id = r.from_package_id
    WHERE $whereSql
    ORDER BY FIELD(r.status, 'pending', 'approved', 'rejected'), r.id DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pendingCount = activation_pending_count($pdo);
$pendingSum = 0.0;
try {
    $pendingSum = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM activation_requests WHERE status = 'pending'")->fetchColumn();
} catch (Throwable $e) {
    $pendingSum = 0.0;
}
$statusCounts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
try {
    foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM activation_requests GROUP BY status')->fetchAll() as $sc) {
        $statusCounts[(string) $sc['status']] = (int) $sc['c'];
    }
} catch (Throwable $e) {
    // keep zeros
}

$baseQs = activations_filter_qs([
    'status' => $statusFilter,
    'type' => $typeFilter,
    'req_id' => $reqIdFilter,
    'q' => $nameFilter,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
]);
$hasSearchFilters = $reqIdFilter !== '' || $nameFilter !== '' || $dateFrom !== '' || $dateTo !== '' || $typeFilter !== '';
$tabs = [
    'pending' => $statusCounts['pending'],
    'approved' => $statusCounts['approved'],
    'rejected' => $statusCounts['rejected'],
    'all' => array_sum($statusCounts),
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="stats-grid act-stats">
    <div class="stat-card accent"><div class="label">Pending Requests</div><div class="value"><?= $pendingCount ?></div></div>
    <div class="stat-card"><div class="label">Pending Amount</div><div class="value"><?= currency($pendingSum) ?></div></div>
    <div class="stat-card"><div class="label">Approved</div><div class="value"><?= $statusCounts['approved'] ?></div></div>
    <div class="stat-card"><div class="label">Rejected</div><div class="value"><?= $statusCounts['rejected'] ?></div></div>
</div>

<div class="panel act-panel">
    <div class="panel-header act-head">
        <div>
            <h2>Activations &amp; Upgrades (<?= $total ?>)</h2>
            <p class="act-sub">Approve only after verifying the USDT transaction hash and screenshot.</p>
        </div>
        <nav class="act-tabs" aria-label="Request status">
            <?php foreach ($tabs as $key => $count): ?>
                <a href="activations.php?<?= e(http_build_query(array_merge($baseQs, ['status' => $key]))) ?>" class="act-tab<?= $statusFilter === $key ? ' is-on' : '' ?>">
                    <?= ucfirst($key) ?> <b><?= $count ?></b>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
    <div class="panel-body">
        <form class="filters act-filters" method="get">
            <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
            <div class="form-group act-f-search">
                <label for="actQ">Name / Member ID</label>
                <input id="actQ" type="text" name="q" value="<?= e($nameFilter) ?>" placeholder="Name, ID, phone, email">
            </div>
            <div class="form-group">
                <label for="actId">Request ID</label>
                <input id="actId" type="text" name="req_id" value="<?= e($reqIdFilter) ?>" placeholder="e.g. 12" inputmode="numeric">
            </div>
            <div class="form-group">
                <label for="actType">Type</label>
                <select id="actType" name="type">
                    <option value="">All</option>
                    <option value="activation" <?= $typeFilter === 'activation' ? 'selected' : '' ?>>Activation</option>
                    <option value="upgrade" <?= $typeFilter === 'upgrade' ? 'selected' : '' ?>>Upgrade</option>
                </select>
            </div>
            <div class="form-group">
                <label for="actFrom">From date</label>
                <input id="actFrom" type="date" name="date_from" value="<?= e($dateFrom) ?>">
            </div>
            <div class="form-group">
                <label for="actTo">To date</label>
                <input id="actTo" type="date" name="date_to" value="<?= e($dateTo) ?>">
            </div>
            <div class="act-f-actions">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="activations.php" class="btn btn-outline">Reset</a>
            </div>
        </form>

        <?php if (!$rows): ?>
        <div class="act-empty">
            <div class="act-empty-visual" aria-hidden="true">
                <span class="act-empty-ring"></span>
                <span class="act-empty-ico">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15l2 2 4-4"/></svg>
                </span>
            </div>
            <?php if ($hasSearchFilters): ?>
                <strong>No matching requests</strong>
                <p>Nothing matches your ID, name, date or type filters. Try adjusting or clearing them.</p>
                <a href="activations.php?status=<?= e($statusFilter) ?>" class="btn btn-primary btn-sm">Clear filters</a>
            <?php else: ?>
                <strong><?= $statusFilter === 'all' ? 'No requests yet' : 'No ' . e($statusFilter) . ' requests' ?></strong>
                <p>When members submit activation or upgrade payments, their requests will appear here.</p>
                <?php if ($statusFilter !== 'all' && $tabs['all'] > 0): ?>
                    <a href="activations.php?status=all" class="btn btn-outline btn-sm">View all requests</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="act-list">
            <?php foreach ($rows as $r):
                $isUpg = (($r['request_type'] ?? 'activation') === 'upgrade');
                $status = (string) $r['status'];
                $hash = trim((string) ($r['utr_reference'] ?? ''));
                $slipUrl = activation_slip_url($r['payment_slip'] ?? null);
                $initial = strtoupper(mb_substr(trim((string) $r['full_name']) ?: 'M', 0, 1));
            ?>
            <article class="act-item is-<?= e($status) ?>">
                <header class="act-item-top">
                    <span class="act-avatar" aria-hidden="true"><?= e($initial) ?></span>
                    <div class="act-member">
                        <a href="member-view.php?id=<?= (int) $r['member_id'] ?>"><?= e($r['full_name']) ?></a>
                        <small><?= e($r['mid']) ?><?= !empty($r['phone']) ? ' · ' . e($r['phone']) : '' ?></small>
                    </div>
                    <div class="act-tags">
                        <span class="act-id">#<?= (int) $r['id'] ?></span>
                        <span class="act-type<?= $isUpg ? ' is-upgrade' : '' ?>"><?= $isUpg ? 'Upgrade' : 'Activation' ?></span>
                        <?= status_badge($status) ?>
                    </div>
                </header>

                <div class="act-facts">
                    <div>
                        <span>Package</span>
                        <strong>
                            <?php if ($isUpg && !empty($r['from_package_name'])): ?><?= e($r['from_package_name']) ?> → <?php endif; ?>
                            <?= e($r['package_name'] ?? '—') ?>
                        </strong>
                    </div>
                    <div>
                        <span><?= $isUpg ? 'Payable (difference)' : 'Payable' ?></span>
                        <strong class="act-amount"><?= currency((float) $r['amount']) ?></strong>
                    </div>
                    <div>
                        <span>Payment</span>
                        <strong><?= e($r['payment_method'] ?? '—') ?></strong>
                    </div>
                    <div>
                        <span>Submitted</span>
                        <strong><?= !empty($r['created_at']) ? app_datetime($r['created_at'], 'd M Y, h:i A') : '—' ?></strong>
                    </div>
                </div>

                <div class="act-proof">
                    <div class="act-hash">
                        <span>Tx hash</span>
                        <code><?= $hash !== '' ? e($hash) : '—' ?></code>
                        <?php if ($hash !== ''): ?>
                            <button type="button" class="act-copy" data-act-copy="<?= e($hash) ?>">Copy</button>
                        <?php endif; ?>
                    </div>
                    <?php if ($slipUrl): ?>
                        <a href="<?= e($slipUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">View slip</a>
                    <?php else: ?>
                        <span class="act-noslip">No slip</span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($r['note'])): ?>
                    <p class="act-note"><b>Member note:</b> <?= e($r['note']) ?></p>
                <?php endif; ?>

                <?php if ($status === 'pending'): ?>
                <form method="post" class="act-actions">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <input type="text" name="admin_note" placeholder="Admin note (optional)" aria-label="Admin note" class="act-note-input">
                    <button type="submit" name="action" value="approve" class="btn btn-sm act-approve" data-confirm="<?= $isUpg ? 'Approve upgrade and update package?' : 'Approve and activate this member?' ?>"><?= icon_svg('check') ?> Approve</button>
                    <button type="submit" name="action" value="reject" class="btn btn-sm act-reject" data-confirm="<?= $isUpg ? 'Reject this upgrade request?' : 'Reject this activation request?' ?>"><?= icon_svg('x') ?> Reject</button>
                </form>
                <?php elseif (!empty($r['admin_note'])): ?>
                    <p class="act-note"><b>Admin note:</b> <?= e($r['admin_note']) ?></p>
                <?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>
        <?php list_pager($page, $totalPages, $baseQs); ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.querySelectorAll('[data-act-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        if (!navigator.clipboard) return;
        navigator.clipboard.writeText(btn.dataset.actCopy).then(function () {
            btn.textContent = 'Copied';
            setTimeout(function () { btn.textContent = 'Copy'; }, 1500);
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
