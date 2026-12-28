<?php
/**
 * Yuvan Crypto binary upgrade plan.
 * Values live in yuvan_packages + settings so Super Admin can change them.
 */

require_once __DIR__ . '/wallet.php';
require_once __DIR__ . '/closing.php';

function yuvan_enabled(): bool
{
    return setting('yuvan_plan_enabled', '0') === '1';
}

function yuvan_normalize_match_ratio(?string $ratio): string
{
    return strtolower(trim((string) $ratio)) === '2:1' ? '2:1' : '1:1';
}

/** @return array<string,string> */
function yuvan_match_ratio_options(): array
{
    return [
        '2:1' => '2:1 or 1:2',
        '1:1' => '1:1',
    ];
}

function yuvan_match_ratio_label(string $ratio): string
{
    return yuvan_normalize_match_ratio($ratio) === '2:1' ? '2:1 or 1:2' : '1:1';
}

function yuvan_first_pair_ratio(): string
{
    return yuvan_normalize_match_ratio(setting('yuvan_first_pair_ratio', '2:1'));
}

function yuvan_later_pair_ratio(): string
{
    return yuvan_normalize_match_ratio(setting('yuvan_later_pair_ratio', '1:1'));
}

function yuvan_after_pair_ratio(): string
{
    return yuvan_normalize_match_ratio(setting('yuvan_after_pair_ratio', '1:1'));
}

function yuvan_ratio_for_matched_pairs(int $pairsMatched, int $upgradePairs): string
{
    $upgradePairs = max(1, $upgradePairs);
    if ($pairsMatched <= 0) {
        return yuvan_first_pair_ratio();
    }
    if ($pairsMatched >= $upgradePairs) {
        return yuvan_after_pair_ratio();
    }
    return yuvan_later_pair_ratio();
}

function yuvan_close_on_request_enabled(): bool
{
    return setting('yuvan_close_on_request', '1') === '1';
}

function yuvan_ensure_plan_settings(PDO $pdo): void
{
    $defaults = [
        'yuvan_first_pair_ratio' => '2:1',
        'yuvan_later_pair_ratio' => '1:1',
        'yuvan_after_pair_ratio' => '1:1',
        'yuvan_close_on_request' => '1',
    ];
    foreach ($defaults as $key => $value) {
        if (setting($key, '') === '') {
            feature_save($pdo, $key, $value);
        }
    }
}

function yuvan_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS yuvan_packages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            package_id INT NOT NULL,
            sort_order INT NOT NULL DEFAULT 1,
            name VARCHAR(80) NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            pair_income DECIMAL(12,2) NOT NULL DEFAULT 0,
            first_wallet DECIMAL(12,2) NOT NULL DEFAULT 0,
            first_upgrade DECIMAL(12,2) NOT NULL DEFAULT 0,
            after_wallet DECIMAL(12,2) NOT NULL DEFAULT 0,
            after_upgrade DECIMAL(12,2) NOT NULL DEFAULT 0,
            daily_cap DECIMAL(12,2) NOT NULL DEFAULT 0,
            upgrade_pairs INT NOT NULL DEFAULT 6,
            always_after_split TINYINT(1) NOT NULL DEFAULT 0,
            comm_l1 DECIMAL(12,2) NOT NULL DEFAULT 0,
            comm_l2 DECIMAL(12,2) NOT NULL DEFAULT 0,
            comm_l3 DECIMAL(12,2) NOT NULL DEFAULT 0,
            comm_l4 DECIMAL(12,2) NOT NULL DEFAULT 0,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            UNIQUE KEY uq_yuvan_pkg (package_id),
            KEY idx_yuvan_sort (sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS yuvan_member_packages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            member_id INT NOT NULL,
            yuvan_package_id INT NOT NULL,
            pairs_matched INT NOT NULL DEFAULT 0,
            sponsor_paid TINYINT(1) NOT NULL DEFAULT 0,
            sponsor_cycles_paid INT NOT NULL DEFAULT 0,
            activated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_ymp_member_pkg (member_id, yuvan_package_id),
            KEY idx_ymp_member (member_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS yuvan_cutoff_pairs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            member_id INT NOT NULL,
            yuvan_package_id INT NOT NULL,
            cutoff_slot VARCHAR(20) NOT NULL,
            pairs INT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_ycp (member_id, yuvan_package_id, cutoff_slot),
            KEY idx_ycp_slot (cutoff_slot)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS yuvan_package_bv (
            member_id INT NOT NULL,
            yuvan_package_id INT NOT NULL,
            left_bv DECIMAL(12,2) NOT NULL DEFAULT 0,
            right_bv DECIMAL(12,2) NOT NULL DEFAULT 0,
            PRIMARY KEY (member_id, yuvan_package_id),
            KEY idx_ypb_pkg (yuvan_package_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS yuvan_package_bv_credits (
            from_member_id INT NOT NULL,
            yuvan_package_id INT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (from_member_id, yuvan_package_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    try {
        $col = $pdo->query("SHOW COLUMNS FROM yuvan_member_packages LIKE 'sponsor_paid'")->fetch();
        if (!$col) {
            $pdo->exec('ALTER TABLE yuvan_member_packages ADD COLUMN sponsor_paid TINYINT(1) NOT NULL DEFAULT 0 AFTER pairs_matched');
        }
        $cycleCol = $pdo->query("SHOW COLUMNS FROM yuvan_member_packages LIKE 'sponsor_cycles_paid'")->fetch();
        if (!$cycleCol) {
            $pdo->exec('ALTER TABLE yuvan_member_packages ADD COLUMN sponsor_cycles_paid INT NOT NULL DEFAULT 0 AFTER sponsor_paid');
            $pdo->exec('UPDATE yuvan_member_packages SET sponsor_cycles_paid = 1 WHERE sponsor_paid = 1 AND sponsor_cycles_paid = 0');
        }
        foreach (['left_used', 'right_used'] as $usedCol) {
            $usedChk = $pdo->query("SHOW COLUMNS FROM yuvan_member_packages LIKE " . $pdo->quote($usedCol))->fetch();
            if (!$usedChk) {
                $pdo->exec("ALTER TABLE yuvan_member_packages ADD COLUMN {$usedCol} INT NOT NULL DEFAULT 0");
            }
        }
    } catch (Throwable $e) {
        // table may not be ready during install
    }

    $done = true;
}

/** @return list<array<string,mixed>> */
function yuvan_default_packages(): array
{
    return [
        ['sort' => 1, 'name' => 'Starter', 'amount' => 7.50, 'pair' => 5, 'fw' => 2.50, 'fu' => 2.50, 'aw' => 3.75, 'au' => 1.25, 'cap' => 20, 'after' => 0, 'l1' => 5, 'l2' => 0, 'l3' => 0, 'l4' => 0],
        ['sort' => 2, 'name' => 'Basic', 'amount' => 15.00, 'pair' => 10, 'fw' => 5, 'fu' => 5, 'aw' => 7.50, 'au' => 2.50, 'cap' => 40, 'after' => 0, 'l1' => 10, 'l2' => 0, 'l3' => 0, 'l4' => 0],
        ['sort' => 3, 'name' => 'Silver', 'amount' => 30.00, 'pair' => 20, 'fw' => 10, 'fu' => 10, 'aw' => 15, 'au' => 5, 'cap' => 80, 'after' => 0, 'l1' => 10, 'l2' => 10, 'l3' => 0, 'l4' => 0],
        ['sort' => 4, 'name' => 'Emerald', 'amount' => 60.00, 'pair' => 40, 'fw' => 20, 'fu' => 20, 'aw' => 30, 'au' => 10, 'cap' => 160, 'after' => 0, 'l1' => 20, 'l2' => 20, 'l3' => 0, 'l4' => 0],
        ['sort' => 5, 'name' => 'Gold', 'amount' => 120.00, 'pair' => 80, 'fw' => 40, 'fu' => 40, 'aw' => 60, 'au' => 20, 'cap' => 320, 'after' => 0, 'l1' => 20, 'l2' => 20, 'l3' => 20, 'l4' => 20],
        ['sort' => 6, 'name' => 'Diamond', 'amount' => 240.00, 'pair' => 160, 'fw' => 120, 'fu' => 40, 'aw' => 120, 'au' => 40, 'cap' => 640, 'after' => 1, 'l1' => 40, 'l2' => 40, 'l3' => 40, 'l4' => 40],
    ];
}

function yuvan_ensure_upgrade_wallet(PDO $pdo): void
{
    wallet_ensure_schema($pdo);
    $list = wallet_custom_list();
    foreach ($list as $row) {
        if (($row['key'] ?? '') === 'upgrade') {
            return;
        }
    }
    wallet_custom_add($pdo, 'upgrade', 'Upgrade Wallet', 'Reserved for auto package upgrade. Not withdrawable.', 'orange');
}

/** @return list<array<string,mixed>> */
function yuvan_packages(PDO $pdo, bool $activeOnly = true): array
{
    yuvan_ensure_schema($pdo);
    $sql = 'SELECT * FROM yuvan_packages';
    if ($activeOnly) {
        $sql .= " WHERE status = 'active'";
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';
    return $pdo->query($sql)->fetchAll() ?: [];
}

function yuvan_package_by_id(PDO $pdo, int $id): ?array
{
    yuvan_ensure_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM yuvan_packages WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function yuvan_starter(PDO $pdo): ?array
{
    $all = yuvan_packages($pdo, true);
    return $all[0] ?? null;
}

function yuvan_next_package(PDO $pdo, int $sortOrder): ?array
{
    foreach (yuvan_packages($pdo, true) as $pkg) {
        if ((int) $pkg['sort_order'] > $sortOrder) {
            return $pkg;
        }
    }
    return null;
}

function yuvan_sync_core_package(PDO $pdo, array $yp): int
{
    $packageId = (int) ($yp['package_id'] ?? 0);
    $name = (string) $yp['name'];
    $amount = (float) $yp['amount'];
    $cap = (float) $yp['daily_cap'];
    $status = (($yp['status'] ?? 'active') === 'inactive') ? 'inactive' : 'active';
    $desc = $name . ' package · pair ' . number_format((float) $yp['pair_income'], 2) . ' USDT';

    if ($packageId > 0) {
        $chk = $pdo->prepare('SELECT id FROM packages WHERE id = ? LIMIT 1');
        $chk->execute([$packageId]);
        if ($chk->fetch()) {
            $pdo->prepare('UPDATE packages SET name=?, amount=?, bv=1, capping=?, description=?, status=? WHERE id=?')
                ->execute([$name, $amount, $cap, $desc, $status, $packageId]);
            return $packageId;
        }
    }

    $pdo->prepare('INSERT INTO packages (name, amount, bv, capping, daily_roi, validity_days, description, status) VALUES (?,?,?,?,0,0,?,?)')
        ->execute([$name, $amount, 1, $cap, $desc, $status]);
    return (int) $pdo->lastInsertId();
}

function yuvan_apply_defaults(PDO $pdo, bool $forcePackages = false): void
{
    yuvan_ensure_schema($pdo);
    yuvan_ensure_upgrade_wallet($pdo);

    $existing = (int) $pdo->query('SELECT COUNT(*) FROM yuvan_packages')->fetchColumn();
    if ($existing === 0 || $forcePackages) {
        if ($forcePackages) {
            $pdo->exec('DELETE FROM yuvan_packages');
        }

        $core = $pdo->query('SELECT id FROM packages ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $ins = $pdo->prepare("
            INSERT INTO yuvan_packages
                (package_id, sort_order, name, amount, pair_income, first_wallet, first_upgrade,
                 after_wallet, after_upgrade, daily_cap, upgrade_pairs, always_after_split,
                 comm_l1, comm_l2, comm_l3, comm_l4, status)
            VALUES (?,?,?,?,?,?,?,?,?,?,6,?,?,?,?,?,'active')
        ");

        foreach (yuvan_default_packages() as $i => $d) {
            $packageId = isset($core[$i]) ? (int) $core[$i] : 0;
            $row = [
                'package_id' => $packageId,
                'name' => $d['name'],
                'amount' => $d['amount'],
                'daily_cap' => $d['cap'],
                'pair_income' => $d['pair'],
                'status' => 'active',
            ];
            $packageId = yuvan_sync_core_package($pdo, $row);
            $ins->execute([
                $packageId, $d['sort'], $d['name'], $d['amount'], $d['pair'],
                $d['fw'], $d['fu'], $d['aw'], $d['au'], $d['cap'], $d['after'],
                $d['l1'], $d['l2'], $d['l3'], $d['l4'],
            ]);
        }

        $keepIds = $pdo->query('SELECT package_id FROM yuvan_packages')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if ($keepIds) {
            $in = implode(',', array_map('intval', $keepIds));
            $pdo->exec("UPDATE packages SET status = 'inactive' WHERE id NOT IN ($in)");
        }
    }

    $settings = [
        'yuvan_plan_enabled' => '1',
        'feature_package_enabled' => '1',
        'yuvan_require_direct_lr' => '1',
        'yuvan_pair_cap_cutoff' => '1',
        'yuvan_upgrade_pairs' => '6',
        'yuvan_first_pair_ratio' => '2:1',
        'yuvan_later_pair_ratio' => '1:1',
        'yuvan_after_pair_ratio' => '1:1',
        'yuvan_close_on_request' => '1',
        'yuvan_c1_start' => '00:01',
        'yuvan_c1_end' => '06:00',
        'yuvan_c2_start' => '06:00',
        'yuvan_c2_end' => '12:00',
        'yuvan_c3_start' => '12:01',
        'yuvan_c3_end' => '18:00',
        'yuvan_c4_start' => '18:01',
        'yuvan_c4_end' => '00:00',
        'yuvan_wd_above_min' => '0',
        'plan_mode' => 'binary',
        'feature_binary_income' => '1',
        'binary_income_enabled' => '1',
        'feature_level_income' => '1',
        'level_income_enabled' => '1',
        'feature_referral_income' => '0',
        'feature_matching_income' => '0',
        'feature_roi_income' => '0',
        'binary_pair_bv' => '1',
        'binary_matching_ratio' => '1:1',
        'binary_flush_pairs' => '0',
        'daily_closing_admin_charge' => '0',
        'processing_fee_percent' => '0',
        'tds_deduction_percent' => '0',
        'min_withdrawal' => '10',
        'binary_commission_percent' => '0',
        'closing_auto_enabled' => '1',
        'closing_auto_timezone' => setting('app_timezone', 'Asia/Kolkata') ?: 'Asia/Kolkata',
        'wallet_name_income' => 'Withdrawal Wallet',
        'currency' => 'USDT',
        'currency_symbol' => 'USDT',
    ];
    foreach ($settings as $k => $v) {
        if ($forcePackages || setting($k, '') === '' || in_array($k, [
            'yuvan_plan_enabled', 'feature_package_enabled', 'plan_mode', 'feature_binary_income', 'binary_income_enabled',
            'feature_referral_income', 'feature_matching_income', 'feature_roi_income',
            'binary_pair_bv', 'daily_closing_admin_charge', 'processing_fee_percent',
            'min_withdrawal', 'closing_auto_enabled',
        ], true)) {
            feature_save($pdo, $k, $v);
        }
    }
    clear_setting_cache();

    yuvan_migrate_existing_members($pdo);
}

function yuvan_migrate_existing_members(PDO $pdo): void
{
    $starter = yuvan_starter($pdo);
    if (!$starter) {
        return;
    }
    $starterPkgId = (int) $starter['package_id'];
    $rows = $pdo->query('SELECT id, package_id FROM members WHERE package_id IS NOT NULL')->fetchAll() ?: [];
    $has = $pdo->prepare('SELECT 1 FROM yuvan_member_packages WHERE member_id = ? LIMIT 1');
    $ins = $pdo->prepare('INSERT IGNORE INTO yuvan_member_packages (member_id, yuvan_package_id, pairs_matched) VALUES (?,?,0)');
    $upd = $pdo->prepare('UPDATE members SET package_id = ? WHERE id = ?');

    foreach ($rows as $m) {
        $mid = (int) $m['id'];
        $has->execute([$mid]);
        if ($has->fetchColumn()) {
            continue;
        }
        $ins->execute([$mid, (int) $starter['id']]);
        if ((int) $m['package_id'] !== $starterPkgId) {
            $upd->execute([$starterPkgId, $mid]);
        }
    }

    try {
        closing_rebuild_bv($pdo);
    } catch (Throwable $e) {
        // ignore if tree is empty
    }
}

function yuvan_boot(PDO $pdo): void
{
    try {
        yuvan_ensure_schema($pdo);
        if (setting('yuvan_defaults_applied', '') !== '1') {
            yuvan_apply_defaults($pdo, true);
            feature_save($pdo, 'yuvan_defaults_applied', '1');
            clear_setting_cache();
        } else {
            yuvan_ensure_upgrade_wallet($pdo);
        }
        yuvan_ensure_plan_settings($pdo);
        if (yuvan_enabled()) {
            yuvan_ensure_package_bv($pdo);
            yuvan_backfill_missing_activations($pdo);
            yuvan_ensure_pair_counts($pdo);
            yuvan_settle_due_sponsor_incomes($pdo);
        }
    } catch (Throwable $e) {
        // tables may not exist during install
    }
}

/** Side of $downlineId relative to $ancestorId: left|right|null */
function yuvan_leg_side(PDO $pdo, int $ancestorId, int $downlineId): ?string
{
    $stmt = $pdo->prepare('SELECT placement_id, position FROM members WHERE id = ? LIMIT 1');
    $guard = 0;
    $current = $downlineId;
    while ($current > 0 && $guard < 250) {
        $stmt->execute([$current]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $pid = (int) ($row['placement_id'] ?? 0);
        if ($pid === $ancestorId) {
            $side = strtolower(trim((string) ($row['position'] ?? '')));
            return in_array($side, ['left', 'right'], true) ? $side : null;
        }
        $current = $pid;
        $guard++;
    }
    return null;
}

function yuvan_has_direct_lr(PDO $pdo, int $memberId): bool
{
    $stmt = $pdo->prepare("
        SELECT id FROM members
        WHERE sponsor_id = ? AND package_id IS NOT NULL AND status = 'active'
    ");
    $stmt->execute([$memberId]);
    $left = false;
    $right = false;
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $did) {
        $side = yuvan_leg_side($pdo, $memberId, (int) $did);
        if ($side === 'left') {
            $left = true;
        } elseif ($side === 'right') {
            $right = true;
        }
        if ($left && $right) {
            return true;
        }
    }
    return false;
}

/** @return list<array<string,mixed>> */
function yuvan_member_active_packages(PDO $pdo, int $memberId): array
{
    yuvan_ensure_schema($pdo);
    $st = $pdo->prepare("
        SELECT yp.*, ymp.pairs_matched, ymp.id AS member_pkg_row
        FROM yuvan_member_packages ymp
        INNER JOIN yuvan_packages yp ON yp.id = ymp.yuvan_package_id
        WHERE ymp.member_id = ? AND yp.status = 'active'
        ORDER BY yp.sort_order ASC
    ");
    $st->execute([$memberId]);
    return $st->fetchAll() ?: [];
}

/**
 * Match one package from current BV using Super Admin pair ratios.
 *
 * @return array{pairs:int,deduct_left:float,deduct_right:float,left_after:float,right_after:float}
 */
function yuvan_match_package_pairs(float $left, float $right, int $pairsMatched, int $maxPairs, int $upgradePairs = 6): array
{
    $left = max(0.0, round($left, 2));
    $right = max(0.0, round($right, 2));
    $maxPairs = max(0, $maxPairs);
    $pairs = 0;
    $deductLeft = 0.0;
    $deductRight = 0.0;

    if ($maxPairs <= 0) {
        return [
            'pairs' => 0,
            'deduct_left' => 0.0,
            'deduct_right' => 0.0,
            'left_after' => $left,
            'right_after' => $right,
        ];
    }

    $leftUnits = (int) floor($left + 1e-9);
    $rightUnits = (int) floor($right + 1e-9);

    while ($pairs < $maxPairs) {
        $ratio = yuvan_ratio_for_matched_pairs($pairsMatched + $pairs, $upgradePairs);
        if ($ratio === '2:1') {
            $canPair = ($leftUnits >= 2 && $rightUnits >= 1) || ($leftUnits >= 1 && $rightUnits >= 2);
            if (!$canPair) {
                break;
            }
            if ($leftUnits >= $rightUnits) {
                $leftUnits -= 2;
                $rightUnits -= 1;
                $deductLeft += 2.0;
                $deductRight += 1.0;
            } else {
                $leftUnits -= 1;
                $rightUnits -= 2;
                $deductLeft += 1.0;
                $deductRight += 2.0;
            }
        } else {
            if ($leftUnits < 1 || $rightUnits < 1) {
                break;
            }
            $leftUnits -= 1;
            $rightUnits -= 1;
            $deductLeft += 1.0;
            $deductRight += 1.0;
        }
        $pairs++;
    }

    $left = round(max(0.0, $left - $deductLeft), 2);
    $right = round(max(0.0, $right - $deductRight), 2);

    return [
        'pairs' => $pairs,
        'deduct_left' => $deductLeft,
        'deduct_right' => $deductRight,
        'left_after' => $left,
        'right_after' => $right,
    ];
}

function yuvan_package_bv_row(PDO $pdo, int $memberId, int $ypId): array
{
    $st = $pdo->prepare('SELECT left_bv, right_bv FROM yuvan_package_bv WHERE member_id = ? AND yuvan_package_id = ? LIMIT 1');
    $st->execute([$memberId, $ypId]);
    $row = $st->fetch();
    return [
        'left_bv' => (float) ($row['left_bv'] ?? 0),
        'right_bv' => (float) ($row['right_bv'] ?? 0),
    ];
}

function yuvan_package_bv_save(PDO $pdo, int $memberId, int $ypId, float $left, float $right): void
{
    $pdo->prepare("
        INSERT INTO yuvan_package_bv (member_id, yuvan_package_id, left_bv, right_bv)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE left_bv = VALUES(left_bv), right_bv = VALUES(right_bv)
    ")->execute([$memberId, $ypId, round(max(0, $left), 2), round(max(0, $right), 2)]);
}

function yuvan_sync_member_bv_totals(PDO $pdo, int $memberId): void
{
    $st = $pdo->prepare('SELECT COALESCE(SUM(left_bv),0), COALESCE(SUM(right_bv),0) FROM yuvan_package_bv WHERE member_id = ?');
    $st->execute([$memberId]);
    $row = $st->fetch(PDO::FETCH_NUM) ?: [0, 0];
    $pdo->prepare('UPDATE members SET left_bv = ?, right_bv = ? WHERE id = ?')
        ->execute([round((float) $row[0], 2), round((float) $row[1], 2), $memberId]);
}

function yuvan_member_bv_totals(PDO $pdo, int $memberId): array
{
    $st = $pdo->prepare('SELECT COALESCE(SUM(left_bv),0) AS left_bv, COALESCE(SUM(right_bv),0) AS right_bv FROM yuvan_package_bv WHERE member_id = ?');
    $st->execute([$memberId]);
    $row = $st->fetch() ?: [];
    return [
        'left_bv' => (float) ($row['left_bv'] ?? 0),
        'right_bv' => (float) ($row['right_bv'] ?? 0),
    ];
}

function yuvan_push_package_bv(PDO $pdo, int $fromMemberId, int $ypId, float $bv = 1.0): void
{
    $bv = round($bv, 2);
    if ($fromMemberId <= 0 || $ypId <= 0 || $bv <= 0) {
        return;
    }

    $stmt = $pdo->prepare('SELECT placement_id, position FROM members WHERE id = ? LIMIT 1');
    $stmt->execute([$fromMemberId]);
    $row = $stmt->fetch();
    if (!$row || empty($row['placement_id'])) {
        return;
    }

    $currentId = (int) $row['placement_id'];
    $side = strtolower(trim((string) ($row['position'] ?? '')));
    $guard = 0;
    $touched = [];

    while ($currentId > 0 && $guard < 200) {
        if ($side !== 'left' && $side !== 'right') {
            break;
        }
        $cur = yuvan_package_bv_row($pdo, $currentId, $ypId);
        if ($side === 'left') {
            $cur['left_bv'] = round($cur['left_bv'] + $bv, 2);
        } else {
            $cur['right_bv'] = round($cur['right_bv'] + $bv, 2);
        }
        yuvan_package_bv_save($pdo, $currentId, $ypId, $cur['left_bv'], $cur['right_bv']);
        $touched[$currentId] = true;

        $stmt->execute([$currentId]);
        $parent = $stmt->fetch();
        if (!$parent || empty($parent['placement_id'])) {
            break;
        }
        $side = strtolower(trim((string) ($parent['position'] ?? '')));
        $currentId = (int) $parent['placement_id'];
        $guard++;
    }

    foreach (array_keys($touched) as $ancestorId) {
        yuvan_sync_member_bv_totals($pdo, (int) $ancestorId);
    }
}

function yuvan_credit_package_bv(PDO $pdo, int $fromMemberId, int $ypId): bool
{
    if ($fromMemberId <= 0 || $ypId <= 0) {
        return false;
    }
    try {
        $pdo->prepare('INSERT INTO yuvan_package_bv_credits (from_member_id, yuvan_package_id) VALUES (?, ?)')
            ->execute([$fromMemberId, $ypId]);
    } catch (Throwable $e) {
        return false;
    }
    yuvan_push_package_bv($pdo, $fromMemberId, $ypId, 1.0);
    return true;
}

function yuvan_rebuild_package_bv(PDO $pdo): void
{
    yuvan_ensure_schema($pdo);
    $pdo->exec('DELETE FROM yuvan_package_bv');
    $pdo->exec('DELETE FROM yuvan_package_bv_credits');
    $pdo->exec('UPDATE members SET left_bv = 0, right_bv = 0');

    $starter = yuvan_starter($pdo);
    if (!$starter) {
        return;
    }
    $starterId = (int) $starter['id'];

    $members = $pdo->query("
        SELECT id FROM members
        WHERE status = 'active' AND package_id IS NOT NULL
        ORDER BY id ASC
    ")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    foreach ($members as $memberId) {
        yuvan_credit_package_bv($pdo, (int) $memberId, $starterId);
    }

    $upgrades = $pdo->query("
        SELECT ymp.member_id, ymp.yuvan_package_id
        FROM yuvan_member_packages ymp
        INNER JOIN yuvan_packages yp ON yp.id = ymp.yuvan_package_id
        WHERE yp.sort_order > 1
        ORDER BY yp.sort_order ASC, ymp.member_id ASC
    ")->fetchAll() ?: [];
    foreach ($upgrades as $up) {
        yuvan_credit_package_bv($pdo, (int) $up['member_id'], (int) $up['yuvan_package_id']);
    }

    $matched = $pdo->query("
        SELECT ymp.member_id, ymp.yuvan_package_id, ymp.pairs_matched, yp.upgrade_pairs
        FROM yuvan_member_packages ymp
        INNER JOIN yuvan_packages yp ON yp.id = ymp.yuvan_package_id
        WHERE ymp.pairs_matched > 0
    ")->fetchAll() ?: [];
    foreach ($matched as $row) {
        $memberId = (int) $row['member_id'];
        $ypId = (int) $row['yuvan_package_id'];
        $need = (int) $row['pairs_matched'];
        $bv = yuvan_package_bv_row($pdo, $memberId, $ypId);
        $done = 0;
        while ($done < $need) {
            $match = yuvan_match_package_pairs($bv['left_bv'], $bv['right_bv'], $done, 1, (int) ($row['upgrade_pairs'] ?? 6));
            if ((int) $match['pairs'] <= 0) {
                break;
            }
            $bv['left_bv'] = (float) $match['left_after'];
            $bv['right_bv'] = (float) $match['right_after'];
            $done++;
        }
        yuvan_package_bv_save($pdo, $memberId, $ypId, $bv['left_bv'], $bv['right_bv']);
        yuvan_sync_member_bv_totals($pdo, $memberId);
    }

    feature_save($pdo, 'yuvan_package_bv_ready', '1');
}

function yuvan_ensure_package_bv(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    yuvan_ensure_schema($pdo);
    if (setting('yuvan_package_bv_ready', '') === '1') {
        $ready = true;
        return;
    }
    yuvan_rebuild_package_bv($pdo);
    clear_setting_cache();
    $ready = true;
}

/**
 * Active packaged members on each placement leg who hold this package.
 *
 * @return array{left:int,right:int}
 */
function yuvan_package_leg_counts(PDO $pdo, int $memberId, int $ypId): array
{
    static $members = null;
    static $held = null;
    if ($members === null) {
        $members = $pdo->query('SELECT id, placement_id, position, status, package_id FROM members')->fetchAll() ?: [];
        $held = [];
        foreach ($pdo->query('SELECT member_id, yuvan_package_id FROM yuvan_member_packages')->fetchAll() ?: [] as $row) {
            $held[(int) $row['member_id']][(int) $row['yuvan_package_id']] = true;
        }
    }

    $left = 0;
    $right = 0;
    foreach ($members as $row) {
        if (($row['status'] ?? '') !== 'active') {
            continue;
        }
        $downId = (int) $row['id'];
        if ($downId === $memberId || empty($held[$downId][$ypId])) {
            continue;
        }
        $side = yuvan_leg_side($pdo, $memberId, $downId);
        if ($side === 'left') {
            $left++;
        } elseif ($side === 'right') {
            $right++;
        }
    }

    return ['left' => $left, 'right' => $right];
}

function yuvan_ensure_pair_counts(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    yuvan_ensure_schema($pdo);
    if (setting('yuvan_pair_counts_ready', '') === '1') {
        $ready = true;
        return;
    }

    $rows = $pdo->query('SELECT member_id, yuvan_package_id FROM yuvan_member_packages')->fetchAll() ?: [];
    $save = $pdo->prepare('UPDATE yuvan_member_packages SET left_used = ?, right_used = ? WHERE member_id = ? AND yuvan_package_id = ?');
    foreach ($rows as $row) {
        $memberId = (int) $row['member_id'];
        $ypId = (int) $row['yuvan_package_id'];
        $counts = yuvan_package_leg_counts($pdo, $memberId, $ypId);
        $remainLeft = 0.0;
        $remainRight = 0.0;
        try {
            $bv = $pdo->prepare('SELECT left_bv, right_bv FROM yuvan_package_bv WHERE member_id = ? AND yuvan_package_id = ? LIMIT 1');
            $bv->execute([$memberId, $ypId]);
            $legacy = $bv->fetch();
            if ($legacy) {
                $remainLeft = (float) $legacy['left_bv'];
                $remainRight = (float) $legacy['right_bv'];
            }
        } catch (Throwable $e) {
            $remainLeft = 0.0;
            $remainRight = 0.0;
        }
        $save->execute([
            max(0, $counts['left'] - (int) floor($remainLeft + 1e-9)),
            max(0, $counts['right'] - (int) floor($remainRight + 1e-9)),
            $memberId,
            $ypId,
        ]);
    }

    feature_save($pdo, 'yuvan_pair_counts_ready', '1');
    clear_setting_cache();
    $ready = true;
}

/** @return array{left:int,right:int} */
function yuvan_package_available_counts(PDO $pdo, int $memberId, int $ypId): array
{
    yuvan_ensure_pair_counts($pdo);
    $counts = yuvan_package_leg_counts($pdo, $memberId, $ypId);
    $st = $pdo->prepare('SELECT left_used, right_used FROM yuvan_member_packages WHERE member_id = ? AND yuvan_package_id = ? LIMIT 1');
    $st->execute([$memberId, $ypId]);
    $used = $st->fetch() ?: ['left_used' => 0, 'right_used' => 0];

    return [
        'left' => max(0, $counts['left'] - (int) $used['left_used']),
        'right' => max(0, $counts['right'] - (int) $used['right_used']),
    ];
}

/** @return array{left:int,right:int} */
function yuvan_member_available_totals(PDO $pdo, int $memberId): array
{
    $left = 0;
    $right = 0;
    foreach (yuvan_member_active_packages($pdo, $memberId) as $yp) {
        $avail = yuvan_package_available_counts($pdo, $memberId, (int) $yp['id']);
        $left += $avail['left'];
        $right += $avail['right'];
    }
    return ['left' => $left, 'right' => $right];
}

function yuvan_package_used_add(PDO $pdo, int $memberId, int $ypId, int $left, int $right): void
{
    $pdo->prepare('UPDATE yuvan_member_packages SET left_used = left_used + ?, right_used = right_used + ? WHERE member_id = ? AND yuvan_package_id = ?')
        ->execute([max(0, $left), max(0, $right), $memberId, $ypId]);
}

function yuvan_on_activation(PDO $pdo, array $user, array $pkg): void
{
    if (!yuvan_enabled()) {
        return;
    }
    yuvan_ensure_schema($pdo);
    $uid = (int) ($user['id'] ?? 0);
    if ($uid <= 0) {
        return;
    }

    $joined = null;
    $coreId = (int) ($pkg['id'] ?? 0);
    if ($coreId > 0) {
        foreach (yuvan_packages($pdo, true) as $yp) {
            if ((int) $yp['package_id'] === $coreId) {
                $joined = $yp;
                break;
            }
        }
    }
    if (!$joined) {
        $joined = yuvan_starter($pdo);
    }
    if (!$joined) {
        return;
    }

    $pdo->prepare('INSERT IGNORE INTO yuvan_member_packages (member_id, yuvan_package_id, pairs_matched) VALUES (?,?,0)')
        ->execute([$uid, (int) $joined['id']]);
}

/**
 * Credit pair count for active packaged IDs whose activation skipped the Yuvan hook.
 */
function yuvan_backfill_missing_activations(PDO $pdo): void
{
    static $done = false;
    if ($done || !yuvan_enabled()) {
        return;
    }
    $done = true;
    yuvan_ensure_schema($pdo);

    $rows = $pdo->query("
        SELECT m.id, m.member_id, m.sponsor_id, m.package_id
        FROM members m
        WHERE m.status = 'active'
          AND m.package_id IS NOT NULL
          AND m.package_id > 0
          AND NOT EXISTS (
                SELECT 1 FROM yuvan_member_packages ymp WHERE ymp.member_id = m.id
          )
        ORDER BY m.id ASC
    ")->fetchAll() ?: [];

    foreach ($rows as $row) {
        $pkgStmt = $pdo->prepare('SELECT * FROM packages WHERE id = ? LIMIT 1');
        $pkgStmt->execute([(int) $row['package_id']]);
        $pkg = $pkgStmt->fetch();
        if (!$pkg) {
            $pkg = ['id' => (int) $row['package_id']];
        }
        yuvan_on_activation($pdo, $row, $pkg);
    }
}

function yuvan_sponsor_cycle_size(array $yp): int
{
    return max(1, (int) ($yp['upgrade_pairs'] ?? setting('yuvan_upgrade_pairs', '6')));
}

function yuvan_sponsor_cycles_due(int $pairsMatched, array $yp): int
{
    $step = yuvan_sponsor_cycle_size($yp);
    if ($pairsMatched < ($step * 2)) {
        return 0;
    }
    return intdiv($pairsMatched - $step, $step);
}

function yuvan_sponsor_event_key(int $memberId, int $ypId, int $cycle = 1): string
{
    return 'paircycle:' . $memberId . ':' . $ypId . ':' . $cycle;
}

function yuvan_sponsor_commission_exists(PDO $pdo, int $fromMemberId, string $eventKey): bool
{
    $st = $pdo->prepare("SELECT id FROM commissions WHERE from_member_id = ? AND type = 'level' AND description LIKE ? LIMIT 1");
    $st->execute([$fromMemberId, '%[' . $eventKey . ']%']);
    return (bool) $st->fetchColumn();
}

function yuvan_mark_sponsor_cycles(PDO $pdo, int $memberId, int $ypId, int $cycles): void
{
    $cycles = max(0, $cycles);
    $pdo->prepare('UPDATE yuvan_member_packages SET sponsor_cycles_paid = ?, sponsor_paid = ? WHERE member_id = ? AND yuvan_package_id = ?')
        ->execute([$cycles, $cycles > 0 ? 1 : 0, $memberId, $ypId]);
}

/**
 * Pay L1–L4 from the member Upgrade Wallet after every 6 pairs,
 * starting after the first 6 upgrade pairs. Repeats on 12, 18, 24...
 */
function yuvan_settle_package_sponsor_income(PDO $pdo, int $memberId, array $yp): float
{
    $ypId = (int) ($yp['id'] ?? 0);
    if ($memberId <= 0 || $ypId <= 0) {
        return 0.0;
    }

    $st = $pdo->prepare('SELECT pairs_matched, sponsor_paid, sponsor_cycles_paid FROM yuvan_member_packages WHERE member_id = ? AND yuvan_package_id = ? LIMIT 1');
    $st->execute([$memberId, $ypId]);
    $row = $st->fetch();
    if (!$row) {
        return 0.0;
    }

    $pairs = (int) ($row['pairs_matched'] ?? 0);
    $due = yuvan_sponsor_cycles_due($pairs, $yp);
    if ($due <= 0) {
        return 0.0;
    }

    $paidCycles = max(0, (int) ($row['sponsor_cycles_paid'] ?? 0));
    $legacyKey = ((int) ($yp['sort_order'] ?? 0) <= 1)
        ? ('join:' . $memberId)
        : ('upgrade:' . $memberId . ':' . $ypId);
    $oldOnceKey = 'pairs12:' . $memberId . ':' . $ypId;
    if ($paidCycles < 1 && (yuvan_sponsor_commission_exists($pdo, $memberId, $legacyKey) || yuvan_sponsor_commission_exists($pdo, $memberId, $oldOnceKey))) {
        $paidCycles = 1;
        yuvan_mark_sponsor_cycles($pdo, $memberId, $ypId, $paidCycles);
    }

    if ($paidCycles >= $due) {
        return 0.0;
    }

    $codeStmt = $pdo->prepare('SELECT member_id FROM members WHERE id = ? LIMIT 1');
    $codeStmt->execute([$memberId]);
    $memberCode = (string) ($codeStmt->fetchColumn() ?: '');

    $totalPaid = 0.0;
    for ($cycle = $paidCycles + 1; $cycle <= $due; $cycle++) {
        $eventKey = yuvan_sponsor_event_key($memberId, $ypId, $cycle);
        if (yuvan_sponsor_commission_exists($pdo, $memberId, $eventKey)) {
            yuvan_mark_sponsor_cycles($pdo, $memberId, $ypId, $cycle);
            continue;
        }
        $paid = yuvan_pay_package_commission($pdo, $memberId, $memberCode, $yp, $eventKey, true);
        if ($paid <= 0) {
            break;
        }
        yuvan_mark_sponsor_cycles($pdo, $memberId, $ypId, $cycle);
        $totalPaid += $paid;
    }

    return round($totalPaid, 2);
}

function yuvan_settle_due_sponsor_incomes(PDO $pdo): int
{
    yuvan_ensure_schema($pdo);
    yuvan_ensure_upgrade_wallet($pdo);
    $rows = $pdo->query("
        SELECT ymp.member_id, yp.*
        FROM yuvan_member_packages ymp
        INNER JOIN yuvan_packages yp ON yp.id = ymp.yuvan_package_id
        WHERE ymp.pairs_matched >= (GREATEST(1, yp.upgrade_pairs) * 2)
        ORDER BY ymp.member_id ASC, yp.sort_order ASC
    ")->fetchAll() ?: [];

    $paid = 0;
    foreach ($rows as $row) {
        $memberId = (int) ($row['member_id'] ?? 0);
        if ($memberId <= 0) {
            continue;
        }
        if (yuvan_settle_package_sponsor_income($pdo, $memberId, $row) > 0) {
            $paid++;
        }
    }
    return $paid;
}

function yuvan_pay_package_commission(PDO $pdo, int $fromMemberId, string $memberCode, array $yp, string $eventKey, bool $fromUpgradeWallet = false): float
{
    $tag = '[' . $eventKey . ']';
    if (yuvan_sponsor_commission_exists($pdo, $fromMemberId, $eventKey)) {
        return 0.0;
    }

    $amounts = [
        1 => (float) ($yp['comm_l1'] ?? 0),
        2 => (float) ($yp['comm_l2'] ?? 0),
        3 => (float) ($yp['comm_l3'] ?? 0),
        4 => (float) ($yp['comm_l4'] ?? 0),
    ];

    $stmt = $pdo->prepare('SELECT sponsor_id FROM members WHERE id = ? LIMIT 1');
    $stmt->execute([$fromMemberId]);
    $sponsorId = (int) ($stmt->fetchColumn() ?: 0);
    $load = $pdo->prepare('SELECT id, sponsor_id, status, package_id FROM members WHERE id = ? LIMIT 1');
    $payouts = [];
    $total = 0.0;
    $pkgName = (string) ($yp['name'] ?? 'Package');

    for ($level = 1; $level <= 4 && $sponsorId > 0; $level++) {
        $load->execute([$sponsorId]);
        $up = $load->fetch();
        if (!$up) {
            break;
        }
        $amt = round((float) ($amounts[$level] ?? 0), 2);
        if ($amt > 0 && ($up['status'] ?? '') !== 'blocked' && !empty($up['package_id'])) {
            $payouts[] = [
                'id' => (int) $up['id'],
                'level' => $level,
                'amount' => $amt,
            ];
            $total += $amt;
        }
        $sponsorId = (int) ($up['sponsor_id'] ?? 0);
    }

    $total = round($total, 2);
    if ($total <= 0) {
        return 0.0;
    }

    $ownTx = false;
    if ($fromUpgradeWallet) {
        if (wallet_balance($pdo, $fromMemberId, 'upgrade') + 0.00001 < $total) {
            return 0.0;
        }
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $ownTx = true;
        }
        $debitNote = $pkgName . ' sponsor income · ' . $tag;
        $debit = wallet_debit($pdo, $fromMemberId, 'upgrade', $total, 'commission', (int) ($yp['id'] ?? 0) ?: null, $debitNote);
        if (empty($debit['ok'])) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return 0.0;
        }
    }

    $ins = $pdo->prepare('INSERT INTO commissions (member_id, from_member_id, type, amount, description, status) VALUES (?, ?, ?, ?, ?, ?)');
    try {
        foreach ($payouts as $pay) {
            $desc = $pkgName . ' L' . $pay['level'] . ' income from ' . $memberCode . ' ' . $tag;
            $ins->execute([(int) $pay['id'], $fromMemberId, 'level', (float) $pay['amount'], $desc, 'paid']);
            $cid = (int) $pdo->lastInsertId();
            $credit = wallet_credit($pdo, (int) $pay['id'], 'income', (float) $pay['amount'], 'sponsor_bonus', $cid ?: null, $desc);
            if (empty($credit['ok'])) {
                throw new RuntimeException('Could not credit sponsor wallet.');
            }
        }
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return 0.0;
    }

    return $total;
}

function yuvan_try_auto_upgrade(PDO $pdo, int $memberId, array $currentYp): void
{
    $need = max(1, (int) ($currentYp['upgrade_pairs'] ?? setting('yuvan_upgrade_pairs', '6')));
    $st = $pdo->prepare('SELECT pairs_matched FROM yuvan_member_packages WHERE member_id = ? AND yuvan_package_id = ? LIMIT 1');
    $st->execute([$memberId, (int) $currentYp['id']]);
    $pairs = (int) ($st->fetchColumn() ?: 0);
    if ($pairs < $need) {
        return;
    }

    $next = yuvan_next_package($pdo, (int) $currentYp['sort_order']);
    if (!$next) {
        return;
    }

    $chk = $pdo->prepare('SELECT 1 FROM yuvan_member_packages WHERE member_id = ? AND yuvan_package_id = ? LIMIT 1');
    $chk->execute([$memberId, (int) $next['id']]);
    if ($chk->fetchColumn()) {
        return;
    }

    $price = round((float) $next['amount'], 2);
    if ($price > 0) {
        $bal = wallet_balance($pdo, $memberId, 'upgrade');
        if ($bal + 0.00001 < $price) {
            return;
        }
        $debit = wallet_debit($pdo, $memberId, 'upgrade', $price, 'upgrade', (int) $next['id'], 'Auto upgrade to ' . $next['name']);
        if (empty($debit['ok'])) {
            return;
        }
    }

    $pdo->prepare('INSERT IGNORE INTO yuvan_member_packages (member_id, yuvan_package_id, pairs_matched) VALUES (?,?,0)')
        ->execute([$memberId, (int) $next['id']]);
    $pdo->prepare("UPDATE members SET package_id = ?, status = 'active' WHERE id = ?")
        ->execute([(int) $next['package_id'], $memberId]);
    yuvan_ensure_pair_counts($pdo);

    $codeStmt = $pdo->prepare('SELECT member_id FROM members WHERE id = ? LIMIT 1');
    $codeStmt->execute([$memberId]);
    $code = (string) ($codeStmt->fetchColumn() ?: '');
    require_once __DIR__ . '/member_mail.php';
    member_mail_activation($pdo, $memberId, 'upgraded', (string) ($next['name'] ?? 'package'));
}

/** @return array{0:int,1:int} */
function yuvan_parse_hm(string $hm): array
{
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($hm), $m)) {
        return [0, 0];
    }
    return [max(0, min(23, (int) $m[1])), max(0, min(59, (int) $m[2]))];
}

/**
 * Last completed cutoff slot id, e.g. 2026-12-22-2
 * @return array{slot:string,index:int,label:string,closes_at:string}
 */
function yuvan_cutoff_timezone(): DateTimeZone
{
    $tzName = setting('closing_auto_timezone', '') ?: setting('app_timezone', 'Asia/Kolkata');
    try {
        return new DateTimeZone($tzName);
    } catch (Throwable $e) {
        return new DateTimeZone('Asia/Kolkata');
    }
}

/** @return array{0:string,1:int}|null */
function yuvan_parse_cutoff_slot(string $slot): ?array
{
    if (!preg_match('/^(\d{4}-\d{2}-\d{2})-([1-4])$/', $slot, $m)) {
        return null;
    }
    return [$m[1], (int) $m[2]];
}

function yuvan_cutoff_slot_close_at(string $slot): ?DateTimeImmutable
{
    $parsed = yuvan_parse_cutoff_slot($slot);
    if (!$parsed) {
        return null;
    }
    [$day, $idx] = $parsed;
    $ends = [
        1 => setting('yuvan_c1_end', '06:00'),
        2 => setting('yuvan_c2_end', '12:00'),
        3 => setting('yuvan_c3_end', '18:00'),
        4 => setting('yuvan_c4_end', '00:00'),
    ];
    [$h, $m] = yuvan_parse_hm((string) ($ends[$idx] ?? '00:00'));
    $close = new DateTimeImmutable($day . ' 00:00:00', yuvan_cutoff_timezone());
    $close = $close->setTime($h, $m, 0);
    if ($idx === 4 && $h === 0 && $m === 0) {
        $close = $close->modify('+1 day')->setTime(0, 0, 0);
    }
    return $close;
}

function yuvan_cutoff_slot_compare(string $a, string $b): int
{
    $pa = yuvan_parse_cutoff_slot($a);
    $pb = yuvan_parse_cutoff_slot($b);
    if (!$pa || !$pb) {
        return strcmp($a, $b);
    }
    if ($pa[0] !== $pb[0]) {
        return $pa[0] <=> $pb[0];
    }
    return $pa[1] <=> $pb[1];
}

/**
 * Cutoff slots whose close time is already reached.
 * @return list<string>
 */
function yuvan_closed_cutoff_slots(?DateTimeImmutable $now = null, int $lookbackDays = 31): array
{
    $tz = yuvan_cutoff_timezone();
    $now = $now ?? new DateTimeImmutable('now', $tz);
    $lookbackDays = max(1, min(62, $lookbackDays));
    $slots = [];
    for ($dayOffset = $lookbackDays; $dayOffset >= 0; $dayOffset--) {
        $day = $now->modify('-' . $dayOffset . ' days')->format('Y-m-d');
        for ($idx = 1; $idx <= 4; $idx++) {
            $slot = $day . '-' . $idx;
            $close = yuvan_cutoff_slot_close_at($slot);
            if ($close && $close <= $now) {
                $slots[] = $slot;
            }
        }
    }
    return $slots;
}

/** @return list<string> */
function yuvan_missed_cutoff_slots(PDO $pdo): array
{
    $last = (string) setting('yuvan_last_cutoff_slot', '');
    $lookback = 31;
    try {
        $first = (string) $pdo->query("SELECT MIN(join_date) FROM members WHERE package_id IS NOT NULL")->fetchColumn();
        if ($first !== '') {
            $start = new DateTimeImmutable($first, yuvan_cutoff_timezone());
            $now = new DateTimeImmutable('now', yuvan_cutoff_timezone());
            $lookback = max(1, min(62, (int) $start->diff($now)->days + 2));
        }
    } catch (Throwable $e) {
        $lookback = 31;
    }

    $missed = [];
    foreach (yuvan_closed_cutoff_slots(null, $lookback) as $slot) {
        if ($last === '' || yuvan_cutoff_slot_compare($slot, $last) > 0) {
            $missed[] = $slot;
        }
    }
    return $missed;
}

function yuvan_due_cutoff(?DateTimeImmutable $now = null): array
{
    $tz = yuvan_cutoff_timezone();
    $now = $now ?? new DateTimeImmutable('now', $tz);

    $ends = [
        1 => setting('yuvan_c1_end', '06:00'),
        2 => setting('yuvan_c2_end', '12:00'),
        3 => setting('yuvan_c3_end', '18:00'),
        4 => setting('yuvan_c4_end', '00:00'),
    ];

    $candidates = [];
    for ($dayOffset = 0; $dayOffset <= 1; $dayOffset++) {
        $day = $now->modify('-' . $dayOffset . ' days');
        foreach ($ends as $idx => $endHm) {
            [$h, $m] = yuvan_parse_hm($endHm);
            $close = $day->setTime($h, $m, 0);
            if ($idx === 4 && $h === 0 && $m === 0) {
                $close = $day->modify('+1 day')->setTime(0, 0, 0);
            }
            if ($close <= $now) {
                $slotDay = ($idx === 4 && $h === 0 && $m === 0) ? $day->format('Y-m-d') : $close->format('Y-m-d');
                if ($idx === 4) {
                    $slotDay = $day->format('Y-m-d');
                }
                $candidates[] = [
                    'slot' => $slotDay . '-' . $idx,
                    'index' => $idx,
                    'close' => $close,
                    'label' => 'Cutoff ' . $idx . ' · ' . $slotDay,
                    'closes_at' => $close->format('Y-m-d H:i:s'),
                ];
            }
        }
    }

    usort($candidates, static fn ($a, $b) => $a['close'] <=> $b['close']);
    $last = $candidates ? $candidates[count($candidates) - 1] : [
        'slot' => $now->format('Y-m-d') . '-1',
        'index' => 1,
        'label' => 'Cutoff 1',
        'closes_at' => $now->format('Y-m-d H:i:s'),
        'close' => $now,
    ];
    unset($last['close']);
    return $last;
}

function yuvan_cutoff_label_list(): array
{
    return [
        1 => setting('yuvan_c1_start', '00:01') . ' – ' . setting('yuvan_c1_end', '06:00'),
        2 => setting('yuvan_c2_start', '06:00') . ' – ' . setting('yuvan_c2_end', '12:00'),
        3 => setting('yuvan_c3_start', '12:01') . ' – ' . setting('yuvan_c3_end', '18:00'),
        4 => setting('yuvan_c4_start', '18:01') . ' – ' . setting('yuvan_c4_end', '00:00'),
    ];
}

function yuvan_pairs_used_in_slot(PDO $pdo, int $memberId, int $ypId, string $slot): int
{
    $st = $pdo->prepare('SELECT pairs FROM yuvan_cutoff_pairs WHERE member_id = ? AND yuvan_package_id = ? AND cutoff_slot = ? LIMIT 1');
    $st->execute([$memberId, $ypId, $slot]);
    return (int) ($st->fetchColumn() ?: 0);
}

function yuvan_add_slot_pairs(PDO $pdo, int $memberId, int $ypId, string $slot, int $pairs): void
{
    $pdo->prepare("
        INSERT INTO yuvan_cutoff_pairs (member_id, yuvan_package_id, cutoff_slot, pairs)
        VALUES (?,?,?,?)
        ON DUPLICATE KEY UPDATE pairs = pairs + VALUES(pairs)
    ")->execute([$memberId, $ypId, $slot, $pairs]);
}

/**
 * Preview / run Yuvan cutoff closing.
 * @return array<string,mixed>
 */
function yuvan_run_closing(PDO $pdo, ?int $adminId = null, bool $commit = true, bool $force = false, ?string $slotOverride = null): array
{
    yuvan_ensure_schema($pdo);
    yuvan_ensure_upgrade_wallet($pdo);

    $empty = static function (string $msg, bool $ok = false) use ($commit): array {
        return [
            'ok' => $ok,
            'message' => $msg,
            'closing_id' => null,
            'preview' => !$commit,
            'members_processed' => 0,
            'members_paid' => 0,
            'pairs_total' => 0.0,
            'matched_bv_total' => 0.0,
            'binary_gross_total' => 0.0,
            'binary_net_total' => 0.0,
            'matching_total' => 0.0,
            'admin_charge_total' => 0.0,
            'items' => [],
        ];
    };

    if (!yuvan_enabled() || setting('binary_income_enabled', '1') !== '1') {
        return $empty('Yuvan binary plan is disabled.');
    }
    yuvan_ensure_pair_counts($pdo);

    $due = yuvan_due_cutoff();
    $slot = $slotOverride !== null && $slotOverride !== '' ? $slotOverride : $due['slot'];
    if ($slotOverride !== null && $slotOverride !== '') {
        $closeAt = yuvan_cutoff_slot_close_at($slot);
        $now = new DateTimeImmutable('now', yuvan_cutoff_timezone());
        if (!$closeAt || $closeAt > $now) {
            return $empty('Cutoff ' . $slot . ' is not due yet.');
        }
    }
    $lastSlot = (string) setting('yuvan_last_cutoff_slot', '');
    if ($commit && !$force && $lastSlot !== '' && yuvan_cutoff_slot_compare($lastSlot, $slot) >= 0) {
        return $empty('Cutoff ' . $slot . ' is already closed.', true);
    }

    $pairBv = 1.0;
    $capPerCutoff = max(1, (int) setting('yuvan_pair_cap_cutoff', '1'));
    $needDirect = setting('yuvan_require_direct_lr', '1') === '1';

    $items = [];
    $pairsTotal = 0.0;
    $grossTotal = 0.0;
    $walletTotal = 0.0;
    $upgradeTotal = 0.0;
    $processed = 0;
    $paid = 0;

    try {
        if ($commit) {
            $pdo->beginTransaction();
            $stmt = $pdo->query("
                SELECT id, member_id, full_name, sponsor_id, left_bv, right_bv, status, package_id
                FROM members
                WHERE status = 'active' AND package_id IS NOT NULL
                ORDER BY id ASC
                FOR UPDATE
            ");
        } else {
            $stmt = $pdo->query("
                SELECT id, member_id, full_name, sponsor_id, left_bv, right_bv, status, package_id
                FROM members
                WHERE status = 'active' AND package_id IS NOT NULL
                ORDER BY id ASC
            ");
        }
        $rows = $stmt->fetchAll();
        $updBv = $pdo->prepare('UPDATE members SET left_bv = ?, right_bv = ? WHERE id = ?');
        $insComm = $pdo->prepare('INSERT INTO commissions (member_id, from_member_id, type, amount, description, status) VALUES (?, ?, ?, ?, ?, ?)');
        $updPairs = $pdo->prepare('UPDATE yuvan_member_packages SET pairs_matched = pairs_matched + ? WHERE member_id = ? AND yuvan_package_id = ?');

        foreach ($rows as $m) {
            $processed++;
            $mid = (int) $m['id'];
            $totalsBefore = yuvan_member_available_totals($pdo, $mid);
            $leftBefore = $totalsBefore['left'];
            $rightBefore = $totalsBefore['right'];

            if ($needDirect && !yuvan_has_direct_lr($pdo, $mid)) {
                continue;
            }

            $activePkgs = yuvan_member_active_packages($pdo, $mid);
            if (!$activePkgs) {
                $starter = yuvan_starter($pdo);
                if ($starter) {
                    if ($commit) {
                        $pdo->prepare('INSERT IGNORE INTO yuvan_member_packages (member_id, yuvan_package_id, pairs_matched) VALUES (?,?,0)')
                            ->execute([$mid, (int) $starter['id']]);
                        $activePkgs = yuvan_member_active_packages($pdo, $mid);
                    } else {
                        $activePkgs = [array_merge($starter, ['pairs_matched' => 0])];
                    }
                }
            }

            $memberPairs = 0;
            $memberGross = 0.0;
            $memberWallet = 0.0;
            $memberUpgrade = 0.0;
            $pkgNotes = [];

            foreach ($activePkgs as $yp) {
                $ypId = (int) $yp['id'];
                $used = yuvan_pairs_used_in_slot($pdo, $mid, $ypId, $slot);
                $remainCap = max(0, $capPerCutoff - $used);
                if ($remainCap <= 0) {
                    continue;
                }
                $pairsMatched = (int) $yp['pairs_matched'];
                $avail = yuvan_package_available_counts($pdo, $mid, $ypId);
                $match = yuvan_match_package_pairs($avail['left'], $avail['right'], $pairsMatched, $remainCap, (int) ($yp['upgrade_pairs'] ?? 6));
                $take = (int) $match['pairs'];
                if ($take <= 0) {
                    continue;
                }

                $threshold = max(1, (int) ($yp['upgrade_pairs'] ?? 6));
                $pkgWallet = 0.0;
                $pkgUpgrade = 0.0;
                $pkgGross = 0.0;

                for ($i = 0; $i < $take; $i++) {
                    $after = ((int) ($yp['always_after_split'] ?? 0) === 1) || ($pairsMatched >= $threshold);
                    $w = round((float) ($after ? $yp['after_wallet'] : $yp['first_wallet']), 2);
                    $u = round((float) ($after ? $yp['after_upgrade'] : $yp['first_upgrade']), 2);
                    $g = round($w + $u, 2);
                    if ($g <= 0) {
                        $g = round((float) $yp['pair_income'], 2);
                        $w = $g;
                        $u = 0.0;
                    }
                    $pkgWallet += $w;
                    $pkgUpgrade += $u;
                    $pkgGross += $g;
                    $pairsMatched++;
                }

                $memberPairs += $take;
                $memberGross += $pkgGross;
                $memberWallet += $pkgWallet;
                $memberUpgrade += $pkgUpgrade;
                $pkgNotes[] = $yp['name'] . ' x' . $take;

                if ($commit) {
                    yuvan_package_used_add($pdo, $mid, $ypId, (int) $match['deduct_left'], (int) $match['deduct_right']);
                    yuvan_add_slot_pairs($pdo, $mid, $ypId, $slot, $take);
                    $updPairs->execute([$take, $mid, $ypId]);

                    if ($pkgWallet > 0) {
                        $desc = $yp['name'] . ' pair income · cutoff ' . $slot . ' · wallet';
                        $insComm->execute([$mid, null, 'binary', $pkgWallet, $desc, 'paid']);
                        $cid = (int) $pdo->lastInsertId();
                        wallet_credit($pdo, $mid, 'income', $pkgWallet, 'commission', $cid ?: null, $desc);
                    }
                    if ($pkgUpgrade > 0) {
                        $descU = $yp['name'] . ' pair reserve · cutoff ' . $slot . ' · upgrade';
                        wallet_credit($pdo, $mid, 'upgrade', $pkgUpgrade, 'commission', null, $descU, null, false);
                    }

                    $fresh = yuvan_package_by_id($pdo, $ypId);
                    if ($fresh) {
                        $fresh['pairs_matched'] = $pairsMatched;
                        yuvan_try_auto_upgrade($pdo, $mid, $fresh);
                        yuvan_settle_package_sponsor_income($pdo, $mid, $fresh);
                    }
                }
            }

            if ($memberPairs <= 0) {
                continue;
            }

            $totalsAfter = $commit ? yuvan_member_available_totals($pdo, $mid) : [
                'left' => $leftBefore,
                'right' => $rightBefore,
            ];

            $items[] = [
                'member_id' => $mid,
                'member_code' => (string) $m['member_id'],
                'full_name' => (string) $m['full_name'],
                'left_bv_before' => $leftBefore,
                'right_bv_before' => $rightBefore,
                'pairs' => $memberPairs,
                'matched_bv' => $memberPairs,
                'binary_gross' => round($memberGross, 2),
                'admin_charge' => 0.0,
                'binary_net' => round($memberWallet, 2),
                'matching_amount' => round($memberUpgrade, 2),
                'matching_to' => null,
                'left_bv_after' => $totalsAfter['left'],
                'right_bv_after' => $totalsAfter['right'],
                'note' => implode(', ', $pkgNotes),
            ];

            $pairsTotal += $memberPairs;
            $grossTotal += $memberGross;
            $walletTotal += $memberWallet;
            $upgradeTotal += $memberUpgrade;
            $paid++;

        }

        $closingId = null;
        if ($commit) {
            $insRun = $pdo->prepare("
                INSERT INTO closing_runs (
                    admin_id, members_processed, members_paid, pairs_total, matched_bv_total,
                    binary_gross_total, binary_net_total, matching_total, admin_charge_total,
                    pair_bv, binary_percent, matching_percent, flush_pairs, notes
                ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ");
            $insRun->execute([
                $adminId, $processed, $paid, round($pairsTotal, 2), round($pairsTotal, 2),
                round($grossTotal, 2), round($walletTotal, 2), round($upgradeTotal, 2), 0,
                1, 0, 0, 0, 'Yuvan cutoff ' . $slot,
            ]);
            $closingId = (int) $pdo->lastInsertId();

            $insItem = $pdo->prepare("
                INSERT INTO closing_items (
                    closing_id, member_id, left_bv_before, right_bv_before, pairs, matched_bv,
                    binary_gross, admin_charge, binary_net, matching_amount, matching_to,
                    left_bv_after, right_bv_after
                ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)
            ");
            foreach ($items as $it) {
                $insItem->execute([
                    $closingId, $it['member_id'], $it['left_bv_before'], $it['right_bv_before'],
                    $it['pairs'], $it['matched_bv'], $it['binary_gross'], $it['admin_charge'],
                    $it['binary_net'], $it['matching_amount'], $it['matching_to'],
                    $it['left_bv_after'], $it['right_bv_after'],
                ]);
            }

            yuvan_settle_due_sponsor_incomes($pdo);
            feature_save($pdo, 'yuvan_last_cutoff_slot', $slot);
            $pdo->commit();
            if ($adminId) {
                log_activity('binary_closing', "Yuvan cutoff {$slot}: paid {$paid} member(s)");
            }
        }

        $msg = $commit
            ? ($paid > 0 ? "Cutoff {$slot} closed. Paid {$paid} member(s)." : "Cutoff {$slot} closed. No pairs available.")
            : ($paid > 0 ? "Preview cutoff {$slot}: {$paid} member(s) would be paid." : "Preview cutoff {$slot}: no pairs available.");

        return [
            'ok' => true,
            'message' => $msg,
            'closing_id' => $closingId,
            'preview' => !$commit,
            'members_processed' => $processed,
            'members_paid' => $paid,
            'pairs_total' => round($pairsTotal, 2),
            'matched_bv_total' => round($pairsTotal, 2),
            'binary_gross_total' => round($grossTotal, 2),
            'binary_net_total' => round($walletTotal, 2),
            'matching_total' => round($upgradeTotal, 2),
            'admin_charge_total' => 0.0,
            'items' => $items,
            'cutoff_slot' => $slot,
        ];
    } catch (Throwable $e) {
        if ($commit && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return $empty('Yuvan cutoff closing failed.');
    }
}

/**
 * Close every missed Yuvan cutoff in order, up to 1 pair per cutoff.
 * @return array<string,mixed>
 */
function yuvan_run_due_closings(PDO $pdo, ?int $adminId = null, bool $commit = true): array
{
    $missed = yuvan_missed_cutoff_slots($pdo);
    if (!$missed) {
        $due = yuvan_due_cutoff();
        return yuvan_run_closing($pdo, $adminId, $commit, false, (string) ($due['slot'] ?? ''));
    }

    if (!$commit) {
        $due = yuvan_due_cutoff();
        return yuvan_run_closing($pdo, $adminId, false, false, (string) ($due['slot'] ?? ''));
    }

    $combined = null;
    $closed = 0;
    foreach ($missed as $slot) {
        $result = yuvan_run_closing($pdo, $adminId, true, false, $slot);
        if (empty($result['ok'])) {
            return $combined ?? $result;
        }
        $closed++;
        if ($combined === null) {
            $combined = $result;
            continue;
        }
        foreach (['members_paid', 'pairs_total', 'matched_bv_total', 'binary_gross_total', 'binary_net_total', 'matching_total'] as $key) {
            $combined[$key] = round((float) ($combined[$key] ?? 0) + (float) ($result[$key] ?? 0), 2);
        }
        $combined['members_processed'] = max((int) ($combined['members_processed'] ?? 0), (int) ($result['members_processed'] ?? 0));
        $combined['closing_id'] = $result['closing_id'] ?? $combined['closing_id'];
        $combined['cutoff_slot'] = $result['cutoff_slot'] ?? $slot;
        $combined['items'] = array_merge($combined['items'] ?? [], $result['items'] ?? []);
    }

    if ($combined === null) {
        return yuvan_run_closing($pdo, $adminId, true, false);
    }

    $combined['message'] = $closed > 1
        ? ('Closed ' . $closed . ' missed cutoffs. Paid pairs: ' . number_format((float) $combined['pairs_total'], 0) . '.')
        : (string) ($combined['message'] ?? 'Cutoff closed.');
    return $combined;
}

function yuvan_open_pair_summary(PDO $pdo): array
{
    yuvan_ensure_schema($pdo);
    yuvan_ensure_pair_counts($pdo);
    $due = yuvan_due_cutoff();
    $needDirect = setting('yuvan_require_direct_lr', '1') === '1';
    $rows = $pdo->query("
        SELECT id, left_bv, right_bv FROM members
        WHERE status = 'active' AND package_id IS NOT NULL
    ")->fetchAll();

    $pairs = 0.0;
    $eligible = 0;
    $estWallet = 0.0;
    foreach ($rows as $r) {
        $mid = (int) $r['id'];
        if ($needDirect && !yuvan_has_direct_lr($pdo, $mid)) {
            continue;
        }
        $memberPairs = 0;
        $cap = max(1, (int) setting('yuvan_pair_cap_cutoff', '1'));
        foreach (yuvan_member_active_packages($pdo, $mid) as $yp) {
            $avail = yuvan_package_available_counts($pdo, $mid, (int) $yp['id']);
            $match = yuvan_match_package_pairs($avail['left'], $avail['right'], (int) $yp['pairs_matched'], $cap, (int) ($yp['upgrade_pairs'] ?? 6));
            if ((int) $match['pairs'] <= 0) {
                continue;
            }
            $memberPairs += (int) $match['pairs'];
            $after = ((int) $yp['always_after_split'] === 1) || ((int) $yp['pairs_matched'] >= (int) $yp['upgrade_pairs']);
            $estWallet += ((int) $match['pairs']) * (float) ($after ? $yp['after_wallet'] : $yp['first_wallet']);
        }
        if ($memberPairs > 0) {
            $eligible++;
            $pairs += $memberPairs;
        }
    }

    return [
        'eligible_members' => $eligible,
        'pairs' => round($pairs, 2),
        'matched_bv' => round($pairs, 2),
        'est_binary_gross' => round($estWallet, 2),
        'pair_bv' => 1.0,
        'binary_percent' => 0.0,
        'flush_pairs' => 0,
        'cutoff_slot' => $due['slot'],
    ];
}

function yuvan_entry_package_id(PDO $pdo): int
{
    $starter = yuvan_starter($pdo);
    return $starter ? (int) $starter['package_id'] : 0;
}
