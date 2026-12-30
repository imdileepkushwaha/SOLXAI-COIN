<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/awards.php';
$pageTitle = 'Awards & Rewards';
awards_ensure_schema($pdo);

$errors = [];
$edit = null;

if (isset($_GET['toggle'])) {
    $id = (int) $_GET['toggle'];
    $pdo->prepare("UPDATE awards SET status = IF(status='active','inactive','active') WHERE id = ?")->execute([$id]);
    flash('success', 'Award status updated.');
    header('Location: awards.php');
    exit;
}

if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $row = awards_find($pdo, $id);
    if ($row) {
        $pdo->prepare('DELETE FROM member_awards WHERE award_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM awards WHERE id = ?')->execute([$id]);
        awards_delete_image($row['image_path'] ?? null);
        log_activity('award_delete', (string) ($row['title'] ?? $id));
        flash('success', 'Award deleted.');
    }
    header('Location: awards.php');
    exit;
}

if (isset($_GET['revoke'])) {
    $id = (int) $_GET['revoke'];
    $pdo->prepare('DELETE FROM member_awards WHERE id = ?')->execute([$id]);
    log_activity('award_revoke', '#' . $id);
    flash('success', 'Member award removed.');
    header('Location: awards.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Session expired. Please try again.';
    }
    $action = (string) ($_POST['action'] ?? '');

    if (!$errors && $action === 'save_visibility') {
        $enabled = ((string) ($_POST['award_rewards_enabled'] ?? '0')) === '1' ? '1' : '0';
        feature_save($pdo, 'award_rewards_enabled', $enabled);
        log_activity('award_visibility', $enabled === '1' ? 'on' : 'off');
        flash('success', $enabled === '1' ? 'Awards are visible to members.' : 'Awards are hidden from members.');
        header('Location: awards.php');
        exit;
    }

    if (!$errors && $action === 'save_award') {
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $rewardName = trim((string) ($_POST['reward_name'] ?? ''));
        $criteria = trim((string) ($_POST['criteria'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $sort = (int) ($_POST['sort_order'] ?? 0);
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        if ($title === '') {
            $errors[] = 'Award title is required.';
        }
        if ($rewardName === '') {
            $errors[] = 'Reward is required.';
        }
        $upload = awards_store_image($_FILES['image'] ?? []);
        if (!$upload['ok']) {
            $errors[] = $upload['error'] ?? 'Image upload failed.';
        }
        $current = '';
        if ($id > 0) {
            $existing = awards_find($pdo, $id);
            if (!$existing) {
                $errors[] = 'Award not found.';
            } else {
                $current = (string) ($existing['image_path'] ?? '');
            }
        }
        $image = $current !== '' ? $current : 'assets/img/awards-foreign-trip.png';
        if (!empty($upload['path'])) {
            $image = $upload['path'];
        }
        if (!$errors) {
            if ($id > 0) {
                $pdo->prepare('UPDATE awards SET title=?, reward_name=?, criteria=?, description=?, image_path=?, sort_order=?, status=? WHERE id=?')
                    ->execute([$title, $rewardName, $criteria, $description, $image, $sort, $status, $id]);
                if (!empty($upload['path']) && $current !== '' && $current !== $image) {
                    awards_delete_image($current);
                }
                flash('success', 'Award updated.');
            } else {
                $pdo->prepare('INSERT INTO awards (title, reward_name, criteria, description, image_path, sort_order, status) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$title, $rewardName, $criteria, $description, $image, $sort, $status]);
                flash('success', 'Award added.');
            }
            feature_save($pdo, 'award_rewards_title', $title);
            feature_save($pdo, 'award_rewards_reward', $rewardName);
            feature_save($pdo, 'award_rewards_tagline', $description !== '' ? $description : 'Achieve More • Earn More • Travel More');
            feature_save($pdo, 'award_rewards_note', $criteria);
            log_activity($id ? 'award_edit' : 'award_add', $title);
            header('Location: awards.php');
            exit;
        }
    }

    if (!$errors && $action === 'give_award') {
        $memberCode = trim((string) ($_POST['member_code'] ?? ''));
        $awardId = (int) ($_POST['award_id'] ?? 0);
        $note = trim((string) ($_POST['note'] ?? ''));
        $award = $awardId > 0 ? awards_find($pdo, $awardId) : null;
        $stmt = $pdo->prepare('SELECT id, member_id, full_name, status FROM members WHERE member_id = ? OR username = ? LIMIT 1');
        $stmt->execute([$memberCode, $memberCode]);
        $member = $stmt->fetch();
        if ($memberCode === '') {
            $errors[] = 'Member ID is required.';
        } elseif (!$member) {
            $errors[] = 'Member not found.';
        } elseif (($member['status'] ?? '') === 'blocked') {
            $errors[] = 'Blocked member cannot receive an award.';
        }
        if (!$award) {
            $errors[] = 'Select an award.';
        }
        if (!$errors && $member && $award) {
            try {
                $pdo->prepare('INSERT INTO member_awards (member_id, award_id, note, awarded_at, awarded_by) VALUES (?,?,?,?,?)')
                    ->execute([(int) $member['id'], (int) $award['id'], $note !== '' ? $note : null, date('Y-m-d H:i:s'), (int) ($_SESSION['admin_id'] ?? 0) ?: null]);
                require_once __DIR__ . '/../includes/member_mail.php';
                member_mail_award($pdo, (int) $member['id'], (string) ($award['reward_name'] ?? $award['title'] ?? 'award'), $note);
                log_activity('award_give', $member['member_id'] . ' / ' . $award['reward_name']);
                flash('success', 'Award given to ' . $member['member_id'] . '.');
                header('Location: awards.php');
                exit;
            } catch (Throwable $e) {
                $errors[] = 'This member already has that award.';
            }
        }
    }
}

if (isset($_GET['edit'])) {
    $edit = awards_find($pdo, (int) $_GET['edit']);
} elseif (($_POST['action'] ?? '') === 'save_award' && (int) ($_POST['id'] ?? 0) > 0) {
    $edit = awards_find($pdo, (int) $_POST['id']);
}

$program = awards_program();
$awards = awards_list($pdo);
$given = awards_member_rows($pdo);
$formTitle = $edit['title'] ?? $_POST['title'] ?? '';
$formReward = $edit['reward_name'] ?? $_POST['reward_name'] ?? '';
$formCriteria = $edit['criteria'] ?? $_POST['criteria'] ?? '';
$formDesc = $edit['description'] ?? $_POST['description'] ?? '';
$formStatus = (($edit['status'] ?? $_POST['status'] ?? 'active') === 'inactive') ? 'inactive' : 'active';
$formSort = (string) ($edit['sort_order'] ?? $_POST['sort_order'] ?? '1');
$openAwardModal = (bool) $edit || ($errors && (($_POST['action'] ?? '') === 'save_award'));
require_once __DIR__ . '/../includes/header.php';
?>

<div class="panel">
    <div class="panel-header"><h2>Member page</h2></div>
    <div class="panel-body">
        <p style="margin:0 0 1rem;color:var(--ink-muted)">Add an award from Award List. Active awards appear on the member Awards &amp; Rewards page. Give the award after the member qualifies.</p>
        <?php if ($errors && (($_POST['action'] ?? '') === 'save_visibility')): ?>
            <div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>
        <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_visibility">
            <div class="form-group">
                <label>Show Awards &amp; Rewards to members</label>
                <select name="award_rewards_enabled">
                    <option value="1" <?= $program['enabled'] ? 'selected' : '' ?>>ON</option>
                    <option value="0" <?= !$program['enabled'] ? 'selected' : '' ?>>OFF</option>
                </select>
            </div>
            <div class="form-group" style="align-self:end">
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<div class="panel">
    <div class="panel-header">
        <h2>Award List (<?= count($awards) ?>)</h2>
        <button type="button" class="btn btn-primary btn-sm" id="awardAddBtn">Add Award</button>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Award</th>
                    <th>Reward</th>
                    <th>Qualification</th>
                    <th>Status</th>
                    <th style="width:170px">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$awards): ?>
                <tr><td colspan="5">No awards set yet.</td></tr>
            <?php else: foreach ($awards as $row): ?>
                <tr>
                    <td>
                        <strong><?= e($row['title']) ?></strong><br>
                        <small style="color:var(--ink-muted)"><?= e($row['description'] ?: '—') ?></small>
                    </td>
                    <td><?= e($row['reward_name']) ?></td>
                    <td><?= e($row['criteria'] ?: '—') ?></td>
                    <td><?= status_badge((string) $row['status']) ?></td>
                    <td style="white-space:nowrap"><?= action_buttons((int) $row['id'], 'Delete this award?', '', (string) $row['status']) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h2>Give Award</h2></div>
    <div class="panel-body">
        <?php if ($errors && (($_POST['action'] ?? '') === 'give_award')): ?>
            <div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="give_award">
            <div class="form-grid">
                <div class="form-group">
                    <label>Member ID *</label>
                    <input type="text" name="member_code" value="<?= e($_POST['member_code'] ?? '') ?>" placeholder="Member ID" required>
                </div>
                <div class="form-group">
                    <label>Award *</label>
                    <select name="award_id" required>
                        <option value="">Select award</option>
                        <?php foreach ($awards as $row): ?>
                            <option value="<?= (int) $row['id'] ?>" <?= ((int) ($_POST['award_id'] ?? 0) === (int) $row['id']) ? 'selected' : '' ?>>
                                <?= e($row['title'] . ' — ' . $row['reward_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Note</label>
                    <input type="text" name="note" value="<?= e($_POST['note'] ?? '') ?>" placeholder="Optional">
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Give Award</button>
            </div>
        </form>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h2>Awarded Members (<?= count($given) ?>)</h2></div>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Member</th>
                    <th>Award</th>
                    <th>Reward</th>
                    <th>Date</th>
                    <th>Note</th>
                    <th style="width:90px">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$given): ?>
                <tr><td colspan="6">No member has received an award yet.</td></tr>
            <?php else: foreach ($given as $row): ?>
                <tr>
                    <td>
                        <strong><?= e($row['full_name']) ?></strong><br>
                        <small><?= e($row['member_code']) ?></small>
                    </td>
                    <td><?= e($row['title']) ?></td>
                    <td><?= e($row['reward_name']) ?></td>
                    <td><?= e(app_datetime($row['awarded_at'], 'd M Y, h:i A')) ?></td>
                    <td><?= e($row['note'] ?: '—') ?></td>
                    <td style="white-space:nowrap"><div class="action-icons"><?= action_delete('?revoke=' . (int) $row['id'], 'Remove this award from the member?') ?></div></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<style>
#awardModal .tv-modal-dialog {
    display: flex;
    flex-direction: column;
    max-height: min(90vh, 720px);
    overflow: hidden;
}
#awardModal #awardForm {
    display: flex;
    flex-direction: column;
    min-height: 0;
    overflow: hidden;
    padding-bottom: 0;
}
#awardModal .award-form-scroll {
    overflow-y: auto;
    min-height: 0;
    padding-bottom: 0.25rem;
}
#awardModal .tv-modal-foot {
    flex-shrink: 0;
    margin: 0 -1.25rem;
    padding: 1rem 1.25rem 1.15rem;
    background: #fff;
}
html[data-theme="dark"] #awardModal .tv-modal-foot {
    background: var(--surface);
}
#awardModal .su-upload {
    margin-top: 1rem;
}
#awardModal .su-upload__card {
    max-width: 100%;
}
</style>
<div class="tv-modal" id="awardModal" <?= $openAwardModal ? '' : 'hidden' ?>>
    <div class="tv-modal-backdrop" data-award-close></div>
    <div class="tv-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="awardModalTitle">
        <div class="tv-modal-head">
            <div>
                <h3 id="awardModalTitle"><?= $edit ? 'Edit Award' : 'Add Award' ?></h3>
                <p class="tv-modal-sub" id="awardModalSub"><?= $edit ? 'Update this award.' : 'Set the award title, reward, and qualification.' ?></p>
            </div>
            <button type="button" class="tv-modal-x" data-award-close aria-label="Close">&times;</button>
        </div>
        <form method="post" enctype="multipart/form-data" class="tv-modal-body" id="awardForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_award">
            <input type="hidden" name="id" id="awardFormId" value="<?= (int) ($edit['id'] ?? 0) ?>">
            <div class="award-form-scroll">
            <?php if ($errors && (($_POST['action'] ?? '') === 'save_award')): ?>
                <div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div>
            <?php endif; ?>
            <div class="form-grid">
                <div class="form-group">
                    <label>Award title *</label>
                    <input type="text" name="title" id="awardTitle" value="<?= e($formTitle) ?>" required>
                </div>
                <div class="form-group">
                    <label>Reward *</label>
                    <input type="text" name="reward_name" id="awardReward" value="<?= e($formReward) ?>" required>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" id="awardStatus">
                        <option value="active" <?= $formStatus === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $formStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Sort order</label>
                    <input type="number" name="sort_order" id="awardSort" value="<?= e($formSort) ?>">
                </div>
            </div>
            <div class="form-group" style="margin-top:1rem">
                <label>Qualification</label>
                <textarea name="criteria" id="awardCriteria" rows="2" placeholder="When does a member get this award?"><?= e($formCriteria) ?></textarea>
            </div>
            <div class="form-group" style="margin-top:1rem">
                <label>Description</label>
                <textarea name="description" id="awardDesc" rows="2"><?= e($formDesc) ?></textarea>
            </div>
            <?php
                $awardHasImage = !empty($edit['image_path']);
                $awardImageUrl = $awardHasImage ? awards_image_url((string) $edit['image_path']) : '';
                $awardImageName = $awardHasImage ? basename((string) $edit['image_path']) : 'No file selected';
            ?>
            <div class="su-upload<?= $awardHasImage ? ' is-filled' : '' ?>" id="awardImgUpload">
                <div class="su-upload__head">
                    <span class="su-upload__badge" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                    </span>
                    <h3 class="su-upload__title">Banner image</h3>
                </div>
                <div class="su-upload__card">
                    <div class="su-upload__topline">
                        <span class="su-upload__label">Award banner</span>
                        <span class="su-upload__opt">Optional</span>
                    </div>
                    <div class="su-upload__row">
                        <div class="su-upload__preview" id="awardImgPreview">
                            <?php if ($awardHasImage): ?>
                                <img src="<?= e($awardImageUrl) ?>" alt="Preview" id="awardImgThumb">
                            <?php else: ?>
                                <span class="su-upload__ph" id="awardImgEmpty" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="su-upload__side">
                            <label class="su-upload__pick" for="awardImage" id="awardImgDrop">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 16l-4-4-4 4"/><path d="M12 12v9"/><path d="M20.39 18.39A5 5 0 0018 9h-1.26A8 8 0 103 16.3"/></svg>
                                <span>Choose image</span>
                            </label>
                            <input type="file" name="image" id="awardImage" accept="image/jpeg,image/png,image/webp" style="position:absolute;width:1px;height:1px;opacity:0;overflow:hidden;clip:rect(0,0,0,0)">
                            <p class="su-upload__file" id="awardImgName"><?= e($awardImageName) ?></p>
                            <p class="su-upload__hint">PNG, JPG or WebP · max 3 MB</p>
                        </div>
                    </div>
                </div>
            </div>
            </div>
            <div class="tv-modal-foot">
                <button type="button" class="btn btn-outline" data-award-close>Cancel</button>
                <button type="submit" class="btn btn-primary" id="awardSubmitBtn"><?= $edit ? 'Update Award' : 'Add Award' ?></button>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('awardModal');
    var form = document.getElementById('awardForm');
    var addBtn = document.getElementById('awardAddBtn');
    if (!modal || !form || !addBtn) return;

    var startedOnEdit = <?= $edit ? 'true' : 'false' ?>;

    function openModal() {
        modal.hidden = false;
        document.body.classList.add('tv-modal-open');
        var title = document.getElementById('awardTitle');
        if (title) title.focus();
    }

    function closeModal() {
        if (startedOnEdit || /[?&]edit=/.test(location.search)) {
            location.href = 'awards.php';
            return;
        }
        modal.hidden = true;
        document.body.classList.remove('tv-modal-open');
    }

    function resetAddForm() {
        document.getElementById('awardFormId').value = '0';
        document.getElementById('awardTitle').value = '';
        document.getElementById('awardReward').value = '';
        document.getElementById('awardCriteria').value = '';
        document.getElementById('awardDesc').value = '';
        document.getElementById('awardImage').value = '';
        document.getElementById('awardStatus').value = 'active';
        document.getElementById('awardSort').value = '1';
        document.getElementById('awardModalTitle').textContent = 'Add Award';
        document.getElementById('awardModalSub').textContent = 'Set the award title, reward, and qualification.';
        document.getElementById('awardSubmitBtn').textContent = 'Add Award';
        resetAwardImage();
        var err = form.querySelector('.alert-error');
        if (err) err.remove();
        startedOnEdit = false;
        if (/[?&]edit=/.test(location.search)) {
            history.replaceState(null, '', 'awards.php');
        }
    }

    addBtn.addEventListener('click', function () {
        resetAddForm();
        openModal();
    });
    modal.querySelectorAll('[data-award-close]').forEach(function (el) {
        el.addEventListener('click', closeModal);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) closeModal();
    });
    if (!modal.hidden) openModal();

    var imgBox = document.getElementById('awardImgUpload');
    var imgInput = document.getElementById('awardImage');
    var imgPreview = document.getElementById('awardImgPreview');
    var imgName = document.getElementById('awardImgName');
    var imgDrop = document.getElementById('awardImgDrop');

    function resetAwardImage() {
        if (!imgBox || !imgPreview) return;
        imgBox.classList.remove('is-filled', 'is-dragover');
        imgPreview.innerHTML = '<span class="su-upload__ph" id="awardImgEmpty" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg></span>';
        if (imgName) imgName.textContent = 'No file selected';
    }

    function showAwardFile(file) {
        if (!file || !imgPreview || !file.type || file.type.indexOf('image/') !== 0) return;
        imgBox.classList.add('is-filled');
        if (imgName) imgName.textContent = file.name;
        var empty = document.getElementById('awardImgEmpty');
        if (empty) empty.remove();
        var thumb = document.getElementById('awardImgThumb');
        if (!thumb) {
            thumb = document.createElement('img');
            thumb.id = 'awardImgThumb';
            thumb.alt = 'Preview';
            imgPreview.appendChild(thumb);
        }
        thumb.src = URL.createObjectURL(file);
    }

    if (imgInput) {
        imgInput.addEventListener('change', function () {
            var file = imgInput.files && imgInput.files[0];
            if (file) showAwardFile(file);
        });
    }
    if (imgDrop) {
        ['dragenter', 'dragover'].forEach(function (evt) {
            imgDrop.addEventListener(evt, function (e) {
                e.preventDefault();
                e.stopPropagation();
                imgBox.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach(function (evt) {
            imgDrop.addEventListener(evt, function (e) {
                e.preventDefault();
                e.stopPropagation();
                imgBox.classList.remove('is-dragover');
            });
        });
        imgDrop.addEventListener('drop', function (e) {
            var files = e.dataTransfer && e.dataTransfer.files;
            if (!files || !files.length) return;
            var file = files[0];
            if (!file.type || file.type.indexOf('image/') !== 0) return;
            var dt = new DataTransfer();
            dt.items.add(file);
            imgInput.files = dt.files;
            showAwardFile(file);
        });
    }
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
