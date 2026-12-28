<?php
/** Shared KYC sidebar checklist. Expects $allDocs and $kycType (or $kycCheckCurrent). */
$kycCheckCurrent = $kycCheckCurrent ?? ($kycType ?? '');
if (in_array($kycCheckCurrent, ['bank', 'upi', 'usdt'], true)) {
    $kycCheckCurrent = 'pan';
}
$kycCheckMember = $user ?? null;
$kycCheckItems = kyc_ui_checklist($allDocs ?? [], $pdo ?? null, is_array($kycCheckMember) ? $kycCheckMember : null);
?>
<ul class="kyc-check-list">
    <?php foreach ($kycCheckItems as $item): ?>
        <li class="<?= $item['key'] === $kycCheckCurrent ? 'is-current' : '' ?>">
            <a href="<?= e($item['page']) ?>">
                <span class="kyc-check-dot <?= kyc_status_badge_class($item['status']) ?>"></span>
                <span class="kyc-check-copy">
                    <strong><?= e($item['label']) ?></strong>
                    <small><?= e(kyc_status_label($item['status'])) ?></small>
                </span>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
