<?php
declare(strict_types=1);

function config(?string $key = null, mixed $default = null): mixed
{
    $config = $GLOBALS['mab_config'] ?? [];
    if ($key === null || $key === '') {
        return $config;
    }
    $value = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_url(): string
{
    return MAB_BASE_PATH === '' ? '/' : MAB_BASE_PATH . '/';
}

function url(string $route = 'dashboard', array $params = []): string
{
    $query = array_merge(['r' => $route], $params);
    return base_url() . '?' . http_build_query($query);
}

function asset_url(string $path): string
{
    return (MAB_BASE_PATH === '' ? '' : MAB_BASE_PATH) . '/assets/' . ltrim($path, '/');
}

function redirect_to(string $route = 'dashboard', array $params = [], int $status = 302): never
{
    header('Location: ' . url($route, $params), true, $status);
    exit;
}

function current_route(): string
{
    $route = $_GET['r'] ?? 'dashboard';
    return is_string($route) ? $route : 'dashboard';
}

function is_post(): bool
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
}

function post_string(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_scalar($value) ? trim((string) $value) : $default;
}

function post_raw(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_scalar($value) ? (string) $value : $default;
}

function post_bool(string $key): bool
{
    return isset($_POST[$key]) && $_POST[$key] !== '' && $_POST[$key] !== '0';
}

function get_string(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_scalar($value) ? trim((string) $value) : $default;
}

function int_in_range(mixed $value, int $min, int $max): ?int
{
    if ($value === null || $value === '' || !is_scalar($value)) {
        return null;
    }
    $value = trim((string) $value);
    if ($value === '' || !preg_match('/^\d+$/', $value)) {
        return null;
    }
    $int = (int) $value;
    return ($int >= $min && $int <= $max) ? $int : null;
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $sent = $_POST['_csrf'] ?? '';
    $known = $_SESSION['_csrf'] ?? '';
    return is_string($sent) && is_string($known) && $known !== '' && hash_equals($known, $sent);
}

function flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function pull_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

function settings_cache(bool $reload = false): array
{
    if ($reload || !isset($GLOBALS['mab_settings_cache']) || !is_array($GLOBALS['mab_settings_cache'])) {
        try {
            $rows = Db::all('SELECT setting_key, value FROM mab_settings');
            $cache = [];
            foreach ($rows as $row) {
                $cache[(string) $row['setting_key']] = $row['value'];
            }
            $GLOBALS['mab_settings_cache'] = $cache;
        } catch (Throwable $e) {
            $GLOBALS['mab_settings_cache'] = [];
        }
    }
    return $GLOBALS['mab_settings_cache'];
}

function setting(string $key, mixed $default = null): mixed
{
    $cache = settings_cache();
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

function set_setting(string $key, string $value): void
{
    Db::q(
        'INSERT INTO mab_settings (setting_key, value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE value = VALUES(value)',
        [$key, $value]
    );
    settings_cache(true);
}

function audit(string $action, string $target = '', array|string|null $details = null): void
{
    $actor = 'system';
    try {
        if (class_exists('Auth', false)) {
            $user = Auth::user();
            if ($user) {
                $actor = (string) $user['username'];
            }
        }
        if (is_array($details)) {
            $details = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        Db::q(
            'INSERT INTO mab_audit (actor, action, target, details, ip) VALUES (?, ?, ?, ?, ?)',
            [$actor, mb_substr($action, 0, 64), mb_substr($target, 0, 190), $details, client_ip()]
        );
    } catch (Throwable $e) {
        error_log('MAB audit failed: ' . $e->getMessage());
    }
}

function format_dt(mixed $value, string $fallback = '—'): string
{
    if ($value === null || $value === '') {
        return $fallback;
    }
    try {
        $dt = new DateTimeImmutable((string) $value);
        return $dt->format('Y-m-d H:i:s');
    } catch (Throwable) {
        return $fallback;
    }
}

function format_date(mixed $value, string $fallback = '—'): string
{
    if ($value === null || $value === '') {
        return $fallback;
    }
    try {
        $dt = new DateTimeImmutable((string) $value);
        return $dt->format('Y-m-d');
    } catch (Throwable) {
        return $fallback;
    }
}

function relative_time(mixed $value): string
{
    if ($value === null || $value === '') {
        return '从未';
    }
    $ts = strtotime((string) $value);
    if ($ts === false) {
        return '—';
    }
    $diff = time() - $ts;
    if ($diff < 0) {
        return format_dt($value);
    }
    if ($diff < 60) {
        return '刚刚';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' 分钟前';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' 小时前';
    }
    if ($diff < 172800) {
        return '昨天 ' . date('H:i', $ts);
    }
    return date('Y-m-d H:i', $ts);
}

function format_duration(?int $seconds): string
{
    if ($seconds === null || $seconds <= 0) {
        return '—';
    }
    if ($seconds % 86400 === 0) {
        return ($seconds / 86400) . ' 天';
    }
    if ($seconds % 3600 === 0) {
        return ($seconds / 3600) . ' 小时';
    }
    if ($seconds % 60 === 0) {
        return ($seconds / 60) . ' 分钟';
    }
    return $seconds . ' 秒';
}

function valid_date_string(?string $date): ?string
{
    if ($date === null || trim($date) === '') {
        return null;
    }
    $date = trim($date);
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        return null;
    }
    return $date;
}

function random_secret(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

function mask_secret(string $secret): string
{
    $len = strlen($secret);
    if ($len === 0) {
        return '—';
    }
    return str_repeat('•', min(12, max(6, $len))) . '  (' . $len . ' 字符)';
}

function valid_nasname(string $value): bool
{
    $value = trim($value);
    if (filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return $value !== '0.0.0.0';
    }
    if (!str_contains($value, '/')) {
        return false;
    }
    [$ip, $prefix] = array_pad(explode('/', $value, 2), 2, '');
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return false;
    }
    if ($prefix === '' || !preg_match('/^(?:[0-9]|[12][0-9]|3[0-2])$/', $prefix)) {
        return false;
    }
    if ((int) $prefix === 0) {
        return false;
    }
    return true;
}

function valid_shortname(string $value): bool
{
    return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,31}$/', $value);
}

function derived_shortname(string $nasname): string
{
    return 'sw-' . str_replace(['.', '/', ':', '-'], '-', $nasname);
}

function valid_secret(string $secret): bool
{
    $len = strlen($secret);
    // Restrict to characters that can be embedded safely in common switch CLIs.
    return $len >= 8 && $len <= 60 && (bool) preg_match('/^[A-Za-z0-9_.+=:@-]+$/', $secret);
}

function valid_group_name(string $name): bool
{
    return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/', $name);
}

function valid_port_range(string $value): bool
{
    return $value === '' || (bool) preg_match('/^[A-Za-z0-9 .,:\/_-]{1,120}$/', $value);
}

function truncate_text(string $text, int $length = 80): string
{
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return mb_substr($text, 0, $length - 1) . '…';
}

function csv_safe(mixed $value): string
{
    $value = (string) $value;
    if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

function app_name(): string
{
    return (string) setting('site_name', config('app.name', 'MAB 准入管理'));
}

function app_version(): string
{
    return (string) config('app.version', '1.0.0');
}

function nav_is(array $routes): bool
{
    return in_array(current_route(), $routes, true);
}

function icon(string $name, int $size = 18, string $class = ''): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'devices' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H18a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6.5A2.5 2.5 0 0 1 4 18.5z"/><path d="M8 7h8M8 11h8M8 15h5"/>',
        'groups' => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5"/><path d="m3 16 9 5 9-5"/>',
        'nas' => '<rect x="3" y="4" width="18" height="6" rx="2"/><rect x="3" y="14" width="18" height="6" rx="2"/><path d="M7 7h.01M7 17h.01"/>',
        'activity' => '<path d="M3 12h4l2.5-6 5 12 2.5-6h4"/>',
        'audit' => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>',
        'test' => '<path d="m13 2-9 12h7l-1 8 9-12h-7z"/>',
        'settings' => '<path d="M4 6h10M18 6h2M4 12h2M10 12h10M4 18h8M16 18h4"/><circle cx="16" cy="6" r="2"/><circle cx="8" cy="12" r="2"/><circle cx="14" cy="18" r="2"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'upload' => '<path d="M12 16V4m0 0 4 4m-4-4L8 8"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
        'download' => '<path d="M12 4v12m0 0 4-4m-4 4-4-4"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
        'eye' => '<path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/>',
        'eye-off' => '<path d="m3 3 18 18M10.6 6.3A10.8 10.8 0 0 1 12 6c6 0 9.5 6 9.5 6a17 17 0 0 1-3.1 3.5M6.1 6.1C3.9 7.6 2.5 12 2.5 12s3.5 6 9.5 6a10 10 0 0 0 4.1-.9"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'trash' => '<path d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M6 7l1 13h10l1-13M10 11v5M14 11v5"/>',
        'refresh' => '<path d="M20 7v5h-5"/><path d="M4 17v-5h5"/><path d="M6.1 9A7 7 0 0 1 18 7l2 5M18 15a7 7 0 0 1-11.9 2L4 12"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/>',
        'x-circle' => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
        'alert' => '<path d="M10.3 3.9 2.6 17a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'arrow-left' => '<path d="m15 18-6-6 6-6"/>',
        'arrow-right' => '<path d="m9 18 6-6-6-6"/>',
        'logout' => '<path d="M10 17l5-5-5-5M15 12H3"/><path d="M14 3h5a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-5"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'shield' => '<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8 7.5 9.5 4.3-1.5 7.5-4.9 7.5-9.5V6L12 3Z"/><path d="m9 12 2 2 4-4"/>',
        'lock' => '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 3l3 3M14 6l3 3"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
        'filter' => '<path d="M3 5h18l-7 8v6l-4 2v-8L3 5Z"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'more' => '<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
        'wifi' => '<path d="M4.9 9.9a10 10 0 0 1 14.2 0M7.8 12.8a6 6 0 0 1 8.4 0M10.6 15.6a2.5 2.5 0 0 1 2.8 0"/><circle cx="12" cy="19" r="1"/>',
    ];
    $body = $paths[$name] ?? $paths['info'];
    $classAttr = $class !== '' ? ' ' . e($class) : '';
    return '<svg class="icon' . $classAttr . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

function pagination_html(array $pager, string $route, array $params = []): string
{
    $page = max(1, (int) ($pager['page'] ?? 1));
    $pages = max(1, (int) ($pager['pages'] ?? 1));
    if ($pages <= 1) {
        return '';
    }
    $windowStart = max(1, $page - 2);
    $windowEnd = min($pages, $page + 2);
    $items = [];
    $mk = static function (int $p) use ($route, $params): string {
        return e(url($route, array_merge($params, ['page' => $p])));
    };

    $items[] = $page > 1
        ? '<a class="page-btn" href="' . $mk($page - 1) . '" aria-label="上一页">' . icon('arrow-left', 16) . '</a>'
        : '<span class="page-btn is-disabled" aria-hidden="true">' . icon('arrow-left', 16) . '</span>';

    if ($windowStart > 1) {
        $items[] = '<a class="page-btn" href="' . $mk(1) . '">1</a>';
        if ($windowStart > 2) {
            $items[] = '<span class="page-gap">…</span>';
        }
    }
    for ($p = $windowStart; $p <= $windowEnd; $p++) {
        $items[] = $p === $page
            ? '<span class="page-btn is-current" aria-current="page">' . $p . '</span>'
            : '<a class="page-btn" href="' . $mk($p) . '">' . $p . '</a>';
    }
    if ($windowEnd < $pages) {
        if ($windowEnd < $pages - 1) {
            $items[] = '<span class="page-gap">…</span>';
        }
        $items[] = '<a class="page-btn" href="' . $mk($pages) . '">' . $pages . '</a>';
    }
    $items[] = $page < $pages
        ? '<a class="page-btn" href="' . $mk($page + 1) . '" aria-label="下一页">' . icon('arrow-right', 16) . '</a>'
        : '<span class="page-btn is-disabled" aria-hidden="true">' . icon('arrow-right', 16) . '</span>';

    $start = (($page - 1) * (int) ($pager['per_page'] ?? 25)) + 1;
    $end = min((int) ($pager['total'] ?? 0), $page * (int) ($pager['per_page'] ?? 25));
    return '<div class="pagination"><span class="page-summary">第 ' . $start . '–' . $end . ' 条，共 ' . (int) ($pager['total'] ?? 0) . ' 条</span><nav class="page-list" aria-label="分页">'
        . implode('', $items) . '</nav></div>';
}

function render(string $view, array $data = []): void
{
    $viewFile = __DIR__ . '/views/' . $view . '.php';
    if (!is_file($viewFile)) {
        throw new RuntimeException('View not found: ' . $view);
    }
    $pageTitle = $data['page_title'] ?? app_name();
    $activeNav = $data['active_nav'] ?? '';
    $user = Auth::user();
    $flashes = pull_flashes();
    ob_start();
    extract($data, EXTR_SKIP);
    require $viewFile;
    $content = (string) ob_get_clean();
    require __DIR__ . '/views/layout.php';
}

function render_login(array $data = []): void
{
    $flashes = pull_flashes();
    $pageTitle = $data['page_title'] ?? ('登录 · ' . app_name());
    extract($data, EXTR_SKIP);
    require __DIR__ . '/views/login.php';
}

function send_csv(string $filename, array $headers, iterable $rows): never
{
    send_download_headers($filename, 'text/csv; charset=UTF-8');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers, ',', '"', '');
    foreach ($rows as $row) {
        fputcsv($out, array_values($row), ',', '"', '');
    }
    fclose($out);
    exit;
}

function send_text_file(string $filename, string $content, string $mime = 'text/plain; charset=UTF-8'): never
{
    send_download_headers($filename, $mime);
    echo $content;
    exit;
}

function send_download_headers(string $filename, string $mime): void
{
    $safe = preg_replace('/[^A-Za-z0-9_.-]+/', '-', $filename) ?: 'download.txt';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $safe . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
}
