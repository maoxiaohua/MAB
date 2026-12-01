<?php
declare(strict_types=1);

define('MAB_APP_ROOT', dirname(__DIR__));
define('MAB_CONFIG_FILE', getenv('MAB_CONFIG_FILE') ?: '/etc/mab-radius/config.php');

if (!is_file(MAB_CONFIG_FILE)) {
    http_response_code(500);
    exit('Application configuration is missing.');
}

$GLOBALS['mab_config'] = require MAB_CONFIG_FILE;

require __DIR__ . '/helpers.php';

date_default_timezone_set((string) config('app.timezone', 'Asia/Shanghai'));

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    @ini_set('error_log', '/var/log/mab-radius/php-error.log');

    // Determine the public base path (normally /mab).
    $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    $scriptDir = rtrim($scriptDir, '/');
    if ($scriptDir === '.' || $scriptDir === '/') {
        $scriptDir = '';
    }
    $configuredBase = config('app.base_path');
    $basePath = is_string($configuredBase) && $configuredBase !== '' ? rtrim($configuredBase, '/') : $scriptDir;
    define('MAB_BASE_PATH', $basePath);

    if (session_status() !== PHP_SESSION_ACTIVE) {
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');
        session_name((string) config('app.session_name', 'mabui_sid'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => ($basePath === '' ? '/' : $basePath . '/'),
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', '28800');
        session_start();
    }

    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'");
} else {
    define('MAB_BASE_PATH', '');
}

require __DIR__ . '/Db.php';
require __DIR__ . '/Mac.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/services/MabService.php';
require __DIR__ . '/services/SwitchConfig.php';
require __DIR__ . '/services/SystemService.php';
require __DIR__ . '/services/Importer.php';
