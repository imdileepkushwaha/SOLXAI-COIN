<?php
/**
 * SOLXAI Coin plan: mining packages, direct referral, level income,
 * monthly rank rewards and tour rewards. Income is credited in SOLX.
 */

require_once __DIR__ . '/wallet.php';

const SOLXAI_WALLET = 'solx';
const SOLXAI_SOL_WALLET = 'sol';

/** True once this install runs the SOLXAI plan engine (live or paused). */
function solxai_installed(): bool
{
    return setting('solxai_defaults_applied', '0') === '1';
}

function solxai_enabled(): bool
{
    return solxai_installed() && setting('solxai_plan_enabled', '1') === '1';
}

function solxai_price(): float
{
    $price = (float) setting('solxai_coin_price', '0.5');
    return $price > 0 ? $price : 0.5;
}

function solxai_to_coin(float $usd): float
{
    return round($usd / solxai_price(), 2);
}

function solxai_to_usd(float $coin): float
{
    return round($coin * solxai_price(), 2);
}

function solxai_coin_text(float $amount, string $symbol = 'SOLX'): string
{
    return number_format($amount, 2) . ' ' . $symbol;
}

/** Format an income amount in the unit income is paid in. */
function income_money(float $amount): string
{
    return solxai_installed() ? solxai_coin_text($amount) : currency($amount);
}

function solxai_num(float $n): string
{
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
}

function solxai_mining_days(): int
{
    return max(1, (int) setting('solxai_mining_days', '30'));
}

function solxai_cap_multiple(): float
{
    return max(0.0, (float) setting('solxai_cap_multiple', '3'));
}

/** @return list<int> ISO weekdays (1 = Monday) on which mining income is paid. */
function solxai_payout_weekdays(): array
{
    $raw = setting('solxai_payout_days', '1,2,3,4,5');
    $days = [];
    foreach (explode(',', $raw) as $d) {
        $d = (int) $d;
        if ($d >= 1 && $d <= 7) {
            $days[$d] = $d;
        }
    }
    ksort($days);
    return array_values($days);
}

function solxai_is_payout_day(string $date): bool
{
    return in_array((int) date('N', strtotime($date)), solxai_payout_weekdays(), true);
}

function solxai_payout_days_label(): string
{
    $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $days = solxai_payout_weekdays();
    if ($days === [1, 2, 3, 4, 5]) {
        return 'Monday to Friday';
    }
    return implode(', ', array_map(static fn ($d) => $names[$d], $days)) ?: 'None';
}

function solxai_daily_roi_usd(float $amount, float $rate): float
{
    return round($amount * $rate / 100, 2);
}

/** Count payout weekdays from $from to $to, inclusive. */
function solxai_count_payout_days(string $from, string $to): int
{
    if ($from === '' || $to === '' || $from > $to) {
        return 0;
    }
    $n = 0;
    $t = strtotime($from);
    $end = strtotime($to);
    while ($t !== false && $end !== false && $t <= $end) {
        if (solxai_is_payout_day(date('Y-m-d', $t))) {
            $n++;
        }
        $t = strtotime('+1 day', $t);
    }
    return $n;
}

function solxai_level_count(): int
{
    return max(1, min(20, (int) setting('level_income_levels', '15')));
}

function solxai_level_percent(int $level): float
{
    return max(0.0, (float) setting('level_' . $level . '_percent', '0'));
}

function solxai_level_payable(int $level): bool
{
    return $level > 1 || setting('solxai_pay_l1', '0') === '1';
}

/* ---------------------------------------------------------------- defaults */

function solxai_default_packages(): array
{
    return [
        ['name' => 'Package 1', 'amount' => 100, 'rate' => 0.5],
        ['name' => 'Package 2', 'amount' => 250, 'rate' => 1],
        ['name' => 'Package 3', 'amount' => 500, 'rate' => 2],
        ['name' => 'Package 4', 'amount' => 1000, 'rate' => 3],
    ];
}

/** @return array<int,float> */
function solxai_default_levels(): array
{
    $out = [];
    for ($i = 1; $i <= 15; $i++) {
        $out[$i] = match (true) {
            $i === 1 => 5.0,
            $i === 2 => 3.0,
            $i <= 5 => 2.0,
            $i <= 10 => 1.0,
            default => 0.5,
        };
    }
    return $out;
}

function solxai_default_ranks(): array
{
    return [
        ['Bronze', 1000, 1, 25, 0],
        ['Silver', 2500, 1.5, 100, 2],
        ['Gold', 5000, 2, 250, 5],
        ['Emerald', 10000, 3, 250, 10],
        ['Diamond', 25000, 4, 1000, 25],
        ['Crown', 50000, 5, 2500, 100],
    ];
}

function solxai_default_settings(): array
{
    return [
        'solxai_plan_enabled' => '1',
        'solxai_coin_price' => '0.5',
        'solxai_total_supply' => '50000000',
        'solxai_mining_days' => '30',
        'solxai_payout_days' => '1,2,3,4,5',
        'solxai_cap_multiple' => '3',
        'solxai_pay_l1' => '0',
        'solxai_auto_run' => '1',
        'solxai_rank_enabled' => '1',
        'solxai_convert_enabled' => '1',
        'referral_commission_percent' => '10',
        'level_income_levels' => '15',
    ];
}

/* ------------------------------------------------------------------ schema */

function solxai_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done || $pdo->inTransaction()) {
        return;
    }
    $tables = [
        "CREATE TABLE IF NOT EXISTS solxai_mining (
            id INT AUTO_INCREMENT PRIMARY KEY,
            member_id INT NOT NULL,
            package_id INT NOT NULL,
            package_name VARCHAR(100) NOT NULL DEFAULT '',
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            daily_rate DECIMAL(8,2) NOT NULL DEFAULT 0,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            cap_usd DECIMAL(18,2) NOT NULL DEFAULT 0,
            mined_usd DECIMAL(18,2) NOT NULL DEFAULT 0,
            mined_solx DECIMAL(18,2) NOT NULL DEFAULT 0,
            days_paid INT NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_solxai_mining_member (member_id),
            KEY idx_solxai_mining_status (status, end_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS solxai_business (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_key VARCHAR(80) NOT NULL,
            member_id INT NOT NULL,
            sponsor_id INT NULL,
            package_id INT NULL,
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            business_date DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_solxai_business_event (event_key),
            KEY idx_solxai_business_date (business_date),
            KEY idx_solxai_business_sponsor (sponsor_id, business_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS solxai_ranks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sort_order INT NOT NULL DEFAULT 0,
            name VARCHAR(60) NOT NULL,
            min_business DECIMAL(18,2) NOT NULL DEFAULT 0,
            percent DECIMAL(8,2) NOT NULL DEFAULT 0,
            bonus_solx DECIMAL(18,2) NOT NULL DEFAULT 0,
            bonus_sol DECIMAL(18,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS solxai_rank_runs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            month_key CHAR(7) NOT NULL,
            members_paid INT NOT NULL DEFAULT 0,
            total_solx DECIMAL(18,2) NOT NULL DEFAULT 0,
            total_sol DECIMAL(18,2) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_solxai_rank_month (month_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS solxai_rank_rewards (
            id INT AUTO_INCREMENT PRIMARY KEY,
            month_key CHAR(7) NOT NULL,
            member_id INT NOT NULL,
            rank_name VARCHAR(60) NOT NULL,
            business DECIMAL(18,2) NOT NULL DEFAULT 0,
            percent DECIMAL(8,2) NOT NULL DEFAULT 0,
            percent_solx DECIMAL(18,2) NOT NULL DEFAULT 0,
            bonus_solx DECIMAL(18,2) NOT NULL DEFAULT 0,
            bonus_sol DECIMAL(18,2) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_solxai_rank_reward (month_key, member_id),
            KEY idx_solxai_rank_member (member_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS solxai_tours (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            tier1_title VARCHAR(120) NOT NULL DEFAULT '',
            tier1_business DECIMAL(18,2) NOT NULL DEFAULT 0,
            tier2_title VARCHAR(120) NOT NULL DEFAULT '',
            tier2_business DECIMAL(18,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS solxai_tour_rewards (
            id INT AUTO_INCREMENT PRIMARY KEY,
            tour_id INT NOT NULL,
            member_id INT NOT NULL,
            tier TINYINT NOT NULL DEFAULT 1,
            title VARCHAR(120) NOT NULL DEFAULT '',
            business DECIMAL(18,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'qualified',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_solxai_tour_reward (tour_id, member_id),
            KEY idx_solxai_tour_member (member_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }
    $done = true;
}

function solxai_ensure_wallets(PDO $pdo): void
{
    wallet_ensure_schema($pdo);
    $list = wallet_custom_list();
    $have = [];
    $changed = false;
    foreach ($list as $i => $row) {
        $have[$row['key']] = true;
        if ($row['key'] === 'upgrade' && $row['enabled'] === '1') {
            $list[$i]['enabled'] = '0';
            $changed = true;
        }
    }
    if (empty($have[SOLXAI_WALLET])) {
        $list[] = ['key' => SOLXAI_WALLET, 'label' => 'SOLX Wallet', 'desc' => 'Mining, referral, level and rank income in SOLX coins.', 'enabled' => '1', 'tone' => 'orange'];
        $changed = true;
    }
    if (empty($have[SOLXAI_SOL_WALLET])) {
        $list[] = ['key' => SOLXAI_SOL_WALLET, 'label' => 'SOL Wallet', 'desc' => 'SOL coins earned from monthly rank rewards.', 'enabled' => '1', 'tone' => 'purple'];
        $changed = true;
    }
    if ($changed) {
        wallet_custom_list_save($pdo, $list);
    }
}

/* ---------------------------------------------------------------- packages */

/** @return list<int> */
function solxai_package_ids(): array
{
    $ids = json_decode(setting('solxai_package_ids', '[]'), true);
    return is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [];
}

function solxai_packages(PDO $pdo): array
{
    $ids = solxai_package_ids();
    if (!$ids) {
        return [];
    }
    $in = implode(',', $ids);
    return $pdo->query("SELECT * FROM packages WHERE id IN ($in) ORDER BY amount ASC, id ASC")->fetchAll() ?: [];
}

function solxai_save_package(PDO $pdo, int $id, string $name, float $amount, float $rate, string $status = 'active'): int
{
    $amount = round(max(0, $amount), 2);
    $rate = round(max(0, $rate), 2);
    $status = $status === 'inactive' ? 'inactive' : 'active';
    $days = solxai_mining_days();
    $cap = round($amount * solxai_cap_multiple(), 2);
    $desc = solxai_num($rate) . '% daily mining in SOLX (' . solxai_payout_days_label() . ') for ' . $days . ' days'
        . ($cap > 0 ? ' · ' . solxai_num(solxai_cap_multiple()) . 'x cap' : '');

    if ($id > 0) {
        $chk = $pdo->prepare('SELECT id FROM packages WHERE id = ?');
        $chk->execute([$id]);
        if ($chk->fetchColumn()) {
            $pdo->prepare('UPDATE packages SET name=?, amount=?, bv=?, capping=?, daily_roi=?, validity_days=?, description=?, status=? WHERE id=?')
                ->execute([$name, $amount, $amount, $cap, $rate, $days, $desc, $status, $id]);
            return $id;
        }
    }
    $pdo->prepare('INSERT INTO packages (name, amount, bv, capping, daily_roi, validity_days, description, status) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$name, $amount, $amount, $cap, $rate, $days, $desc, $status]);
    return (int) $pdo->lastInsertId();
}

function solxai_sync_engine_flags(PDO $pdo): void
{
    $flags = [
        'yuvan_plan_enabled' => '0',
        'yuvan_defaults_applied' => '1',
        'plan_mode' => 'level',
        'feature_package_enabled' => '1',
        'feature_binary_income' => '0',
        'binary_income_enabled' => '0',
        'feature_matching_income' => '0',
        'feature_referral_income' => '1',
        'feature_level_income' => '1',
        'level_income_enabled' => '1',
        'feature_roi_income' => '1',
        'closing_auto_enabled' => '0',
    ];
    foreach ($flags as $k => $v) {
        feature_save($pdo, $k, $v);
    }
}

function solxai_apply_defaults(PDO $pdo): void
{
    solxai_ensure_schema($pdo);
    solxai_ensure_wallets($pdo);

    foreach (solxai_default_settings() as $k => $v) {
        feature_save($pdo, $k, $v);
    }
    foreach (solxai_default_levels() as $lvl => $pct) {
        feature_save($pdo, 'level_' . $lvl . '_percent', (string) $pct);
    }
    for ($i = 16; $i <= 20; $i++) {
        feature_save($pdo, 'level_' . $i . '_percent', '0');
    }
    solxai_sync_engine_flags($pdo);

    $existing = array_map(static fn ($p) => (int) $p['id'], solxai_packages($pdo));
    if (!$existing) {
        $existing = array_map('intval', $pdo->query('SELECT id FROM packages ORDER BY amount ASC, id ASC')->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }
    $ids = [];
    foreach (solxai_default_packages() as $i => $d) {
        $ids[] = solxai_save_package($pdo, $existing[$i] ?? 0, $d['name'], (float) $d['amount'], (float) $d['rate']);
    }
    feature_save($pdo, 'solxai_package_ids', json_encode($ids));
    $keep = implode(',', $ids);
    $pdo->exec("UPDATE packages SET status = 'inactive' WHERE id NOT IN ($keep)");
    $old = $pdo->query("SELECT id FROM packages WHERE id NOT IN ($keep) AND id NOT IN (SELECT package_id FROM members WHERE package_id IS NOT NULL)")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $del = $pdo->prepare('DELETE FROM packages WHERE id = ?');
    foreach ($old as $oldId) {
        try {
            $del->execute([(int) $oldId]);
        } catch (Throwable $e) {
            // Still referenced elsewhere: leave it inactive.
        }
    }

    $pdo->exec('DELETE FROM solxai_ranks');
    $ins = $pdo->prepare('INSERT INTO solxai_ranks (sort_order, name, min_business, percent, bonus_solx, bonus_sol) VALUES (?,?,?,?,?,?)');
    foreach (solxai_default_ranks() as $i => $r) {
        $ins->execute(array_merge([$i + 1], $r));
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM solxai_tours')->fetchColumn() === 0) {
        $pdo->prepare('INSERT INTO solxai_tours (name, start_date, end_date, tier1_title, tier1_business, tier2_title, tier2_business) VALUES (?,?,?,?,?,?,?)')
            ->execute(['Goa Tour 3N/4D', '2027-01-01', '2027-01-31', 'Goa Tour (3N/4D)', 5000, 'Goa Tour with Spouse (3N/4D)', 10000]);
    }

    feature_save($pdo, 'solxai_defaults_applied', '1');
    clear_setting_cache();
}

/** Members activated before this plan start mining from tomorrow without any upline payout. */
function solxai_adopt_existing_members(PDO $pdo): void
{
    $ids = solxai_package_ids();
    if (!$ids) {
        return;
    }
    $rows = $pdo->query('
        SELECT m.id, m.package_id FROM members m
        LEFT JOIN solxai_mining s ON s.member_id = m.id
        WHERE m.package_id IS NOT NULL AND m.package_id > 0 AND s.id IS NULL
    ')->fetchAll() ?: [];
    $load = $pdo->prepare('SELECT * FROM packages WHERE id = ?');
    foreach ($rows as $row) {
        $pid = (int) $row['package_id'];
        if (!in_array($pid, $ids, true)) {
            $pid = $ids[0];
            $pdo->prepare('UPDATE members SET package_id = ? WHERE id = ?')->execute([$pid, (int) $row['id']]);
        }
        $load->execute([$pid]);
        $pkg = $load->fetch();
        if ($pkg) {
            solxai_start_mining($pdo, (int) $row['id'], $pkg);
        }
    }
}

function solxai_boot(PDO $pdo): void
{
    try {
        if (!solxai_installed()) {
            solxai_apply_defaults($pdo);
            solxai_adopt_existing_members($pdo);
            feature_save($pdo, 'solxai_last_auto_date', date('Y-m-d'));
            return;
        }
        if (solxai_enabled() && setting('solxai_auto_run', '1') === '1'
            && setting('solxai_last_auto_date', '') !== date('Y-m-d')) {
            solxai_run_due($pdo);
        }
    } catch (Throwable $e) {
        error_log('SOLXAI plan: ' . $e->getMessage());
    }
}

/* ------------------------------------------------------------------ income */

function solxai_block_reason(array $m): ?string
{
    $status = (string) ($m['status'] ?? '');
    if ($status === 'blocked') {
        return 'blocked';
    }
    if ($status !== 'active') {
        return 'inactive';
    }
    if (empty($m['package_id'])) {
        return 'not_activated';
    }
    return null;
}

/** Credit SOLX income and record it in commissions. Returns the commission id. */
function solxai_pay(PDO $pdo, int $memberId, ?int $fromId, string $type, float $solx, string $desc, string $refType = 'commission', ?int $adminId = null): int
{
    $solx = round($solx, 2);
    if ($solx <= 0) {
        return 0;
    }
    $desc = mb_substr($desc, 0, 255);
    $pdo->prepare("INSERT INTO commissions (member_id, from_member_id, type, amount, description, status) VALUES (?,?,?,?,?,'paid')")
        ->execute([$memberId, $fromId, $type, $solx, $desc]);
    $cid = (int) $pdo->lastInsertId();
    $res = wallet_credit($pdo, $memberId, SOLXAI_WALLET, $solx, $refType, $cid ?: null, $desc, $adminId);
    if (!$res['ok']) {
        throw new RuntimeException($res['error'] ?: 'Could not credit SOLX.');
    }
    $pdo->prepare('UPDATE members SET total_earnings = total_earnings + ? WHERE id = ?')->execute([$solx, $memberId]);
    return $cid;
}

function solxai_lapse(PDO $pdo, int $memberId, int $fromId, string $type, float $solx, string $reason, string $desc): void
{
    try {
        $pdo->prepare('INSERT INTO lapsed_income (member_id, from_member_id, type, amount, reason, description) VALUES (?,?,?,?,?,?)')
            ->execute([$memberId, $fromId, $type, $solx, $reason, mb_substr($desc, 0, 255)]);
    } catch (Throwable $e) {
        // income is still withheld
    }
}

function solxai_start_mining(PDO $pdo, int $memberId, array $pkg): bool
{
    $amount = round((float) $pkg['amount'], 2);
    $today = date('Y-m-d');
    $start = date('Y-m-d', strtotime($today . ' +1 day'));
    $end = date('Y-m-d', strtotime($today . ' +' . solxai_mining_days() . ' days'));
    $stmt = $pdo->prepare('INSERT IGNORE INTO solxai_mining (member_id, package_id, package_name, amount, daily_rate, start_date, end_date, cap_usd) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute([$memberId, (int) $pkg['id'], (string) $pkg['name'], $amount, (float) ($pkg['daily_roi'] ?? 0), $start, $end, round($amount * solxai_cap_multiple(), 2)]);
    return $stmt->rowCount() > 0;
}

/** Record business and pay direct referral + level income on it, once per event. */
function solxai_distribute(PDO $pdo, int $memberId, int $packageId, float $amount, string $eventKey): void
{
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return;
    }
    $load = $pdo->prepare('SELECT id, member_id, sponsor_id, status, package_id FROM members WHERE id = ? LIMIT 1');
    $load->execute([$memberId]);
    $me = $load->fetch();
    if (!$me) {
        return;
    }
    $sponsorId = (int) ($me['sponsor_id'] ?? 0);
    $code = (string) $me['member_id'];

    $ins = $pdo->prepare('INSERT IGNORE INTO solxai_business (event_key, member_id, sponsor_id, package_id, amount, business_date) VALUES (?,?,?,?,?,?)');
    $ins->execute([$eventKey, $memberId, $sponsorId ?: null, $packageId, $amount, date('Y-m-d')]);
    if ($ins->rowCount() < 1 || !solxai_enabled()) {
        return;
    }

    $payRef = feature_enabled('feature_referral_income');
    $payLvl = feature_enabled('feature_level_income') && setting('level_income_enabled', '1') === '1';
    $levels = solxai_level_count();
    $seen = [$memberId => true];

    for ($level = 1; $level <= $levels && $sponsorId > 0 && empty($seen[$sponsorId]); $level++) {
        $seen[$sponsorId] = true;
        $load->execute([$sponsorId]);
        $up = $load->fetch();
        if (!$up) {
            break;
        }
        $reason = solxai_block_reason($up);

        if ($level === 1 && $payRef) {
            $pct = (float) setting('referral_commission_percent', '10');
            $usd = round($amount * $pct / 100, 2);
            $coin = solxai_to_coin($usd);
            if ($coin > 0) {
                $desc = 'Direct referral ' . solxai_num($pct) . '% from ' . $code . ' ($' . number_format($usd, 2) . ')';
                $reason === null
                    ? solxai_pay($pdo, $sponsorId, $memberId, 'referral', $coin, $desc, 'solxai_referral')
                    : solxai_lapse($pdo, $sponsorId, $memberId, 'referral', $coin, $reason, $desc . ' lapsed');
            }
        }

        if ($payLvl && solxai_level_payable($level)) {
            $pct = solxai_level_percent($level);
            $usd = round($amount * $pct / 100, 2);
            $coin = solxai_to_coin($usd);
            if ($coin > 0) {
                $desc = 'L' . $level . ' level income ' . solxai_num($pct) . '% from ' . $code . ' ($' . number_format($usd, 2) . ')';
                $reason === null
                    ? solxai_pay($pdo, $sponsorId, $memberId, 'level', $coin, $desc, 'solxai_level')
                    : solxai_lapse($pdo, $sponsorId, $memberId, 'level', $coin, $reason, $desc . ' lapsed');
            }
        }

        $sponsorId = (int) ($up['sponsor_id'] ?? 0);
    }
}

function solxai_tx(PDO $pdo, callable $fn)
{
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $out = $fn();
        $pdo->commit();
        return $out;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function solxai_on_activation(PDO $pdo, array $user, array $pkg): void
{
    $uid = (int) ($user['id'] ?? 0);
    if ($uid <= 0 || empty($pkg['id'])) {
        return;
    }
    solxai_tx($pdo, static function () use ($pdo, $uid, $pkg) {
        if (!solxai_start_mining($pdo, $uid, $pkg)) {
            return;
        }
        solxai_distribute($pdo, $uid, (int) $pkg['id'], (float) $pkg['amount'], 'activate:' . $uid);
    });
}

/** Upgrade keeps the running mining window and pays upline income on the difference. */
function solxai_on_upgrade(PDO $pdo, array $user, array $oldPkg, array $newPkg, string $eventKey): void
{
    $uid = (int) ($user['id'] ?? 0);
    $diff = round((float) $newPkg['amount'] - (float) $oldPkg['amount'], 2);
    if ($uid <= 0 || $diff <= 0) {
        return;
    }
    solxai_tx($pdo, static function () use ($pdo, $uid, $newPkg, $diff, $eventKey) {
        $amount = round((float) $newPkg['amount'], 2);
        $pdo->prepare('UPDATE solxai_mining SET package_id=?, package_name=?, amount=?, daily_rate=?, cap_usd=? WHERE member_id=?')
            ->execute([(int) $newPkg['id'], (string) $newPkg['name'], $amount, (float) ($newPkg['daily_roi'] ?? 0), round($amount * solxai_cap_multiple(), 2), $uid]);
        $pdo->prepare("UPDATE solxai_mining SET status='active' WHERE member_id=? AND status='capped' AND mined_usd < cap_usd AND end_date >= ?")
            ->execute([$uid, date('Y-m-d')]);
        solxai_distribute($pdo, $uid, (int) $newPkg['id'], $diff, $eventKey);
    });
}

/* ------------------------------------------------------------------ mining */

function solxai_mining_rows(PDO $pdo, string $date): array
{
    if (!solxai_enabled() || !solxai_is_payout_day($date)) {
        return [];
    }
    $stmt = $pdo->prepare("
        SELECT s.*, m.member_id AS mid, m.full_name
        FROM solxai_mining s
        JOIN members m ON m.id = s.member_id
        LEFT JOIN roi_payouts r ON r.member_id = s.member_id AND r.roi_date = ?
        WHERE s.status = 'active' AND m.status = 'active' AND s.daily_rate > 0
          AND s.start_date <= ? AND s.end_date >= ? AND r.id IS NULL
        ORDER BY s.member_id
    ");
    $stmt->execute([$date, $date, $date]);
    $out = [];
    foreach ($stmt->fetchAll() ?: [] as $s) {
        $base = (float) $s['amount'];
        $rate = (float) $s['daily_rate'];
        $usd = round($base * $rate / 100, 2);
        $cap = (float) $s['cap_usd'];
        if ($cap > 0) {
            $usd = min($usd, round($cap - (float) $s['mined_usd'], 2));
        }
        $coin = solxai_to_coin($usd);
        if ($usd <= 0 || $coin <= 0) {
            continue;
        }
        $out[] = [
            'mining_id' => (int) $s['id'],
            'member_id' => (int) $s['member_id'],
            'mid' => (string) $s['mid'],
            'full_name' => (string) $s['full_name'],
            'package_id' => (int) $s['package_id'],
            'package_name' => (string) $s['package_name'],
            'package_amount' => $base,
            'rate_percent' => $rate,
            'usd' => $usd,
            'amount' => $coin,
        ];
    }
    return $out;
}

function solxai_run_mining(PDO $pdo, int $adminId, bool $commit, string $date): array
{
    $res = ['ok' => false, 'message' => '', 'roi_date' => $date, 'members' => 0, 'total' => 0.0, 'rows' => [], 'already' => false];
    if (!solxai_enabled() || !feature_enabled('feature_roi_income', true)) {
        $res['message'] = 'Mining income is paused.';
        return $res;
    }
    $chk = $pdo->prepare('SELECT id FROM roi_runs WHERE roi_date = ? LIMIT 1');
    $chk->execute([$date]);
    if ($chk->fetchColumn()) {
        $res['ok'] = !$commit;
        $res['already'] = true;
        $res['message'] = 'Mining income already paid for ' . $date . '.';
        return $res;
    }
    if (!solxai_is_payout_day($date)) {
        $res['ok'] = !$commit;
        $res['message'] = 'No mining income on ' . date('l', strtotime($date)) . '. Payout days: ' . solxai_payout_days_label() . '.';
        return $res;
    }
    if ($commit && $date > date('Y-m-d')) {
        $res['message'] = 'Mining income cannot be paid for a future date.';
        return $res;
    }

    if (!$commit) {
        $rows = solxai_mining_rows($pdo, $date);
        $total = round(array_sum(array_column($rows, 'amount')), 2);
        return array_merge($res, ['ok' => true, 'rows' => $rows, 'members' => count($rows), 'total' => $total,
            'message' => count($rows) . ' member(s) eligible · ' . solxai_coin_text($total)]);
    }

    try {
        return solxai_tx($pdo, static function () use ($pdo, $adminId, $date, $res) {
            $pdo->prepare('INSERT INTO roi_runs (roi_date, members_paid, total_amount, admin_id, note) VALUES (?,0,0,?,?)')
                ->execute([$date, $adminId ?: null, 'SOLXAI mining']);
            $runId = (int) $pdo->lastInsertId();
            $rows = solxai_mining_rows($pdo, $date);
            $pay = $pdo->prepare('INSERT INTO roi_payouts (member_id, package_id, roi_date, amount, rate_percent, commission_id) VALUES (?,?,?,?,?,?)');
            $upd = $pdo->prepare("UPDATE solxai_mining SET mined_usd = mined_usd + ?, mined_solx = mined_solx + ?, days_paid = days_paid + 1 WHERE id = ?");
            $total = 0.0;
            foreach ($rows as $r) {
                $desc = 'Mining ' . solxai_num($r['rate_percent']) . '% · ' . $date . ' ($' . number_format($r['usd'], 2) . ')';
                $cid = solxai_pay($pdo, $r['member_id'], null, 'roi', $r['amount'], $desc, 'solxai_mining', $adminId ?: null);
                $pay->execute([$r['member_id'], $r['package_id'], $date, $r['amount'], $r['rate_percent'], $cid ?: null]);
                $upd->execute([$r['usd'], $r['amount'], $r['mining_id']]);
                $total += $r['amount'];
            }
            $pdo->exec("UPDATE solxai_mining SET status='capped' WHERE status='active' AND cap_usd > 0 AND mined_usd >= cap_usd");
            $total = round($total, 2);
            $pdo->prepare('UPDATE roi_runs SET members_paid=?, total_amount=? WHERE id=?')->execute([count($rows), $total, $runId]);
            return array_merge($res, ['ok' => true, 'rows' => $rows, 'members' => count($rows), 'total' => $total,
                'message' => 'Mining income paid for ' . $date . ': ' . count($rows) . ' member(s), ' . solxai_coin_text($total)]);
        });
    } catch (Throwable $e) {
        error_log('SOLXAI mining: ' . $e->getMessage());
        $res['message'] = 'Mining payout failed. Please try again.';
        return $res;
    }
}

function solxai_member_mining(PDO $pdo, int $memberId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM solxai_mining WHERE member_id = ? LIMIT 1');
    $stmt->execute([$memberId]);
    return $stmt->fetch() ?: null;
}

/* -------------------------------------------------------------------- rank */

function solxai_ranks(PDO $pdo, bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM solxai_ranks' . ($activeOnly ? " WHERE status = 'active'" : '') . ' ORDER BY min_business ASC, sort_order ASC';
    return $pdo->query($sql)->fetchAll() ?: [];
}

function solxai_rank_for(array $ranks, float $business): ?array
{
    $hit = null;
    foreach ($ranks as $r) {
        if ((float) $r['min_business'] > 0 && $business + 0.00001 >= (float) $r['min_business']) {
            $hit = $r;
        }
    }
    return $hit;
}

/** @return array<int,float> team business per member for a month (own package excluded). */
function solxai_team_business(PDO $pdo, string $month): array
{
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $stmt = $pdo->prepare('SELECT member_id, SUM(amount) AS total FROM solxai_business WHERE business_date BETWEEN ? AND ? GROUP BY member_id');
    $stmt->execute([$from, $to]);
    $rows = $stmt->fetchAll() ?: [];
    if (!$rows) {
        return [];
    }
    $parent = [];
    foreach ($pdo->query('SELECT id, sponsor_id FROM members')->fetchAll(PDO::FETCH_NUM) as [$id, $sp]) {
        $parent[(int) $id] = (int) $sp;
    }
    $team = [];
    foreach ($rows as $row) {
        $id = (int) $row['member_id'];
        $amt = (float) $row['total'];
        $seen = [$id => true];
        $up = $parent[$id] ?? 0;
        while ($up > 0 && empty($seen[$up])) {
            $seen[$up] = true;
            $team[$up] = ($team[$up] ?? 0) + $amt;
            $up = $parent[$up] ?? 0;
        }
    }
    return $team;
}

function solxai_close_rank_month(PDO $pdo, string $month): array
{
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        return ['ok' => false, 'message' => 'Invalid month.'];
    }
    if (!solxai_enabled() || setting('solxai_rank_enabled', '1') !== '1') {
        return ['ok' => false, 'message' => 'Rank rewards are paused.'];
    }
    if ($month >= date('Y-m')) {
        return ['ok' => false, 'message' => 'Rank rewards can be closed only after the month ends.'];
    }
    $chk = $pdo->prepare('SELECT id FROM solxai_rank_runs WHERE month_key = ?');
    $chk->execute([$month]);
    if ($chk->fetchColumn()) {
        return ['ok' => false, 'message' => 'Rank rewards for ' . $month . ' are already closed.'];
    }

    try {
        return solxai_tx($pdo, static function () use ($pdo, $month) {
            $pdo->prepare('INSERT INTO solxai_rank_runs (month_key) VALUES (?)')->execute([$month]);
            $ranks = solxai_ranks($pdo, true);
            $label = date('M Y', strtotime($month . '-01'));
            $load = $pdo->prepare('SELECT status, package_id FROM members WHERE id = ?');
            $ins = $pdo->prepare('INSERT INTO solxai_rank_rewards (month_key, member_id, rank_name, business, percent, percent_solx, bonus_solx, bonus_sol) VALUES (?,?,?,?,?,?,?,?)');
            $count = 0;
            $sumSolx = 0.0;
            $sumSol = 0.0;
            foreach (solxai_team_business($pdo, $month) as $mid => $biz) {
                $biz = round($biz, 2);
                $rank = solxai_rank_for($ranks, $biz);
                if (!$rank) {
                    continue;
                }
                $load->execute([$mid]);
                $m = $load->fetch();
                if (!$m || solxai_block_reason($m) !== null) {
                    continue;
                }
                $pct = (float) $rank['percent'];
                $usd = round($biz * $pct / 100, 2);
                $pctCoin = solxai_to_coin($usd);
                $bonus = round((float) $rank['bonus_solx'], 2);
                $sol = round((float) $rank['bonus_sol'], 2);
                $name = (string) $rank['name'];
                $ins->execute([$month, $mid, $name, $biz, $pct, $pctCoin, $bonus, $sol]);
                $rid = (int) $pdo->lastInsertId();
                solxai_pay($pdo, $mid, null, 'other', $pctCoin, $name . ' rank ' . solxai_num($pct) . '% on $' . number_format($biz, 2) . ' team business · ' . $label, 'solxai_rank');
                solxai_pay($pdo, $mid, null, 'other', $bonus, $name . ' rank bonus · ' . $label, 'solxai_rank');
                if ($sol > 0) {
                    $r = wallet_credit($pdo, $mid, SOLXAI_SOL_WALLET, $sol, 'solxai_rank', $rid, $name . ' rank SOL reward · ' . $label);
                    if (!$r['ok']) {
                        throw new RuntimeException($r['error'] ?: 'Could not credit SOL.');
                    }
                }
                $count++;
                $sumSolx += $pctCoin + $bonus;
                $sumSol += $sol;
            }
            $pdo->prepare('UPDATE solxai_rank_runs SET members_paid=?, total_solx=?, total_sol=? WHERE month_key=?')
                ->execute([$count, round($sumSolx, 2), round($sumSol, 2), $month]);
            return ['ok' => true, 'message' => 'Rank rewards for ' . $label . ': ' . $count . ' member(s), '
                . solxai_coin_text($sumSolx) . ' and ' . solxai_coin_text($sumSol, 'SOL') . '.'];
        });
    } catch (Throwable $e) {
        error_log('SOLXAI rank: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Rank closing failed.'];
    }
}

/** @return list<string> finished months with business that are not closed yet. */
function solxai_pending_rank_months(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT DISTINCT DATE_FORMAT(business_date, '%Y-%m') AS mk FROM solxai_business WHERE business_date < ? ORDER BY mk");
    $stmt->execute([date('Y-m-01')]);
    $months = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    if (!$months) {
        return [];
    }
    $closed = $pdo->query('SELECT month_key FROM solxai_rank_runs')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    return array_values(array_diff($months, $closed));
}

/* -------------------------------------------------------------------- tour */

function solxai_tours(PDO $pdo, bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM solxai_tours' . ($activeOnly ? " WHERE status = 'active'" : '') . ' ORDER BY start_date DESC, id DESC';
    return $pdo->query($sql)->fetchAll() ?: [];
}

/** @return array{0:int,1:string} */
function solxai_tour_tier(array $tour, float $business): array
{
    $t2 = (float) $tour['tier2_business'];
    $t1 = (float) $tour['tier1_business'];
    if ($t2 > 0 && trim((string) $tour['tier2_title']) !== '' && $business + 0.00001 >= $t2) {
        return [2, (string) $tour['tier2_title']];
    }
    if ($t1 > 0 && $business + 0.00001 >= $t1) {
        return [1, (string) $tour['tier1_title']];
    }
    return [0, ''];
}

function solxai_direct_business(PDO $pdo, int $memberId, string $from, string $to): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM solxai_business WHERE sponsor_id = ? AND business_date BETWEEN ? AND ?');
    $stmt->execute([$memberId, $from, $to]);
    return round((float) $stmt->fetchColumn(), 2);
}

function solxai_sync_tours(PDO $pdo): int
{
    $total = 0;
    $biz = $pdo->prepare("
        SELECT b.sponsor_id, SUM(b.amount) AS total
        FROM solxai_business b
        JOIN members m ON m.id = b.sponsor_id
        WHERE b.business_date BETWEEN ? AND ? AND m.status = 'active' AND m.package_id IS NOT NULL
        GROUP BY b.sponsor_id
    ");
    $up = $pdo->prepare("
        INSERT INTO solxai_tour_rewards (tour_id, member_id, tier, title, business) VALUES (?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            tier = IF(status = 'delivered', tier, VALUES(tier)),
            title = IF(status = 'delivered', title, VALUES(title)),
            business = VALUES(business)
    ");
    foreach (solxai_tours($pdo, true) as $tour) {
        if ($tour['start_date'] > date('Y-m-d')) {
            continue;
        }
        $biz->execute([$tour['start_date'], $tour['end_date']]);
        foreach ($biz->fetchAll() ?: [] as $row) {
            $amount = round((float) $row['total'], 2);
            [$tier, $title] = solxai_tour_tier($tour, $amount);
            if ($tier > 0) {
                $up->execute([(int) $tour['id'], (int) $row['sponsor_id'], $tier, $title, $amount]);
                $total++;
            }
        }
    }
    return $total;
}

/* --------------------------------------------------------------- scheduler */

function solxai_run_due(PDO $pdo): array
{
    $locked = (int) $pdo->query("SELECT GET_LOCK('solxai_auto_run', 0)")->fetchColumn() === 1;
    if (!$locked) {
        return ['ok' => true, 'message' => 'SOLXAI run already in progress.'];
    }
    try {
        crypto_ensure_schema($pdo);
        solxai_ensure_schema($pdo);
        solxai_ensure_wallets($pdo);
        $today = date('Y-m-d');
        $last = setting('solxai_last_auto_date', '');
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $last) ? date('Y-m-d', strtotime($last . ' +1 day')) : $today;
        $floor = date('Y-m-d', strtotime($today . ' -62 days'));
        if ($from < $floor) {
            $from = $floor;
        }
        if ($from > $today) {
            $from = $today;
        }
        $msgs = [];
        $ok = true;
        for ($d = $from; $d <= $today; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            if (!solxai_is_payout_day($d)) {
                continue;
            }
            $r = solxai_run_mining($pdo, 0, true, $d);
            if (!$r['ok'] && empty($r['already'])) {
                $ok = false;
                $msgs[] = $r['message'];
                break;
            }
            if ($r['ok']) {
                $msgs[] = $r['message'];
            }
        }
        $pdo->prepare("UPDATE solxai_mining SET status='completed' WHERE status='active' AND end_date < ?")->execute([$today]);

        if (setting('solxai_rank_enabled', '1') === '1') {
            foreach (solxai_pending_rank_months($pdo) as $month) {
                $r = solxai_close_rank_month($pdo, $month);
                $msgs[] = $r['message'];
                $ok = $ok && $r['ok'];
            }
        }
        solxai_sync_tours($pdo);

        $msg = $msgs ? implode(' ', $msgs) : 'Nothing new to pay.';
        feature_save($pdo, 'solxai_last_auto_date', $today);
        feature_save($pdo, 'solxai_last_auto_message', mb_substr($msg, 0, 500));
        return ['ok' => $ok, 'message' => $msg];
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('solxai_auto_run')");
    }
}

/* -------------------------------------------------------------- conversion */

function solxai_convert(PDO $pdo, int $memberId, float $solx): array
{
    $solx = round($solx, 2);
    if (!solxai_enabled() || setting('solxai_convert_enabled', '1') !== '1' || !wallet_enabled('income')) {
        return ['ok' => false, 'message' => 'SOLX conversion is not available.'];
    }
    $usd = solxai_to_usd($solx);
    if ($solx <= 0 || $usd <= 0) {
        return ['ok' => false, 'message' => 'Enter a valid SOLX amount.'];
    }
    $note = 'Converted ' . solxai_coin_text($solx) . ' to ' . number_format($usd, 2) . ' USDT @ $' . solxai_num(solxai_price());
    try {
        solxai_tx($pdo, static function () use ($pdo, $memberId, $solx, $usd, $note) {
            wallet_lock_members($pdo, [$memberId]);
            $d = wallet_debit($pdo, $memberId, SOLXAI_WALLET, $solx, 'solxai_convert', null, $note);
            if (!$d['ok']) {
                throw new RuntimeException($d['error'] ?: 'Conversion failed.');
            }
            $c = wallet_credit($pdo, $memberId, 'income', $usd, 'solxai_convert', null, $note, null, false);
            if (!$c['ok']) {
                throw new RuntimeException($c['error'] ?: 'Conversion failed.');
            }
        });
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'Conversion failed.'];
    }
    return ['ok' => true, 'message' => $note . ' into ' . wallet_label('income') . '.'];
}
