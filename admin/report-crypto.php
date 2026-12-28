<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/report_helpers.php';
require_once __DIR__ . '/../includes/wallet_topup.php';
require_once __DIR__ . '/../includes/withdrawal.php';
require_once __DIR__ . '/../includes/crypto.php';
$pageTitle = 'Crypto Report';

[$from, $to] = report_parse_dates();
wallet_topup_ensure_requests_table($pdo);
wd_ensure_columns($pdo);
crypto_ensure_schema($pdo);

$depRow = [0, 0];
$pendDep = [0, 0];
$paidRow = [0, 0];
$pendWd = [0, 0];
$roiRow = [0, 0];
$liability = 0.0;
$daily = [];

try {
    $depStmt = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(CASE WHEN amount_usdt > 0 THEN amount_usdt ELSE amount END),0) FROM wallet_topup_requests WHERE status = 'approved' AND DATE(COALESCE(processed_at, created_at)) BETWEEN ? AND ?");
    $depStmt->execute([$from, $to]);
    $depRow = $depStmt->fetch(PDO::FETCH_NUM) ?: [0, 0];
} catch (Throwable $e) {
    $depRow = [0, 0];
}

try {
    $pendDepStmt = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(CASE WHEN amount_usdt > 0 THEN amount_usdt ELSE amount END),0) FROM wallet_topup_requests WHERE status = 'pending' AND DATE(created_at) BETWEEN ? AND ?");
    $pendDepStmt->execute([$from, $to]);
    $pendDep = $pendDepStmt->fetch(PDO::FETCH_NUM) ?: [0, 0];
} catch (Throwable $e) {
    $pendDep = [0, 0];
}

try {
    $paidStmt = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(COALESCE(net_amount, amount)),0) FROM withdrawals WHERE status = 'paid' AND DATE(COALESCE(processed_at, requested_at)) BETWEEN ? AND ?");
    $paidStmt->execute([$from, $to]);
    $paidRow = $paidStmt->fetch(PDO::FETCH_NUM) ?: [0, 0];
} catch (Throwable $e) {
    $paidRow = [0, 0];
}

try {
    $pendWdStmt = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(amount),0) FROM withdrawals WHERE status IN ('pending','approved')");
    $pendWdStmt->execute();
    $pendWd = $pendWdStmt->fetch(PDO::FETCH_NUM) ?: [0, 0];
} catch (Throwable $e) {
    $pendWd = [0, 0];
}

try {
    $roiStmt = $pdo->prepare('SELECT COALESCE(SUM(total_amount),0), COALESCE(SUM(members_paid),0) FROM roi_runs WHERE roi_date BETWEEN ? AND ?');
    $roiStmt->execute([$from, $to]);
    $roiRow = $roiStmt->fetch(PDO::FETCH_NUM) ?: [0, 0];
} catch (Throwable $e) {
    $roiRow = [0, 0];
}

try {
    $liability = (float) $pdo->query('SELECT COALESCE(SUM(wallet_balance),0) FROM members')->fetchColumn();
} catch (Throwable $e) {
    $liability = 0.0;
}

try {
    $d1 = $pdo->prepare("SELECT DATE(COALESCE(processed_at, created_at)) AS d, COALESCE(SUM(CASE WHEN amount_usdt > 0 THEN amount_usdt ELSE amount END),0) AS amt FROM wallet_topup_requests WHERE status = 'approved' AND DATE(COALESCE(processed_at, created_at)) BETWEEN ? AND ? GROUP BY d");
    $d1->execute([$from, $to]);
    foreach ($d1 as $row) {
        $daily[$row['d']]['deposit'] = (float) $row['amt'];
    }
    $d2 = $pdo->prepare("SELECT DATE(COALESCE(processed_at, requested_at)) AS d, COALESCE(SUM(COALESCE(net_amount, amount)),0) AS amt FROM withdrawals WHERE status = 'paid' AND DATE(COALESCE(processed_at, requested_at)) BETWEEN ? AND ? GROUP BY d");
    $d2->execute([$from, $to]);
    foreach ($d2 as $row) {
        $daily[$row['d']]['payout'] = (float) $row['amt'];
    }
    krsort($daily);
} catch (Throwable $e) {
    $daily = [];
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="panel">
    <div class="panel-header">
        <div>
            <h2>Crypto Report</h2>
            <p class="tpin-panel-sub">Daily USDT deposits, payouts, ROI paid, and pending liability.</p>
        </div>
    </div>
    <div class="panel-body">
        <?php report_filter_form('report-crypto.php', $from, $to); ?>
        <div class="stats-grid tpin-stats">
            <div class="stat-card accent">
                <div class="label">Approved deposits</div>
                <div class="value" style="font-size:1.25rem"><?= currency((float) $depRow[1]) ?></div>
                <small><?= (int) $depRow[0] ?> requests</small>
            </div>
            <div class="stat-card">
                <div class="label">Paid withdrawals</div>
                <div class="value" style="font-size:1.25rem"><?= currency((float) $paidRow[1]) ?></div>
                <small><?= (int) $paidRow[0] ?> payouts</small>
            </div>
            <div class="stat-card">
                <div class="label">ROI paid</div>
                <div class="value" style="font-size:1.25rem"><?= currency((float) $roiRow[0]) ?></div>
                <small><?= (int) $roiRow[1] ?> member credits</small>
            </div>
            <div class="stat-card">
                <div class="label">Pending liability</div>
                <div class="value" style="font-size:1.25rem"><?= currency($liability + (float) $pendWd[1]) ?></div>
                <small>Withdrawal wallets + open payouts <?= currency((float) $pendWd[1]) ?></small>
            </div>
        </div>

        <div class="alert alert-info" style="margin-top:1rem">
            Pending deposits in range: <strong><?= (int) $pendDep[0] ?></strong> · <?= currency((float) $pendDep[1]) ?>
            · Open withdrawals: <strong><?= (int) $pendWd[0] ?></strong>
        </div>

        <div class="table-wrap" style="margin-top:1rem">
            <table class="data">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Deposits</th>
                        <th>Payouts</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$daily): ?>
                    <tr><td colspan="3">No approved deposits or paid withdrawals in this period.</td></tr>
                <?php else: foreach ($daily as $day => $vals): ?>
                    <tr>
                        <td><?= e(app_datetime((string) $day, 'd M Y')) ?></td>
                        <td><?= currency((float) ($vals['deposit'] ?? 0)) ?></td>
                        <td><?= currency((float) ($vals['payout'] ?? 0)) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
