<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'pccc_longson');
define('DB_USER', 'root');
define('DB_PASS', '');

$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/.');
define('BASE_URL', $basePath);

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header_remove('X-Powered-By');
}
ini_set('expose_php', '0');
ini_set('display_errors', '0');
