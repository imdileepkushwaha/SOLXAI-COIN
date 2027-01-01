<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/crypto.php';
require_admin();

$pageTitle = 'ROI Closing';
crypto_ensure_schema($pdo);
$adminId = (int) ($_SESSION['admin_id'] ?? 0);
$preview = null;
$roiDate = trim((string) ($_POST['roi_date'] ?? $_GET['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $roiDate)) {
    $roiDate = date('Y-m-d');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'preview') {
        $preview = roi_run($pdo, $adminId, false, $roiDate);
        if (!$preview['ok'] && empty($preview['already'])) {
            flash('error', $preview['message']);
        }
    } elseif ($action === 'run') {
        $confirm = strtoupper(trim((string) ($_POST['confirm'] ?? '')));
        if ($confirm !== 'PAY') {
            flash('error', 'Type PAY to confirm daily ROI payout.');
        } else {
            $result = roi_run($pdo, $adminId, true, $roiDate);
            flash($result['ok'] ? 'success' : 'error', $result['message']);
            header('Location: roi-closing.php?date=' . rawurlencode($roiDate));
            exit;
        }
    }
}

$last = roi_last_run($pdo);
if ($preview === null) {
    $preview = roi_run($pdo, $adminId, false, $roiDate);
}

require_once __DIR__ . '/../includes/header.php';
$flash = get_flash();
?>
<?php if ($flash): ?>
<div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card accent"><div class="label">ROI Date</div><div class="value"><?= e($roiDate) ?></div></div>
    <div class="stat-card"><div class="label">Eligible Members</div><div class="value"><?= (int) ($preview['members'] ?? 0) ?></div></div>
    <div class="stat-card"><div class="label">Estimated ROI</div><div class="value"><?= income_money((float) ($preview['total'] ?? 0)) ?></div></div>
    <div class="stat-card"><div class="label">Last Paid</div><div class="value"><?= $last ? e((string) $last['roi_date']) : '—' ?></div></div>
</div>

<div class="panel">
    <div class="panel-header">
        <div>
            <h2>Daily ROI Closing</h2>
            <p class="members-sub"><?= solxai_installed()
                ? e('Pays mining income into SOLX Wallet on ' . solxai_payout_days_label() . ' for ' . solxai_mining_days() . ' days, up to the mining cap.')
                : 'Pays plan daily ROI into Withdrawal Wallet. Starts the day after activation and stops after validity / capping.' ?></p>
        </div>
    </div>
    <div class="panel-body">
        <form method="post" class="filters">
            <div class="form-group">
                <label>ROI date</label>
                <input type="date" name="roi_date" value="<?= e($roiDate) ?>">
            </div>
            <div class="tpin-filter-actions">
                <button type="submit" name="action" value="preview" class="btn btn-outline">Preview</button>
            </div>
        </form>
        <?php if (!empty($preview['already'])): ?>
            <div class="alert alert-info" style="margin-top:1rem"><?= e($preview['message']) ?></div>
        <?php else: ?>
        <form method="post" style="margin-top:1rem;display:flex;gap:0.75rem;flex-wrap:wrap;align-items:end">
            <input type="hidden" name="roi_date" value="<?= e($roiDate) ?>">
            <div class="form-group">
                <label>Type PAY to confirm</label>
                <input type="text" name="confirm" placeholder="PAY" required>
            </div>
            <button type="submit" name="action" value="run" class="btn btn-primary">Pay Daily ROI</button>
        </form>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Member</th>
                    <th>Plan</th>
                    <th>Plan Amount</th>
                    <th>ROI %</th>
                    <?php if (solxai_installed()): ?><th>ROI USD</th><?php endif; ?>
                    <th>Payout</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($preview['rows'])): ?>
                <tr><td colspan="<?= solxai_installed() ? '6' : '5' ?>">No eligible members for this date.</td></tr>
            <?php else: foreach ($preview['rows'] as $row): ?>
                <tr>
                    <td><?= e($row['full_name']) ?><br><small><?= e($row['mid']) ?></small></td>
                    <td><?= e($row['package_name']) ?></td>
                    <td><?= currency((float) $row['package_amount']) ?></td>
                    <td><?= number_format((float) $row['rate_percent'], 2) ?>%</td>
                    <?php if (solxai_installed()): ?><td><?= currency((float) ($row['usd'] ?? solxai_to_usd((float) $row['amount']))) ?></td><?php endif; ?>
                    <td><strong><?= income_money((float) $row['amount']) ?></strong><?php if (solxai_installed()): ?><br><small>@ $<?= e(number_format(solxai_price(), 2)) ?> / SOLX</small><?php endif; ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
