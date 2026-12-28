<?php
/**
 * User KYC document helpers (PAN / Aadhaar)
 */

function ensure_kyc_documents_table(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS member_kyc_documents (
                id INT AUTO_INCREMENT PRIMARY KEY,
                member_id INT NOT NULL,
                doc_type ENUM('pan','bank','aadhar','upi','usdt') NOT NULL,
                status ENUM('not_submitted','pending','approved','rejected') NOT NULL DEFAULT 'not_submitted',
                pan_number VARCHAR(20) NULL,
                pan_name VARCHAR(100) NULL,
                account_holder VARCHAR(100) NULL,
                account_number VARCHAR(50) NULL,
                ifsc_code VARCHAR(20) NULL,
                bank_name VARCHAR(100) NULL,
                branch_name VARCHAR(100) NULL,
                aadhar_number VARCHAR(20) NULL,
                address_line TEXT NULL,
                upi_id VARCHAR(100) NULL,
                upi_name VARCHAR(50) NULL,
                document_file VARCHAR(255) NULL,
                admin_note TEXT NULL,
                submitted_at DATETIME NULL,
                reviewed_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_member_doc (member_id, doc_type),
                KEY idx_kyc_status (status),
                KEY idx_kyc_type (doc_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    // Expand doc_type ENUM for existing installs
    try {
        $pdo->exec("ALTER TABLE member_kyc_documents MODIFY COLUMN doc_type ENUM('pan','bank','aadhar','upi','usdt') NOT NULL");
    } catch (Throwable $e) {
        // ignore
    }

    // Aadhaar extras + UPI (front/back + residential address + UPI ID)
    $extraCols = [
        'document_back' => 'VARCHAR(255) NULL AFTER document_file',
        'country' => 'VARCHAR(100) NULL AFTER address_line',
        'state' => 'VARCHAR(100) NULL AFTER country',
        'city' => 'VARCHAR(100) NULL AFTER state',
        'area' => 'VARCHAR(100) NULL AFTER city',
        'pincode' => 'VARCHAR(20) NULL AFTER area',
        'upi_id' => 'VARCHAR(100) NULL AFTER pincode',
        'upi_name' => 'VARCHAR(50) NULL AFTER upi_id',
        'wallet_network' => 'VARCHAR(20) NULL AFTER upi_name',
        'wallet_address' => 'VARCHAR(120) NULL AFTER wallet_network',
    ];
    foreach ($extraCols as $col => $def) {
        try {
            $chk = $pdo->query("SHOW COLUMNS FROM member_kyc_documents LIKE " . $pdo->quote($col));
            if ($chk && !$chk->fetch()) {
                $pdo->exec("ALTER TABLE member_kyc_documents ADD COLUMN {$col} {$def}");
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    $done = true;
}

/** Common UPI app / wallet names for KYC. */
function kyc_upi_apps(): array
{
    return [
        'Google Pay',
        'PhonePe',
        'Paytm',
        'BHIM',
        'Amazon Pay',
        'WhatsApp Pay',
        'Cred',
        'Mobikwik',
        'Freecharge',
        'Other',
    ];
}

/** Multiple UPI IDs per member. */
function ensure_kyc_upi_table(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    ensure_kyc_documents_table($pdo);
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS member_kyc_upi (
                id INT AUTO_INCREMENT PRIMARY KEY,
                member_id INT NOT NULL,
                upi_name VARCHAR(50) NOT NULL,
                upi_id VARCHAR(100) NOT NULL,
                document_file VARCHAR(255) NULL,
                status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
                admin_note TEXT NULL,
                submitted_at DATETIME NULL,
                reviewed_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_member_upi_id (member_id, upi_id),
                KEY idx_kyc_upi_member (member_id),
                KEY idx_kyc_upi_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }
    $done = true;
}

function kyc_upi_list(PDO $pdo, int $memberId): array
{
    ensure_kyc_upi_table($pdo);
    kyc_upi_migrate_legacy($pdo, $memberId);
    $stmt = $pdo->prepare('SELECT * FROM member_kyc_upi WHERE member_id = ? ORDER BY id DESC');
    $stmt->execute([$memberId]);
    return $stmt->fetchAll() ?: [];
}

function kyc_upi_get(PDO $pdo, int $id, int $memberId = 0): ?array
{
    ensure_kyc_upi_table($pdo);
    if ($memberId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM member_kyc_upi WHERE id = ? AND member_id = ? LIMIT 1');
        $stmt->execute([$id, $memberId]);
    } else {
        $stmt = $pdo->prepare('SELECT * FROM member_kyc_upi WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
    }
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Move single legacy UPI from member_kyc_documents into member_kyc_upi once. */
function kyc_upi_migrate_legacy(PDO $pdo, int $memberId): void
{
    ensure_kyc_upi_table($pdo);
    try {
        $doc = kyc_get_doc($pdo, $memberId, 'upi');
        $legacyId = strtolower(trim((string) ($doc['upi_id'] ?? '')));
        if ($legacyId === '') {
            return;
        }
        $chk = $pdo->prepare('SELECT id FROM member_kyc_upi WHERE member_id = ? AND upi_id = ? LIMIT 1');
        $chk->execute([$memberId, $legacyId]);
        if ($chk->fetch()) {
            return;
        }
        $status = strtolower((string) ($doc['status'] ?? 'pending'));
        if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $status = 'pending';
        }
        $pdo->prepare('INSERT INTO member_kyc_upi
            (member_id, upi_name, upi_id, document_file, status, admin_note, submitted_at, reviewed_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $memberId,
                (string) ($doc['upi_name'] ?? 'Other') ?: 'Other',
                $legacyId,
                $doc['document_file'] ?? null,
                $status,
                $doc['admin_note'] ?? null,
                $doc['submitted_at'] ?? date('Y-m-d H:i:s'),
                $doc['reviewed_at'] ?? null,
            ]);
    } catch (Throwable $e) {
        // ignore
    }
}

/** Sync parent KYC "upi" document status from multiple UPI rows. */
function kyc_upi_sync_parent(PDO $pdo, int $memberId, bool $syncMember = true): void
{
    ensure_kyc_upi_table($pdo);
    kyc_ensure_member_rows($pdo, $memberId);

    $stmt = $pdo->prepare('SELECT * FROM member_kyc_upi WHERE member_id = ? ORDER BY
        CASE status WHEN \'approved\' THEN 0 WHEN \'pending\' THEN 1 WHEN \'rejected\' THEN 2 ELSE 3 END, id DESC');
    $stmt->execute([$memberId]);
    $rows = $stmt->fetchAll() ?: [];

    $status = 'not_submitted';
    $upiName = null;
    $upiId = null;
    $docFile = null;
    $submittedAt = null;
    $reviewedAt = null;
    $adminNote = null;

    if ($rows) {
        $statuses = array_column($rows, 'status');
        $hasPending = in_array('pending', $statuses, true);
        $hasApproved = in_array('approved', $statuses, true);
        $hasRejected = in_array('rejected', $statuses, true);

        if ($hasApproved) {
            $status = 'approved';
        } elseif ($hasPending) {
            $status = 'pending';
        } elseif ($hasRejected) {
            $status = 'rejected';
        }

        $primary = $rows[0];
        foreach ($rows as $r) {
            if (($r['status'] ?? '') === 'approved') {
                $primary = $r;
                break;
            }
        }
        $upiName = $primary['upi_name'] ?? null;
        $upiId = $primary['upi_id'] ?? null;
        $docFile = $primary['document_file'] ?? null;
        $submittedAt = $primary['submitted_at'] ?? null;
        $reviewedAt = $primary['reviewed_at'] ?? null;
        $adminNote = $primary['admin_note'] ?? null;
    }

    $pdo->prepare('UPDATE member_kyc_documents SET
        upi_name = ?, upi_id = ?, document_file = ?, status = ?,
        admin_note = ?, submitted_at = ?, reviewed_at = ?
        WHERE member_id = ? AND doc_type = \'upi\'')
        ->execute([$upiName, $upiId, $docFile, $status, $adminNote, $submittedAt, $reviewedAt, $memberId]);

    if ($syncMember) {
        kyc_sync_member_status($pdo, $memberId);
    }
}

function kyc_doc_types(): array
{
    return [
        'pan' => [
            'label' => 'Pan Card',
            'page' => 'kyc-pan.php',
            'title' => 'PAN Card',
            'desc' => 'Submit your PAN number and document for verification.',
        ],
        'aadhar' => [
            'label' => 'Address Proof/Aadhar',
            'page' => 'kyc-aadhar.php',
            'title' => 'Address Proof / Aadhaar',
            'desc' => 'Upload Aadhaar or address proof for KYC verification.',
        ],
    ];
}

function kyc_ensure_member_rows(PDO $pdo, int $memberId): void
{
    ensure_kyc_documents_table($pdo);
    $ins = $pdo->prepare('INSERT IGNORE INTO member_kyc_documents (member_id, doc_type) VALUES (?, ?)');
    foreach (array_keys(kyc_doc_types()) as $type) {
        $ins->execute([$memberId, $type]);
    }
}

function kyc_get_doc(PDO $pdo, int $memberId, string $type): ?array
{
    kyc_ensure_member_rows($pdo, $memberId);
    $stmt = $pdo->prepare('SELECT * FROM member_kyc_documents WHERE member_id = ? AND doc_type = ? LIMIT 1');
    $stmt->execute([$memberId, $type]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function kyc_get_all(PDO $pdo, int $memberId): array
{
    kyc_ensure_member_rows($pdo, $memberId);
    $stmt = $pdo->prepare('SELECT * FROM member_kyc_documents WHERE member_id = ?');
    $stmt->execute([$memberId]);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[$row['doc_type']] = $row;
    }
    return $out;
}

function kyc_doc_status(?array $doc): string
{
    return strtolower((string) ($doc['status'] ?? 'not_submitted'));
}

function payout_bank_flag_on(): bool
{
    if (function_exists('feature_enabled')) {
        return feature_enabled('feature_kyc_bank_enabled');
    }
    return true;
}

function payout_upi_flag_on(): bool
{
    if (function_exists('feature_enabled')) {
        return feature_enabled('feature_kyc_upi_enabled');
    }
    return true;
}

function kyc_payout_bank_on(): bool
{
    return false;
}

function kyc_payout_upi_on(): bool
{
    return false;
}

function kyc_payout_any_on(): bool
{
    return false;
}

function kyc_payout_label(): string
{
    return 'USDT Wallet';
}

function kyc_payout_page(): string
{
    return 'kyc-pan.php';
}

/** Payout wallet is not part of KYC. */
function kyc_payout_combined_status(array $allDocs): string
{
    return 'approved';
}

/**
 * User-facing KYC checklist: PAN and Aadhaar.
 * @return list<array{key:string,label:string,page:string,status:string}>
 */
function kyc_ui_checklist(array $allDocs, ?PDO $pdo = null, ?array $member = null): array
{
    $types = kyc_doc_types();
    $items = [];
    if ($pdo && $member && function_exists('kyc_otp_enabled') && kyc_otp_enabled()) {
        $items[] = [
            'key' => 'email',
            'label' => 'Email OTP',
            'page' => 'kyc-verify.php?channel=email',
            'status' => kyc_otp_verified($pdo, (int) $member['id'], 'email', $member) ? 'verified' : 'not_submitted',
        ];
        $items[] = [
            'key' => 'phone',
            'label' => 'Phone OTP',
            'page' => 'kyc-verify.php?channel=phone',
            'status' => kyc_otp_verified($pdo, (int) $member['id'], 'phone', $member) ? 'verified' : 'not_submitted',
        ];
    }
    $items[] = [
            'key' => 'pan',
            'label' => $types['pan']['label'],
            'page' => $types['pan']['page'],
            'status' => kyc_doc_status($allDocs['pan'] ?? null),
        ];
    $items[] = [
            'key' => 'aadhar',
            'label' => $types['aadhar']['label'],
            'page' => $types['aadhar']['page'],
            'status' => kyc_doc_status($allDocs['aadhar'] ?? null),
        ];
    if (kyc_payout_any_on()) {
        $items[] = [
            'key' => 'payout',
            'label' => kyc_payout_label(),
            'page' => kyc_payout_page(),
            'status' => kyc_payout_combined_status($allDocs),
        ];
    }
    return $items;
}

/** Remaining KYC items for menu badge: PAN and Aadhaar. */
function kyc_incomplete_count(PDO $pdo, int $memberId): int
{
    $all = kyc_get_all($pdo, $memberId);
    $n = 0;
    if (kyc_doc_status($all['pan'] ?? null) !== 'approved') {
        $n++;
    }
    if (kyc_doc_status($all['aadhar'] ?? null) !== 'approved') {
        $n++;
    }
    if ($pdo && function_exists('kyc_otp_enabled') && kyc_otp_enabled()) {
        try {
            $stmt = $pdo->prepare('SELECT * FROM members WHERE id = ? LIMIT 1');
            $stmt->execute([$memberId]);
            $member = $stmt->fetch();
            if ($member && !kyc_otp_ready($pdo, $member)) {
                if (!kyc_otp_verified($pdo, $memberId, 'email', $member)) {
                    $n++;
                }
                if (!kyc_otp_verified($pdo, $memberId, 'phone', $member)) {
                    $n++;
                }
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    return $n;
}

/** Pending KYC items waiting for admin (docs + UPI rows, no double-count). */
function kyc_admin_pending_count(PDO $pdo): int
{
    $docs = 0;
    $upi = 0;
    try {
        ensure_kyc_documents_table($pdo);
        $docs = (int) $pdo->query("SELECT COUNT(*) FROM member_kyc_documents WHERE status = 'pending' AND doc_type IN ('pan','aadhar')")->fetchColumn();
    } catch (Throwable $e) {
        $docs = 0;
    }
    $upi = 0;
    return $docs + $upi;
}

function kyc_can_edit(?array $doc): bool
{
    $status = strtolower((string) ($doc['status'] ?? 'not_submitted'));
    return in_array($status, ['not_submitted', 'rejected'], true);
}

function kyc_status_label(string $status): string
{
    return match (strtolower($status)) {
        'pending' => 'Pending Review',
        'approved' => 'Approved',
        'verified' => 'Verified',
        'rejected' => 'Rejected',
        default => 'Not Submitted',
    };
}

function kyc_doc_fs_path(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    $rel = str_replace(['\\', '..'], ['/', ''], $path);
    $full = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    return is_file($full) ? $full : null;
}

/** Link from user/ pages (served through the logged-in kyc-file.php). */
function kyc_doc_url(?string $path): ?string
{
    if (!kyc_doc_fs_path($path)) {
        return null;
    }
    return 'kyc-file.php?f=' . rawurlencode(basename(str_replace('\\', '/', (string) $path)));
}

/** Link from admin/ pages (served through the admin-only kyc-file.php). */
function kyc_doc_admin_url(?string $path): ?string
{
    return kyc_doc_url($path);
}

/**
 * Stream a KYC file. $memberId limits access to that member's own files
 * (names are generated as "<type>_m<id>_..."); null means admin access.
 */
function kyc_doc_send(string $name, ?int $memberId): void
{
    $name = basename($name);
    $ok = preg_match('/^[a-z0-9_]+_m(\d+)_\d{14}_[a-f0-9]{8}\.(jpg|png|webp|pdf)$/i', $name, $m);
    $full = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'kyc' . DIRECTORY_SEPARATOR . $name;
    if (!$ok || ($memberId !== null && (int) $m[1] !== $memberId) || !is_file($full)) {
        http_response_code(404);
        exit('File not found.');
    }
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
    header('Content-Type: ' . $types[strtolower($m[2])]);
    header('Content-Length: ' . filesize($full));
    header('Content-Disposition: inline; filename="' . $name . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($full);
    exit;
}

function kyc_store_document(array $file, int $memberId, string $docType, string $uploadDir): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Please upload a document file.', 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Document upload failed. Try again.', 'path' => null];
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Document must be under 3MB.', 'path' => null];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, WebP or PDF allowed.', 'path' => null];
    }

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return ['ok' => false, 'error' => 'Could not create upload folder.', 'path' => null];
    }

    $name = $docType . '_m' . $memberId . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $dest = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Could not save document.', 'path' => null];
    }

    return ['ok' => true, 'error' => null, 'path' => 'uploads/kyc/' . $name];
}

/** Optional upload — ok with no file (keeps previous). */
function kyc_store_document_optional(array $file, int $memberId, string $docType, string $uploadDir): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'error' => null, 'path' => null];
    }
    return kyc_store_document($file, $memberId, $docType, $uploadDir);
}

function kyc_delete_file(?string $path): void
{
    $full = kyc_doc_fs_path($path);
    if ($full) {
        @unlink($full);
    }
}

function kyc_sync_member_status(PDO $pdo, int $memberId): void
{
    kyc_ensure_member_rows($pdo, $memberId);
    try {
        kyc_upi_sync_parent($pdo, $memberId, false);
    } catch (Throwable $e) {
        // ignore
    }

    $all = kyc_get_all($pdo, $memberId);
    $pan = kyc_doc_status($all['pan'] ?? null);
    $aadhar = kyc_doc_status($all['aadhar'] ?? null);
    $payout = kyc_payout_combined_status($all);

    $overall = 'not_submitted';
    $allOk = ($pan === 'approved' && $aadhar === 'approved');
    $hasPending = in_array('pending', [$pan, $aadhar], true);
    $hasRejected = in_array('rejected', [$pan, $aadhar], true);
    $anySubmitted = (bool) array_filter([$pan, $aadhar], static fn ($s) => $s !== 'not_submitted');

    if ($allOk) {
        $overall = 'approved';
    } elseif ($hasPending) {
        $overall = 'pending';
    } elseif ($hasRejected) {
        $overall = 'rejected';
    } elseif ($anySubmitted) {
        $overall = 'pending';
    }

    try {
        $pdo->prepare('UPDATE members SET kyc_status = ?, kyc_reviewed_at = IF(? = \'approved\', NOW(), kyc_reviewed_at) WHERE id = ?')
            ->execute([$overall, $overall, $memberId]);
    } catch (Throwable $e) {
        // ignore if column missing
    }
}

function kyc_status_badge_class(string $status): string
{
    return match (strtolower($status)) {
        'approved', 'verified' => 'is-ok',
        'pending' => 'is-wait',
        'rejected' => 'is-bad',
        default => 'is-muted',
    };
}

require_once __DIR__ . '/kyc_otp.php';
