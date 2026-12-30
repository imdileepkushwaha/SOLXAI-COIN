<?php
require_once __DIR__ . '/../config/database.php';
$pageTitle = 'Login Logs';
login_event_ensure($pdo);

$scope = (string) ($_GET['scope'] ?? '');
if (!in_array($scope, ['', 'user', 'admin'], true)) {
    $scope = '';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = list_per_page();
$offset = ($page - 1) * $perPage;

$where = "scope IN ('user', 'admin')";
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
    $fail24 = (int) $pdo->query("SELECT COUNT(*) FROM login_events WHERE scope IN ('user', 'admin') AND success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)")->fetchColumn();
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
        <style>
            .content form.filters.login-log-filter[method="get"] {
                display: flex;
                flex-wrap: wrap;
                align-items: flex-end;
                gap: 0.75rem;
                margin-bottom: 1.25rem;
            }
            .content form.filters.login-log-filter[method="get"] .form-group { width: 260px; }
            .content form.filters.login-log-filter[method="get"] select {
                height: 42px;
                padding: 0 2.4rem 0 0.9rem;
                cursor: pointer;
                -webkit-appearance: none;
                appearance: none;
            }
            .login-log-select { position: relative; }
            .login-log-select svg {
                position: absolute;
                top: 50%;
                right: 0.85rem;
                width: 16px;
                height: 16px;
                transform: translateY(-50%);
                color: var(--ink-muted);
                pointer-events: none;
            }
            .login-log-filter select option { background: var(--surface); color: var(--ink); }
            .login-log-filter .btn { height: 42px; justify-content: center; }
            @media (max-width: 560px) {
                .content form.filters.login-log-filter[method="get"] .form-group { width: 100%; }
                .content form.filters.login-log-filter[method="get"] > .btn { flex: 1 1 0; width: auto; }
            }
        </style>
        <form method="get" class="filters login-log-filter">
            <div class="form-group">
                <label for="loginLogScope">Panel</label>
                <div class="login-log-select">
                    <select name="scope" id="loginLogScope">
                        <option value="">All panels</option>
                        <option value="user" <?= $scope === 'user' ? 'selected' : '' ?>>Member</option>
                        <option value="admin" <?= $scope === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </div>
            </div>
            <button class="btn btn-primary" type="submit">Filter</button>
            <?php if ($scope !== ''): ?>
                <a href="login-logs.php" class="btn btn-outline">Reset</a>
            <?php endif; ?>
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
