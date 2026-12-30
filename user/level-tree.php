<?php
$pageTitle = 'Level Tree';
require_once __DIR__ . '/../includes/team.php';
require_once __DIR__ . '/includes/header.php';

$uid = (int) $user['id'];
$maxLevel = max(1, min(20, (int) ($_GET['max'] ?? 10)));

$downline = team_collect_sponsor_downline($pdo, $uid, $maxLevel);
$grouped = team_group_by_level($downline);
$deepest = $grouped ? max(array_keys($grouped)) : 0;

$children = [];
foreach ($downline as $m) {
    $children[(int) $m['sponsor_id']][] = $m;
}

// Keep large networks manageable: open only the first levels by default.
$openDepth = count($downline) > 60 ? 2 : PHP_INT_MAX;

$renderNode = static function (array $m, int $level) use (&$renderNode, $children, $openDepth): void {
    $id = (int) $m['id'];
    $kids = $children[$id] ?? [];
    $photo = user_photo_url($m['photo'] ?? null);
    $collapsed = $kids && $level >= $openDepth;
    ?>
    <li class="lt-branch<?= $collapsed ? ' is-collapsed' : '' ?>">
        <div class="lt-node-wrap">
            <article class="lt-node<?= $level === 0 ? ' is-root' : '' ?>">
                <span class="lt-level"><?= $level === 0 ? 'You' : 'L' . $level ?></span>
                <?php if ($photo): ?>
                    <span class="team-ava has-photo lt-ava"><img src="<?= e($photo) ?>" alt=""></span>
                <?php else: ?>
                    <span class="team-ava lt-ava"><?= e(user_initials((string) $m['full_name'])) ?></span>
                <?php endif; ?>
                <strong class="lt-name" title="<?= e($m['full_name']) ?>"><?= e($m['full_name']) ?></strong>
                <span class="lt-id"><?= e($m['member_id']) ?></span>
                <span class="lt-user" title="@<?= e($m['username']) ?>">@<?= e($m['username']) ?></span>
                <span class="lt-tags">
                    <span class="lt-pkg"><?= e($m['package_name'] ?? 'No package') ?></span>
                    <?= team_status_pill($m) ?>
                </span>
            </article>
            <?php if ($kids): ?>
                <button type="button" class="lt-toggle" aria-expanded="<?= $collapsed ? 'false' : 'true' ?>" aria-label="Toggle team of <?= e($m['full_name']) ?>">
                    <span class="lt-toggle-ico" aria-hidden="true"></span><?= count($kids) ?>
                </button>
            <?php endif; ?>
        </div>
        <?php if ($kids): ?>
            <ul>
                <?php foreach ($kids as $kid) {
                    $renderNode($kid, $level + 1);
                } ?>
            </ul>
        <?php endif; ?>
    </li>
    <?php
};
?>
<link rel="stylesheet" href="assets/css/level-tree.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/level-tree.css') ?>">
<div class="up-page-head">
    <div>
        <h1>Level Tree</h1>
        <p>Your sponsor-team generations (level income network).</p>
    </div>
    <form method="get" class="team-search">
        <label class="team-max-label">Show up to
            <select name="max" onchange="this.form.submit()">
                <?php foreach ([5, 8, 10, 12, 15, 20] as $n): ?>
                    <option value="<?= $n ?>" <?= $maxLevel === $n ? 'selected' : '' ?>>Level <?= $n ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>
</div>

<div class="team-stats">
    <article class="team-stat g-purple">
        <span class="team-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg></span>
        <div>
            <span class="team-stat-label">Total Downline</span>
            <strong><?= count($downline) ?></strong>
        </div>
    </article>
    <article class="team-stat g-blue">
        <span class="team-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16M7 15V9M12 15V5M17 15v-3"/></svg></span>
        <div>
            <span class="team-stat-label">Levels Filled</span>
            <strong><?= count($grouped) ?></strong>
        </div>
    </article>
    <article class="team-stat g-green">
        <span class="team-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2L2 7l10 5 10-5-10-5z"/></svg></span>
        <div>
            <span class="team-stat-label">Level 1 (Direct)</span>
            <strong><?= isset($grouped[1]) ? count($grouped[1]) : 0 ?></strong>
        </div>
    </article>
    <article class="team-stat g-orange">
        <span class="team-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></span>
        <div>
            <span class="team-stat-label">Deepest Shown</span>
            <strong><?= (int) $deepest ?></strong>
        </div>
    </article>
</div>

<?php if (!$grouped): ?>
<section class="team-card">
    <div class="team-empty-state">
        <strong>No level data yet</strong>
        <p>When members join under your sponsor link, generations appear here.</p>
    </div>
</section>
<?php else: ?>
<section class="team-card lt-card" id="ltTree">
    <div class="team-banner is-level">
        <div class="team-banner-main">
            <span class="team-banner-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg></span>
            <div>
                <span class="team-banner-kicker">Sponsor network</span>
                <h2>My Team Tree</h2>
                <p>Each member sits under their sponsor. Use the number below a member to open or close their team.</p>
            </div>
        </div>
        <div class="lt-tools">
            <button type="button" class="up-btn up-btn-outline" data-lt-expand>Expand all</button>
            <button type="button" class="up-btn up-btn-outline" data-lt-collapse>Collapse all</button>
            <div class="lt-zoom" role="group" aria-label="Zoom">
                <button type="button" data-lt-zoom="-1" aria-label="Zoom out">−</button>
                <button type="button" data-lt-zoom="0" aria-label="Reset zoom"><span data-lt-zoom-label>100%</span></button>
                <button type="button" data-lt-zoom="1" aria-label="Zoom in">+</button>
            </div>
        </div>
    </div>

    <div class="lt-levels">
        <?php foreach ($grouped as $level => $members): ?>
            <span><b>L<?= (int) $level ?></b><?= count($members) ?></span>
        <?php endforeach; ?>
    </div>

    <div class="lt-scroll" data-lt-scroll>
        <div class="lt-stage" data-lt-stage>
            <div class="lt-canvas" data-lt-canvas>
                <ul class="lt-tree">
                    <?php $renderNode($user, 0); ?>
                </ul>
            </div>
        </div>
    </div>
</section>

<script>
(function () {
    var root = document.getElementById('ltTree');
    if (!root) return;
    var scroller = root.querySelector('[data-lt-scroll]');
    var stage = root.querySelector('[data-lt-stage]');
    var canvas = root.querySelector('[data-lt-canvas]');
    var label = root.querySelector('[data-lt-zoom-label]');
    var zoom = 1;

    function setOpen(branch, open) {
        branch.classList.toggle('is-collapsed', !open);
        var btn = branch.querySelector(':scope > .lt-node-wrap > .lt-toggle');
        if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    function layout() {
        canvas.style.transform = 'scale(' + zoom + ')';
        stage.style.width = Math.ceil(canvas.offsetWidth * zoom) + 'px';
        stage.style.height = Math.ceil(canvas.offsetHeight * zoom) + 'px';
    }
    function center() {
        layout();
        scroller.scrollLeft = (scroller.scrollWidth - scroller.clientWidth) / 2;
    }

    root.querySelectorAll('.lt-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var branch = btn.closest('.lt-branch');
            var before = btn.getBoundingClientRect().left;
            setOpen(branch, branch.classList.contains('is-collapsed'));
            layout();
            scroller.scrollLeft += btn.getBoundingClientRect().left - before;
        });
    });
    root.querySelector('[data-lt-expand]').addEventListener('click', function () {
        root.querySelectorAll('.lt-branch').forEach(function (b) { setOpen(b, true); });
        center();
    });
    root.querySelector('[data-lt-collapse]').addEventListener('click', function () {
        root.querySelectorAll('.lt-branch').forEach(function (b) {
            setOpen(b, b.parentElement.classList.contains('lt-tree'));
        });
        center();
    });
    root.querySelectorAll('[data-lt-zoom]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var dir = Number(btn.getAttribute('data-lt-zoom'));
            zoom = dir === 0 ? 1 : Math.min(1.5, Math.max(0.4, Math.round((zoom + dir * 0.1) * 10) / 10));
            label.textContent = Math.round(zoom * 100) + '%';
            center();
        });
    });

    var drag = null;
    scroller.addEventListener('pointerdown', function (e) {
        if (e.pointerType !== 'mouse' || e.button !== 0 || e.target.closest('button')) return;
        drag = { x: e.clientX, y: e.clientY, left: scroller.scrollLeft, top: scroller.scrollTop };
        scroller.classList.add('is-dragging');
    });
    window.addEventListener('pointermove', function (e) {
        if (!drag) return;
        scroller.scrollLeft = drag.left - (e.clientX - drag.x);
        scroller.scrollTop = drag.top - (e.clientY - drag.y);
    });
    window.addEventListener('pointerup', function () {
        drag = null;
        scroller.classList.remove('is-dragging');
    });

    if (window.ResizeObserver) new ResizeObserver(layout).observe(canvas);
    else window.addEventListener('resize', layout);
    center();
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
