<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

require dirname(__DIR__) . '/app/bootstrap.php';

$username = $argv[1] ?? getenv('MAB_ADMIN_USER') ?: 'mabadmin';
$admin = Db::one('SELECT id, username FROM mab_admins WHERE username = ?', [$username]);
if (!$admin) {
    fwrite(STDERR, "Admin not found: {$username}\n");
    exit(1);
}

$password = getenv('MAB_NEW_PASSWORD') ?: '';
if ($password === '') {
    $password = substr(strtr(base64_encode(random_bytes(24)), '+/', 'Aa'), 0, 20);
}
if (mb_strlen($password) < 12) {
    fwrite(STDERR, "New password must be at least 12 characters.\n");
    exit(1);
}

Db::q(
    'UPDATE mab_admins SET password_hash = ?, password_changed_at = NOW(), auth_version = auth_version + 1 WHERE id = ?',
    [password_hash($password, PASSWORD_ARGON2ID), (int) $admin['id']]
);
audit('CLI 重置密码', (string) $admin['username']);
echo "Admin: {$admin['username']}\n";
echo "New password: {$password}\n";
echo "Other web sessions are invalidated on their next request.\n";
