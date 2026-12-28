<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/ops.php';

$pageTitle = 'Date & Time';
ops_ensure_defaults($pdo);
ops_clock_ensure_repair_table($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $before = function_exists('feature_audit_snapshot') ? feature_audit_snapshot($pdo) : [];

    if ($action === 'save_timezone') {
        $tz = app_timezone_normalize((string) ($_POST['app_timezone'] ?? app_timezone_default()));
        feature_save($pdo, 'app_timezone', $tz);
        feature_save($pdo, 'closing_auto_timezone', $tz);
        feature_save($pdo, 'ops_backup_timezone', $tz);
        clear_setting_cache();
        app_apply_timezone($pdo, $tz, true);
        if (function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_timezone', 'Updated app timezone to ' . $tz, $before, [
                'app_timezone', 'closing_auto_timezone', 'ops_backup_timezone',
            ]);
        }
        flash('success', 'Timezone saved. PHP + MySQL now use ' . $tz . ' (' . app_timezone_mysql_offset($tz) . ').');
        header('Location: datetime.php#timezone');
        exit;
    }

    if ($action === 'reapply_timezone') {
        $tz = app_apply_timezone($pdo, null, true);
        flash('success', 'Clock re-synced. PHP + MySQL session now use ' . $tz . ' (' . app_timezone_mysql_offset($tz) . ').');
        header('Location: datetime.php#check');
        exit;
    }

    if ($action === 'clock_check') {
        $preset = (string) ($_POST['shift_preset'] ?? '-12h');
        $scope = (string) ($_POST['shift_scope'] ?? 'all');
        $mode = (string) ($_POST['check_mode'] ?? 'ahead');
        $cutoff = trim((string) ($_POST['cutoff_at'] ?? ''));
        $check = ops_clock_check($pdo, $preset, $scope, $mode, $cutoff);
        $_SESSION['ops_clock_check'] = $check;
        unset($_SESSION['ops_clock_shift_preview']);
        if (!$check['ok']) {
            flash('error', $check['error'] !== '' ? $check['error'] : 'Check could not be completed.');
        } elseif ((int) $check['total'] > 0) {
            flash('success', number_format((int) $check['total']) . ' incorrect date(s) found. Review the list below, then run Fix.');
        } else {
            flash('success', 'Check complete. No incorrect dates were found.');
        }
        header('Location: datetime.php#repair');
        exit;
    }

    if ($action === 'clock_fix') {
        $check = $_SESSION['ops_clock_check'] ?? null;
        $confirm = trim((string) ($_POST['confirm_text'] ?? ''));
        if (!is_array($check) || empty($check['ok'])) {
            flash('error', 'Run Check dates first.');
            header('Location: datetime.php#repair');
            exit;
        }
        if (strtoupper($confirm) !== 'FIX') {
            flash('error', 'Type FIX in the confirm box.');
            header('Location: datetime.php#repair');
            exit;
        }
        $result = ops_clock_fix_checked(
            $pdo,
            (string) ($check['preset'] ?? ''),
            (string) ($check['scope'] ?? ''),
            (string) ($check['mode'] ?? 'ahead'),
            (string) ($check['cutoff'] ?? '')
        );
        if (!$result['ok']) {
            flash('error', $result['error'] !== '' ? $result['error'] : 'Fix could not be completed.');
            header('Location: datetime.php#repair');
            exit;
        }
        $_SESSION['ops_clock_check'] = $result['check'];
        if (function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_clock_repair', 'Fixed ' . (int) $result['updated'] . ' wrong datetime value(s)', $before, [
                'ops_clock_repair_last_at', 'ops_clock_repair_last_preset', 'ops_clock_repair_last_scope', 'ops_clock_repair_last_updated',
            ]);
        }
        $left = (int) ($result['check']['total'] ?? 0);
        flash('success', number_format((int) $result['updated']) . ' date(s) corrected. Recheck: ' . ($left > 0 ? $left . ' still incorrect.' : 'no incorrect dates remain.'));
        header('Location: datetime.php#repair');
        exit;
    }

    if ($action === 'clock_undo') {
        $confirm = trim((string) ($_POST['confirm_text'] ?? ''));
        if (strtoupper($confirm) !== 'UNDO') {
            flash('error', 'Type UNDO to undo.');
            header('Location: datetime.php#repair');
            exit;
        }
        $undo = ops_clock_undo_last($pdo);
        unset($_SESSION['ops_clock_check']);
        flash($undo['ok'] ? 'success' : 'error', $undo['ok']
            ? ('Last fix was undone. ' . number_format((int) $undo['updated']) . ' date(s) restored.')
            : ($undo['error'] !== '' ? $undo['error'] : 'Undo could not be completed.'));
        header('Location: datetime.php#repair');
        exit;
    }

    if ($action === 'clock_clear_check') {
        unset($_SESSION['ops_clock_check'], $_SESSION['ops_clock_shift_preview']);
        flash('success', 'Check result clear.');
        header('Location: datetime.php#repair');
        exit;
    }

    flash('error', 'Unknown action.');
    header('Location: datetime.php');
    exit;
}

$health = ops_health_snapshot($pdo);
$clockDetails = ops_clock_details($pdo);
$health['mysql_global_tz'] = $clockDetails['mysql_global_tz'];
$health['mysql_system_tz'] = $clockDetails['mysql_system_tz'];
$clockCheck = $_SESSION['ops_clock_check'] ?? null;
if (!is_array($clockCheck)) {
    $clockCheck = null;
}
$clockLastAt = setting('ops_clock_repair_last_at', '');
$clockLastPreset = setting('ops_clock_repair_last_preset', '');
$clockLastScope = setting('ops_clock_repair_last_scope', '');
$clockLastUpdated = setting('ops_clock_repair_last_updated', '');
$canUndo = ops_clock_last_undo_available($pdo);
$activeTz = app_timezone();
$selPreset = is_array($clockCheck) ? (string) ($clockCheck['preset'] ?? '-12h') : '-12h';
$selScope = is_array($clockCheck) ? (string) ($clockCheck['scope'] ?? 'all') : 'all';
$selMode = is_array($clockCheck) ? (string) ($clockCheck['mode'] ?? 'ahead') : 'ahead';
$selCutoff = is_array($clockCheck) ? (string) ($clockCheck['cutoff'] ?? '') : '';
$pageSamples = ops_clock_latest_samples($pdo, $selScope);
$problemChoices = ops_clock_problem_choices();
$checkRows = (is_array($clockCheck) && !empty($clockCheck['ok'])) ? ($clockCheck['rows'] ?? []) : [];
$checkTotal = (is_array($clockCheck) && !empty($clockCheck['ok'])) ? (int) ($clockCheck['total'] ?? 0) : 0;
$checkDone = is_array($clockCheck) && !empty($clockCheck['ok']);

require __DIR__ . '/includes/header.php';
?>
<section class="sa-hero">
    <div>
        <span class="sa-hero-kicker">Platform clock</span>
        <h1>Date &amp; Time</h1>
        <p>Check the clock first, then review incorrect dates. Dates that are corrected no longer appear in the list.</p>
    </div>
    <div class="sa-hero-actions">
        <a href="ops.php" class="btn btn-ghost">← Ops Center</a>
    </div>
</section>

<ol class="sa-dt-steps">
    <li><strong>1. Clock</strong><span>PHP, MySQL, browser same time?</span></li>
    <li><strong>2. Check dates</strong><span>Only incorrect entries are listed</span></li>
    <li><strong>3. Fix</strong><span>Only those entries, then auto recheck</span></li>
</ol>

<section class="sa-panel" id="check">
    <div class="sa-panel-head">
        <div>
            <h2>1. Live clock check</h2>
            <p>Compare with your phone or browser. The time shown here should match the panels.</p>
        </div>
        <span class="sa-backup-badge <?= !empty($health['clock_ok']) ? 'is-safe' : 'is-danger' ?>">
            <?= !empty($health['clock_ok']) ? 'PHP ↔ MySQL synced' : 'Clock mismatch' ?>
        </span>
    </div>
    <div class="sa-panel-body">
        <div class="sa-dt-stat-grid">
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">Business timezone</span>
                <strong><?= e((string) ($health['timezone'] ?? 'Asia/Kolkata')) ?></strong>
                <small>Offset <?= e((string) ($health['timezone_offset'] ?? '+05:30')) ?></small>
            </article>
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">PHP now</span>
                <strong><code><?= e((string) ($health['php_now'] ?? '—')) ?></code></strong>
                <small>php.ini: <?= e((string) ($health['php_ini_timezone'] ?? '—')) ?></small>
            </article>
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">MySQL NOW()</span>
                <strong><code><?= e((string) ($health['mysql_now'] ?? '—')) ?></code></strong>
                <small>session <?= e((string) ($health['mysql_session_tz'] ?? '—')) ?></small>
            </article>
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">Browser now</span>
                <strong id="saBrowserNow">…</strong>
                <small id="saBrowserHint">Device local time</small>
            </article>
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">Panel display</span>
                <strong><?= e((string) ($health['display_12h'] ?? '—')) ?></strong>
                <small>24h: <?= e((string) ($health['display_24h'] ?? '—')) ?></small>
            </article>
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">Sample join_date</span>
                <strong><?= $clockDetails['sample_join_display'] !== '' ? e($clockDetails['sample_join_display']) : '—' ?></strong>
                <small><code><?= $clockDetails['sample_join'] !== '' ? e($clockDetails['sample_join']) : '—' ?></code></small>
            </article>
        </div>

        <div class="sa-dt-actions">
            <form method="post">
                <input type="hidden" name="action" value="reapply_timezone">
                <button type="submit" class="btn btn-secondary">Re-sync clock</button>
            </form>
            <a href="#repair" class="btn btn-ghost">Check dates ↓</a>
        </div>
    </div>
</section>

<form method="post" class="sa-panel" id="timezone">
    <input type="hidden" name="action" value="save_timezone">
    <div class="sa-panel-head">
        <div>
            <h2>App timezone</h2>
            <p>One business clock for local and live servers.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <div class="sa-form-grid">
            <div class="form-group">
                <label for="app_timezone">Business timezone</label>
                <select name="app_timezone" id="app_timezone">
                    <?php foreach (app_timezone_choices() as $tzId => $tzLabel): ?>
                        <option value="<?= e($tzId) ?>" <?= $activeTz === $tzId ? 'selected' : '' ?>><?= e($tzLabel) ?></option>
                    <?php endforeach; ?>
                    <?php if (!isset(app_timezone_choices()[$activeTz])): ?>
                        <option value="<?= e($activeTz) ?>" selected><?= e($activeTz) ?> (current)</option>
                    <?php endif; ?>
                </select>
            </div>
        </div>
        <div class="sa-form-actions">
            <button type="submit" class="btn btn-primary">Save timezone</button>
        </div>
    </div>
</form>

<section class="sa-panel" id="repair">
    <div class="sa-panel-head">
        <div>
            <h2>2. Check dates</h2>
            <p>Check lists only incorrect dates. Correct entries are omitted, and a date is not shifted again after Fix.</p>
        </div>
        <span class="sa-backup-badge <?= $checkDone && $checkTotal === 0 ? 'is-safe' : 'is-danger' ?>">
            <?= $checkDone ? ($checkTotal > 0 ? $checkTotal . ' incorrect' : 'All correct') : 'Check pending' ?>
        </span>
    </div>
    <div class="sa-panel-body">
        <?php if ($clockLastAt !== ''): ?>
            <div class="sa-dt-last">
                Last fix
                <strong><?= e(app_datetime($clockLastAt, 'd M Y, H:i')) ?></strong>
                <span><?= e($clockLastPreset) ?> · <?= e($clockLastScope) ?> · <?= e(number_format((int) $clockLastUpdated)) ?> dates</span>
            </div>
        <?php endif; ?>

        <form method="post" class="sa-dt-controls sa-dt-controls-check">
            <input type="hidden" name="action" value="clock_check">
            <input type="hidden" name="check_mode" value="ahead">
            <div class="form-group">
                <label for="shift_preset">How far ahead are the dates?</label>
                <select name="shift_preset" id="shift_preset">
                    <?php foreach ($problemChoices as $pid => $plabel): ?>
                        <option value="<?= e($pid) ?>" <?= $selPreset === $pid ? 'selected' : '' ?>><?= e($plabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="shift_scope">Where should the check run?</label>
                <select name="shift_scope" id="shift_scope">
                    <?php foreach (ops_clock_shift_scopes() as $sid => $slabel): ?>
                        <option value="<?= e($sid) ?>" <?= $selScope === $sid ? 'selected' : '' ?>><?= e($slabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="sa-dt-controls-go">
                <button type="submit" class="btn btn-primary">Check dates</button>
            </div>
        </form>

        <div class="sa-dt-samples">
            <h3>Latest saved dates</h3>
            <p>This is the same time shown in the panels. Future time is incorrect.</p>
            <div class="sa-dt-list">
                <?php if (!$pageSamples): ?>
                    <article class="sa-dt-row is-empty"><div class="sa-dt-row-main"><span>No saved date was found.</span></div></article>
                <?php endif; ?>
                <?php foreach ($pageSamples as $sample): ?>
                    <article class="sa-dt-row">
                        <div class="sa-dt-row-main">
                            <div class="sa-dt-row-title">
                                <span class="sa-dt-table"><?= e((string) $sample['label']) ?></span>
                                <span class="sa-dt-col"><?= e((string) $sample['table']) ?>.<?= e((string) $sample['column']) ?></span>
                            </div>
                            <span class="sa-dt-count<?= !empty($sample['is_future']) ? ' is-bad' : '' ?>">
                                <?= !empty($sample['is_future']) ? 'Incorrect · future' : 'Correct · past/now' ?>
                            </span>
                        </div>
                        <div class="sa-dt-sample">
                            <span>Saved time</span>
                            <code><?= e((string) $sample['display']) ?></code>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($checkDone): ?>
            <div class="sa-dt-preview">
                <div class="sa-dt-preview-head">
                    <div>
                        <h3><?= $checkTotal > 0 ? 'Incorrect dates' : 'Check result' ?></h3>
                        <p>
                            <?php if ($checkTotal > 0): ?>
                                <strong><?= number_format($checkTotal) ?></strong> entry will be fixed
                                · <?= e((string) ($problemChoices[$clockCheck['preset']] ?? $clockCheck['preset'])) ?>
                                · app clock <code><?= e((string) ($clockCheck['now'] ?? '')) ?></code>
                            <?php else: ?>
                                No incorrect dates were found. Correct entries are omitted from the list.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <?php if ($checkTotal > 0): ?>
                    <div class="sa-dt-list" role="list">
                        <?php foreach (array_slice($checkRows, 0, 100) as $r): ?>
                            <article class="sa-dt-row" role="listitem">
                                <div class="sa-dt-row-main">
                                    <div class="sa-dt-row-title">
                                        <span class="sa-dt-table"><?= e((string) $r['label']) ?></span>
                                        <span class="sa-dt-col"><?= e((string) $r['table']) ?>.<?= e((string) $r['column']) ?></span>
                                    </div>
                                    <span class="sa-dt-count is-bad"><?= e((string) $r['reason']) ?></span>
                                </div>
                                <div class="sa-dt-row-samples">
                                    <div class="sa-dt-sample">
                                        <span>Currently saved</span>
                                        <code><?= e(app_datetime((string) $r['stored_at'], 'd M Y, h:i A')) ?></code>
                                    </div>
                                    <span class="sa-dt-arrow" aria-hidden="true">→</span>
                                    <div class="sa-dt-sample is-after">
                                        <span>After Fix</span>
                                        <code><?= e(app_datetime((string) $r['fixed_at'], 'd M Y, h:i A')) ?></code>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($checkTotal > 100): ?>
                        <p class="sa-dt-more">Showing the first 100. Fix will run on all <?= number_format($checkTotal) ?> incorrect entries.</p>
                    <?php endif; ?>

                    <div class="sa-dt-apply">
                        <form method="post" class="sa-dt-apply-form" onsubmit="return confirm('Only these incorrect dates will be fixed. Continue?');">
                            <input type="hidden" name="action" value="clock_fix">
                            <div class="form-group">
                                <label for="confirm_text">Type FIX to apply</label>
                                <input type="text" name="confirm_text" id="confirm_text" placeholder="FIX" autocomplete="off" required>
                            </div>
                            <button type="submit" class="btn btn-primary">Fix incorrect dates</button>
                        </form>
                        <form method="post">
                            <input type="hidden" name="action" value="clock_clear_check">
                            <button type="submit" class="btn btn-secondary">Clear result</button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="sa-dt-ok">
                        <strong>All correct.</strong>
                        <span>This check found no entries that need a fix.</span>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <details class="sa-dt-older" <?= $selMode === 'older' ? 'open' : '' ?>>
            <summary>Are older dates still showing 12 hours ahead?</summary>
            <p>Use this when the time is not in the future, but entries before the cutoff are incorrect. An entry that has already been fixed will not appear in the list again.</p>
            <form method="post" class="sa-dt-controls sa-dt-controls-older">
                <input type="hidden" name="action" value="clock_check">
                <input type="hidden" name="check_mode" value="older">
                <div class="form-group">
                    <label for="older_preset">How far ahead?</label>
                    <select name="shift_preset" id="older_preset">
                        <?php foreach ($problemChoices as $pid => $plabel): ?>
                            <option value="<?= e($pid) ?>" <?= $selPreset === $pid ? 'selected' : '' ?>><?= e($plabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="older_scope">Where?</label>
                    <select name="shift_scope" id="older_scope">
                        <?php foreach (ops_clock_shift_scopes() as $sid => $slabel): ?>
                            <option value="<?= e($sid) ?>" <?= $selScope === $sid ? 'selected' : '' ?>><?= e($slabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="cutoff_at">Before this date/time</label>
                    <input type="datetime-local" name="cutoff_at" id="cutoff_at" value="<?= e($selCutoff !== '' ? date('Y-m-d\TH:i', strtotime($selCutoff)) : '') ?>" required>
                </div>
                <div class="sa-dt-controls-go">
                    <button type="submit" class="btn btn-secondary">Check older dates</button>
                </div>
            </form>
        </details>

        <?php if ($canUndo): ?>
            <form method="post" class="sa-dt-undo" onsubmit="return confirm('Undo the last fix?');">
                <input type="hidden" name="action" value="clock_undo">
                <div class="form-group">
                    <label for="undo_text">Undo if the last fix was incorrect</label>
                    <input type="text" name="confirm_text" id="undo_text" placeholder="UNDO" autocomplete="off" required>
                </div>
                <button type="submit" class="btn btn-secondary">Undo last fix</button>
            </form>
        <?php endif; ?>
    </div>
</section>

<script>
(function () {
    var el = document.getElementById('saBrowserNow');
    var hint = document.getElementById('saBrowserHint');
    if (!el) return;
    function pad(n) { return n < 10 ? '0' + n : String(n); }
    function tick() {
        var d = new Date();
        el.textContent = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
            + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
        try {
            var ist = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Asia/Kolkata',
                year: 'numeric', month: '2-digit', day: '2-digit',
                hour: '2-digit', minute: '2-digit', second: '2-digit',
                hour12: false
            }).format(d);
            hint.textContent = 'Asia/Kolkata: ' + ist;
        } catch (e) {
            hint.textContent = 'Device local time';
        }
    }
    tick();
    setInterval(tick, 1000);
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
