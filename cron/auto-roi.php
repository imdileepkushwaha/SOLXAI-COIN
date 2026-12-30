<?php
/**
 * Daily ROI cron.
 * HTTP: /cron/auto-roi.php?token=YOUR_TOKEN
 * CLI:  php cron/auto-roi.php
 */

if (PHP_SAPI === 'cli' && empty($_SERVER['HTTP_HOST'])) {
    $_SERVER['HTTP_HOST'] = 'localhost';
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/crypto.php';

if (!headers_sent()) {
    header('Content-Type: text/plain; charset=utf-8');
}

$isCli = PHP_SAPI === 'cli';
$tokenOk = false;
if ($isCli) {
    $tokenOk = true;
} else {
    $expected = setting('closing_auto_cron_token', '');
    $given = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
    if ($expected !== '' && hash_equals($expected, $given)) {
        $tokenOk = true;
    }
}

if (!$tokenOk) {
    http_response_code(403);
    echo "Forbidden\n";
    exit;
}

crypto_ensure_schema($pdo);
if (solxai_installed()) {
    $run = solxai_enabled() ? solxai_run_due($pdo) : ['ok' => true, 'message' => 'SOLXAI plan is paused.'];
    echo ($run['ok'] ? 'OK ' : 'FAIL ') . $run['message'] . "\n";
    exit($run['ok'] ? 0 : 1);
}
$run = roi_run($pdo, 0, true, date('Y-m-d'));
echo ($run['ok'] || !empty($run['already']) ? 'OK' : 'FAIL') . ' ' . ($run['message'] ?? '') . "\n";
exit(!empty($run['ok']) || !empty($run['already']) ? 0 : 1);
