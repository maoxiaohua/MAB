<?php
declare(strict_types=1);

final class DeviceController
{
    private static function filters(): array
    {
        $status = get_string('status', 'all');
        if (!in_array($status, ['all', 'active', 'disabled', 'expired'], true)) {
            $status = 'all';
        }
        $group = int_in_range($_GET['group'] ?? null, 1, PHP_INT_MAX) ?? 0;
        $page = int_in_range($_GET['page'] ?? null, 1, 1000000) ?? 1;
        $q = mb_substr(get_string('q'), 0, 100);
        return ['q' => $q, 'status' => $status, 'group' => $group, 'page' => $page];
    }

    private static function buildWhere(array $filters): array
    {
        $where = [];
        $params = [];
        if ($filters['q'] !== '') {
            $normalized = Mac::normalize($filters['q']);
            if ($normalized) {
                $where[] = 'd.mac = ?';
                $params[] = $normalized;
            } else {
                $like = '%' . $filters['q'] . '%';
                $where[] = '(d.mac LIKE ? OR d.label LIKE ? OR d.vendor LIKE ? OR d.notes LIKE ?)';
                array_push($params, $like, $like, $like, $like);
            }
        }
        if ($filters['status'] !== 'all') {
            $where[] = 'd.status = ?';
            $params[] = $filters['status'];
        }
        if ($filters['group'] > 0) {
            $where[] = 'd.group_id = ?';
            $params[] = $filters['group'];
        }
        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public static function index(): void
    {
        if (is_post()) {
            self::handleBulk();
            return;
        }
        $filters = self::filters();
        [$where, $params] = self::buildWhere($filters);
        $perPage = 25;
        $total = (int) Db::value('SELECT COUNT(*) FROM mab_devices d ' . $where, $params, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($filters['page'], $pages);
        $offset = ($page - 1) * $perPage;

        $devices = Db::all(
            "SELECT d.*, g.name AS group_name, g.label AS group_label, g.vlan_id,
                    (SELECT MAX(p.authdate) FROM radpostauth p WHERE p.username = d.mac) AS last_auth
             FROM mab_devices d
             LEFT JOIN mab_groups g ON g.id = d.group_id
             {$where}
             ORDER BY d.updated_at DESC, d.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        $summary = Db::one(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(status = 'active'), 0) AS active,
                    COALESCE(SUM(status = 'disabled'), 0) AS disabled,
                    COALESCE(SUM(status = 'expired'), 0) AS expired
             FROM mab_devices"
        ) ?: ['total' => 0, 'active' => 0, 'disabled' => 0, 'expired' => 0];

        render('devices', [
            'page_title' => 'MAC 准入设备',
            'active_nav' => 'devices',
            'devices' => $devices,
            'groups' => MabService::groups(),
            'summary' => $summary,
            'filters' => $filters,
            'pager' => ['page' => $page, 'pages' => $pages, 'total' => $total, 'per_page' => $perPage],
        ]);
    }

    private static function handleBulk(): void
    {
        $ids = $_POST['ids'] ?? [];
        $ids = is_array($ids) ? array_slice($ids, 0, 5000) : [];
        if (!$ids) {
            flash('warning', '请先勾选设备。');
            redirect_to('devices');
        }
        $action = post_string('bulk_action');
        try {
            $count = 0;
            if ($action === 'enable' || $action === 'disable') {
                $target = $action === 'enable' ? 'active' : 'disabled';
                $count = MabService::bulkSetStatus($ids, $target, (string) Auth::user()['username'], client_ip());
                flash('success', '已' . ($target === 'active' ? '启用' : '停用') . ' ' . $count . ' 台设备。');
            } elseif ($action === 'assign_group') {
                $groupId = int_in_range(post_string('bulk_group_id'), 1, PHP_INT_MAX);
                if (!$groupId) {
                    throw new RuntimeException('请选择目标分组。');
                }
                $count = MabService::bulkAssignGroup($ids, $groupId, (string) Auth::user()['username'], client_ip());
                flash('success', '已调整 ' . $count . ' 台设备的分组。');
            } elseif ($action === 'delete') {
                $count = MabService::bulkDelete($ids, (string) Auth::user()['username'], client_ip());
                flash('success', '已删除 ' . $count . ' 台设备及其 RADIUS 记录。');
            } else {
                throw new RuntimeException('请选择要执行的批量操作。');
            }
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect_to('devices');
    }

    public static function create(): void
    {
        $groups = MabService::groups();
        $default = MabService::defaultGroup();
        $old = [
            'mac' => '',
            'label' => '',
            'vendor' => '',
            'group_id' => $default ? (int) $default['id'] : '',
            'status' => 'active',
            'expires_at' => '',
            'notes' => '',
        ];
        $errors = [];
        if (is_post()) {
            $old = self::postedDevice();
            $result = MabService::validateDeviceInput($old, $groups);
            $errors = $result['errors'];
            if (!$errors) {
                try {
                    $id = MabService::createDevice($result['data'], (string) Auth::user()['username'], client_ip());
                    flash('success', 'MAC 设备已添加，RADIUS 授权记录已同步。');
                    redirect_to('device_edit', ['id' => $id]);
                } catch (Throwable $e) {
                    error_log('MAB create device: ' . $e->getMessage());
                    $errors[] = '保存失败，请检查数据后重试。';
                }
            }
        }
        render('device_form', [
            'page_title' => '添加 MAC 设备',
            'active_nav' => 'devices',
            'mode' => 'new',
            'device' => null,
            'old' => $old,
            'groups' => $groups,
            'errors' => $errors,
        ]);
    }

    public static function edit(): void
    {
        $id = int_in_range($_GET['id'] ?? null, 1, PHP_INT_MAX);
        if (!$id) {
            flash('error', '设备不存在。');
            redirect_to('devices');
        }
        $device = MabService::deviceById($id);
        if (!$device) {
            flash('error', '设备不存在或已被删除。');
            redirect_to('devices');
        }
        $groups = MabService::groups();
        $errors = [];
        $old = $device;
        if (is_post()) {
            $action = post_string('action', 'save');
            if ($action === 'delete') {
                try {
                    MabService::deleteDevice($id, (string) Auth::user()['username'], client_ip());
                    flash('success', '设备已删除。');
                    redirect_to('devices');
                } catch (Throwable $e) {
                    flash('error', '删除失败：' . $e->getMessage());
                    redirect_to('device_edit', ['id' => $id]);
                }
            }
            $old = self::postedDevice();
            $old['mac'] = $device['mac'];
            $result = MabService::validateDeviceInput($old, $groups, $device);
            $errors = $result['errors'];
            if (!$errors) {
                try {
                    MabService::updateDevice($id, $result['data'], (string) Auth::user()['username'], client_ip());
                    flash('success', '设备信息已更新。');
                    redirect_to('device_edit', ['id' => $id]);
                } catch (Throwable $e) {
                    error_log('MAB update device: ' . $e->getMessage());
                    $errors[] = '保存失败，请检查数据后重试。';
                }
            }
        }
        render('device_form', [
            'page_title' => '编辑 MAC 设备',
            'active_nav' => 'devices',
            'mode' => 'edit',
            'device' => $device,
            'old' => $old,
            'groups' => $groups,
            'errors' => $errors,
            'history' => MabService::deviceHistory((string) $device['mac'], 20),
        ]);
    }

    private static function postedDevice(): array
    {
        return [
            'mac' => post_string('mac'),
            'label' => post_string('label'),
            'vendor' => post_string('vendor'),
            'group_id' => post_string('group_id'),
            'status' => post_string('status', 'active'),
            'expires_at' => post_string('expires_at'),
            'notes' => post_string('notes'),
        ];
    }

    public static function export(): void
    {
        $filters = self::filters();
        $filters['page'] = 1;
        [$where, $params] = self::buildWhere($filters);
        $rows = Db::all(
            "SELECT d.*, g.name AS group_name, g.label AS group_label, g.vlan_id
             FROM mab_devices d
             LEFT JOIN mab_groups g ON g.id = d.group_id
             {$where}
             ORDER BY d.mac",
            $params
        );
        $statusMap = ['active' => '启用', 'disabled' => '停用', 'expired' => '已到期'];
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                csv_safe($row['mac']),
                csv_safe($row['label']),
                csv_safe($row['vendor']),
                csv_safe($row['group_name']),
                csv_safe($row['group_label']),
                csv_safe($row['vlan_id']),
                $statusMap[$row['status']] ?? $row['status'],
                csv_safe($row['expires_at']),
                csv_safe($row['notes']),
                csv_safe($row['created_at']),
            ];
        }
        audit('导出 MAC', (string) count($out) . ' 条设备');
        send_csv('mab-devices-' . date('Ymd-His') . '.csv', [
            'MAC', '备注', '厂商', '分组标识', '分组名称', 'VLAN', '状态', '到期日', '备注详情', '创建时间',
        ], $out);
    }

    public static function import(): void
    {
        $groups = MabService::groups();
        $default = MabService::defaultGroup();

        if (is_post()) {
            $action = post_string('action');
            if ($action === 'commit') {
                $saved = $_SESSION['device_import_preview'] ?? null;
                $token = post_string('token');
                if (!is_array($saved) || !isset($saved['token'], $saved['rows']) || !hash_equals((string) $saved['token'], $token)
                    || (time() - (int) ($saved['created_at'] ?? 0)) > 3600) {
                    flash('error', '导入预览已过期，请重新上传文件。');
                    redirect_to('devices_import');
                }
                $result = MabService::importDevices($saved['rows'], (string) Auth::user()['username'], client_ip());
                unset($_SESSION['device_import_preview']);
                flash('success', '成功导入 ' . $result['imported'] . ' 台设备。已存在的 MAC 会自动跳过。');
                redirect_to('devices');
            }
            if ($action === 'preview') {
                [$text, $inputError] = Importer::readInput($_FILES['csv_file'] ?? null, post_raw('csv_text'));
                if ($inputError) {
                    flash('error', $inputError);
                    redirect_to('devices_import');
                }
                $defaultGroupId = int_in_range(post_string('default_group_id'), 1, PHP_INT_MAX);
                if (!$defaultGroupId && $default) {
                    $defaultGroupId = (int) $default['id'];
                }
                if ($defaultGroupId !== null) {
                    $validGroupIds = array_map(static fn (array $group): int => (int) $group['id'], $groups);
                    if (!in_array($defaultGroupId, $validGroupIds, true)) {
                        flash('error', '所选默认分组不存在，请刷新页面后重试。');
                        redirect_to('devices_import');
                    }
                }
                $parsed = Importer::parseDevices($text, $groups, $defaultGroupId);
                $existing = self::existingMacs(array_column($parsed['valid'], 'mac'));
                foreach ($parsed['valid'] as &$row) {
                    if (isset($existing[$row['mac']])) {
                        $row['existing_id'] = $existing[$row['mac']]['id'];
                        $row['existing_label'] = $existing[$row['mac']]['label'];
                    }
                }
                unset($row);
                $token = bin2hex(random_bytes(20));
                $_SESSION['device_import_preview'] = [
                    'token' => $token,
                    'rows' => $parsed['valid'],
                    'created_at' => time(),
                ];
                render('device_import', [
                    'page_title' => '批量导入 MAC',
                    'active_nav' => 'devices',
                    'groups' => $groups,
                    'default' => $default,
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

        render('device_import', [
            'page_title' => '批量导入 MAC',
            'active_nav' => 'devices',
            'groups' => $groups,
            'default' => $default,
            'stage' => 'form',
            'parsed' => null,
            'preview_rows' => [],
            'errors' => [],
            'token' => '',
            'existing_count' => 0,
        ]);
    }

    /**
     * @param list<string> $macs
     * @return array<string, array{id:int,label:string}>
     */
    private static function existingMacs(array $macs): array
    {
        if (!$macs) {
            return [];
        }
        $found = [];
        foreach (array_chunk(array_values(array_unique($macs)), 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $rows = Db::all(
                "SELECT id, mac, label FROM mab_devices WHERE mac IN ({$placeholders})",
                $chunk
            );
            foreach ($rows as $row) {
                $found[(string) $row['mac']] = ['id' => (int) $row['id'], 'label' => (string) $row['label']];
            }
        }
        return $found;
    }
}
