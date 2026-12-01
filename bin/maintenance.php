<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

require dirname(__DIR__) . '/app/bootstrap.php';

$lockPath = '/var/log/mab-radius/maintenance.lock';
$lock = @fopen($lockPath, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "maintenance already running\n");
    exit(1);
}

try {
    $expired = MabService::refreshExpired();
    if ($expired > 0) {
        echo '[' . date('Y-m-d H:i:s') . "] expired devices disabled: {$expired}\n";
    }
    $cleaned = Db::execute(
        'DELETE FROM mab_login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 90 DAY)'
    );
    if ($cleaned > 0) {
        echo '[' . date('Y-m-d H:i:s') . "] old login attempts removed: {$cleaned}\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] maintenance error: ' . $e->getMessage() . "\n");
    exit(1);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
