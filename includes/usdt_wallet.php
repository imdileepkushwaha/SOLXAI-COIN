<?php
/**
 * Company USDT deposit wallets and address helpers.
 */

function usdt_networks(): array
{
    return [
        'BEP20' => 'USDT BEP20',
        'SOLANA' => 'USDT Solana',
    ];
}

/** @return array<string,string> */
function usdt_known_networks(): array
{
    return [
        'TRC20' => 'USDT TRC20',
        'BEP20' => 'USDT BEP20',
        'ERC20' => 'USDT ERC20',
        'SOLANA' => 'USDT Solana',
    ];
}

function usdt_network_label(string $network): string
{
    $networks = usdt_known_networks();
    $network = strtoupper(trim($network));
    return $networks[$network] ?? $network;
}

function usdt_network_from_label(string $label): string
{
    $label = strtoupper(trim($label));
    foreach (usdt_known_networks() as $key => $name) {
        if ($label === $key || $label === strtoupper($name)) {
            return $key;
        }
    }
    if (in_array($label, ['SOL', 'SPL', 'USDT SOL', 'USDT SPL', 'SOLANA'], true)) {
        return 'SOLANA';
    }
    return '';
}

function usdt_extract_address(string $raw, string $network = ''): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    $network = usdt_network_from_label($network) ?: strtoupper(trim($network));
    if ($network === 'SOLANA') {
        $compact = preg_replace('/\s+/', '', $raw) ?? $raw;
        if (stripos($compact, '0x') === 0) {
            return $compact;
        }
        if (preg_match('/(?<![1-9A-HJ-NP-Za-km-z])[1-9A-HJ-NP-Za-km-z]{32,44}(?![1-9A-HJ-NP-Za-km-z])/', $compact, $m)) {
            return $m[0];
        }
        return $compact;
    }
    if (preg_match('/0x[a-fA-F0-9]{40}/', $raw, $m)) {
        return $m[0];
    }
    if (preg_match('/T[1-9A-HJ-NP-Za-km-z]{33}/', $raw, $m)) {
        return $m[0];
    }
    return preg_replace('/\s+/', '', $raw) ?? $raw;
}

function usdt_address_ok(string $network, string $address): bool
{
    $network = usdt_network_from_label($network) ?: strtoupper(trim($network));
    $address = usdt_extract_address($address, $network);
    if ($network === 'TRC20') {
        return (bool) preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $address);
    }
    if ($network === 'BEP20' || $network === 'ERC20') {
        return (bool) preg_match('/^0x[a-fA-F0-9]{40}$/', $address);
    }
    if ($network === 'SOLANA') {
        return stripos($address, '0x') !== 0 && (bool) preg_match('/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', $address);
    }
    return false;
}

function usdt_address_error(string $network): string
{
    $network = usdt_network_from_label($network) ?: strtoupper(trim($network));
    if ($network === 'SOLANA') {
        return 'Enter a valid Solana wallet address.';
    }
    if ($network === 'TRC20') {
        return 'Enter a valid TRC20 address starting with T.';
    }
    return 'Enter a valid BEP20 address starting with 0x.';
}

function usdt_tx_hash_ok(string $hash, string $network = ''): bool
{
    $hash = trim($hash);
    $network = usdt_network_from_label($network) ?: strtoupper(trim($network));
    if ($network === 'TRC20') {
        return (bool) preg_match('/^[A-Fa-f0-9]{64}$/', $hash);
    }
    if ($network === 'SOLANA') {
        return (bool) preg_match('/^[1-9A-HJ-NP-Za-km-z]{80,90}$/', $hash);
    }
    if ($network === 'BEP20' || $network === 'ERC20') {
        return (bool) preg_match('/^(0x)?[A-Fa-f0-9]{64}$/', $hash);
    }
    return (bool) preg_match('/^(0x)?[A-Fa-f0-9]{64}$/', $hash);
}

function usdt_min_deposit(): float
{
    $min = (float) setting('usdt_min_deposit', '1');
    return $min > 0 ? round($min, 2) : 1.0;
}

function usdt_network_enabled(string $network): bool
{
    $network = usdt_network_from_label($network) ?: strtoupper(trim($network));
    if ($network === '' || !isset(usdt_networks()[$network])) {
        return false;
    }
    if (!function_exists('setting')) {
        return true;
    }
    return setting('usdt_net_' . strtolower($network), '1') === '1';
}

/** @return array<string,string> */
function usdt_enabled_networks(): array
{
    $out = [];
    foreach (usdt_networks() as $key => $label) {
        if (usdt_network_enabled($key)) {
            $out[$key] = $label;
        }
    }
    return $out;
}

function member_usdt_payout_ensure(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    foreach ([
        'usdt_payout_network' => "VARCHAR(20) NULL",
        'usdt_payout_address' => "VARCHAR(120) NULL",
    ] as $col => $def) {
        try {
            $check = $pdo->query('SHOW COLUMNS FROM members LIKE ' . $pdo->quote($col));
            if ($check && !$check->fetch()) {
                $pdo->exec('ALTER TABLE members ADD COLUMN `' . $col . '` ' . $def);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    $done = true;
}

function company_usdt_wallets_ensure(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS company_usdt_wallets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                label VARCHAR(80) NOT NULL DEFAULT 'USDT Wallet',
                network VARCHAR(20) NOT NULL,
                address VARCHAR(120) NOT NULL,
                qr_code VARCHAR(255) NULL,
                status ENUM('active','inactive') NOT NULL DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_cuw_status (status),
                INDEX idx_cuw_network (network)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }
    $done = true;
}

/** @return list<array<string,mixed>> */
function company_usdt_wallets(PDO $pdo, bool $activeOnly = true): array
{
    company_usdt_wallets_ensure($pdo);
    try {
        $sql = 'SELECT * FROM company_usdt_wallets';
        if ($activeOnly) {
            $sql .= " WHERE status = 'active'";
        }
        $sql .= ' ORDER BY id ASC';
        $rows = $pdo->query($sql)->fetchAll() ?: [];
        if ($activeOnly) {
            $rows = array_values(array_filter($rows, static function ($row) {
                return usdt_network_enabled((string) ($row['network'] ?? ''));
            }));
        }
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function company_usdt_wallet_active(PDO $pdo, string $network): ?array
{
    $network = usdt_network_from_label($network) ?: strtoupper(trim($network));
    foreach (company_usdt_wallets($pdo, true) as $row) {
        if (strtoupper((string) ($row['network'] ?? '')) === $network) {
            return $row;
        }
    }
    return null;
}

function usdt_qr_url(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    $path = str_replace('\\', '/', $path);
    if (str_starts_with($path, 'uploads/')) {
        return '../' . $path;
    }
    return $path;
}

/**
 * @return array{ok:bool,error:?string,path:?string}
 */
function usdt_store_qr(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'error' => null, 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'QR upload failed. Try again.', 'path' => null];
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'QR image must be under 2MB.', 'path' => null];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'QR must be JPG, PNG or WebP.', 'path' => null];
    }
    if (@getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'Invalid QR image file.', 'path' => null];
    }

    $uploadDir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'usdt-qr';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return ['ok' => false, 'error' => 'Could not create QR upload folder.', 'path' => null];
    }

    $name = 'usdt_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
    $dest = $uploadDir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Could not save QR image.', 'path' => null];
    }

    return ['ok' => true, 'error' => null, 'path' => 'uploads/usdt-qr/' . $name];
}

function usdt_delete_qr_file(?string $path): void
{
    if ($path === null || $path === '') {
        return;
    }
    $rel = str_replace(['\\', '..'], ['/', ''], $path);
    if (!str_starts_with($rel, 'uploads/usdt-qr/')) {
        return;
    }
    $full = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (is_file($full)) {
        @unlink($full);
    }
}

function usdt_qr_scripts(string $base = '../assets/js'): void
{
    $base = rtrim($base, '/');
    echo '<script src="' . e($base . '/qrcode-generator.js') . '"></script>' . "\n";
    echo '<script src="' . e($base . '/usdt-qr.js') . '"></script>' . "\n";
}
