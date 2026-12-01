<?php
declare(strict_types=1);

final class Auth
{
    private const DUMMY_HASH = '$2y$12$bFQP/9Rap1fhdLpptTC1G.fidl2EqhuB3CzyOGsSO4pJLt1.5.LDu';

    private static array|false|null $user = null;

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user === false ? null : self::$user;
        }
        $id = $_SESSION['_user_id'] ?? null;
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
            self::$user = false;
            return null;
        }
        $row = Db::one(
            'SELECT id, username, display_name, last_login_at, last_login_ip, auth_version
             FROM mab_admins WHERE id = ?',
            [(int) $id]
        );
        if (!$row) {
            self::$user = false;
            unset($_SESSION['_user_id']);
            return null;
        }
        $sessionVersion = (int) ($_SESSION['_auth_version'] ?? 0);
        if ($sessionVersion !== (int) $row['auth_version']) {
            self::$user = false;
            unset($_SESSION['_user_id'], $_SESSION['_last_activity'], $_SESSION['_auth_version']);
            flash('warning', '管理员凭据已更新，请重新登录。');
            return null;
        }
        self::$user = $row;
        return $row;
    }

    public static function requireLogin(): void
    {
        $user = self::user();
        if (!$user) {
            redirect_to('login');
        }
        $idle = (int) config('app.session_idle_seconds', 28800);
        $last = (int) ($_SESSION['_last_activity'] ?? 0);
        if ($last > 0 && time() - $last > $idle) {
            self::logout();
            flash('warning', '登录已超过 8 小时未操作，请重新登录。');
            redirect_to('login');
        }
        $_SESSION['_last_activity'] = time();
    }

    /**
     * @return array{ok: bool, message: string, throttled?: bool}
     */
    public static function attempt(string $username, string $password, string $ip): array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            self::recordAttempt($username, $ip, false);
            return ['ok' => false, 'message' => '请输入管理员账号和密码。'];
        }

        $window = max(1, (int) config('app.login_window_minutes', 15));
        $ipFailures = (int) Db::value(
            "SELECT COUNT(*) FROM mab_login_attempts
             WHERE success = 0 AND ip = ? AND attempted_at >= DATE_SUB(NOW(), INTERVAL {$window} MINUTE)",
            [$ip],
            0
        );
        $pairFailures = (int) Db::value(
            "SELECT COUNT(*) FROM mab_login_attempts
             WHERE success = 0 AND ip = ? AND username = ?
               AND attempted_at >= DATE_SUB(NOW(), INTERVAL {$window} MINUTE)",
            [$ip, $username],
            0
        );
        $max = max(3, (int) config('app.login_max_attempts', 5));
        if ($ipFailures >= ($max * 2) || $pairFailures >= $max) {
            return [
                'ok' => false,
                'throttled' => true,
                'message' => '尝试次数过多，请稍后再试。',
            ];
        }

        $admin = Db::one(
            'SELECT id, username, password_hash, display_name, auth_version FROM mab_admins WHERE username = ? LIMIT 1',
            [$username]
        );
        $hash = $admin['password_hash'] ?? self::DUMMY_HASH;
        $verified = password_verify($password, (string) $hash);
        if (!$admin || !$verified) {
            self::recordAttempt($username, $ip, false);
            return ['ok' => false, 'message' => '账号或密码不正确。'];
        }

        if (password_needs_rehash((string) $admin['password_hash'], PASSWORD_ARGON2ID)) {
            Db::q(
                'UPDATE mab_admins SET password_hash = ? WHERE id = ?',
                [password_hash($password, PASSWORD_ARGON2ID), (int) $admin['id']]
            );
        }

        Db::q(
            'UPDATE mab_admins SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?',
            [$ip, (int) $admin['id']]
        );
        Db::q(
            'DELETE FROM mab_login_attempts WHERE success = 0 AND ip = ? AND username = ?',
            [$ip, $username]
        );
        self::recordAttempt($username, $ip, true);
        self::login($admin);
        audit('登录', (string) $admin['username'], ['ip' => $ip]);
        return ['ok' => true, 'message' => '登录成功。'];
    }

    private static function recordAttempt(string $username, string $ip, bool $success): void
    {
        try {
            Db::q(
                'INSERT INTO mab_login_attempts (username, ip, success) VALUES (?, ?, ?)',
                [mb_substr($username, 0, 64), $ip, $success ? 1 : 0]
            );
        } catch (Throwable $e) {
            error_log('MAB login attempt log failed: ' . $e->getMessage());
        }
    }

    private static function login(array $admin): void
    {
        session_regenerate_id(true);
        $_SESSION['_user_id'] = (int) $admin['id'];
        $_SESSION['_auth_version'] = (int) $admin['auth_version'];
        $_SESSION['_login_at'] = time();
        $_SESSION['_last_activity'] = time();
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        self::$user = [
            'id' => (int) $admin['id'],
            'username' => (string) $admin['username'],
            'display_name' => (string) $admin['display_name'],
        ];
    }

    public static function logout(): void
    {
        unset($_SESSION['_user_id'], $_SESSION['_last_activity'], $_SESSION['_auth_version'], $_SESSION['_login_at'], $_SESSION['_csrf']);
        self::$user = false;
        session_regenerate_id(true);
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public static function changePassword(string $current, string $new, string $confirm): array
    {
        $user = self::user();
        if (!$user) {
            return ['ok' => false, 'message' => '登录状态已失效。'];
        }
        if (mb_strlen($new) < 12) {
            return ['ok' => false, 'message' => '新密码至少需要 12 个字符。'];
        }
        if ($new !== $confirm) {
            return ['ok' => false, 'message' => '两次输入的新密码不一致。'];
        }
        if ($new === $current) {
            return ['ok' => false, 'message' => '新密码不能与当前密码相同。'];
        }
        $row = Db::one('SELECT password_hash FROM mab_admins WHERE id = ?', [(int) $user['id']]);
        if (!$row || !password_verify($current, (string) $row['password_hash'])) {
            return ['ok' => false, 'message' => '当前密码不正确。'];
        }
        Db::q(
            'UPDATE mab_admins
             SET password_hash = ?, password_changed_at = NOW(), auth_version = auth_version + 1
             WHERE id = ?',
            [password_hash($new, PASSWORD_ARGON2ID), (int) $user['id']]
        );
        $newVersion = (int) Db::value('SELECT auth_version FROM mab_admins WHERE id = ?', [(int) $user['id']], 0);
        $_SESSION['_auth_version'] = $newVersion;
        $_SESSION['_login_at'] = time();
        audit('修改密码', (string) $user['username']);
        return ['ok' => true, 'message' => '管理员密码已更新。'];
    }
}
