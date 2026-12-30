<?php
/**
 * User income / commission report helpers
 */
require_once __DIR__ . '/../config/database.php';

/** Full catalog of income types (for historical filters / meta lookup). */
function income_types_catalog(): array
{
    return [
        'binary' => [
            'key' => 'binary',
            'label' => 'Binary Income',
            'short' => 'Binary',
            'file' => 'income-binary.php',
            'kicker' => 'Pair matching',
            'desc' => 'Earnings from left/right binary pairs in your team.',
            'tone' => 'blue',
        ],
        'referral' => [
            'key' => 'referral',
            'label' => 'Referral/Direct Income',
            'short' => 'Referral/Direct',
            'file' => 'income-referral.php',
            'kicker' => 'Direct sponsor',
            'desc' => 'Bonus credited when your direct members activate a package.',
            'tone' => 'green',
        ],
        'matching' => [
            'key' => 'matching',
            'label' => 'Matching Income',
            'short' => 'Matching',
            'file' => 'income-matching.php',
            'kicker' => 'Team match',
            'desc' => 'Matching bonus on binary income earned by your downline.',
            'tone' => 'orange',
        ],
        'upgrade' => [
            'key' => 'upgrade',
            'label' => 'Upgrade Income',
            'short' => 'Upgrade',
            'file' => 'income-upgrade.php',
            'kicker' => 'Pair reserve',
            'desc' => 'Upgrade share of binary pair income reserved for the next package.',
            'tone' => 'orange',
        ],
        'level' => [
            'key' => 'level',
            'label' => 'Level Income',
            'short' => 'Level',
            'file' => 'income-level.php',
            'kicker' => 'Generation',
            'desc' => 'Level-wise income from deeper generations in your network.',
            'tone' => 'purple',
        ],
        'roi' => [
            'key' => 'roi',
            'label' => 'ROI Income',
            'short' => 'ROI',
            'file' => 'income-roi.php',
            'kicker' => 'Daily trading profit',
            'desc' => 'Daily ROI credited from your active trading plan.',
            'tone' => 'gold',
        ],
        'other' => [
            'key' => 'other',
            'label' => 'Other Income',
            'short' => 'Other',
            'file' => 'income-other.php',
            'kicker' => 'Adjustments',
            'desc' => 'Manual credits, rewards, and other special income entries.',
            'tone' => 'gold',
        ],
    ];
}

/** Enabled income types for the current plan / feature flags (+ always other). */
function income_types(): array
{
    $all = income_types_catalog();
    if (function_exists('solxai_installed') && solxai_installed()) {
        $all['roi'] = array_merge($all['roi'], ['label' => 'Mining Income', 'short' => 'Mining', 'kicker' => 'Daily mining',
            'desc' => 'Daily mining rewards from your package, credited in SOLX.']);
        $all['other'] = array_merge($all['other'], ['label' => 'Rank & Other Income', 'short' => 'Rank & Other', 'kicker' => 'Rank rewards',
            'desc' => 'Monthly rank rewards and other SOLX income.']);
    }
    $out = [];
    if (feature_enabled('feature_binary_income') && plan_uses_binary()) {
        $out['binary'] = $all['binary'];
    }
    if (feature_enabled('feature_referral_income')) {
        $out['referral'] = $all['referral'];
    }
    if (function_exists('yuvan_enabled') && yuvan_enabled()) {
        $out['upgrade'] = $all['upgrade'];
    } elseif (feature_enabled('feature_matching_income') && plan_uses_binary()) {
        $out['matching'] = $all['matching'];
    }
    if (feature_enabled('feature_level_income') && plan_uses_level()) {
        $out['level'] = $all['level'];
    }
    if (feature_enabled('feature_roi_income', true)) {
        $out['roi'] = $all['roi'];
    }
    $out['other'] = $all['other'];
    return $out;
}

function income_type_meta(string $type): ?array
{
    $types = income_types();
    if (isset($types[$type])) {
        return $types[$type];
    }
    $catalog = income_types_catalog();
    return $catalog[$type] ?? null;
}

/** SVG icon markup for income type / banner (stroke icons). */
function income_type_icon(string $type): string
{
    return match ($type) {
        'binary' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg>',
        'referral' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 11l-3-3 3-3"/></svg>',
        'matching' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>',
        'upgrade' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 19V5"/><path d="M5 12l7-7 7 7"/></svg>',
        'level' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16M7 15V9M12 15V5M17 15v-3"/></svg>',
        'roi' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19V5"/><path d="M4 19h16"/><path d="M8 15l3-4 3 2 5-7"/></svg>',
        'other' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2l3 7h7l-5.5 4.5L18 21l-6-4-6 4 1.5-7.5L2 9h7z"/></svg>',
        'summary' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>',
        'recent' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>',
        default => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>',
    };
}

function income_status_pill(string $status): string
{
    $s = strtolower($status);
    $cls = match ($s) {
        'paid' => 'is-ok',
        'pending' => 'is-wait',
        'cancelled' => 'is-bad',
        default => 'is-muted',
    };
    return '<span class="inc-pill ' . $cls . '">' . e(ucfirst($s)) . '</span>';
}

function income_upgrade_enabled(): bool
{
    return function_exists('yuvan_enabled') && yuvan_enabled();
}

function income_upgrade_status_allows(?string $status): bool
{
    return $status === null || $status === '' || $status === 'paid';
}

function income_upgrade_sum(PDO $pdo, int $memberId, ?string $status = null): float
{
    if (!income_upgrade_status_allows($status)) {
        return 0.0;
    }
    if (function_exists('wallet_ensure_schema')) {
        wallet_ensure_schema($pdo);
    }
    try {
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM wallet_ledger
            WHERE member_id = ? AND wallet_type = 'upgrade' AND direction = 'credit'
        ");
        $stmt->execute([$memberId]);
        return (float) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0.0;
    }
}

function income_upgrade_count(PDO $pdo, int $memberId, ?string $status = null): int
{
    if (!income_upgrade_status_allows($status)) {
        return 0;
    }
    if (function_exists('wallet_ensure_schema')) {
        wallet_ensure_schema($pdo);
    }
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM wallet_ledger
            WHERE member_id = ? AND wallet_type = 'upgrade' AND direction = 'credit'
        ");
        $stmt->execute([$memberId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function income_sum(PDO $pdo, int $memberId, ?string $type = null, ?string $status = null): float
{
    if ($type === 'upgrade') {
        return income_upgrade_sum($pdo, $memberId, $status);
    }
    $where = ['member_id = ?'];
    $params = [$memberId];
    if ($type !== null && $type !== '') {
        $where[] = 'type = ?';
        $params[] = $type;
    }
    if ($status !== null && $status !== '') {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    $sql = 'SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE ' . implode(' AND ', $where);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $total = (float) $stmt->fetchColumn();
    if (($type === null || $type === '') && income_upgrade_enabled()) {
        $total += income_upgrade_sum($pdo, $memberId, $status);
    }
    return $total;
}

function income_count(PDO $pdo, int $memberId, ?string $type = null, ?string $status = null): int
{
    if ($type === 'upgrade') {
        return income_upgrade_count($pdo, $memberId, $status);
    }
    $where = ['member_id = ?'];
    $params = [$memberId];
    if ($type !== null && $type !== '') {
        $where[] = 'type = ?';
        $params[] = $type;
    }
    if ($status !== null && $status !== '') {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    $sql = 'SELECT COUNT(*) FROM commissions WHERE ' . implode(' AND ', $where);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();
    if (($type === null || $type === '') && income_upgrade_enabled()) {
        $total += income_upgrade_count($pdo, $memberId, $status);
    }
    return $total;
}

/**
 * Fetch paginated commission rows for a member.
 * @return array{rows:array,total:int,total_pages:int,page:int}
 */
function income_fetch_upgrade_rows(PDO $pdo, int $memberId, string $statusFilter = '', int $page = 1, int $perPage = 15): array
{
    $page = max(1, $page);
    $perPage = max(5, min(50, $perPage));
    $offset = ($page - 1) * $perPage;

    if (!income_upgrade_status_allows($statusFilter === '' ? null : $statusFilter)) {
        return [
            'rows' => [],
            'total' => 0,
            'total_pages' => 1,
            'page' => 1,
        ];
    }

    if (function_exists('wallet_ensure_schema')) {
        wallet_ensure_schema($pdo);
    }

    $total = income_upgrade_count($pdo, $memberId, $statusFilter === '' ? null : $statusFilter);
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    $rows = [];
    try {
        $stmt = $pdo->prepare("
            SELECT id, amount, note, created_at
            FROM wallet_ledger
            WHERE member_id = ? AND wallet_type = 'upgrade' AND direction = 'credit'
            ORDER BY id DESC
            LIMIT $perPage OFFSET $offset
        ");
        $stmt->execute([$memberId]);
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'type' => 'upgrade',
                'amount' => (float) $row['amount'],
                'description' => (string) ($row['note'] ?? ''),
                'status' => 'paid',
                'created_at' => (string) $row['created_at'],
                'from_mid' => null,
                'from_name' => null,
                'from_username' => null,
            ];
        }
    } catch (Throwable $e) {
        $rows = [];
    }

    return [
        'rows' => $rows,
        'total' => $total,
        'total_pages' => $totalPages,
        'page' => $page,
    ];
}

/**
 * Recent commission rows plus upgrade credits, newest first.
 * @return list<array<string,mixed>>
 */
function income_recent_rows(PDO $pdo, int $memberId, int $limit = 10): array
{
    $limit = max(1, min(50, $limit));
    $rows = [];
    try {
        $rs = $pdo->prepare("
            SELECT c.*, fm.member_id AS from_mid, fm.full_name AS from_name
            FROM commissions c
            LEFT JOIN members fm ON fm.id = c.from_member_id
            WHERE c.member_id = ?
            ORDER BY c.id DESC
            LIMIT $limit
        ");
        $rs->execute([$memberId]);
        $rows = $rs->fetchAll() ?: [];
    } catch (Throwable $e) {
        $rows = [];
    }

    if (income_upgrade_enabled()) {
        $upgrade = income_fetch_upgrade_rows($pdo, $memberId, '', 1, $limit);
        foreach ($upgrade['rows'] as $row) {
            $rows[] = $row;
        }
    }

    usort($rows, static function (array $a, array $b): int {
        $ta = strtotime((string) ($a['created_at'] ?? '')) ?: 0;
        $tb = strtotime((string) ($b['created_at'] ?? '')) ?: 0;
        if ($ta === $tb) {
            return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        }
        return $tb <=> $ta;
    });

    return array_slice($rows, 0, $limit);
}

function income_fetch_rows(PDO $pdo, int $memberId, string $type, string $statusFilter = '', int $page = 1, int $perPage = 15): array
{
    if ($type === 'upgrade') {
        return income_fetch_upgrade_rows($pdo, $memberId, $statusFilter, $page, $perPage);
    }

    $page = max(1, $page);
    $perPage = max(5, min(50, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['c.member_id = ?', 'c.type = ?'];
    $params = [$memberId, $type];
    if (in_array($statusFilter, ['pending', 'paid', 'cancelled'], true)) {
        $where[] = 'c.status = ?';
        $params[] = $statusFilter;
    }
    $whereSql = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM commissions c WHERE $whereSql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));

    $stmt = $pdo->prepare("
        SELECT c.*,
               fm.member_id AS from_mid,
               fm.full_name AS from_name,
               fm.username AS from_username
        FROM commissions c
        LEFT JOIN members fm ON fm.id = c.from_member_id
        WHERE $whereSql
        ORDER BY c.id DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);

    return [
        'rows' => $stmt->fetchAll(),
        'total' => $total,
        'total_pages' => $totalPages,
        'page' => $page,
    ];
}
