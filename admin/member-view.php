<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/activation.php';
require_once __DIR__ . '/../includes/closing.php';
require_once __DIR__ . '/../includes/withdrawal.php';
require_once __DIR__ . '/../includes/wallet.php';
require_once __DIR__ . '/../includes/usdt_wallet.php';
member_usdt_payout_ensure($pdo);
$pageTitle = 'Member Details';

$showBinary = plan_uses_binary();
$showMatrix = plan_uses_matrix();
$showPackages = feature_module_allowed('packages')
    || feature_enabled('feature_tpin_enabled')
    || feature_enabled('feature_product_activates_package');
$productOnlyMode = feature_product_only_activation();
$id = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'activate_package') {
    $pkgId = (int) ($_POST['package_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM members WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $mem = $stmt->fetch();
    if (!$mem) {
        flash('error', 'Member not found.');
        header('Location: members.php');
        exit;
    }

    // Product Only: admin can activate by amount → auto value package
    if ($productOnlyMode && $pkgId < 1) {
        $amt = round((float) ($_POST['activate_amount'] ?? 0), 2);
        if ($amt <= 0) {
            $amt = product_activate_min_amount();
        }
        if ($amt <= 0) {
            flash('error', 'Enter an activation amount greater than zero.');
            header('Location: member-view.php?id=' . $id);
            exit;
        }
        require_once __DIR__ . '/../includes/product_orders.php';
        $autoPkg = product_orders_ensure_value_package($pdo, $amt, $amt);
        if (!$autoPkg) {
            flash('error', 'Could not prepare activation package.');
            header('Location: member-view.php?id=' . $id);
            exit;
        }
        $pkgId = (int) $autoPkg['id'];
    }

    $result = activation_apply($pdo, $mem, $pkgId);
    if ($result['ok']) {
        $pkgName = $result['package']['name'] ?? 'package';
        log_activity('member_activate_package', "Activated member #{$id} with {$pkgName}");
        flash('success', 'Package activated. Referral and plan income processed.');
    } else {
        flash('error', $result['error'] ?? 'Activation failed.');
    }
    header('Location: member-view.php?id=' . $id);
    exit;
}

$stmt = $pdo->prepare("
    SELECT m.*, p.name AS package_name, p.amount AS package_amount,
           s.full_name AS sponsor_name, s.member_id AS sponsor_mid, s.id AS sponsor_db_id,
           pl.full_name AS placement_name, pl.member_id AS placement_mid, pl.id AS placement_db_id
    FROM members m
    LEFT JOIN packages p ON p.id = m.package_id
    LEFT JOIN members s ON s.id = m.sponsor_id
    LEFT JOIN members pl ON pl.id = m.placement_id
    WHERE m.id = ?
");
$stmt->execute([$id]);
$member = $stmt->fetch();

if (!$member) {
    flash('error', 'Member not found.');
    header('Location: members.php');
    exit;
}

$pageTitle = $member['full_name'];

$packages = [];
if (empty($member['package_id'])) {
    $packages = activation_join_packages($pdo);
}

$openMatch = ['pairs' => 0, 'matched_bv' => 0];
$left = null;
$right = null;
$pkgBvRows = [];
$pairAvail = ['left' => (int) ($member['left_count'] ?? 0), 'right' => (int) ($member['right_count'] ?? 0)];
$yuvanOn = function_exists('yuvan_enabled') && yuvan_enabled();
if ($showBinary) {
    $pairBv = closing_pair_bv();
    $flush = max(0, (int) setting('binary_flush_pairs', '0'));
    if (!$yuvanOn) {
        $openMatch = closing_compute_match((float) $member['left_bv'], (float) $member['right_bv'], $pairBv, $flush);
    }
    if ($yuvanOn && function_exists('yuvan_package_available_counts')) {
        yuvan_ensure_pair_counts($pdo);
        $bvStmt = $pdo->prepare("
            SELECT yp.id, yp.name, yp.sort_order, yp.upgrade_pairs,
                   COALESCE(ymp.pairs_matched, 0) AS pairs_matched,
                   CASE WHEN ymp.id IS NULL THEN 0 ELSE 1 END AS is_active
            FROM yuvan_packages yp
            LEFT JOIN yuvan_member_packages ymp ON ymp.yuvan_package_id = yp.id AND ymp.member_id = ?
            WHERE yp.status = 'active'
            ORDER BY yp.sort_order ASC
        ");
        $bvStmt->execute([$id]);
        $pkgBvRows = $bvStmt->fetchAll() ?: [];
        $openPairs = 0.0;
        foreach ($pkgBvRows as &$row) {
            $avail = !empty($row['is_active'])
                ? yuvan_package_available_counts($pdo, $id, (int) $row['id'])
                : ['left' => 0, 'right' => 0];
            $row['left_count'] = (int) $avail['left'];
            $row['right_count'] = (int) $avail['right'];
            if (!(int) $row['is_active']) {
                continue;
            }
            $match = yuvan_match_package_pairs(
                (float) $row['left_count'],
                (float) $row['right_count'],
                (int) $row['pairs_matched'],
                99,
                (int) ($row['upgrade_pairs'] ?? 6)
            );
            $openPairs += (float) $match['pairs'];
        }
        unset($row);
        $openMatch = ['pairs' => $openPairs, 'matched_bv' => $openPairs];
        $pairAvail = yuvan_member_available_totals($pdo, $id);
    }

    $leftChild = $pdo->prepare('SELECT * FROM members WHERE placement_id = ? AND position = ?');
    $leftChild->execute([$id, 'left']);
    $left = $leftChild->fetch();

    $rightChild = $pdo->prepare('SELECT * FROM members WHERE placement_id = ? AND position = ?');
    $rightChild->execute([$id, 'right']);
    $right = $rightChild->fetch();
}

$comms = $pdo->prepare('SELECT * FROM commissions WHERE member_id = ? ORDER BY created_at DESC LIMIT 20');
$comms->execute([$id]);
$commissions = $comms->fetchAll();

$withdrawals = $pdo->prepare('SELECT * FROM withdrawals WHERE member_id = ? ORDER BY requested_at DESC LIMIT 10');
$withdrawals->execute([$id]);
$wdList = $withdrawals->fetchAll();

$ct = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM commissions WHERE member_id = ? AND status != 'cancelled'");
$ct->execute([$id]);
$commTotal = (float) $ct->fetchColumn();

wallet_ensure_schema($pdo);
$adminFunds = [];
try {
    $fundStmt = $pdo->prepare("
        SELECT l.id, l.wallet_type, l.direction, l.amount, l.balance_after, l.note, l.created_at,
               a.full_name AS admin_name, a.username AS admin_username
        FROM wallet_ledger l
        LEFT JOIN admins a ON a.id = l.created_by
        WHERE l.member_id = ?
          AND l.ref_type IN ('admin_credit', 'admin_debit')
        ORDER BY l.id DESC
    ");
    $fundStmt->execute([$id]);
    $adminFunds = $fundStmt->fetchAll() ?: [];
} catch (Throwable $e) {
    $adminFunds = [];
}
$walletLabels = wallet_types();

require_once __DIR__ . '/../includes/header.php';

$effectiveStatus = member_effective_status($member);
?>

<div class="mv-page">
<div class="mv-hero">
    <div class="mv-hero-main">
        <div class="mv-avatar"><?= strtoupper(substr((string) $member['full_name'], 0, 1)) ?></div>
        <div class="mv-hero-info">
            <div class="mv-id-row">
                <span class="mv-id"><?= e($member['member_id']) ?></span>
                <?= status_badge($effectiveStatus) ?>
                <?php if ($member['package_name']): ?>
                    <span class="mv-tag pink"><?= e($member['package_name']) ?></span>
                <?php else: ?>
                    <span class="mv-tag">No package</span>
                <?php endif; ?>
            </div>
            <h2><?= e($member['full_name']) ?></h2>
            <p>@<?= e($member['username']) ?> · Joined <?= app_datetime($member['join_date'], 'd M Y') ?></p>
            <div class="mv-tags">
                <?php if ($member['email']): ?>
                <span class="mv-tag"><?= e($member['email']) ?></span>
                <?php endif; ?>
                <?php if ($member['phone']): ?>
                <span class="mv-tag"><?= e($member['phone']) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="mv-hero-side">
        <div class="mv-hero-wallet">
            <span>Wallet balance</span>
            <strong><?= currency((float)$member['wallet_balance']) ?></strong>
            <small>Earnings <?= income_money((float)$member['total_earnings']) ?></small>
        </div>
        <div class="mv-hero-actions">
            <a href="member-edit.php?id=<?= (int)$member['id'] ?>" class="btn btn-primary btn-sm">Edit Member</a>
            <?php if ($showBinary): ?>
            <a href="tree-view.php?root=<?= (int)$member['id'] ?>" class="btn btn-outline btn-sm">View Tree</a>
            <?php elseif ($showMatrix): ?>
            <a href="matrix-tree.php?member=<?= e(urlencode((string) $member['member_id'])) ?>" class="btn btn-outline btn-sm">Matrix Tree</a>
            <?php endif; ?>
            <a href="direct-member-login.php?q=<?= urlencode($member['member_id']) ?>" class="btn btn-outline btn-sm">Login As</a>
            <a href="members.php" class="btn btn-outline btn-sm">Back</a>
        </div>
    </div>
</div>

<?php if ($showPackages && empty($member['package_id'])): ?>
<div class="panel mv-activate">
    <div class="panel-header"><h2><?= $productOnlyMode ? 'Activate ID' : 'Activate Package' ?></h2></div>
    <div class="panel-body">
        <?php if ($productOnlyMode): ?>
            <form method="post" class="mv-activate-form" onsubmit="return confirm('Activate this member by product value? Referral and plan income will run.');">
                <input type="hidden" name="action" value="activate_package">
                <div class="form-group">
                    <label>Activation amount</label>
                    <input type="number" step="0.01" min="0.01" name="activate_amount" required
                           value="<?= e(number_format(max(product_activate_min_amount(), 1), 2, '.', '')) ?>"
                           placeholder="Same as product selling price">
                </div>
                <button type="submit" class="btn btn-primary">Activate now</button>
            </form>
            <p class="muted mv-activate-note">Product Only — uses the activation value (no starter package list).</p>
        <?php elseif (!$packages): ?>
            <p class="muted">No active packages available. Add one under Packages first.</p>
        <?php else: ?>
            <form method="post" class="mv-activate-form" onsubmit="return confirm('Activate this member package? Referral and plan income will run.');">
                <input type="hidden" name="action" value="activate_package">
                <div class="form-group">
                    <label>Package</label>
                    <select name="package_id" required>
                        <?php if (count($packages) !== 1): ?>
                        <option value="">Select package…</option>
                        <?php endif; ?>
                        <?php foreach ($packages as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= count($packages) === 1 ? 'selected' : '' ?>><?= e($p['name']) ?> — <?= currency((float) $p['amount']) ?><?= $showBinary ? ' (BV ' . number_format((float) $p['bv'], 0) . ')' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Activate now</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="mv-board">
    <?php if ($showBinary): ?>
    <div class="mv-legs">
        <article class="mv-leg is-left">
            <div class="mv-leg-top">
                <span>Left leg</span>
                <em><?= (int)$member['left_count'] ?> <?= (int)$member['left_count'] === 1 ? 'member' : 'members' ?></em>
            </div>
            <strong><?= number_format((float)$member['left_bv'], 0) ?></strong>
            <small>Left BV</small>
        </article>
        <article class="mv-leg is-right">
            <div class="mv-leg-top">
                <span>Right leg</span>
                <em><?= (int)$member['right_count'] ?> <?= (int)$member['right_count'] === 1 ? 'member' : 'members' ?></em>
            </div>
            <strong><?= number_format((float)$member['right_bv'], 0) ?></strong>
            <small>Right BV</small>
        </article>
    </div>
    <?php endif; ?>
    <div class="mv-money<?= $showBinary ? '' : ' is-compact' ?>">
        <?php if ($showBinary): ?>
        <div class="mv-kpi">
            <span class="mv-kpi-ico purple" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg></span>
            <div>
                <span class="mv-kpi-label">Open Pairs</span>
                <strong><?= number_format((float)$openMatch['pairs'], $yuvanOn ? 0 : 2) ?></strong>
                <small><?= $yuvanOn ? 'Ready on active packages' : 'Match BV ' . number_format((float)$openMatch['matched_bv'], 0) ?></small>
            </div>
        </div>
        <?php endif; ?>
        <div class="mv-kpi">
            <span class="mv-kpi-ico red" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="6" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M16 15h2"/></svg></span>
            <div>
                <span class="mv-kpi-label">Wallet</span>
                <strong><?= currency((float)$member['wallet_balance']) ?></strong>
            </div>
        </div>
        <div class="mv-kpi">
            <span class="mv-kpi-ico mint" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg></span>
            <div>
                <span class="mv-kpi-label">Total Earnings</span>
                <strong><?= income_money((float)$member['total_earnings']) ?></strong>
            </div>
        </div>
        <div class="mv-kpi">
            <span class="mv-kpi-ico blue" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16"/><path d="M4 12h16"/><path d="M4 17h10"/></svg></span>
            <div>
                <span class="mv-kpi-label">Commissions</span>
                <strong><?= income_money($commTotal) ?></strong>
            </div>
        </div>
    </div>
</div>

<div class="mv-grid mv-grid-full">
    <div class="panel mv-card">
        <div class="panel-header"><h2>Profile Details</h2></div>
        <div class="panel-body">
            <?php
            $mvIco = static fn (string $d): string => '<i class="mv-detail-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg></i>';
            $mvStatusTone = in_array($effectiveStatus, ['active', 'blocked'], true) ? $effectiveStatus : 'inactive';
            ?>
            <div class="mv-detail-list mv-profile-list">
                <div class="mv-detail"><?= $mvIco('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>') ?><span>Username</span><strong><?= e($member['username']) ?></strong></div>
                <div class="mv-detail"><?= $mvIco('<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/>') ?><span>Phone</span><strong><?= e($member['phone'] ?: '—') ?></strong></div>
                <div class="mv-detail is-wide"><?= $mvIco('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>') ?><span>Email</span><strong><?= e($member['email'] ?: '—') ?></strong></div>
                <div class="mv-detail is-wide">
                    <?= $mvIco('<rect x="2" y="6" width="20" height="14" rx="2"/><path d="M2 10h20M16 15h2"/>') ?>
                    <span>USDT BEP20 address</span>
                    <strong class="<?= !empty($member['usdt_payout_address']) ? 'mv-mono' : 'mv-muted' ?>"><?= !empty($member['usdt_payout_address']) ? e((string) $member['usdt_payout_address']) : 'Not saved' ?></strong>
                </div>
                <div class="mv-detail is-wide is-accent"><?= $mvIco('<path d="M21 16V8a2 2 0 0 0-1-1.7l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.7l7 4a2 2 0 0 0 2 0l7-4a2 2 0 0 0 1-1.7z"/><path d="m3.3 7 8.7 5 8.7-5M12 22V12"/>') ?><span>Package</span><strong><?= e($member['package_name'] ?? '—') ?><?= $member['package_amount'] ? ' · ' . currency((float)$member['package_amount']) : '' ?></strong></div>
                <div class="mv-detail">
                    <?= $mvIco('<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M19 8v6M16 11h6"/>') ?>
                    <span>Sponsor</span>
                    <strong>
                        <?php if ($member['sponsor_mid']): ?>
                            <a href="member-view.php?id=<?= (int)$member['sponsor_db_id'] ?>"><?= e($member['sponsor_mid'] . ' — ' . $member['sponsor_name']) ?></a>
                        <?php else: ?>—<?php endif; ?>
                    </strong>
                </div>
                <div class="mv-detail">
                    <?= $mvIco('<circle cx="12" cy="5" r="2.5"/><circle cx="5" cy="19" r="2.5"/><circle cx="19" cy="19" r="2.5"/><path d="M12 7.5V12M12 12l-5.5 5M12 12l5.5 5"/>') ?>
                    <span>Parent ID</span>
                    <strong>
                        <?php if ($member['placement_mid']): ?>
                            <a href="member-view.php?id=<?= (int)$member['placement_db_id'] ?>"><?= e($member['placement_mid'] . ' — ' . $member['placement_name']) ?></a>
                            <?php if (!empty($member['position'])): ?>
                            <small>
                                <?= $showMatrix ? 'Slot ' . e((string) $member['position']) : e(ucfirst((string) $member['position'])) . ' leg' ?>
                            </small>
                            <?php endif; ?>
                        <?php else: ?>
                            Root member
                        <?php endif; ?>
                    </strong>
                </div>
                <div class="mv-detail"><?= $mvIco('<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>') ?><span>Joined</span><strong><?= app_datetime($member['join_date'], 'd M Y, h:i A') ?></strong></div>
                <div class="mv-detail"><?= $mvIco('<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>') ?><span>Status</span><strong><em class="mv-status-pill is-<?= e($mvStatusTone) ?>"><?= e(ucfirst($effectiveStatus)) ?></em></strong></div>
            </div>
        </div>
    </div>

    <?php if ($showBinary): ?>
    <div class="panel mv-card">
        <div class="panel-header"><h2>Binary Children</h2></div>
        <div class="panel-body">
            <?php if ($yuvanOn && $pkgBvRows): ?>
            <div class="mv-pkg-bv">
                <div class="mv-pkg-bv-head">
                    <span>Package</span>
                    <span>Pairs</span>
                    <span>Left</span>
                    <span>Right</span>
                </div>
                <?php foreach ($pkgBvRows as $row): ?>
                    <?php if (!(int) $row['is_active'] && (int) $row['left_count'] <= 0 && (int) $row['right_count'] <= 0) continue; ?>
                    <div class="mv-pkg-bv-row<?= (int) $row['is_active'] ? ' is-on' : '' ?>">
                        <div>
                            <strong><?= e($row['name']) ?></strong>
                            <small><?= (int) $row['is_active'] ? 'Active package' : 'Waiting' ?></small>
                        </div>
                        <b><?= (int) $row['pairs_matched'] ?></b>
                        <span><?= number_format((int) $row['left_count']) ?></span>
                        <span><?= number_format((int) $row['right_count']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="mv-children">
                <div class="mv-child left">
                    <div class="mv-child-head">
                        <span class="lr left">Left</span>
                        <small>Direct placement</small>
                    </div>
                    <?php if ($left): ?>
                        <a href="member-view.php?id=<?= (int)$left['id'] ?>" class="mv-child-body">
                            <span class="member-avatar"><?= strtoupper(substr((string) $left['full_name'], 0, 1)) ?></span>
                            <div>
                                <strong><?= e($left['full_name']) ?></strong>
                                <small><?= e($left['member_id']) ?></small>
                            </div>
                        </a>
                    <?php else: ?>
                        <div class="mv-child-empty">No member placed on the left</div>
                    <?php endif; ?>
                </div>
                <div class="mv-child right">
                    <div class="mv-child-head">
                        <span class="lr right">Right</span>
                        <small>Direct placement</small>
                    </div>
                    <?php if ($right): ?>
                        <a href="member-view.php?id=<?= (int)$right['id'] ?>" class="mv-child-body">
                            <span class="member-avatar"><?= strtoupper(substr((string) $right['full_name'], 0, 1)) ?></span>
                            <div>
                                <strong><?= e($right['full_name']) ?></strong>
                                <small><?= e($right['member_id']) ?></small>
                            </div>
                        </a>
                    <?php else: ?>
                        <div class="mv-child-empty">No member placed on the right</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php elseif ($showMatrix): ?>
    <?php
        $matrixKids = matrix_children($pdo, (int) $member['id']);
    ?>
    <div class="panel mv-card">
        <div class="panel-header"><h2>Matrix Children (<?= (int) matrix_width() ?>×)</h2></div>
        <div class="panel-body">
            <?php if (!$matrixKids): ?>
                <p class="muted">No direct matrix children yet.</p>
            <?php else: ?>
                <div class="mv-detail-list">
                    <?php foreach ($matrixKids as $ch): ?>
                    <div class="mv-detail">
                        <span>Slot <?= e((string) ($ch['position'] ?? '—')) ?></span>
                        <strong><a href="member-view.php?id=<?= (int) $ch['id'] ?>"><?= e($ch['member_id'] . ' — ' . $ch['full_name']) ?></a></strong>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="mv-grid">
    <div class="panel mv-card">
        <div class="panel-header">
            <h2>Commission History</h2>
            <a href="commissions.php" class="btn btn-outline btn-sm">View all</a>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Type</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
                <tbody>
                <?php if (!$commissions): ?>
                    <tr><td colspan="4"><div class="mv-empty"><strong>No commissions</strong><span>Pair and level income will appear here.</span></div></td></tr>
                <?php else: foreach ($commissions as $c): ?>
                    <tr>
                        <td>
                            <strong><?= e(ucfirst($c['type'])) ?></strong>
                            <?php if (!empty($c['description'])): ?>
                            <br><small class="muted"><?= e($c['description']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><strong><?= income_money((float)$c['amount']) ?></strong></td>
                        <td><?= status_badge((string) $c['status']) ?></td>
                        <td><span class="muted"><?= app_datetime($c['created_at'], 'd M Y') ?></span></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel mv-card">
        <div class="panel-header">
            <h2>Withdrawals</h2>
            <a href="withdrawals.php" class="btn btn-outline btn-sm">View all</a>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Gross</th><th>Net</th><th>Status</th><th>Date</th></tr></thead>
                <tbody>
                <?php if (!$wdList): ?>
                    <tr><td colspan="4"><div class="mv-empty"><strong>No withdrawals</strong><span>Approved and pending payouts will appear here.</span></div></td></tr>
                <?php else: foreach ($wdList as $w): ?>
                    <tr>
                        <td><strong><?= currency((float)$w['amount']) ?></strong></td>
                        <td><?= currency(wd_net_display($w)) ?></td>
                        <td><?= status_badge((string) $w['status']) ?></td>
                        <td><span class="muted"><?= app_datetime($w['requested_at'], 'd M Y') ?></span></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="panel mv-card mv-admin-funds">
    <div class="panel-header">
        <div>
            <h2>Admin Fund Transfers</h2>
            <p class="members-sub">Funds sent or adjusted by admin for this member</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Wallet</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Balance after</th>
                    <th>Note</th>
                    <th>Admin</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$adminFunds): ?>
                <tr><td colspan="7"><div class="mv-empty"><strong>No admin fund transfers</strong><span>Funds sent by admin will appear here.</span></div></td></tr>
            <?php else: foreach ($adminFunds as $fund):
                $walletKey = (string) ($fund['wallet_type'] ?? '');
                $walletLabel = (string) ($walletLabels[$walletKey]['label'] ?? ucfirst($walletKey));
                $isDebit = ($fund['direction'] ?? '') === 'debit';
                $adminLabel = trim((string) ($fund['admin_name'] ?? ''));
                if ($adminLabel === '') {
                    $adminLabel = trim((string) ($fund['admin_username'] ?? ''));
                }
                if ($adminLabel === '') {
                    $adminLabel = 'Admin';
                }
            ?>
                <tr>
                    <td><span class="muted"><?= !empty($fund['created_at']) ? e(app_datetime($fund['created_at'], 'd M Y H:i')) : '—' ?></span></td>
                    <td><?= e($walletLabel) ?></td>
                    <td><?= $isDebit ? 'Debit' : 'Credit' ?></td>
                    <td><strong><?= $isDebit ? '−' : '+' ?><?= currency((float) $fund['amount']) ?></strong></td>
                    <td><?= currency((float) $fund['balance_after']) ?></td>
                    <td><?= e($fund['note'] ?: '—') ?></td>
                    <td><?= e($adminLabel) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
