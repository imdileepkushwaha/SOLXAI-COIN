<?php
$pageTitle = 'Mirror Genealogy';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/team.php';
require_once __DIR__ . '/../includes/yuvan_plan.php';

require_user();
feature_guard_user_page('mirror-genealogy');

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

if (!plan_uses_binary() || !yuvan_enabled()) {
    flash('error', 'Mirror Genealogy is available for the binary package plan.');
    header('Location: index.php');
    exit;
}

yuvan_ensure_schema($pdo);

$uid = (int) $user['id'];
$packages = yuvan_packages($pdo, true);
if (!$packages) {
    flash('error', 'No active packages are available.');
    header('Location: my-treeview.php');
    exit;
}

$pkgId = (int) ($_GET['pkg'] ?? 0);
$selected = null;
foreach ($packages as $pkg) {
    if ((int) $pkg['id'] === $pkgId) {
        $selected = $pkg;
        break;
    }
}
if (!$selected) {
    $selected = $packages[0];
    $pkgId = (int) $selected['id'];
}

$viewRootId = (int) ($_GET['root'] ?? $uid);
$searchQ = trim((string) ($_GET['q'] ?? ''));
$searchError = '';
if ($searchQ !== '') {
    $sStmt = $pdo->prepare('SELECT id FROM members WHERE member_id = ? OR username = ? LIMIT 1');
    $sStmt->execute([$searchQ, $searchQ]);
    $foundId = (int) ($sStmt->fetchColumn() ?: 0);
    if ($foundId > 0 && ($foundId === $uid || team_is_under($pdo, $uid, $foundId))) {
        $viewRootId = $foundId;
    } else {
        $searchError = 'ID "' . $searchQ . '" was not found in your binary team.';
    }
}

if ($viewRootId <= 0 || !team_is_under($pdo, $uid, $viewRootId)) {
    $viewRootId = $uid;
}

$root = team_get_member($pdo, $viewRootId);
$maxLevels = 4;
$isSelf = $viewRootId === $uid;

$parent = null;
if ($root && !empty($root['placement_id'])) {
    $pid = (int) $root['placement_id'];
    if ($pid > 0 && team_is_under($pdo, $uid, $pid)) {
        $parent = team_get_member($pdo, $pid);
    } elseif ($pid === $uid) {
        $parent = team_get_member($pdo, $uid);
    }
}

$holders = [];
$pairsByMember = [];
$holdStmt = $pdo->prepare('SELECT member_id, pairs_matched FROM yuvan_member_packages WHERE yuvan_package_id = ?');
$holdStmt->execute([$pkgId]);
foreach ($holdStmt->fetchAll() ?: [] as $row) {
    $mid = (int) $row['member_id'];
    $holders[$mid] = true;
    $pairsByMember[$mid] = (int) $row['pairs_matched'];
}

$sortByCore = [];
foreach ($packages as $pkg) {
    $sortByCore[(int) $pkg['package_id']] = (int) $pkg['sort_order'];
}
$selectedSort = (int) $selected['sort_order'];

$onPackage = static function (?array $member) use ($holders, $sortByCore, $selectedSort): bool {
    if (!$member) {
        return false;
    }
    $mid = (int) $member['id'];
    if (!empty($holders[$mid])) {
        return true;
    }
    $coreId = (int) ($member['package_id'] ?? 0);
    return $coreId > 0 && isset($sortByCore[$coreId]) && $sortByCore[$coreId] >= $selectedSort;
};

$leftOn = 0;
$rightOn = 0;
foreach (team_collect_downline($pdo, $viewRootId, 'all') as $row) {
    if (!$onPackage($row)) {
        continue;
    }
    if (($row['leg'] ?? '') === 'left') {
        $leftOn++;
    } elseif (($row['leg'] ?? '') === 'right') {
        $rightOn++;
    }
}

$rootOn = $onPackage($root);
$rootPairs = (int) ($pairsByMember[$viewRootId] ?? 0);
$pkgName = (string) $selected['name'];
$pkgAmount = (float) $selected['amount'];

$pkgUrl = static function (int $packageId, int $rootId = 0) use ($uid): string {
    $url = 'mirror-genealogy.php?pkg=' . $packageId;
    if ($rootId > 0 && $rootId !== $uid) {
        $url .= '&root=' . $rootId;
    }
    return $url;
};

$renderMirrorNode = static function (array $member, int $level, bool $isRoot, bool $active) use ($pkgId, $pkgName): void {
    $cls = 'ut-node filled';
    if ($isRoot) {
        $cls .= ' is-root';
    }
    if (!$active) {
        $cls .= ' is-off-pkg';
    } elseif (($member['status'] ?? '') !== 'active') {
        $cls .= ' is-inactive';
    }

    $href = 'mirror-genealogy.php?pkg=' . $pkgId . '&root=' . (int) $member['id'];
    echo '<a href="' . e($href) . '" class="' . $cls . '">';
    echo '<span class="ut-avatar">';
    echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';
    echo '</span>';
    echo '<div class="ut-name">' . e((string) $member['username']) . '</div>';
    echo '<div class="ut-code">' . e((string) $member['member_id']) . '</div>';
    if ($active) {
        echo '<div class="ut-level">LVL ' . $level . '</div>';
    } else {
        echo '<div class="ut-plan-tag">Not on ' . e($pkgName) . '</div>';
    }
    echo '</a>';
    echo '<div class="ut-node-hover" role="tooltip">';
    echo '<strong>' . e((string) (($member['full_name'] ?? '') !== '' ? $member['full_name'] : $member['username'])) . '</strong>';
    echo '<span>' . e((string) $member['member_id']) . '</span>';
    echo '<em>' . e($active ? ($pkgName . ' package') : ('Current: ' . ((string) ($member['package_name'] ?? 'No Plan')))) . '</em>';
    echo '</div>';
};

$renderMirrorTree = null;
$renderMirrorTree = static function (
    PDO $pdo,
    ?array $member,
    int $depth,
    int $maxLevels
) use (&$renderMirrorTree, $onPackage, $renderMirrorNode): void {
    $level = $depth + 1;
    echo '<li>';
    if ($member) {
        echo '<div class="ut-item-node">';
        $renderMirrorNode($member, $level, $depth === 0, $onPackage($member));
        echo '</div>';
        if ($level < $maxLevels) {
            $left = team_get_child($pdo, (int) $member['id'], 'left');
            $right = team_get_child($pdo, (int) $member['id'], 'right');
            echo '<ul>';
            $renderMirrorTree($pdo, $left, $depth + 1, $maxLevels);
            $renderMirrorTree($pdo, $right, $depth + 1, $maxLevels);
            echo '</ul>';
        }
    } else {
        echo '<div class="ut-item-node">';
        echo '<div class="ut-node vacant">';
        echo '<span class="ut-avatar vacant-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg></span>';
        echo '<div class="ut-name">Vacant</div>';
        echo '<div class="ut-level">LVL ' . $level . '</div>';
        echo '</div></div>';
        if ($level < $maxLevels) {
            echo '<ul>';
            $renderMirrorTree($pdo, null, $depth + 1, $maxLevels);
            $renderMirrorTree($pdo, null, $depth + 1, $maxLevels);
            echo '</ul>';
        }
    }
    echo '</li>';
};

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
?>
<div class="up-page-head">
    <div>
        <span class="up-page-kicker">Network</span>
        <h1>Mirror Genealogy</h1>
        <p>Same Left–Right binary tree, shown separately for each of the 6 packages.</p>
    </div>
    <div class="team-head-actions">
        <form method="get" class="team-search">
            <input type="hidden" name="pkg" value="<?= (int) $pkgId ?>">
            <?php if (!$isSelf): ?>
                <input type="hidden" name="root" value="<?= (int) $viewRootId ?>">
            <?php endif; ?>
            <input type="search" name="q" value="<?= e($searchQ) ?>" placeholder="Search Member ID / Username">
            <button type="submit" class="up-btn up-btn-primary">Search</button>
        </form>
        <?php if (!$isSelf): ?>
            <a href="<?= e($pkgUrl($pkgId)) ?>" class="up-btn up-btn-outline">Back to Me</a>
        <?php endif; ?>
        <?php if ($parent): ?>
            <a href="<?= e($pkgUrl($pkgId, (int) $parent['id'])) ?>" class="up-btn up-btn-outline">Upline</a>
        <?php endif; ?>
        <a href="my-treeview.php" class="up-btn up-btn-outline">My Treeview</a>
    </div>
</div>

<?php if ($flash): ?>
    <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>
<?php if ($searchError !== ''): ?>
    <div class="up-alert up-alert-err"><?= e($searchError) ?></div>
<?php endif; ?>

<nav class="mg-tabs" aria-label="Package trees">
    <?php foreach ($packages as $pkg): ?>
        <?php $activeTab = (int) $pkg['id'] === $pkgId; ?>
        <a href="<?= e($pkgUrl((int) $pkg['id'], $viewRootId)) ?>" class="mg-tab<?= $activeTab ? ' is-active' : '' ?>">
            <strong><?= e((string) $pkg['name']) ?></strong>
            <span><?= e(strip_tags(currency((float) $pkg['amount']))) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($root): ?>
<div class="team-stats">
    <article class="team-stat g-gold">
        <span class="team-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>
        <div>
            <span class="team-stat-label">Viewing</span>
            <strong class="is-sm"><?= e((string) $root['username']) ?></strong>
            <small><?= e((string) $root['member_id']) ?></small>
        </div>
    </article>
    <article class="team-stat g-blue">
        <span class="team-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2l3 7h7l-5.5 4.5L18 21l-6-4-6 4 1.5-7.5L2 9h7z"/></svg></span>
        <div>
            <span class="team-stat-label"><?= e($pkgName) ?> status</span>
            <strong class="is-sm"><?= $rootOn ? 'Active' : 'Not yet' ?></strong>
            <small><?= e(strip_tags(currency($pkgAmount))) ?> · <?= (int) $rootPairs ?> pairs</small>
        </div>
    </article>
    <article class="team-stat g-green">
        <span class="team-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2L2 7l10 5 10-5-10-5z"/></svg></span>
        <div>
            <span class="team-stat-label">Left on <?= e($pkgName) ?></span>
            <strong><?= (int) $leftOn ?></strong>
        </div>
    </article>
    <article class="team-stat g-orange">
        <span class="team-stat-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2L2 7l10 5 10-5-10-5z"/></svg></span>
        <div>
            <span class="team-stat-label">Right on <?= e($pkgName) ?></span>
            <strong><?= (int) $rightOn ?></strong>
        </div>
    </article>
</div>
<?php endif; ?>

<section class="team-card ut-panel">
    <div class="team-banner is-gold">
        <div class="team-banner-main">
            <span class="team-banner-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
            </span>
            <div>
                <span class="team-banner-kicker">Mirror binary tree</span>
                <h2><?= e($pkgName) ?> Package</h2>
            </div>
        </div>
        <div class="team-banner-legend">
            <span><i class="dot root"></i> Root</span>
            <span><i class="dot filled"></i> On <?= e($pkgName) ?></span>
            <span><i class="dot noplan"></i> Not on this package</span>
            <span><i class="dot vacant"></i> Vacant</span>
        </div>
    </div>
    <div class="ut-board">
        <div class="ut-scroll">
            <?php if ($root): ?>
            <div class="ut-tree">
                <ul>
                    <?php $renderMirrorTree($pdo, $root, 0, $maxLevels); ?>
                </ul>
            </div>
            <?php else: ?>
                <div class="team-empty-state"><strong>Unable to load tree</strong></div>
            <?php endif; ?>
        </div>
    </div>
    <p class="ut-tree-tip">This tree mirrors My Treeview. A member appears on <strong><?= e($pkgName) ?></strong> only after that package is active. Click a member to open their <?= e($pkgName) ?> tree.</p>
</section>
<?php
require_once __DIR__ . '/includes/footer.php';
