<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/team.php';
$pageTitle = 'Level Tree';

$search = trim($_GET['q'] ?? '');
$maxLevel = max(1, min(20, (int) ($_GET['max'] ?? 10)));

$root = null;
$rootSql = 'SELECT m.id, m.member_id, m.full_name, m.username, m.status, m.join_date, m.package_id,
        p.name AS package_name, s.member_id AS sponsor_mid
    FROM members m
    LEFT JOIN packages p ON p.id = m.package_id
    LEFT JOIN members s ON s.id = m.sponsor_id';
if ($search !== '') {
    $stmt = $pdo->prepare($rootSql . ' WHERE m.member_id = ? OR m.username = ? LIMIT 1');
    $stmt->execute([$search, $search]);
    $root = $stmt->fetch() ?: null;
} else {
    $root = $pdo->query($rootSql . ' ORDER BY m.id ASC LIMIT 1')->fetch() ?: null;
    if ($root) {
        $search = (string) $root['member_id'];
    }
}

$downline = [];
$grouped = [];
if ($root) {
    $downline = team_collect_sponsor_downline($pdo, (int) $root['id'], $maxLevel);
    $grouped = team_group_by_level($downline);
}
$listTotal = count($downline);

$children = [];
foreach ($downline as $m) {
    $children[(int) $m['sponsor_id']][] = $m;
}
$openDepth = $listTotal > 60 ? 2 : PHP_INT_MAX;

$renderNode = static function (array $m, int $level) use (&$renderNode, $children, $openDepth, $maxLevel): void {
    $id = (int) $m['id'];
    $kids = $children[$id] ?? [];
    $collapsed = $kids && $level >= $openDepth;
    $parts = preg_split('/\s+/', trim((string) $m['full_name'])) ?: [];
    $ini = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $ini .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    $status = member_effective_status($m);
    $statusCls = $status === 'active' ? 'is-ok' : ($status === 'blocked' ? 'is-bad' : 'is-wait');
    ?>
    <li class="alt-branch<?= $collapsed ? ' is-collapsed' : '' ?>">
        <div class="alt-node-wrap">
            <article class="alt-node<?= $level === 0 ? ' is-root' : '' ?>">
                <span class="alt-level"><?= $level === 0 ? 'Root' : 'L' . $level ?></span>
                <span class="alt-ava" aria-hidden="true"><?= e($ini !== '' ? $ini : 'U') ?></span>
                <a class="alt-name" href="member-view.php?id=<?= $id ?>" title="<?= e($m['full_name']) ?>"><?= e($m['full_name']) ?></a>
                <span class="alt-id"><?= e($m['member_id']) ?></span>
                <span class="alt-user" title="@<?= e($m['username']) ?>">@<?= e($m['username']) ?></span>
                <span class="alt-tags">
                    <span class="alt-pkg"><?= e($m['package_name'] ?? 'No package') ?></span>
                    <span class="alt-status <?= $statusCls ?>"><?= e(ucfirst($status)) ?></span>
                </span>
                <span class="alt-joined">Joined <?= e(app_datetime($m['join_date'], 'd M Y')) ?></span>
                <?php if ($level > 0): ?>
                    <a class="alt-open" href="level-tree.php?q=<?= urlencode((string) $m['member_id']) ?>&amp;max=<?= $maxLevel ?>">View tree</a>
                <?php endif; ?>
            </article>
            <?php if ($kids): ?>
                <button type="button" class="alt-toggle" aria-expanded="<?= $collapsed ? 'false' : 'true' ?>" aria-label="Toggle team of <?= e($m['full_name']) ?>">
                    <span class="alt-toggle-ico" aria-hidden="true"></span><?= count($kids) ?>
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

require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="../assets/css/admin-level-tree.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin-level-tree.css') ?>">

<div class="panel members-panel">
    <div class="panel-header members-toolbar">
        <div>
            <h2>Level Tree</h2>
            <p class="members-sub">Sponsor generations under a member</p>
        </div>
        <?php if ($root): ?>
        <div class="alt-head-actions">
            <?php if (!empty($root['sponsor_mid'])): ?>
            <a href="level-tree.php?q=<?= urlencode((string) $root['sponsor_mid']) ?>&amp;max=<?= $maxLevel ?>" class="btn btn-outline btn-sm">Upline</a>
            <?php endif; ?>
            <a href="downline.php?q=<?= urlencode((string) $root['member_id']) ?>" class="btn btn-outline btn-sm">Downline</a>
        </div>
        <?php endif; ?>
    </div>
    <div class="panel-body members-filters">
        <form class="members-filter-form" method="get">
            <div class="form-group">
                <label>Member ID / Username</label>
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="<?= e(member_id_prefix() . str_pad('1', member_id_pad(), '0', STR_PAD_LEFT)) ?>">
            </div>
            <div class="form-group">
                <label>Max level</label>
                <select name="max">
                    <?php foreach ([5, 8, 10, 12, 15, 20] as $n): ?>
                    <option value="<?= $n ?>" <?= $maxLevel === $n ? 'selected' : '' ?>><?= $n ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="tpin-filter-actions">
                <button type="submit" class="btn btn-primary">Show Tree</button>
            </div>
        </form>
    </div>

    <?php if ($root): ?>
    <div class="members-stats" style="padding:0 1.25rem 1rem">
        <div class="m-stat is-on">
            <span class="m-stat-ico blue"><?= icon_svg('view') ?></span>
            <div>
                <strong><?= e($root['member_id']) ?></strong>
                <span><?= e($root['full_name']) ?></span>
            </div>
        </div>
        <div class="m-stat">
            <span class="m-stat-ico green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></span>
            <div>
                <strong><?= (int) $listTotal ?></strong>
                <span>Total</span>
            </div>
        </div>
        <div class="m-stat">
            <span class="m-stat-ico alt-stat-gold"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19h16M7 15V9M12 15V5M17 15v-3"/></svg></span>
            <div>
                <strong><?= count($grouped) ?></strong>
                <span>Levels</span>
            </div>
        </div>
        <div class="m-stat">
            <span class="m-stat-ico orange"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L2 7l10 5 10-5-10-5z"/></svg></span>
            <div>
                <strong><?= isset($grouped[1]) ? count($grouped[1]) : 0 ?></strong>
                <span>Level 1</span>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$root): ?>
        <div class="empty-state"><strong>No member found</strong><span>Search by Member ID or username.</span></div>
    <?php elseif (!$downline): ?>
        <div class="empty-state"><strong>No sponsor downline</strong><span><?= e($root['full_name']) ?> has no referred generations yet.</span></div>
    <?php else: ?>
    <div class="alt" id="altTree">
        <div class="alt-bar">
            <div class="alt-levels">
                <?php foreach ($grouped as $level => $members): ?>
                    <span><b>L<?= (int) $level ?></b><?= count($members) ?></span>
                <?php endforeach; ?>
            </div>
            <div class="alt-tools">
                <button type="button" class="btn btn-outline btn-sm" data-alt-expand>Expand all</button>
                <button type="button" class="btn btn-outline btn-sm" data-alt-collapse>Collapse all</button>
                <div class="alt-zoom" role="group" aria-label="Zoom">
                    <button type="button" data-alt-zoom="-1" aria-label="Zoom out">−</button>
                    <button type="button" data-alt-zoom="0" aria-label="Reset zoom"><span data-alt-zoom-label>100%</span></button>
                    <button type="button" data-alt-zoom="1" aria-label="Zoom in">+</button>
                </div>
            </div>
        </div>
        <div class="alt-scroll" data-alt-scroll>
            <div class="alt-stage" data-alt-stage>
                <div class="alt-canvas" data-alt-canvas>
                    <ul class="alt-tree">
                        <?php $renderNode($root, 0); ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($root && $downline): ?>
<script>
(function () {
    var root = document.getElementById('altTree');
    if (!root) return;
    var scroller = root.querySelector('[data-alt-scroll]');
    var stage = root.querySelector('[data-alt-stage]');
    var canvas = root.querySelector('[data-alt-canvas]');
    var label = root.querySelector('[data-alt-zoom-label]');
    var zoom = 1;

    function setOpen(branch, open) {
        branch.classList.toggle('is-collapsed', !open);
        var btn = branch.querySelector(':scope > .alt-node-wrap > .alt-toggle');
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

    root.querySelectorAll('.alt-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var branch = btn.closest('.alt-branch');
            var before = btn.getBoundingClientRect().left;
            setOpen(branch, branch.classList.contains('is-collapsed'));
            layout();
            scroller.scrollLeft += btn.getBoundingClientRect().left - before;
        });
    });
    root.querySelector('[data-alt-expand]').addEventListener('click', function () {
        root.querySelectorAll('.alt-branch').forEach(function (b) { setOpen(b, true); });
        center();
    });
    root.querySelector('[data-alt-collapse]').addEventListener('click', function () {
        root.querySelectorAll('.alt-branch').forEach(function (b) {
            setOpen(b, b.parentElement.classList.contains('alt-tree'));
        });
        center();
    });
    root.querySelectorAll('[data-alt-zoom]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var dir = Number(btn.getAttribute('data-alt-zoom'));
            zoom = dir === 0 ? 1 : Math.min(1.5, Math.max(0.4, Math.round((zoom + dir * 0.1) * 10) / 10));
            label.textContent = Math.round(zoom * 100) + '%';
            center();
        });
    });

    var drag = null;
    scroller.addEventListener('pointerdown', function (e) {
        if (e.pointerType !== 'mouse' || e.button !== 0 || e.target.closest('button, a')) return;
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
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
