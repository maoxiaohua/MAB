<?php
declare(strict_types=1);

final class SettingsController
{
    public static function index(): void
    {
        if (is_post()) {
            self::handlePost();
            return;
        }
        $status = null;
        $statusError = null;
        try {
            $status = SystemService::status();
        } catch (Throwable $e) {
            $statusError = '无法读取服务状态：' . $e->getMessage();
        }
        $systemResult = $_SESSION['system_result'] ?? null;
        unset($_SESSION['system_result']);

        $dbVersion = '';
        try {
            $dbVersion = (string) Db::pdo()->getAttribute(PDO::ATTR_SERVER_VERSION);
        } catch (Throwable) {
        }

        render('settings', [
            'page_title' => '系统设置',
            'active_nav' => 'settings',
            'status' => $status,
            'status_error' => $statusError,
            'system_result' => $systemResult,
            'settings' => [
                'site_name' => (string) setting('site_name', config('app.name', 'MAB 准入管理')),
                'radius_server_ip' => (string) setting('radius_server_ip', ''),
                'radius_auth_port' => (string) setting('radius_auth_port', '1812'),
                'radius_acct_port' => (string) setting('radius_acct_port', '1813'),
            ],
            'admin' => Auth::user(),
            'db_version' => $dbVersion,
        ]);
    }

    private static function handlePost(): void
    {
        $action = post_string('action');
        $actor = (string) (Auth::user()['username'] ?? 'system');
        if ($action === 'save_general') {
            $siteName = post_string('site_name');
            $serverIp = post_string('radius_server_ip');
            $authPort = int_in_range(post_string('radius_auth_port'), 1, 65535);
            $acctPort = int_in_range(post_string('radius_acct_port'), 1, 65535);
            $displayName = post_string('display_name');
            $errors = [];
            if ($siteName === '' || mb_strlen($siteName) > 80) {
                $errors[] = '站点名称不能为空且不能超过 80 个字符。';
            }
            if (!filter_var($serverIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                && !preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$/', $serverIp)) {
                $errors[] = 'RADIUS 服务器地址必须是 IPv4 地址或主机名。';
            }
            if (!$authPort || !$acctPort) {
                $errors[] = '认证/计费端口必须在 1–65535 之间。';
            }
            if (mb_strlen($displayName) > 120) {
                $errors[] = '显示名称不能超过 120 个字符。';
            }
            if ($errors) {
                flash('error', implode(' ', $errors));
                redirect_to('settings');
            }
            try {
                set_setting('site_name', $siteName);
                set_setting('radius_server_ip', $serverIp);
                set_setting('radius_auth_port', (string) $authPort);
                set_setting('radius_acct_port', (string) $acctPort);
                if ($displayName !== '') {
                    Db::q('UPDATE mab_admins SET display_name = ? WHERE id = ?', [$displayName, (int) Auth::user()['id']]);
                }
                audit('修改系统设置', $siteName, ['radius_server_ip' => $serverIp]);
                flash('success', '系统设置已保存。');
            } catch (Throwable $e) {
                error_log('MAB save settings: ' . $e->getMessage());
                flash('error', '保存设置失败。');
            }
            redirect_to('settings');
        }

        if ($action === 'change_password') {
            $result = Auth::changePassword(
                post_raw('current_password'),
                post_raw('new_password'),
                post_raw('confirm_password')
            );
            flash($result['ok'] ? 'success' : 'error', $result['message']);
            redirect_to('settings');
        }

        if ($action === 'restart_radius') {
            $result = SystemService::restart();
            $_SESSION['system_result'] = [
                'title' => $result['ok'] ? 'FreeRADIUS 已重启' : 'FreeRADIUS 重启失败',
                'ok' => $result['ok'],
                'output' => $result['output'],
            ];
            if ($result['ok']) {
                audit('重启 FreeRADIUS', '', ['trigger' => $actor]);
                flash('success', 'FreeRADIUS 已重启。NAS 使用动态客户端，日常增删改无需执行此操作。');
            } else {
                flash('error', 'FreeRADIUS 重启失败，请检查配置检查结果。');
            }
            redirect_to('settings');
        }

        if ($action === 'flush_clients') {
            $nasAddresses = array_column(Db::all('SELECT nasname FROM nas'), 'nasname');
            $exact = array_values(array_filter($nasAddresses, static fn ($ip): bool => is_string($ip) && !str_contains($ip, '/')));
            $result = SystemService::clearRadiusClientCache($exact);
            if ($result['ok']) {
                audit('刷新 NAS 客户端缓存', '', ['trigger' => $actor]);
                $cidrCount = count($nasAddresses) - count($exact);
                $suffix = $cidrCount > 0 ? " CIDR 客户端（{$cidrCount} 条）将在最多 5 分钟内自动刷新。" : '';
                flash('success', '已清理 ' . count($exact) . ' 个 NAS 的动态客户端缓存，下一次请求会重新从 nas 表加载。' . $suffix);
            } else {
                flash('error', '刷新客户端缓存失败：' . $result['output']);
            }
            redirect_to('settings');
        }

        if ($action === 'check_config') {
            $result = SystemService::checkConfig();
            $_SESSION['system_result'] = [
                'title' => $result['ok'] ? 'FreeRADIUS 配置检查通过' : 'FreeRADIUS 配置检查失败',
                'ok' => $result['ok'],
                'output' => $result['output'],
            ];
            audit('检查 FreeRADIUS 配置', '', ['ok' => $result['ok']]);
            redirect_to('settings');
        }

        flash('error', '未知操作。');
        redirect_to('settings');
    }
}
