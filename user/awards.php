<?php
$pageTitle = 'Awards & Rewards';
require_once __DIR__ . '/../includes/awards.php';
require_once __DIR__ . '/includes/header.php';

awards_ensure_schema($pdo);
if (!awards_enabled()) {
    flash('error', 'Awards & Rewards is currently closed.');
    header('Location: index.php');
    exit;
}

$program = awards_program();
$awards = awards_list($pdo, true);
$mine = awards_member_rows($pdo, (int) $user['id']);
$mineIds = [];
foreach ($mine as $row) {
    $mineIds[(int) $row['award_id']] = $row;
}
?>
<div class="up-page-head">
    <div>
        <span class="up-page-kicker">Recognition</span>
        <h1><?= e($program['title']) ?></h1>
        <p><?= e($program['tagline']) ?></p>
    </div>
</div>

<section class="awd-grid<?= count($awards) === 1 ? ' is-single' : '' ?>">
    <?php if (!$awards): ?>
        <article class="awd-card is-empty">
            <div class="awd-card-body">
                <span class="awd-kicker">Coming soon</span>
                <h3>No award is open right now</h3>
                <p>Admin will publish the next reward here.</p>
            </div>
        </article>
    <?php else: foreach ($awards as $award):
        $got = $mineIds[(int) $award['id']] ?? null;
        $cardTitle = trim((string) $award['title']);
        $rewardName = trim((string) $award['reward_name']);
        if ($cardTitle === '' || strcasecmp($cardTitle, (string) $program['title']) === 0) {
            $cardTitle = $rewardName !== '' ? $rewardName : (string) $program['title'];
        }
        $description = trim((string) ($award['description'] ?? ''));
        if ($description === '' || strcasecmp($description, (string) $program['tagline']) === 0) {
            $description = $program['note'] !== '' ? (string) $program['note'] : (string) $program['tagline'];
        }
        $criteria = trim((string) ($award['criteria'] ?? ''));
        if ($criteria === '') {
            $criteria = 'Qualification is set by admin.';
        }
        ?>
        <article class="awd-card<?= $got ? ' is-won' : '' ?>">
            <div class="awd-card-media">
                <img src="<?= e(awards_image_url((string) ($award['image_path'] ?? ''))) ?>" alt="<?= e($rewardName !== '' ? $rewardName : $cardTitle) ?>">
            </div>
            <div class="awd-card-body">
                <div class="awd-card-top">
                    <span class="awd-kicker"><?= e($rewardName !== '' ? $rewardName : 'Reward') ?></span>
                    <?php if ($got): ?>
                        <strong class="awd-status is-won">Achieved · <?= e(app_datetime($got['awarded_at'], 'd M Y')) ?></strong>
                    <?php else: ?>
                        <strong class="awd-status is-open">Open</strong>
                    <?php endif; ?>
                </div>
                <h3><?= e($cardTitle) ?></h3>
                <p><?= e($description) ?></p>
                <div class="awd-criteria">
                    <span>Qualification</span>
                    <p><?= e($criteria) ?></p>
                </div>
            </div>
        </article>
    <?php endforeach; endif; ?>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
