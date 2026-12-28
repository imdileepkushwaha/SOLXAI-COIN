<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/yuvan_plan.php';
$pageTitle = 'Yuvan Plan';
yuvan_ensure_schema($pdo);
yuvan_ensure_upgrade_wallet($pdo);
yuvan_ensure_plan_settings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'save');
    $before = feature_audit_snapshot($pdo);

    if ($action === 'reset') {
        yuvan_apply_defaults($pdo, true);
        feature_save($pdo, 'yuvan_defaults_applied', '1');
        feature_audit_log($pdo, 'yuvan_plan_reset', 'Reset Yuvan plan to PDF defaults', $before);
        flash('success', 'Yuvan plan reset to default PDF values.');
        header('Location: yuvan-plan.php');
        exit;
    }

    feature_save($pdo, 'yuvan_plan_enabled', isset($_POST['yuvan_plan_enabled']) ? '1' : '0');
    feature_save($pdo, 'yuvan_require_direct_lr', isset($_POST['yuvan_require_direct_lr']) ? '1' : '0');
    feature_save($pdo, 'yuvan_pair_cap_cutoff', (string) max(1, (int) ($_POST['yuvan_pair_cap_cutoff'] ?? 1)));
    feature_save($pdo, 'yuvan_upgrade_pairs', (string) max(1, (int) ($_POST['yuvan_upgrade_pairs'] ?? 6)));
    feature_save($pdo, 'yuvan_first_pair_ratio', yuvan_normalize_match_ratio((string) ($_POST['yuvan_first_pair_ratio'] ?? '2:1')));
    feature_save($pdo, 'yuvan_later_pair_ratio', yuvan_normalize_match_ratio((string) ($_POST['yuvan_later_pair_ratio'] ?? '1:1')));
    feature_save($pdo, 'yuvan_after_pair_ratio', yuvan_normalize_match_ratio((string) ($_POST['yuvan_after_pair_ratio'] ?? '1:1')));
    feature_save($pdo, 'yuvan_close_on_request', isset($_POST['yuvan_close_on_request']) ? '1' : '0');
    feature_save($pdo, 'min_withdrawal', (string) round(max(0, (float) ($_POST['min_withdrawal'] ?? 10)), 2));
    feature_save($pdo, 'processing_fee_percent', (string) round(max(0, (float) ($_POST['processing_fee_percent'] ?? 0)), 2));
    feature_save($pdo, 'daily_closing_admin_charge', (string) round(max(0, (float) ($_POST['daily_closing_admin_charge'] ?? 0)), 2));

    foreach (['yuvan_c1_start', 'yuvan_c1_end', 'yuvan_c2_start', 'yuvan_c2_end', 'yuvan_c3_start', 'yuvan_c3_end', 'yuvan_c4_start', 'yuvan_c4_end'] as $ck) {
        $val = trim((string) ($_POST[$ck] ?? ''));
        if (preg_match('/^\d{1,2}:\d{2}$/', $val)) {
            [$hh, $mm] = yuvan_parse_hm($val);
            feature_save($pdo, $ck, sprintf('%02d:%02d', $hh, $mm));
        }
    }

    $ids = $_POST['yp_id'] ?? [];
    if (is_array($ids)) {
        $upd = $pdo->prepare("
            UPDATE yuvan_packages SET
                name=?, amount=?, pair_income=?, first_wallet=?, first_upgrade=?,
                after_wallet=?, after_upgrade=?, daily_cap=?, upgrade_pairs=?, always_after_split=?,
                comm_l1=?, comm_l2=?, comm_l3=?, comm_l4=?, status=?
            WHERE id=?
        ");
        foreach ($ids as $i => $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $name = trim((string) ($_POST['name'][$i] ?? ''));
            if ($name === '') {
                continue;
            }
            $status = (($_POST['status'][$i] ?? 'active') === 'inactive') ? 'inactive' : 'active';
            $upgradePairs = max(1, (int) ($_POST['upgrade_pairs'][$i] ?? setting('yuvan_upgrade_pairs', '6')));
            $alwaysAfter = isset($_POST['always_after'][$i]) ? 1 : 0;
            $upd->execute([
                $name,
                round((float) ($_POST['amount'][$i] ?? 0), 2),
                round((float) ($_POST['pair_income'][$i] ?? 0), 2),
                round((float) ($_POST['first_wallet'][$i] ?? 0), 2),
                round((float) ($_POST['first_upgrade'][$i] ?? 0), 2),
                round((float) ($_POST['after_wallet'][$i] ?? 0), 2),
                round((float) ($_POST['after_upgrade'][$i] ?? 0), 2),
                round((float) ($_POST['daily_cap'][$i] ?? 0), 2),
                $upgradePairs,
                $alwaysAfter,
                round((float) ($_POST['comm_l1'][$i] ?? 0), 2),
                round((float) ($_POST['comm_l2'][$i] ?? 0), 2),
                round((float) ($_POST['comm_l3'][$i] ?? 0), 2),
                round((float) ($_POST['comm_l4'][$i] ?? 0), 2),
                $status,
                $id,
            ]);
            $row = yuvan_package_by_id($pdo, $id);
            if ($row) {
                yuvan_sync_core_package($pdo, $row);
            }
        }
    }

    if (setting('yuvan_plan_enabled', '0') === '1') {
        feature_save($pdo, 'plan_mode', 'binary');
        feature_save($pdo, 'feature_package_enabled', '1');
        feature_save($pdo, 'feature_binary_income', '1');
        feature_save($pdo, 'binary_income_enabled', '1');
        feature_save($pdo, 'binary_pair_bv', '1');
        feature_save($pdo, 'feature_level_income', '1');
        feature_save($pdo, 'level_income_enabled', '1');
        feature_save($pdo, 'closing_auto_enabled', '1');
    }

    clear_setting_cache();
    feature_audit_log($pdo, 'yuvan_plan_save', 'Updated Yuvan package / cutoff / upgrade settings', $before);
    flash('success', 'Yuvan plan settings saved.');
    header('Location: yuvan-plan.php');
    exit;
}

require __DIR__ . '/includes/header.php';
$packages = yuvan_packages($pdo, false);
$due = yuvan_due_cutoff();
$cutoffs = yuvan_cutoff_label_list();
$planOn = setting('yuvan_plan_enabled', '0') === '1';
$directOn = setting('yuvan_require_direct_lr', '1') === '1';
$closeOnRequest = yuvan_close_on_request_enabled();
$firstRatio = yuvan_first_pair_ratio();
$laterRatio = yuvan_later_pair_ratio();
$afterRatio = yuvan_after_pair_ratio();
$ratioOptions = yuvan_match_ratio_options();
$upgradePairsDefault = (int) setting('yuvan_upgrade_pairs', '6');
$starter = $packages[0] ?? null;
$activeCount = 0;
foreach ($packages as $pkgRow) {
    if (($pkgRow['status'] ?? '') === 'active') {
        $activeCount++;
    }
}
$ypSwitch = static function (string $name, string $id, string $label, string $hint, bool $on): string {
    $checked = $on ? ' checked' : '';
    $state = $on ? 'is-on' : '';
    return '<label class="sa-switch ' . $state . '" for="' . e($id) . '" data-yp-switch>'
        . '<span class="sa-switch-copy"><strong>' . e($label) . '</strong><small>' . e($hint) . '</small></span>'
        . '<span class="sa-switch-control">'
        . '<input type="checkbox" name="' . e($name) . '" id="' . e($id) . '" value="1"' . $checked . '>'
        . '<span class="sa-switch-track" aria-hidden="true"><span class="sa-switch-thumb"></span></span>'
        . '<span class="sa-switch-state">' . ($on ? 'ON' : 'OFF') . '</span>'
        . '</span></label>';
};
?>

<div class="sa-yp">
    <section class="sa-hero sa-yp-hero">
        <div>
            <span class="sa-hero-kicker">Business plan</span>
            <h1>Yuvan Plan</h1>
            <p>Starter entry, package-wise pair count, first pair <?= e(yuvan_match_ratio_label($firstRatio)) ?>, later pairs <?= e(yuvan_match_ratio_label($laterRatio)) ?>, after <?= (int) $upgradePairsDefault ?> pairs <?= e(yuvan_match_ratio_label($afterRatio)) ?>, 4 daily cutoffs, wallet/upgrade split, auto-upgrade and level commissions.</p>
            <div class="sa-yp-hero-meta">
                <span class="<?= $planOn ? 'is-on' : 'is-off' ?>"><?= $planOn ? 'Plan live' : 'Plan paused' ?></span>
                <span><?= (int) $activeCount ?> active packages</span>
                <span>Last close · <?= e($due['label'] ?? 'Cutoff') ?></span>
            </div>
        </div>
        <div class="sa-hero-actions">
            <button type="submit" form="yuvanPlanForm" class="btn btn-primary">Save plan</button>
        </div>
    </section>

    <div class="sa-yp-stats">
        <article class="sa-yp-stat">
            <span>Join package</span>
            <strong><?= e($starter['name'] ?? 'Starter') ?></strong>
            <small><?= number_format((float) ($starter['amount'] ?? 7.5), 2) ?> USDT</small>
        </article>
        <article class="sa-yp-stat">
            <span>Pair cap</span>
            <strong><?= e(setting('yuvan_pair_cap_cutoff', '1')) ?> / cutoff</strong>
            <small>Per active package</small>
        </article>
        <article class="sa-yp-stat">
            <span>Auto-upgrade</span>
            <strong><?= e(setting('yuvan_upgrade_pairs', '6')) ?> pairs</strong>
            <small>Then next package opens</small>
        </article>
        <article class="sa-yp-stat">
            <span>Min withdrawal</span>
            <strong><?= number_format((float) setting('min_withdrawal', '10'), 2) ?></strong>
            <small>Minimum allowed amount</small>
        </article>
    </div>

    <section class="sa-panel" style="margin-bottom:1rem">
        <div class="sa-panel-head">
            <div>
                <h2>Plan preview</h2>
                <p>Current package amount, pair income, daily cap and upgrade split.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Package</th>
                        <th>Amount</th>
                        <th>Pair income</th>
                        <th>Daily cap</th>
                        <th>Upgrade pairs</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($packages as $pkg): ?>
                    <tr>
                        <td><strong><?= e((string) $pkg['name']) ?></strong></td>
                        <td><?= number_format((float) $pkg['amount'], 2) ?> USDT</td>
                        <td><?= number_format((float) $pkg['pair_income'], 2) ?> USDT</td>
                        <td><?= number_format((float) $pkg['daily_cap'], 2) ?> USDT</td>
                        <td><?= (int) ($pkg['upgrade_pairs'] ?? 0) ?></td>
                        <td><?= e((string) ($pkg['status'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <form method="post" class="sa-yp-form" id="yuvanPlanForm">
        <input type="hidden" name="action" value="save">

        <section class="sa-panel">
            <div class="sa-panel-head">
                <div>
                    <h2>Plan rules</h2>
                    <p>Due cutoff closed at <?= e($due['closes_at'] ?? '') ?>. Change these switches and limits anytime.</p>
                </div>
            </div>
            <div class="sa-panel-body">
                <div class="sa-yp-switch-grid">
                    <?= $ypSwitch('yuvan_plan_enabled', 'yuvan_plan_enabled', 'Enable Yuvan plan', 'Binary matching, stacked packages and auto-upgrade stay on.', $planOn) ?>
                    <?= $ypSwitch('yuvan_require_direct_lr', 'yuvan_require_direct_lr', 'Direct Left + Right', 'Pair income starts after 1 direct on each side.', $directOn) ?>
                    <?= $ypSwitch('yuvan_close_on_request', 'yuvan_close_on_request', 'Close on next site request', 'When a cutoff is due, the next page visit closes pairs if cron has not run.', $closeOnRequest) ?>
                </div>

                <div class="sa-yp-match-grid">
                    <div class="form-group">
                        <label for="yuvan_first_pair_ratio">First pair matching</label>
                        <select id="yuvan_first_pair_ratio" name="yuvan_first_pair_ratio">
                            <?php foreach ($ratioOptions as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= $firstRatio === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="sa-field-hint">Starter default: 2:1 or 1:2 pays the first matching bonus.</span>
                    </div>
                    <div class="form-group">
                        <label for="yuvan_later_pair_ratio">Pairs 2 until upgrade matching</label>
                        <select id="yuvan_later_pair_ratio" name="yuvan_later_pair_ratio">
                            <?php foreach ($ratioOptions as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= $laterRatio === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="sa-field-hint">Each package uses its Upgrade pairs count, then After-split matching starts.</span>
                    </div>
                    <div class="form-group">
                        <label for="yuvan_after_pair_ratio">After <?= (int) $upgradePairsDefault ?> pairs matching</label>
                        <select id="yuvan_after_pair_ratio" name="yuvan_after_pair_ratio">
                            <?php foreach ($ratioOptions as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= $afterRatio === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="sa-field-hint">Starter default: every 1:1 pair pays After split 3.75 / 1.25.</span>
                    </div>
                </div>

                <div class="sa-yp-num-grid">
                    <div class="form-group">
                        <label for="yuvan_pair_cap_cutoff">Pairs per cutoff / package</label>
                        <input id="yuvan_pair_cap_cutoff" type="number" min="1" step="1" name="yuvan_pair_cap_cutoff" value="<?= e(setting('yuvan_pair_cap_cutoff', '1')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="yuvan_upgrade_pairs">Default pairs before auto-upgrade</label>
                        <input id="yuvan_upgrade_pairs" type="number" min="1" step="1" name="yuvan_upgrade_pairs" value="<?= e(setting('yuvan_upgrade_pairs', '6')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="min_withdrawal">Minimum withdrawal (USDT)</label>
                        <input id="min_withdrawal" type="number" min="0" step="0.01" name="min_withdrawal" value="<?= e(setting('min_withdrawal', '10')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="processing_fee_percent">Withdrawal admin charge %</label>
                        <input id="processing_fee_percent" type="number" min="0" step="0.01" name="processing_fee_percent" value="<?= e(setting('processing_fee_percent', '0')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="daily_closing_admin_charge">Closing admin charge %</label>
                        <input id="daily_closing_admin_charge" type="number" min="0" step="0.01" name="daily_closing_admin_charge" value="<?= e(setting('daily_closing_admin_charge', '0')) ?>">
                    </div>
                </div>
            </div>
        </section>

        <section class="sa-panel">
            <div class="sa-panel-head">
                <div>
                    <h2>Cutoff windows</h2>
                    <p>Each window closes once. Pair income is paid at close, then unused power-leg members carry forward.</p>
                </div>
            </div>
            <div class="sa-panel-body">
                <div class="sa-yp-cut-grid">
                    <?php for ($i = 1; $i <= 4; $i++): ?>
                    <article class="sa-yp-cut">
                        <div class="sa-yp-cut-top">
                            <span>Cutoff <?= $i ?></span>
                            <strong><?= e($cutoffs[$i] ?? '') ?></strong>
                        </div>
                        <div class="sa-yp-cut-fields">
                            <div class="form-group">
                                <label for="yuvan_c<?= $i ?>_start">Start</label>
                                <input id="yuvan_c<?= $i ?>_start" type="time" name="yuvan_c<?= $i ?>_start" value="<?= e(setting('yuvan_c' . $i . '_start', '')) ?>">
                            </div>
                            <div class="sa-yp-cut-arrow" aria-hidden="true">→</div>
                            <div class="form-group">
                                <label for="yuvan_c<?= $i ?>_end">Close</label>
                                <input id="yuvan_c<?= $i ?>_end" type="time" name="yuvan_c<?= $i ?>_end" value="<?= e(setting('yuvan_c' . $i . '_end', '')) ?>">
                            </div>
                        </div>
                    </article>
                    <?php endfor; ?>
                </div>
            </div>
        </section>

        <section class="sa-panel">
            <div class="sa-panel-head">
                <div>
                    <h2>Packages, pair income &amp; upgrade commission</h2>
                    <p>Matching bonus is Pair income. Before upgrade pairs use First pairs Withdrawal / Upgrade. After that, After split applies. Starter after-split is 3.75 withdrawal and 1.25 upgrade. Diamond can stay on after-split from pair 1.</p>
                </div>
            </div>
            <div class="sa-panel-body">
                <?php if ($packages): ?>
                <div class="sa-yp-ladder" aria-label="Package ladder">
                    <?php foreach ($packages as $step): ?>
                    <span class="sa-yp-ladder-step <?= ($step['status'] ?? '') === 'active' ? '' : 'is-off' ?>">
                        <b><?= e($step['name']) ?></b>
                        <small><?= number_format((float) $step['amount'], 2) ?></small>
                    </span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="sa-yp-pkg-grid">
                    <?php foreach ($packages as $i => $p): ?>
                    <?php
                        $pkgOn = ($p['status'] ?? '') === 'active';
                        $firstSum = (float) $p['first_wallet'] + (float) $p['first_upgrade'];
                        $afterSum = (float) $p['after_wallet'] + (float) $p['after_upgrade'];
                    ?>
                    <article class="sa-yp-pkg sa-yp-tone-<?= (int) ($p['sort_order'] ?? ($i + 1)) ?> <?= $pkgOn ? '' : 'is-off' ?>" data-yp-pkg>
                        <input type="hidden" name="yp_id[]" value="<?= (int) $p['id'] ?>">
                        <header class="sa-yp-pkg-head">
                            <span class="sa-yp-pkg-idx"><?= str_pad((string) ((int) ($p['sort_order'] ?? ($i + 1))), 2, '0', STR_PAD_LEFT) ?></span>
                            <div class="sa-yp-pkg-title">
                                <label for="yp_name_<?= (int) $p['id'] ?>">Package name</label>
                                <input id="yp_name_<?= (int) $p['id'] ?>" type="text" name="name[]" value="<?= e($p['name']) ?>">
                            </div>
                            <div class="sa-yp-pkg-status">
                                <label for="yp_status_<?= (int) $p['id'] ?>">Status</label>
                                <select id="yp_status_<?= (int) $p['id'] ?>" name="status[]">
                                    <option value="active" <?= $pkgOn ? 'selected' : '' ?>>Active</option>
                                    <option value="inactive" <?= !$pkgOn ? 'selected' : '' ?>>Off</option>
                                </select>
                            </div>
                        </header>

                        <div class="sa-yp-pkg-metrics">
                            <div class="form-group">
                                <label>Amount</label>
                                <input type="number" step="0.01" min="0" name="amount[]" value="<?= e($p['amount']) ?>">
                            </div>
                            <div class="form-group">
                                <label>Matching bonus</label>
                                <input type="number" step="0.01" min="0" name="pair_income[]" value="<?= e($p['pair_income']) ?>">
                            </div>
                            <div class="form-group">
                                <label>Daily cap</label>
                                <input type="number" step="0.01" min="0" name="daily_cap[]" value="<?= e($p['daily_cap']) ?>">
                            </div>
                            <div class="form-group">
                                <label>Upgrade pairs</label>
                                <input type="number" step="1" min="1" name="upgrade_pairs[]" value="<?= (int) $p['upgrade_pairs'] ?>">
                            </div>
                        </div>

                        <div class="sa-yp-split-grid">
                            <div class="sa-yp-split" data-yp-split="first">
                                <div class="sa-yp-split-head">
                                    <strong>Before upgrade pairs</strong>
                                    <span data-yp-split-total><?= number_format($firstSum, 2) ?></span>
                                </div>
                                <div class="sa-yp-split-fields">
                                    <div class="form-group">
                                        <label>Withdrawal</label>
                                        <input type="number" step="0.01" min="0" name="first_wallet[]" value="<?= e($p['first_wallet']) ?>" data-yp-split-part>
                                    </div>
                                    <div class="form-group">
                                        <label>Upgrade</label>
                                        <input type="number" step="0.01" min="0" name="first_upgrade[]" value="<?= e($p['first_upgrade']) ?>" data-yp-split-part>
                                    </div>
                                </div>
                            </div>
                            <div class="sa-yp-split is-after" data-yp-split="after">
                                <div class="sa-yp-split-head">
                                    <strong>After <?= (int) ($p['upgrade_pairs'] ?? 6) ?> pairs</strong>
                                    <span data-yp-split-total><?= number_format($afterSum, 2) ?></span>
                                </div>
                                <div class="sa-yp-split-fields">
                                    <div class="form-group">
                                        <label>Withdrawal</label>
                                        <input type="number" step="0.01" min="0" name="after_wallet[]" value="<?= e($p['after_wallet']) ?>" data-yp-split-part>
                                    </div>
                                    <div class="form-group">
                                        <label>Upgrade</label>
                                        <input type="number" step="0.01" min="0" name="after_upgrade[]" value="<?= e($p['after_upgrade']) ?>" data-yp-split-part>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <label class="sa-yp-always">
                            <input type="checkbox" name="always_after[<?= (int) $i ?>]" value="1" <?= ((int) $p['always_after_split'] === 1) ? 'checked' : '' ?>>
                            <span>
                                <strong>Always use after-split</strong>
                                <small>Skip the first-pair wallet/upgrade ratio on this package.</small>
                            </span>
                        </label>

                        <div class="sa-yp-comm">
                            <span class="sa-yp-comm-label">Upgrade commission</span>
                            <div class="sa-yp-comm-grid">
                                <div class="form-group">
                                    <label>L1</label>
                                    <input type="number" step="0.01" min="0" name="comm_l1[]" value="<?= e($p['comm_l1']) ?>">
                                </div>
                                <div class="form-group">
                                    <label>L2</label>
                                    <input type="number" step="0.01" min="0" name="comm_l2[]" value="<?= e($p['comm_l2']) ?>">
                                </div>
                                <div class="form-group">
                                    <label>L3</label>
                                    <input type="number" step="0.01" min="0" name="comm_l3[]" value="<?= e($p['comm_l3']) ?>">
                                </div>
                                <div class="form-group">
                                    <label>L4</label>
                                    <input type="number" step="0.01" min="0" name="comm_l4[]" value="<?= e($p['comm_l4']) ?>">
                                </div>
                            </div>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
                <p class="sa-yp-note">L1–L4 pay after every 6 pairs on that package, starting after the first 6 upgrade pairs. The amount is taken from the downline Upgrade Wallet. Amounts are USDT.</p>
            </div>
        </section>

        <div class="sa-feat-sticky sa-yp-sticky">
            <div class="sa-feat-sticky-copy">
                <strong>Save Yuvan Plan</strong>
                <span>Rules, cutoffs and all 6 packages update together.</span>
            </div>
            <div class="sa-feat-sticky-actions">
                <button type="submit" class="btn btn-primary">Save plan</button>
            </div>
        </div>
    </form>

    <form method="post" class="sa-panel sa-yp-reset" onsubmit="return confirm('Reset all Yuvan plan values to PDF defaults?');">
        <input type="hidden" name="action" value="reset">
        <div class="sa-panel-body">
            <div>
                <strong>Reset to PDF defaults</strong>
                        <p>Restores Starter–Diamond amounts, matching ratios, pair splits, cutoffs and commissions.</p>
            </div>
            <button type="submit" class="btn btn-outline">Reset defaults</button>
        </div>
    </form>
</div>

<script>
(function () {
    document.querySelectorAll('[data-yp-switch]').forEach(function (row) {
        var input = row.querySelector('input[type="checkbox"]');
        var state = row.querySelector('.sa-switch-state');
        if (!input) return;
        var sync = function () {
            row.classList.toggle('is-on', input.checked);
            if (state) state.textContent = input.checked ? 'ON' : 'OFF';
        };
        input.addEventListener('change', sync);
        sync();
    });

    document.querySelectorAll('[data-yp-split]').forEach(function (box) {
        var total = box.querySelector('[data-yp-split-total]');
        var parts = box.querySelectorAll('[data-yp-split-part]');
        var sync = function () {
            var sum = 0;
            parts.forEach(function (el) { sum += parseFloat(el.value || '0') || 0; });
            if (total) total.textContent = sum.toFixed(2);
        };
        parts.forEach(function (el) { el.addEventListener('input', sync); });
        sync();
    });

    document.querySelectorAll('[data-yp-pkg] select[name="status[]"]').forEach(function (sel) {
        var card = sel.closest('[data-yp-pkg]');
        var sync = function () { card.classList.toggle('is-off', sel.value !== 'active'); };
        sel.addEventListener('change', sync);
        sync();
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
