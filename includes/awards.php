<?php
/**
 * Awards & Rewards program.
 * Admin sets the program, award list, and member achievements.
 */

function awards_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS awards (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(160) NOT NULL,
            reward_name VARCHAR(160) NOT NULL,
            criteria TEXT NULL,
            description TEXT NULL,
            image_path VARCHAR(255) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_awards_status (status),
            KEY idx_awards_sort (sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS member_awards (
            id INT AUTO_INCREMENT PRIMARY KEY,
            member_id INT NOT NULL,
            award_id INT NOT NULL,
            note VARCHAR(255) NULL,
            awarded_at DATETIME NOT NULL,
            awarded_by INT NULL,
            UNIQUE KEY uniq_member_award (member_id, award_id),
            KEY idx_member_awards_member (member_id),
            KEY idx_member_awards_award (award_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    awards_seed_defaults($pdo);
    $done = true;
}

function awards_seed_defaults(PDO $pdo): void
{
    if (setting('award_rewards_seeded', '0') === '1') {
        return;
    }

    if (setting('award_rewards_enabled', '') === '') {
        feature_save($pdo, 'award_rewards_enabled', '1');
    }
    if (setting('award_rewards_title', '') === '') {
        feature_save($pdo, 'award_rewards_title', 'Awards & Rewards');
    }
    if (setting('award_rewards_reward', '') === '') {
        feature_save($pdo, 'award_rewards_reward', 'Foreign Trip');
    }
    if (setting('award_rewards_tagline', '') === '') {
        feature_save($pdo, 'award_rewards_tagline', 'Achieve More • Earn More • Travel More');
    }
    if (setting('award_rewards_note', '') === '') {
        feature_save($pdo, 'award_rewards_note', 'Foreign Trip reward for members who achieve the qualification set by admin.');
    }

    $count = (int) $pdo->query('SELECT COUNT(*) FROM awards')->fetchColumn();
    if ($count === 0) {
        $pdo->prepare('
            INSERT INTO awards (title, reward_name, criteria, description, image_path, sort_order, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            'Awards & Rewards',
            'Foreign Trip',
            'Qualification is set by admin.',
            'Achieve More • Earn More • Travel More',
            'assets/img/awards-foreign-trip.png',
            1,
            'active',
        ]);
    }

    feature_save($pdo, 'award_rewards_seeded', '1');
}

function awards_enabled(): bool
{
    return setting('award_rewards_enabled', '1') === '1';
}

/** @return array{title:string,reward:string,tagline:string,note:string,enabled:bool} */
function awards_program(): array
{
    return [
        'enabled' => awards_enabled(),
        'title' => setting('award_rewards_title', 'Awards & Rewards') ?: 'Awards & Rewards',
        'reward' => setting('award_rewards_reward', 'Foreign Trip') ?: 'Foreign Trip',
        'tagline' => setting('award_rewards_tagline', 'Achieve More • Earn More • Travel More') ?: 'Achieve More • Earn More • Travel More',
        'note' => setting('award_rewards_note', ''),
    ];
}

function awards_image_url(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        $path = 'assets/img/awards-foreign-trip.png';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return '../' . ltrim(str_replace('\\', '/', $path), '/');
}

/** @return list<array<string,mixed>> */
function awards_list(PDO $pdo, bool $activeOnly = false): array
{
    awards_ensure_schema($pdo);
    $sql = 'SELECT * FROM awards';
    if ($activeOnly) {
        $sql .= " WHERE status = 'active'";
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';
    return $pdo->query($sql)->fetchAll() ?: [];
}

function awards_find(PDO $pdo, int $id): ?array
{
    awards_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM awards WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** @return list<array<string,mixed>> */
function awards_member_rows(PDO $pdo, ?int $memberId = null): array
{
    awards_ensure_schema($pdo);
    $sql = '
        SELECT ma.*, a.title, a.reward_name, m.member_id AS member_code, m.full_name
        FROM member_awards ma
        INNER JOIN awards a ON a.id = ma.award_id
        INNER JOIN members m ON m.id = ma.member_id
    ';
    $params = [];
    if ($memberId !== null) {
        $sql .= ' WHERE ma.member_id = ?';
        $params[] = $memberId;
    }
    $sql .= ' ORDER BY ma.id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll() ?: [];
}

function awards_member_has(PDO $pdo, int $memberId, int $awardId): bool
{
    awards_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT 1 FROM member_awards WHERE member_id = ? AND award_id = ? LIMIT 1');
    $stmt->execute([$memberId, $awardId]);
    return (bool) $stmt->fetchColumn();
}

function awards_store_image(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'error' => null, 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Image upload failed.', 'path' => null];
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Image must be under 3MB.', 'path' => null];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'Image must be JPG, PNG or WebP.', 'path' => null];
    }
    $dir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'awards';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Could not create upload folder.', 'path' => null];
    }
    $name = 'award_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
        return ['ok' => false, 'error' => 'Could not save image.', 'path' => null];
    }
    return ['ok' => true, 'error' => null, 'path' => 'uploads/awards/' . $name];
}

function awards_delete_image(?string $path): void
{
    $path = trim((string) $path);
    if ($path === '' || strpos($path, 'uploads/awards/') !== 0) {
        return;
    }
    $full = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    if (is_file($full)) {
        @unlink($full);
    }
}
