<?php
require_once __DIR__ . '/../includes/income.php';
if (!function_exists('yuvan_enabled') || !yuvan_enabled()) {
    header('Location: income-summary.php');
    exit;
}
$incomeType = 'upgrade';
require_once __DIR__ . '/includes/income-report.php';
