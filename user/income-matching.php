<?php
require_once __DIR__ . '/../includes/income.php';
if (function_exists('yuvan_enabled') && yuvan_enabled()) {
    header('Location: income-upgrade.php');
    exit;
}
$incomeType = 'matching';
require_once __DIR__ . '/includes/income-report.php';
