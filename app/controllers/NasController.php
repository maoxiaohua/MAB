<?php
declare(strict_types=1);

final class NasController
{
    public static function index(): void
    {
        $q = mb_substr(get_string('q'), 0, 100);
        $page = int_in_range($_GET['page'] ?? null, 1, 1000000) ?? 1;
        $where = '';
        $params = [];
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where = 'WHERE (n.nasname LIKE ? OR n.shortname LIKE ? OR n.description LIKE ? OR m.location LIKE ?)';
            $params = [$like, $like, $like, $like];
        }
        $perPage = 25;
        $total = (int) Db::value(
            'SELECT COUNT(*) FROM nas n LEFT JOIN mab_nas_meta m ON m.nas_id = n.id ' . $where,
            $params,
            0
        );
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $nasRows = Db::all(
            "SELECT n.*, COALESCE(m.vendor, 'generic') AS vendor, COALESCE(m.location, '') AS location,
                    COALESCE(m.port_range, '') AS port_range, COALESCE(m.notes, '') AS notes
             FROM nas n
             LEFT JOIN mab_nas_meta m ON m.nas_id = n.id
             {$where}
             ORDER BY n.shortname ASC, n.id ASC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        render('nas', [
            'page_title' => '交换机 / NAS',
            'active_nav' => 'network',
            'nas_rows' => $nasRows,
            'q' => $q,
            'pager' => ['page' => $page, 'pages' => $pages, 'total' => $total, 'per_page' => $perPage],
            'vendor_labels' => array_map(static fn (array $v): string => (string) $v['label'], SwitchConfig::vendors()),
        ]);
    }

    public static function create(): void
    {
        $old = [
            'nasname' => '',
            'shortname' => '',
            'vendor' => 'cisco_ios',
            'secret' => '',
            'require_ma' => 'yes',
            'description' => '',
            'location' => '',
            'port_range' => SwitchConfig::defaultPorts('cisco_ios'),
            'notes' => '',
        ];
        $errors = [];
        if (is_post()) {
            $old = self::postedNas();
            $result = MabService::validateNasInput($old);
            $errors = $result['errors'];
            if (!$errors) {
                try {
                    $data = $result['data'];
                    $nas = [
                        'nasname' => $data['nasname'],
                        'shortname' => $data['shortname'],
                        'type' => 'other',
                        'secret' => $data['secret'],
                        'require_ma' => $data['require_ma'],
                        'description' => $data['description'],
                    ];
                    $meta = [
                        'vendor' => $data['vendor'],
                        'location' => $data['location'],
                        'port_range' => $data['port_range'],
                        'notes' => $data['notes'],
                    ];
                    $id = MabService::createNas($nas, $meta, (string) Auth::user()['username'], client_ip());
                    $flush = SystemService::clearRadiusClientCache([$data['nasname']]);
                    if ($flush['ok']) {
                        flash('success', '交换机已加入动态客户端列表并立即生效，无需重启 FreeRADIUS。');
                    } else {
                        flash('warning', '交换机已保存；动态客户端会在后续请求中生效。缓存刷新失败，可稍后在系统设置中重试。');
                    }
                    redirect_to('nas_config', ['id' => $id]);
                } catch (Throwable $e) {
                    error_log('MAB create NAS: ' . $e->getMessage());
                    $errors[] = '保存失败，请检查 IP 或短名是否重复。';
                }
            }
        }
        render('nas_form', [
            'page_title' => '添加交换机',
            'active_nav' => 'network',
            'mode' => 'new',
            'nas' => null,
            'old' => $old,
            'errors' => $errors,
            'vendors' => SwitchConfig::vendors(),
        ]);
    }

    public static function edit(): void
    {
        $id = int_in_range($_GET['id'] ?? null, 1, PHP_INT_MAX);
        $nas = $id ? self::fetch($id) : null;
        if (!$nas) {
            flash('error', '交换机不存在。');
            redirect_to('nas');
        }
        $errors = [];
        $old = $nas;
        if (is_post()) {
            if (post_string('action') === 'delete') {
                try {
                    MabService::deleteNas($id, (string) Auth::user()['username'], client_ip());
                    $isCidr = str_contains((string) $nas['nasname'], '/');
                    $flush = SystemService::clearRadiusClientCache([(string) $nas['nasname']]);
                    if ($flush['ok'] && !$isCidr) {
                        flash('success', '交换机已删除并从 RADIUS 客户端缓存移除，无需重启 FreeRADIUS。');
                    } elseif ($flush['ok']) {
                        flash('warning', 'CIDR 交换机已删除；该网段已缓存的来源 IP 最迟 5 分钟内失效，精确 IP 交换机则立即生效。');
                    } else {
                        flash('warning', '交换机已删除；动态客户端缓存将在 5 分钟内失效，可稍后在系统设置中重试刷新。');
                    }
                    redirect_to('nas');
                } catch (Throwable $e) {
                    flash('error', '删除失败：' . $e->getMessage());
                    redirect_to('nas_edit', ['id' => $id]);
                }
            }
            $old = self::postedNas();
            $result = MabService::validateNasInput($old, $nas);
            $errors = $result['errors'];
            if (!$errors) {
                try {
                    $data = $result['data'];
                    $newNas = [
                        'nasname' => $data['nasname'],
                        'shortname' => $data['shortname'],
                        'type' => 'other',
                        'secret' => $data['secret'],
                        'require_ma' => $data['require_ma'],
                        'description' => $data['description'],
                    ];
                    $meta = [
                        'vendor' => $data['vendor'],
                        'location' => $data['location'],
                        'port_range' => $data['port_range'],
                        'notes' => $data['notes'],
                    ];
                    MabService::updateNas($id, $newNas, $meta, (string) Auth::user()['username'], client_ip());
                    $isCidr = str_contains((string) $nas['nasname'], '/') || str_contains((string) $data['nasname'], '/');
                    $flush = SystemService::clearRadiusClientCache([(string) $nas['nasname'], (string) $data['nasname']]);
                    if ($flush['ok'] && !$isCidr) {
                        flash('success', '交换机配置已更新并立即生效，无需重启 FreeRADIUS。');
                    } elseif ($flush['ok']) {
                        flash('warning', 'CIDR 交换机配置已更新；该网段已缓存的来源 IP 最迟 5 分钟内刷新，精确 IP 交换机则立即生效。');
                    } else {
                        flash('warning', '交换机配置已保存；客户端缓存将在 5 分钟内自动刷新，可稍后在系统设置中手动刷新。');
                    }
                    redirect_to('nas_config', ['id' => $id]);
                } catch (Throwable $e) {
                    error_log('MAB update NAS: ' . $e->getMessage());
                    $errors[] = '保存失败，请检查数据后重试。';
                }
            }
        }
        render('nas_form', [
            'page_title' => '编辑交换机',
            'active_nav' => 'network',
            'mode' => 'edit',
            'nas' => $nas,
            'old' => $old,
            'errors' => $errors,
            'vendors' => SwitchConfig::vendors(),
        ]);
    }

    public static function config(): void
    {
        $id = int_in_range($_GET['id'] ?? null, 1, PHP_INT_MAX);
        $nas = $id ? self::fetch($id) : null;
        if (!$nas) {
            flash('error', '交换机不存在。');
            redirect_to('nas');
        }
        $serverIp = (string) setting('radius_server_ip', '');
        $authPort = (int) setting('radius_auth_port', 1812);
        $acctPort = (int) setting('radius_acct_port', 1813);
        $meta = [
            'vendor' => $nas['vendor'],
            'port_range' => $nas['port_range'],
            'location' => $nas['location'],
        ];
        $config = SwitchConfig::generate($nas, $meta, $serverIp, $authPort, $acctPort);
        $download = get_string('download') === '1';
        if ($download) {
            audit('下载交换机配置', (string) $nas['nasname']);
            send_text_file('mab-' . preg_replace('/[^A-Za-z0-9_.-]+/', '-', (string) $nas['shortname']) . '.txt', $config);
        }
        render('nas_config', [
            'page_title' => '交换机配置',
            'active_nav' => 'network',
            'nas' => $nas,
            'config' => $config,
            'server_ip' => $serverIp,
            'auth_port' => $authPort,
            'acct_port' => $acctPort,
        ]);
    }

    public static function bundle(): void
    {
        $ids = $_GET['ids'] ?? [];
        $ids = is_array($ids) ? array_slice($ids, 0, 500) : [];
        $clean = [];
        foreach ($ids as $id) {
            $int = int_in_range($id, 1, PHP_INT_MAX);
            if ($int) {
                $clean[$int] = $int;
            }
        }
        if (!$clean) {
            flash('warning', '请先勾选要导出配置的交换机。');
            redirect_to('nas');
        }
        $serverIp = (string) setting('radius_server_ip', '');
        $authPort = (int) setting('radius_auth_port', 1812);
        $acctPort = (int) setting('radius_acct_port', 1813);
        $parts = [];
        foreach ($clean as $id) {
            $nas = self::fetch($id);
            if (!$nas) {
                continue;
            }
            $parts[] = str_repeat('#', 72) . "\n"
                . '# SWITCH: ' . $nas['shortname'] . '  (' . $nas['nasname'] . ')' . "\n"
                . str_repeat('#', 72) . "\n\n"
                . SwitchConfig::generate($nas, [
                    'vendor' => $nas['vendor'],
                    'port_range' => $nas['port_range'],
                ], $serverIp, $authPort, $acctPort);
        }
        if (!$parts) {
            flash('error', '所选交换机均不存在。');
            redirect_to('nas');
        }
        audit('批量导出交换机配置', count($parts) . ' 台交换机');
        send_text_file('mab-switch-configs-' . date('Ymd-His') . '.txt', implode("\n\n\n", $parts));
    }

    public static function import(): void
    {
        if (is_post()) {
            $action = post_string('action');
            if ($action === 'commit') {
                $saved = $_SESSION['nas_import_preview'] ?? null;
                $token = post_string('token');
                if (!is_array($saved) || !isset($saved['token'], $saved['rows']) || !hash_equals((string) $saved['token'], $token)
                    || (time() - (int) ($saved['created_at'] ?? 0)) > 3600) {
                    flash('error', '导入预览已过期，请重新上传文件。');
                    redirect_to('nas_import');
                }
                $result = MabService::importNas($saved['rows'], (string) Auth::user()['username'], client_ip());
                unset($_SESSION['nas_import_preview']);
                $hasCidr = false;
                foreach ($saved['rows'] as $importedRow) {
                    if (str_contains((string) $importedRow['nasname'], '/')) {
                        $hasCidr = true;
                        break;
                    }
                }
                $flush = SystemService::clearRadiusClientCache(array_map(static fn (array $row): string => (string) $row['nasname'], $saved['rows']));
                if ($flush['ok'] && !$hasCidr) {
                    flash('success', '成功导入 ' . $result['imported'] . ' 台交换机，动态客户端已即时生效。');
                } elseif ($flush['ok']) {
                    flash('warning', '成功导入 ' . $result['imported'] . ' 台交换机；精确 IP 即时生效，CIDR 已缓存来源最迟 5 分钟刷新。');
                } else {
                    flash('warning', '成功导入 ' . $result['imported'] . ' 台交换机；缓存刷新失败，客户端将在 5 分钟内自动生效。');
                }
                redirect_to('nas');
            }
            if ($action === 'preview') {
                [$text, $inputError] = Importer::readInput($_FILES['csv_file'] ?? null, post_raw('csv_text'));
                if ($inputError) {
                    flash('error', $inputError);
                    redirect_to('nas_import');
                }
                $parsed = Importer::parseNas($text);
                $existing = self::existingNas(array_column($parsed['valid'], 'nasname'), array_column($parsed['valid'], 'shortname'));
                foreach ($parsed['valid'] as &$row) {
                    $existingId = $existing[$row['nasname']]
                        ?? $existing['name:' . strtolower((string) $row['shortname'])]
                        ?? null;
                    if ($existingId !== null) {
                        $row['existing_id'] = (int) $existingId;
                    }
                }
                unset($row);
                $token = bin2hex(random_bytes(20));
                $_SESSION['nas_import_preview'] = [
                    'token' => $token,
                    'rows' => $parsed['valid'],
                    'created_at' => time(),
                ];
                render('nas_import', [
                    'page_title' => '批量导入交换机',
                    'active_nav' => 'network',
                    'stage' => 'preview',
                    'parsed' => $parsed,
                    'preview_rows' => $parsed['valid'],
                    'errors' => $parsed['errors'],
                    'token' => $token,
                    'existing_count' => count($existing),
                ]);
                return;
            }
        }
        render('nas_import', [
            'page_title' => '批量导入交换机',
            'active_nav' => 'network',
            'stage' => 'form',
            'parsed' => null,
            'preview_rows' => [],
            'errors' => [],
            'token' => '',
            'existing_count' => 0,
        ]);
    }

    private static function fetch(int $id): ?array
    {
        return Db::one(
            "SELECT n.*, COALESCE(m.vendor, 'generic') AS vendor, COALESCE(m.location, '') AS location,
                    COALESCE(m.port_range, '') AS port_range, COALESCE(m.notes, '') AS notes
             FROM nas n
             LEFT JOIN mab_nas_meta m ON m.nas_id = n.id
             WHERE n.id = ?",
            [$id]
        );
    }

    private static function postedNas(): array
    {
        return [
            'nasname' => post_string('nasname'),
            'shortname' => post_string('shortname'),
            'vendor' => post_string('vendor', 'generic'),
            'secret' => post_string('secret'),
            'require_ma' => post_string('require_ma', 'yes'),
            'description' => post_string('description'),
            'location' => post_string('location'),
            'port_range' => post_string('port_range'),
            'notes' => post_string('notes'),
        ];
    }

    /**
     * @param list<string> $ips
     * @param list<string> $names
     * @return array<string, int>
     */
    private static function existingNas(array $ips, array $names): array
    {
        if (!$ips && !$names) {
            return [];
        }
        $found = [];
        foreach (array_chunk(array_values(array_unique($ips)), 400) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            foreach (Db::all("SELECT id, nasname FROM nas WHERE nasname IN ({$placeholders})", $chunk) as $row) {
                $found[(string) $row['nasname']] = (int) $row['id'];
            }
        }
        foreach (array_chunk(array_values(array_unique($names)), 400) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            foreach (Db::all("SELECT id, shortname FROM nas WHERE shortname IN ({$placeholders})", $chunk) as $row) {
                $found['name:' . strtolower((string) $row['shortname'])] = (int) $row['id'];
            }
        }
        return $found;
    }
}
