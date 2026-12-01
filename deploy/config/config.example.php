<?php
declare(strict_types=1);

return [
    'db' => [
        // Unix socket is preferred on the same host. For TCP use:
        // mysql:host=127.0.0.1;port=3306;dbname=radius;charset=utf8mb4
        'dsn'  => 'mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=radius;charset=utf8mb4',
        'user' => 'mabui',
        'pass' => 'CHANGE_ME_TO_A_STRONG_RANDOM_PASSWORD',
    ],
    'app' => [
        'name' => 'MAB Access Manager',
        'version' => '1.0.0',
        'timezone' => 'Asia/Shanghai',
        'session_name' => 'mabui_sid',
        'session_idle_seconds' => 28800,
        'login_max_attempts' => 5,
        'login_window_minutes' => 15,
        // null = auto-detect from the public URL (/mab => /mab).
        'base_path' => null,
    ],
    'radius' => [
        'helper' => '/usr/local/sbin/mab-radiusctl',
        'sudo' => '/usr/bin/sudo',
    ],
];
