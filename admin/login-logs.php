<?php
require_once __DIR__ . '/../config/database.php';
$pageTitle = 'Login Logs';
login_event_ensure($pdo);

$scope = (string) ($_GET['scope'] ?? '');
if (!in_array($scope, ['', 'user', 'admin', 'superadmin'], true)) {
    $scope = '';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = list_per_page();
$offset = ($page - 1) * $perPage;

$where = '1=1';
$params = [];
if ($scope !== '') {
    $where .= ' AND scope = ?';
    $params[] = $scope;
}
$total = 0;
$totalPages = 1;
$rows = [];
$fail24 = 0;
try {
    $count = $pdo->prepare("SELECT COUNT(*) FROM login_events WHERE $where");
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    $stmt = $pdo->prepare("SELECT * FROM login_events WHERE $where ORDER BY id DESC LIMIT $perPage OFFSET $offset");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $fail24 = (int) $pdo->query("SELECT COUNT(*) FROM login_events WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)")->fetchColumn();
} catch (Throwable $e) {
    $total = 0;
    $totalPages = 1;
    $rows = [];
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="panel">
    <div class="panel-header">
        <div>
            <h2>Login logs</h2>
            <p class="tpin-panel-sub">Successful and failed sign-ins with IP address. Failed attempts in last 24 hours: <?= $fail24 ?></p>
        </div>
    </div>
    <div class="panel-body">
        <form method="get" class="form-inline" style="margin-bottom:1rem;display:flex;gap:0.5rem">
            <select name="scope">
                <option value="">All panels</option>
                <option value="user" <?= $scope === 'user' ? 'selected' : '' ?>>Member</option>
                <option value="admin" <?= $scope === 'admin' ? 'selected' : '' ?>>Admin</option>
                <option value="superadmin" <?= $scope === 'superadmin' ? 'selected' : '' ?>>Superadmin</option>
            </select>
            <button class="btn btn-primary" type="submit">Filter</button>
        </form>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Panel</th>
                        <th>Login ID</th>
                        <th>IP</th>
                        <th>Result</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="5">No login events yet.</td></tr>
                <?php else: foreach ($rows as $r): ?>
                    <tr>
                        <td><?= e(app_datetime($r['created_at'], 'd M Y H:i')) ?></td>
                        <td><?= e((string) $r['scope']) ?></td>
                        <td><?= e((string) $r['identifier']) ?></td>
                        <td><?= e((string) $r['ip']) ?></td>
                        <td><?= !empty($r['success']) ? 'Success' : 'Failed' ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php list_pager($page, $totalPages); ?>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
