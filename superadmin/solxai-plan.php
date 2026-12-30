<?php
require_once __DIR__ . '/../config/database.php';
$pageTitle = 'SOLXAI Plan';
solxai_ensure_schema($pdo);
solxai_ensure_wallets($pdo);
crypto_ensure_schema($pdo);

$money = static fn ($v): float => round(max(0, (float) $v), 2);
$pct = static fn ($v): float => round(min(100, max(0, (float) $v)), 2);
$validDate = static function ($v): ?string {
    $v = trim((string) $v);
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v ? $v : null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'save');
    $before = feature_audit_snapshot($pdo);

    if ($action === 'reset') {
        solxai_apply_defaults($pdo);
        feature_audit_log($pdo, 'solxai_plan_reset', 'Reset SOLXAI plan to defaults', $before);
        flash('success', 'SOLXAI plan reset to default values.');
    } elseif ($action === 'run') {
        $r = solxai_enabled() ? solxai_run_due($pdo) : ['ok' => false, 'message' => 'Enable the SOLXAI plan first.'];
        flash($r['ok'] ? 'success' : 'error', $r['message']);
    } elseif ($action === 'rank_close') {
        $r = solxai_close_rank_month($pdo, (string) ($_POST['month'] ?? ''));
        flash($r['ok'] ? 'success' : 'error', $r['message']);
    } elseif ($action === 'tour_add') {
        $name = trim((string) ($_POST['tour_name'] ?? ''));
        $start = $validDate($_POST['start_date'] ?? '');
        $end = $validDate($_POST['end_date'] ?? '');
        $t1 = trim((string) ($_POST['tier1_title'] ?? ''));
        $b1 = $money($_POST['tier1_business'] ?? 0);
        if ($name === '' || !$start || !$end || $end < $start || $t1 === '' || $b1 <= 0) {
            flash('error', 'Enter a tour name, valid dates and the first reward target.');
        } else {
            $pdo->prepare('INSERT INTO solxai_tours (name, start_date, end_date, tier1_title, tier1_business, tier2_title, tier2_business) VALUES (?,?,?,?,?,?,?)')
                ->execute([mb_substr($name, 0, 100), $start, $end, mb_substr($t1, 0, 120), $b1,
                    mb_substr(trim((string) ($_POST['tier2_title'] ?? '')), 0, 120), $money($_POST['tier2_business'] ?? 0)]);
            solxai_sync_tours($pdo);
            flash('success', 'Tour reward added.');
        }
    } elseif ($action === 'tour_status') {
        $status = ($_POST['status'] ?? '') === 'delivered' ? 'delivered' : 'qualified';
        $pdo->prepare('UPDATE solxai_tour_rewards SET status = ? WHERE id = ?')->execute([$status, (int) ($_POST['reward_id'] ?? 0)]);
        flash('success', 'Tour reward updated.');
    } else {
        $price = round((float) ($_POST['solxai_coin_price'] ?? 0), 4);
        $days = array_values(array_intersect(range(1, 7), array_map('intval', (array) ($_POST['payout_days'] ?? []))));
        if ($price <= 0 || !$days) {
            flash('error', 'Coin price must be above 0 and at least one payout day is required.');
            header('Location: solxai-plan.php');
            exit;
        }
        $values = [
            'solxai_plan_enabled' => isset($_POST['solxai_plan_enabled']) ? '1' : '0',
            'solxai_auto_run' => isset($_POST['solxai_auto_run']) ? '1' : '0',
            'solxai_rank_enabled' => isset($_POST['solxai_rank_enabled']) ? '1' : '0',
            'solxai_pay_l1' => isset($_POST['solxai_pay_l1']) ? '1' : '0',
            'solxai_convert_enabled' => isset($_POST['solxai_convert_enabled']) ? '1' : '0',
            'solxai_coin_price' => (string) $price,
            'solxai_total_supply' => (string) max(0, (int) ($_POST['solxai_total_supply'] ?? 0)),
            'solxai_mining_days' => (string) max(1, min(3650, (int) ($_POST['solxai_mining_days'] ?? 30))),
            'solxai_payout_days' => implode(',', $days),
            'solxai_cap_multiple' => (string) $money($_POST['solxai_cap_multiple'] ?? 3),
            'referral_commission_percent' => (string) $pct($_POST['referral_commission_percent'] ?? 10),
        ];
        foreach ($values as $k => $v) {
            feature_save($pdo, $k, $v);
        }
        solxai_sync_engine_flags($pdo);

        $levels = max(1, min(20, (int) ($_POST['level_income_levels'] ?? 15)));
        feature_save($pdo, 'level_income_levels', (string) $levels);
        for ($i = 1; $i <= 20; $i++) {
            feature_save($pdo, 'level_' . $i . '_percent', (string) $pct($_POST['level'][$i] ?? 0));
        }

        foreach (solxai_package_ids() as $id) {
            $p = $_POST['pkg'][$id] ?? null;
            $name = trim((string) ($p['name'] ?? ''));
            if (!is_array($p) || $name === '') {
                continue;
            }
            solxai_save_package($pdo, $id, mb_substr($name, 0, 100), $money($p['amount'] ?? 0), $pct($p['rate'] ?? 0), (string) ($p['status'] ?? 'active'));
        }

        $updRank = $pdo->prepare('UPDATE solxai_ranks SET name=?, min_business=?, percent=?, bonus_solx=?, bonus_sol=?, status=? WHERE id=?');
        foreach ((array) ($_POST['rank'] ?? []) as $id => $r) {
            $name = trim((string) ($r['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $updRank->execute([mb_substr($name, 0, 60), $money($r['min_business'] ?? 0), $pct($r['percent'] ?? 0),
                $money($r['bonus_solx'] ?? 0), $money($r['bonus_sol'] ?? 0), ($r['status'] ?? '') === 'inactive' ? 'inactive' : 'active', (int) $id]);
        }

        $updTour = $pdo->prepare('UPDATE solxai_tours SET name=?, start_date=?, end_date=?, tier1_title=?, tier1_business=?, tier2_title=?, tier2_business=?, status=? WHERE id=?');
        foreach ((array) ($_POST['tour'] ?? []) as $id => $t) {
            $start = $validDate($t['start_date'] ?? '');
            $end = $validDate($t['end_date'] ?? '');
            $name = trim((string) ($t['name'] ?? ''));
            if ($name === '' || !$start || !$end || $end < $start) {
                continue;
            }
            $updTour->execute([mb_substr($name, 0, 100), $start, $end,
                mb_substr(trim((string) ($t['tier1_title'] ?? '')), 0, 120), $money($t['tier1_business'] ?? 0),
                mb_substr(trim((string) ($t['tier2_title'] ?? '')), 0, 120), $money($t['tier2_business'] ?? 0),
                ($t['status'] ?? '') === 'inactive' ? 'inactive' : 'active', (int) $id]);
        }
        solxai_sync_tours($pdo);

        clear_setting_cache();
        feature_audit_log($pdo, 'solxai_plan_save', 'Updated SOLXAI plan settings', $before);
        flash('success', 'SOLXAI plan settings saved.');
    }
    header('Location: solxai-plan.php');
    exit;
}

require __DIR__ . '/includes/header.php';

$packages = solxai_packages($pdo);
$ranks = solxai_ranks($pdo);
$tours = solxai_tours($pdo);
$planOn = solxai_enabled();
$price = solxai_price();
$payoutDays = solxai_payout_weekdays();
$levelCount = solxai_level_count();
$issued = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM wallet_ledger WHERE wallet_type = 'solx' AND direction = 'credit'")->fetchColumn();
$activeMining = (int) $pdo->query("SELECT COUNT(*) FROM solxai_mining WHERE status = 'active'")->fetchColumn();
$rankRuns = $pdo->query('SELECT * FROM solxai_rank_runs ORDER BY month_key DESC LIMIT 12')->fetchAll() ?: [];
$pendingMonths = solxai_pending_rank_months($pdo);
$tourRewards = $pdo->query('
    SELECT r.*, t.name AS tour_name, m.member_id AS mid, m.full_name
    FROM solxai_tour_rewards r
    JOIN solxai_tours t ON t.id = r.tour_id
    JOIN members m ON m.id = r.member_id
    ORDER BY r.id DESC LIMIT 100
')->fetchAll() ?: [];
$weekdays = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

$switch = static function (string $name, string $label, string $hint): string {
    $on = setting($name, '0') === '1';
    return '<label class="sa-switch ' . ($on ? 'is-on' : '') . '" for="' . e($name) . '" data-sx-switch>'
        . '<span class="sa-switch-copy"><strong>' . e($label) . '</strong><small>' . e($hint) . '</small></span>'
        . '<span class="sa-switch-control">'
        . '<input type="checkbox" name="' . e($name) . '" id="' . e($name) . '" value="1"' . ($on ? ' checked' : '') . '>'
        . '<span class="sa-switch-track" aria-hidden="true"><span class="sa-switch-thumb"></span></span>'
        . '<span class="sa-switch-state">' . ($on ? 'ON' : 'OFF') . '</span>'
        . '</span></label>';
};
$field = static function (string $name, string $label, string $value, string $step = '0.01', string $hint = ''): string {
    return '<div class="form-group"><label for="' . e($name) . '">' . e($label) . '</label>'
        . '<input id="' . e($name) . '" type="number" min="0" step="' . e($step) . '" name="' . e($name) . '" value="' . e($value) . '">'
        . ($hint !== '' ? '<span class="sa-field-hint">' . e($hint) . '</span>' : '') . '</div>';
};
$statusSelect = static function (string $name, string $status): string {
    $off = $status === 'inactive';
    return '<select name="' . e($name) . '" aria-label="Status"><option value="active"' . ($off ? '' : ' selected') . '>Active</option>'
        . '<option value="inactive"' . ($off ? ' selected' : '') . '>Off</option></select>';
};
?>
<style>
.sx-plan .sa-panel { margin-bottom: 1rem; }
.sx-plan .sx-table input, .sx-plan .sx-table select { width: 100%; min-width: 80px; padding: .5rem .65rem; border: 1px solid rgba(148,163,184,.45); border-radius: 8px; background: transparent; color: inherit; font: inherit; }
.sx-plan .sx-table select option { color: #111827; }
.sx-plan .sx-days { display: flex; flex-wrap: wrap; gap: .5rem; margin: .25rem 0 1rem; }
.sx-plan .sx-days label { display: inline-flex; align-items: center; gap: .35rem; padding: .4rem .7rem; border: 1px solid rgba(148,163,184,.4); border-radius: 999px; cursor: pointer; }
.sx-plan .sx-levels { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: .75rem; }
.sx-plan .sx-levels .form-group { margin: 0; }
.sx-plan .sx-levels .form-group[hidden] { display: none; }
.sx-plan .sx-inline { display: inline-flex; gap: .5rem; align-items: center; margin: 0; }
.sx-plan .sx-tour { border: 1px solid rgba(148,163,184,.3); border-radius: 12px; padding: 1rem; margin-bottom: .75rem; }
.sx-plan .sx-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: .75rem; }
.sx-plan .sx-grid .form-group { margin: 0; }
</style>

<div class="sa-yp sx-plan">
    <section class="sa-hero sa-yp-hero">
        <div>
            <span class="sa-hero-kicker">Business plan</span>
            <h1>SOLXAI Plan</h1>
            <p>Mining packages, direct referral, level income, monthly rank rewards and tour rewards. Income is paid in SOLX.</p>
            <div class="sa-yp-hero-meta">
                <span class="<?= $planOn ? 'is-on' : 'is-off' ?>"><?= $planOn ? 'Plan live' : 'Plan paused' ?></span>
                <span>1 SOLX = $<?= e(rtrim(rtrim(number_format($price, 4, '.', ''), '0'), '.')) ?></span>
                <span>Payout · <?= e(solxai_payout_days_label()) ?></span>
            </div>
        </div>
        <div class="sa-hero-actions">
            <button type="submit" form="solxaiPlanForm" class="btn btn-primary">Save plan</button>
        </div>
    </section>

    <div class="sa-yp-stats">
        <article class="sa-yp-stat">
            <span>Total supply</span>
            <strong><?= number_format((float) setting('solxai_total_supply', '50000000')) ?></strong>
            <small><?= solxai_coin_text($issued) ?> issued</small>
        </article>
        <article class="sa-yp-stat">
            <span>Mining</span>
            <strong><?= solxai_mining_days() ?> days</strong>
            <small><?= $activeMining ?> active miners</small>
        </article>
        <article class="sa-yp-stat">
            <span>Mining cap</span>
            <strong><?= e(solxai_num(solxai_cap_multiple())) ?>x</strong>
            <small>Mining income only</small>
        </article>
        <article class="sa-yp-stat">
            <span>Direct referral</span>
            <strong><?= e(solxai_num((float) setting('referral_commission_percent', '10'))) ?>%</strong>
            <small>On package amount</small>
        </article>
    </div>

    <form method="post" class="sa-yp-form" id="solxaiPlanForm">
        <input type="hidden" name="action" value="save">

        <section class="sa-panel">
            <div class="sa-panel-head"><div><h2>Plan rules</h2><p>Coin price, mining schedule and income switches.</p></div></div>
            <div class="sa-panel-body">
                <div class="sa-yp-switch-grid">
                    <?= $switch('solxai_plan_enabled', 'Enable SOLXAI plan', 'Turn off to pause all plan income.') ?>
                    <?= $switch('solxai_auto_run', 'Auto payout', 'Pay mining and close monthly ranks automatically.') ?>
                    <?= $switch('solxai_rank_enabled', 'Monthly rank rewards', 'Pay rank rewards after each month ends.') ?>
                    <?= $switch('solxai_pay_l1', 'Pay L1 level income', 'Off: the direct sponsor gets only direct referral.') ?>
                    <?= $switch('solxai_convert_enabled', 'SOLX to USDT conversion', 'Members can convert SOLX into the withdrawal wallet.') ?>
                </div>
                <div class="sa-yp-num-grid">
                    <?= $field('solxai_coin_price', '1 SOLX price (USD)', setting('solxai_coin_price', '0.5'), '0.0001') ?>
                    <?= $field('solxai_total_supply', 'Total supply (SOLX)', setting('solxai_total_supply', '50000000'), '1') ?>
                    <?= $field('solxai_mining_days', 'Mining days', setting('solxai_mining_days', '30'), '1', 'Starts the day after activation.') ?>
                    <?= $field('solxai_cap_multiple', 'Mining cap (x package)', setting('solxai_cap_multiple', '3'), '0.01', '0 = no cap.') ?>
                    <?= $field('referral_commission_percent', 'Direct referral %', setting('referral_commission_percent', '10')) ?>
                </div>
                <label><strong>Mining payout days</strong></label>
                <div class="sx-days">
                    <?php foreach ($weekdays as $n => $label): ?>
                        <label><input type="checkbox" name="payout_days[]" value="<?= $n ?>" <?= in_array($n, $payoutDays, true) ? 'checked' : '' ?>> <?= $label ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="sa-panel">
            <div class="sa-panel-head"><div><h2>Mining packages</h2><p>Changes apply to new activations. Running miners keep their current values.</p></div></div>
            <div class="table-wrap">
                <table class="data sx-table">
                    <thead><tr><th>Name</th><th>Amount (USD)</th><th>Daily %</th><th>Daily reward</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($packages as $p): $k = 'pkg[' . (int) $p['id'] . ']'; ?>
                        <tr>
                            <td><input type="text" name="<?= $k ?>[name]" value="<?= e($p['name']) ?>" aria-label="Package name" required></td>
                            <td><input type="number" min="0" step="0.01" name="<?= $k ?>[amount]" value="<?= e($p['amount']) ?>" aria-label="Amount"></td>
                            <td><input type="number" min="0" step="0.01" name="<?= $k ?>[rate]" value="<?= e($p['daily_roi']) ?>" aria-label="Daily %"></td>
                            <td><?= solxai_coin_text(solxai_to_coin((float) $p['amount'] * (float) $p['daily_roi'] / 100)) ?></td>
                            <td><?= $statusSelect($k . '[status]', (string) $p['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="sa-panel">
            <div class="sa-panel-head"><div><h2>Level income</h2><p>Percentage of the downline member's package amount, paid in SOLX.</p></div></div>
            <div class="sa-panel-body">
                <div class="form-group" style="max-width:200px;margin-bottom:1rem">
                    <label for="level_income_levels">Number of levels</label>
                    <input id="level_income_levels" type="number" min="1" max="20" name="level_income_levels" value="<?= $levelCount ?>">
                </div>
                <div class="sx-levels">
                    <?php for ($i = 1; $i <= 20; $i++): ?>
                        <div class="form-group" data-level="<?= $i ?>" <?= $i > $levelCount ? 'hidden' : '' ?>>
                            <label for="lvl<?= $i ?>">L<?= $i ?> %<?= $i === 1 && !solxai_level_payable(1) ? ' (off)' : '' ?></label>
                            <input id="lvl<?= $i ?>" type="number" min="0" max="100" step="0.01" name="level[<?= $i ?>]" value="<?= e(solxai_num(solxai_level_percent($i))) ?>">
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        </section>

        <section class="sa-panel">
            <div class="sa-panel-head"><div><h2>Monthly rank rewards</h2><p>Based on the team's business for the month. The member's own package is not counted.</p></div></div>
            <div class="table-wrap">
                <table class="data sx-table">
                    <thead><tr><th>Rank</th><th>Team business (USD)</th><th>Reward %</th><th>Bonus SOLX</th><th>Bonus SOL</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($ranks as $r): $k = 'rank[' . (int) $r['id'] . ']'; ?>
                        <tr>
                            <td><input type="text" name="<?= $k ?>[name]" value="<?= e($r['name']) ?>" aria-label="Rank" required></td>
                            <td><input type="number" min="0" step="0.01" name="<?= $k ?>[min_business]" value="<?= e($r['min_business']) ?>" aria-label="Team business"></td>
                            <td><input type="number" min="0" step="0.01" name="<?= $k ?>[percent]" value="<?= e($r['percent']) ?>" aria-label="Reward %"></td>
                            <td><input type="number" min="0" step="0.01" name="<?= $k ?>[bonus_solx]" value="<?= e($r['bonus_solx']) ?>" aria-label="Bonus SOLX"></td>
                            <td><input type="number" min="0" step="0.01" name="<?= $k ?>[bonus_sol]" value="<?= e($r['bonus_sol']) ?>" aria-label="Bonus SOL"></td>
                            <td><?= $statusSelect($k . '[status]', (string) $r['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="sa-panel">
            <div class="sa-panel-head"><div><h2>Tour rewards</h2><p>Direct business between the start and end dates is counted.</p></div></div>
            <div class="sa-panel-body">
                <?php foreach ($tours as $t): $k = 'tour[' . (int) $t['id'] . ']'; ?>
                    <div class="sx-tour sx-grid">
                        <div class="form-group"><label>Tour name</label><input type="text" name="<?= $k ?>[name]" value="<?= e($t['name']) ?>" required></div>
                        <div class="form-group"><label>Start date</label><input type="date" name="<?= $k ?>[start_date]" value="<?= e($t['start_date']) ?>" required></div>
                        <div class="form-group"><label>End date</label><input type="date" name="<?= $k ?>[end_date]" value="<?= e($t['end_date']) ?>" required></div>
                        <div class="form-group"><label>Status</label><?= $statusSelect($k . '[status]', (string) $t['status']) ?></div>
                        <div class="form-group"><label>Reward 1</label><input type="text" name="<?= $k ?>[tier1_title]" value="<?= e($t['tier1_title']) ?>"></div>
                        <div class="form-group"><label>Reward 1 target (USD)</label><input type="number" min="0" step="0.01" name="<?= $k ?>[tier1_business]" value="<?= e($t['tier1_business']) ?>"></div>
                        <div class="form-group"><label>Reward 2</label><input type="text" name="<?= $k ?>[tier2_title]" value="<?= e($t['tier2_title']) ?>"></div>
                        <div class="form-group"><label>Reward 2 target (USD)</label><input type="number" min="0" step="0.01" name="<?= $k ?>[tier2_business]" value="<?= e($t['tier2_business']) ?>"></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <div class="sa-feat-sticky sa-yp-sticky">
            <div class="sa-feat-sticky-copy">
                <strong>Save SOLXAI Plan</strong>
                <span>Rules, packages, levels, ranks and tours update together.</span>
            </div>
            <div class="sa-feat-sticky-actions"><button type="submit" class="btn btn-primary">Save plan</button></div>
        </div>
    </form>

    <section class="sa-panel" style="margin-top:1rem">
        <div class="sa-panel-head"><div><h2>Add tour reward</h2><p>Create the tour for the next month or period.</p></div></div>
        <form method="post" class="sa-panel-body">
            <input type="hidden" name="action" value="tour_add">
            <div class="sx-grid">
                <div class="form-group"><label>Tour name</label><input type="text" name="tour_name" required></div>
                <div class="form-group"><label>Start date</label><input type="date" name="start_date" required></div>
                <div class="form-group"><label>End date</label><input type="date" name="end_date" required></div>
                <div class="form-group"><label>Reward 1</label><input type="text" name="tier1_title" required></div>
                <div class="form-group"><label>Reward 1 target (USD)</label><input type="number" min="0" step="0.01" name="tier1_business" required></div>
                <div class="form-group"><label>Reward 2</label><input type="text" name="tier2_title"></div>
                <div class="form-group"><label>Reward 2 target (USD)</label><input type="number" min="0" step="0.01" name="tier2_business"></div>
            </div>
            <button type="submit" class="btn btn-outline" style="margin-top:.75rem">Add tour</button>
        </form>
    </section>

    <section class="sa-panel">
        <div class="sa-panel-head">
            <div>
                <h2>Payouts</h2>
                <p>Last run <?= e(setting('solxai_last_auto_date', '—')) ?><?= setting('solxai_last_auto_message', '') !== '' ? ' · ' . e(setting('solxai_last_auto_message', '')) : '' ?></p>
            </div>
            <form method="post" class="sx-inline">
                <input type="hidden" name="action" value="run">
                <button type="submit" class="btn btn-outline">Run due payouts</button>
            </form>
        </div>
        <?php if ($pendingMonths): ?>
        <div class="sa-panel-body">
            <?php foreach ($pendingMonths as $m): ?>
                <form method="post" class="sx-inline">
                    <input type="hidden" name="action" value="rank_close">
                    <input type="hidden" name="month" value="<?= e($m) ?>">
                    <button type="submit" class="btn btn-primary">Close ranks for <?= e(date('M Y', strtotime($m . '-01'))) ?></button>
                </form>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Rank month</th><th>Members</th><th>SOLX</th><th>SOL</th></tr></thead>
                <tbody>
                <?php if (!$rankRuns): ?><tr><td colspan="4">No rank month closed yet.</td></tr><?php endif; ?>
                <?php foreach ($rankRuns as $r): ?>
                    <tr>
                        <td><?= e(date('M Y', strtotime($r['month_key'] . '-01'))) ?></td>
                        <td><?= (int) $r['members_paid'] ?></td>
                        <td><?= solxai_coin_text((float) $r['total_solx']) ?></td>
                        <td><?= solxai_coin_text((float) $r['total_sol'], 'SOL') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Member</th><th>Tour</th><th>Reward</th><th>Direct business</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php if (!$tourRewards): ?><tr><td colspan="6">No tour qualifiers yet.</td></tr><?php endif; ?>
                <?php foreach ($tourRewards as $r): $done = $r['status'] === 'delivered'; ?>
                    <tr>
                        <td><?= e($r['full_name']) ?><br><small><?= e($r['mid']) ?></small></td>
                        <td><?= e($r['tour_name']) ?></td>
                        <td><?= e($r['title']) ?></td>
                        <td><?= currency((float) $r['business']) ?></td>
                        <td><?= e(ucfirst($r['status'])) ?></td>
                        <td>
                            <form method="post" class="sx-inline">
                                <input type="hidden" name="action" value="tour_status">
                                <input type="hidden" name="reward_id" value="<?= (int) $r['id'] ?>">
                                <input type="hidden" name="status" value="<?= $done ? 'qualified' : 'delivered' ?>">
                                <button type="submit" class="btn btn-outline btn-sm"><?= $done ? 'Undo' : 'Mark delivered' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <form method="post" class="sa-panel sa-yp-reset" onsubmit="return confirm('Reset SOLXAI plan values to defaults?');">
        <input type="hidden" name="action" value="reset">
        <div class="sa-panel-body">
            <div>
                <strong>Reset to defaults</strong>
                <p>Restores rules, packages, levels and ranks. Saved tours are kept.</p>
            </div>
            <button type="submit" class="btn btn-outline">Reset defaults</button>
        </div>
    </form>
</div>

<script>
(function () {
    document.querySelectorAll('[data-sx-switch]').forEach(function (row) {
        var input = row.querySelector('input[type="checkbox"]');
        var state = row.querySelector('.sa-switch-state');
        input.addEventListener('change', function () {
            row.classList.toggle('is-on', input.checked);
            state.textContent = input.checked ? 'ON' : 'OFF';
        });
    });
    var count = document.getElementById('level_income_levels');
    count.addEventListener('input', function () {
        var n = parseInt(count.value, 10) || 0;
        document.querySelectorAll('[data-level]').forEach(function (el) {
            el.hidden = parseInt(el.dataset.level, 10) > n;
        });
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
