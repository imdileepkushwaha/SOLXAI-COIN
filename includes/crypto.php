<?php
/**
 * Crypto trading helpers: INR↔USDT conversion, schema, daily ROI.
 */

function crypto_inr_rate(): float
{
    $rate = (float) setting('usdt_inr_rate', '83');
    return $rate > 0 ? $rate : 83.0;
}

function inr_to_usdt(float $inr): float
{
    $rate = crypto_inr_rate();
    return $rate > 0 ? round($inr / $rate, 2) : 0.0;
}

function usdt_to_inr(float $usdt): float
{
    return round($usdt * crypto_inr_rate(), 2);
}

function inr_money(float $amount): string
{
    return '₹' . number_format($amount, 2);
}

function crypto_rate_label(): string
{
    return '1 USDT = ' . inr_money(crypto_inr_rate());
}

function crypto_ensure_column(PDO $pdo, string $table, string $column, string $definition): void
{
    try {
        $check = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '` LIKE ' . $pdo->quote($column));
        if ($check && !$check->fetch()) {
            $pdo->exec('ALTER TABLE `' . str_replace('`', '', $table) . '` ADD COLUMN `' . str_replace('`', '', $column) . '` ' . $definition);
        }
    } catch (Throwable $e) {
        // table may not exist yet
    }
}

function crypto_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    crypto_ensure_column($pdo, 'members', 'activated_at', 'DATETIME NULL AFTER join_date');
    crypto_ensure_column($pdo, 'wallet_topup_requests', 'amount_usdt', 'DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER amount');
    crypto_ensure_column($pdo, 'wallet_topup_requests', 'usdt_rate', 'DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER amount_usdt');

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS roi_runs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                roi_date DATE NOT NULL,
                members_paid INT NOT NULL DEFAULT 0,
                total_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                admin_id INT NULL,
                note VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_roi_runs_date (roi_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS roi_payouts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                member_id INT NOT NULL,
                package_id INT NULL,
                roi_date DATE NOT NULL,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                rate_percent DECIMAL(8,2) NOT NULL DEFAULT 0,
                commission_id INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_roi_member_date (member_id, roi_date),
                INDEX idx_roi_date (roi_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $col = $pdo->query("SHOW COLUMNS FROM commissions LIKE 'type'")->fetch();
        $type = strtolower((string) ($col['Type'] ?? ''));
        if ($type !== '' && strpos($type, "'roi'") === false) {
            $pdo->exec("ALTER TABLE commissions MODIFY COLUMN type ENUM('binary','referral','matching','level','other','roi') DEFAULT 'binary'");
        }
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $pdo->exec("UPDATE members SET activated_at = COALESCE(activated_at, join_date) WHERE package_id IS NOT NULL AND activated_at IS NULL");
    } catch (Throwable $e) {
        // ignore
    }

    crypto_apply_defaults($pdo);
    $done = true;
}

function crypto_setting_save(PDO $pdo, string $key, string $value): void
{
    $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
        ->execute([$key, $value]);
    if (function_exists('clear_setting_cache')) {
        clear_setting_cache($key);
    }
}

/** One-time install defaults for this crypto trading client. */
function crypto_apply_defaults(PDO $pdo): void
{
    try {
        if (setting('crypto_defaults_applied', '') === '1') {
            return;
        }
    } catch (Throwable $e) {
        return;
    }

    $pairs = [
        'currency' => 'USDT',
        'currency_symbol' => 'USDT',
        'usdt_inr_rate' => '83',
        'wallet_name_topup' => 'Main Wallet',
        'wallet_name_shopping' => 'Trading Wallet',
        'wallet_name_income' => 'Withdrawal Wallet',
        'member_id_prefix' => 'YCT',
        'feature_product_shop_enabled' => '0',
        'feature_roi_income' => '1',
        'min_withdrawal' => '10',
    ];
    foreach ($pairs as $key => $val) {
        crypto_setting_save($pdo, $key, $val);
    }
    crypto_setting_save($pdo, 'crypto_defaults_applied', '1');
}

function crypto_mark_activated(PDO $pdo, int $memberId): void
{
    crypto_ensure_schema($pdo);
    try {
        $pdo->prepare('UPDATE members SET activated_at = NOW() WHERE id = ?')->execute([$memberId]);
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * Preview or pay daily ROI for a date.
 *
 * @return array{ok:bool,message:string,roi_date:string,members:int,total:float,rows:list<array<string,mixed>>,already:bool}
 */
function roi_run(PDO $pdo, int $adminId, bool $commit, ?string $date = null): array
{
    crypto_ensure_schema($pdo);
    require_once __DIR__ . '/wallet.php';

    $roiDate = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d');
    if (function_exists('solxai_installed') && solxai_installed()) {
        return solxai_run_mining($pdo, $adminId, $commit, $roiDate);
    }
    $empty = [
        'ok' => false,
        'message' => '',
        'roi_date' => $roiDate,
        'members' => 0,
        'total' => 0.0,
        'rows' => [],
        'already' => false,
    ];

    if (!feature_enabled('feature_roi_income', true)) {
        $empty['message'] = 'ROI income is disabled.';
        return $empty;
    }

    try {
        $exists = $pdo->prepare('SELECT id FROM roi_runs WHERE roi_date = ? LIMIT 1');
        $exists->execute([$roiDate]);
        if ($exists->fetch()) {
            $empty['already'] = true;
            $empty['ok'] = !$commit;
            $empty['message'] = 'ROI already paid for ' . $roiDate . '.';
            $empty['rows'] = roi_preview_rows($pdo, $roiDate);
            return $empty;
        }
    } catch (Throwable $e) {
        $empty['message'] = 'ROI tables are not ready.';
        return $empty;
    }

    $rows = roi_preview_rows($pdo, $roiDate);
    $total = 0.0;
    foreach ($rows as $row) {
        $total += (float) $row['amount'];
    }
    $total = round($total, 2);

    if (!$commit) {
        return [
            'ok' => true,
            'message' => count($rows) . ' member(s) eligible · ' . strip_tags(currency($total)),
            'roi_date' => $roiDate,
            'members' => count($rows),
            'total' => $total,
            'rows' => $rows,
            'already' => false,
        ];
    }

    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT id FROM roi_runs WHERE roi_date = ? FOR UPDATE');
        $lock->execute([$roiDate]);
        if ($lock->fetch()) {
            $pdo->rollBack();
            $empty['already'] = true;
            $empty['message'] = 'ROI already paid for ' . $roiDate . '.';
            return $empty;
        }

        $insPay = $pdo->prepare('INSERT INTO roi_payouts (member_id, package_id, roi_date, amount, rate_percent, commission_id) VALUES (?,?,?,?,?,?)');
        $insComm = $pdo->prepare("INSERT INTO commissions (member_id, from_member_id, type, amount, description, status) VALUES (?, NULL, 'roi', ?, ?, 'paid')");

        $paid = 0;
        $paidTotal = 0.0;
        foreach ($rows as $row) {
            $amount = round((float) $row['amount'], 2);
            if ($amount <= 0) {
                continue;
            }
            $desc = 'Daily ROI ' . rtrim(rtrim(number_format((float) $row['rate_percent'], 2, '.', ''), '0'), '.') . '% · ' . $roiDate;
            $insComm->execute([(int) $row['member_id'], $amount, $desc]);
            $cid = (int) $pdo->lastInsertId();
            $credit = wallet_credit($pdo, (int) $row['member_id'], 'income', $amount, 'roi', $cid ?: null, $desc, $adminId > 0 ? $adminId : null);
            if (!$credit['ok']) {
                throw new RuntimeException($credit['error'] ?: 'Could not credit ROI.');
            }
            $insPay->execute([(int) $row['member_id'], (int) $row['package_id'], $roiDate, $amount, (float) $row['rate_percent'], $cid ?: null]);
            $paid++;
            $paidTotal += $amount;
        }

        $pdo->prepare('INSERT INTO roi_runs (roi_date, members_paid, total_amount, admin_id, note) VALUES (?,?,?,?,?)')
            ->execute([$roiDate, $paid, round($paidTotal, 2), $adminId > 0 ? $adminId : null, 'Daily ROI closing']);
        $pdo->commit();

        return [
            'ok' => true,
            'message' => 'ROI paid for ' . $roiDate . ': ' . $paid . ' member(s), ' . strip_tags(currency($paidTotal)),
            'roi_date' => $roiDate,
            'members' => $paid,
            'total' => round($paidTotal, 2),
            'rows' => $rows,
            'already' => false,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $empty['message'] = 'ROI payout failed. Please try again.';
        return $empty;
    }
}

/**
 * @return list<array<string,mixed>>
 */
function roi_preview_rows(PDO $pdo, string $roiDate): array
{
    crypto_ensure_schema($pdo);
    if (function_exists('solxai_installed') && solxai_installed()) {
        return solxai_mining_rows($pdo, $roiDate);
    }
    $out = [];
    try {
        $stmt = $pdo->query("
            SELECT m.id AS member_id, m.member_id AS mid, m.full_name, m.package_id, m.activated_at, m.join_date,
                   p.name AS package_name, p.amount AS package_amount, p.daily_roi, p.validity_days, p.capping
            FROM members m
            JOIN packages p ON p.id = m.package_id
            WHERE m.status = 'active'
              AND m.package_id IS NOT NULL
              AND p.daily_roi > 0
        ");
        $paidToday = [];
        $paidStmt = $pdo->prepare('SELECT member_id FROM roi_payouts WHERE roi_date = ?');
        $paidStmt->execute([$roiDate]);
        foreach ($paidStmt->fetchAll(PDO::FETCH_COLUMN) as $mid) {
            $paidToday[(int) $mid] = true;
        }

        $roiSum = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM commissions WHERE member_id = ? AND type = 'roi' AND status = 'paid'");

        foreach ($stmt->fetchAll() as $row) {
            $memberId = (int) $row['member_id'];
            if (!empty($paidToday[$memberId])) {
                continue;
            }
            $startRaw = (string) ($row['activated_at'] ?: $row['join_date'] ?: '');
            $start = $startRaw !== '' ? substr($startRaw, 0, 10) : '';
            if ($start === '' || $start >= $roiDate) {
                continue; // ROI starts the day after activation
            }
            $validity = (int) ($row['validity_days'] ?? 0);
            if ($validity > 0) {
                $end = date('Y-m-d', strtotime($start . ' +' . $validity . ' days'));
                if ($roiDate > $end) {
                    continue;
                }
            }
            $amountBase = (float) $row['package_amount'];
            $rate = (float) $row['daily_roi'];
            $amount = round($amountBase * $rate / 100, 2);
            if ($amount <= 0) {
                continue;
            }
            $capping = (float) ($row['capping'] ?? 0);
            if ($capping > 0) {
                $roiSum->execute([$memberId]);
                $already = (float) $roiSum->fetchColumn();
                $remain = round($capping - $already, 2);
                if ($remain <= 0) {
                    continue;
                }
                if ($amount > $remain) {
                    $amount = $remain;
                }
            }
            $out[] = [
                'member_id' => $memberId,
                'mid' => (string) $row['mid'],
                'full_name' => (string) $row['full_name'],
                'package_id' => (int) $row['package_id'],
                'package_name' => (string) $row['package_name'],
                'package_amount' => $amountBase,
                'rate_percent' => $rate,
                'amount' => $amount,
            ];
        }
    } catch (Throwable $e) {
        return [];
    }
    return $out;
}

function roi_last_run(PDO $pdo): ?array
{
    crypto_ensure_schema($pdo);
    try {
        $row = $pdo->query('SELECT * FROM roi_runs ORDER BY id DESC LIMIT 1')->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}
