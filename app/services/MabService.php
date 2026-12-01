<?php
declare(strict_types=1);

final class MabService
{
    public const STATUSES = ['active', 'disabled', 'expired'];

    public static function groups(): array
    {
        return Db::all(
            'SELECT g.*, COUNT(d.id) AS device_count
             FROM mab_groups g
             LEFT JOIN mab_devices d ON d.group_id = g.id
             GROUP BY g.id
             ORDER BY g.is_default DESC, g.label ASC, g.id ASC'
        );
    }

    public static function groupById(int $id): ?array
    {
        return Db::one('SELECT * FROM mab_groups WHERE id = ?', [$id]);
    }

    public static function defaultGroup(): ?array
    {
        return Db::one('SELECT * FROM mab_groups WHERE is_default = 1 ORDER BY id LIMIT 1');
    }

    public static function deviceById(int $id): ?array
    {
        return Db::one(
            'SELECT d.*, g.name AS group_name, g.label AS group_label, g.vlan_id
             FROM mab_devices d
             LEFT JOIN mab_groups g ON g.id = d.group_id
             WHERE d.id = ?',
            [$id]
        );
    }

    public static function deviceByMac(string $mac): ?array
    {
        return Db::one('SELECT * FROM mab_devices WHERE mac = ?', [$mac]);
    }

    public static function deviceHistory(string $mac, int $limit = 20): array
    {
        $limit = max(1, min(200, $limit));
        return Db::all(
            'SELECT * FROM radpostauth WHERE username = ? ORDER BY authdate DESC LIMIT ' . $limit,
            [$mac]
        );
    }

    /**
     * Synchronise one device row to the native FreeRADIUS SQL tables.
     * Caller is responsible for the surrounding transaction.
     */
    private static function syncDeviceRow(array $device): void
    {
        $mac = (string) $device['mac'];
        Db::q('DELETE FROM radcheck WHERE username = ?', [$mac]);
        Db::q('DELETE FROM radreply WHERE username = ?', [$mac]);
        Db::q('DELETE FROM radusergroup WHERE username = ?', [$mac]);

        if (($device['status'] ?? '') !== 'active') {
            return;
        }

        Db::q(
            'INSERT INTO radcheck (username, attribute, op, value) VALUES (?, ?, ?, ?)',
            [$mac, 'Auth-Type', ':=', 'Accept']
        );

        $groupId = isset($device['group_id']) ? (int) $device['group_id'] : 0;
        if ($groupId > 0) {
            $groupName = Db::value('SELECT name FROM mab_groups WHERE id = ?', [$groupId]);
            if (is_string($groupName) && $groupName !== '') {
                Db::q(
                    'INSERT INTO radusergroup (username, groupname, priority) VALUES (?, ?, 1)',
                    [$mac, $groupName]
                );
            }
        }
    }

    /**
     * Synchronise the group reply attributes used by FreeRADIUS.
     */
    private static function syncGroupRow(array $group): void
    {
        $name = (string) $group['name'];
        Db::q('DELETE FROM radgroupreply WHERE groupname = ?', [$name]);

        $attributes = [];
        if ($group['vlan_id'] !== null && $group['vlan_id'] !== '') {
            $attributes[] = ['Tunnel-Type', '=', 'VLAN'];
            $attributes[] = ['Tunnel-Medium-Type', '=', 'IEEE-802'];
            $attributes[] = ['Tunnel-Private-Group-Id', '=', (string) (int) $group['vlan_id']];
        }
        foreach ([
            'session_timeout' => 'Session-Timeout',
            'idle_timeout' => 'Idle-Timeout',
            'acct_interim_interval' => 'Acct-Interim-Interval',
        ] as $field => $attribute) {
            if ($group[$field] !== null && $group[$field] !== '') {
                $attributes[] = [$attribute, '=', (string) (int) $group[$field]];
            }
        }
        if (($group['filter_id'] ?? '') !== '') {
            $attributes[] = ['Filter-Id', '=', (string) $group['filter_id']];
        }

        foreach ($attributes as [$attribute, $op, $value]) {
            Db::q(
                'INSERT INTO radgroupreply (groupname, attribute, op, value) VALUES (?, ?, ?, ?)',
                [$name, $attribute, $op, $value]
            );
        }
    }

    private static function removeRadiusIdentity(string $mac): void
    {
        Db::q('DELETE FROM radcheck WHERE username = ?', [$mac]);
        Db::q('DELETE FROM radreply WHERE username = ?', [$mac]);
        Db::q('DELETE FROM radusergroup WHERE username = ?', [$mac]);
    }

    public static function createDevice(array $data, string $actor, string $ip): int
    {
        return (int) Db::tx(function () use ($data, $actor): int {
            $status = (string) ($data['status'] ?? 'active');
            $expires = $data['expires_at'] ?? null;
            if ($status === 'active' && $expires && $expires < date('Y-m-d')) {
                $status = 'expired';
            }
            Db::q(
                'INSERT INTO mab_devices (mac, label, vendor, group_id, status, expires_at, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $data['mac'],
                    $data['label'] ?? '',
                    $data['vendor'] ?? '',
                    $data['group_id'] ?: null,
                    $status,
                    $expires ?: null,
                    $data['notes'] ?? '',
                    $actor,
                ]
            );
            $id = (int) Db::lastId();
            $row = self::deviceById($id);
            if (!$row) {
                throw new RuntimeException('Creation failed.');
            }
            self::syncDeviceRow($row);
            audit('新增 MAC', (string) $data['mac'], [
                'label' => $data['label'] ?? '',
                'group_id' => $data['group_id'] ?: null,
                'status' => $status,
            ]);
            return $id;
        });
    }

    public static function updateDevice(int $id, array $data, string $actor, string $ip): void
    {
        Db::tx(function () use ($id, $data): void {
            $old = self::deviceById($id);
            if (!$old) {
                throw new RuntimeException('设备不存在。');
            }
            $status = (string) ($data['status'] ?? 'active');
            $expires = $data['expires_at'] ?? null;
            if ($status === 'active' && $expires && $expires < date('Y-m-d')) {
                $status = 'expired';
            }
            Db::q(
                'UPDATE mab_devices
                 SET label = ?, vendor = ?, group_id = ?, status = ?, expires_at = ?, notes = ?
                 WHERE id = ?',
                [
                    $data['label'] ?? '',
                    $data['vendor'] ?? '',
                    $data['group_id'] ?: null,
                    $status,
                    $expires ?: null,
                    $data['notes'] ?? '',
                    $id,
                ]
            );
            $row = self::deviceById($id);
            if (!$row) {
                throw new RuntimeException('更新失败。');
            }
            self::syncDeviceRow($row);
            audit('修改 MAC', (string) $old['mac'], [
                'label' => $row['label'],
                'group_id' => $row['group_id'],
                'status' => $row['status'],
            ]);
        });
    }

    public static function deleteDevice(int $id, string $actor, string $ip): void
    {
        Db::tx(function () use ($id): void {
            $row = self::deviceById($id);
            if (!$row) {
                return;
            }
            self::removeRadiusIdentity((string) $row['mac']);
            Db::q('DELETE FROM mab_devices WHERE id = ?', [$id]);
            audit('删除 MAC', (string) $row['mac'], ['label' => $row['label']]);
        });
    }

    public static function bulkSetStatus(array $ids, string $status, string $actor, string $ip): int
    {
        if (!in_array($status, ['active', 'disabled'], true)) {
            throw new InvalidArgumentException('无效状态。');
        }
        $ids = self::cleanIds($ids);
        if (!$ids) {
            return 0;
        }
        return (int) Db::tx(function () use ($ids, $status): int {
            $count = 0;
            foreach ($ids as $id) {
                $row = self::deviceById($id);
                if (!$row) {
                    continue;
                }
                $newStatus = $status;
                if ($status === 'active' && $row['expires_at'] && $row['expires_at'] < date('Y-m-d')) {
                    $newStatus = 'expired';
                }
                Db::q('UPDATE mab_devices SET status = ? WHERE id = ?', [$newStatus, $id]);
                $fresh = self::deviceById($id);
                if ($fresh) {
                    self::syncDeviceRow($fresh);
                }
                $count++;
            }
            if ($count > 0) {
                audit($status === 'active' ? '批量启用 MAC' : '批量停用 MAC', (string) $count . ' 台设备', ['ids' => $ids]);
            }
            return $count;
        });
    }

    public static function bulkAssignGroup(array $ids, int $groupId, string $actor, string $ip): int
    {
        $ids = self::cleanIds($ids);
        if (!$ids || $groupId <= 0 || !self::groupById($groupId)) {
            return 0;
        }
        return (int) Db::tx(function () use ($ids, $groupId): int {
            $count = 0;
            foreach ($ids as $id) {
                $row = self::deviceById($id);
                if (!$row) {
                    continue;
                }
                Db::q('UPDATE mab_devices SET group_id = ? WHERE id = ?', [$groupId, $id]);
                $fresh = self::deviceById($id);
                if ($fresh) {
                    self::syncDeviceRow($fresh);
                }
                $count++;
            }
            if ($count > 0) {
                audit('批量调整分组', (string) $count . ' 台设备', ['group_id' => $groupId]);
            }
            return $count;
        });
    }

    public static function bulkDelete(array $ids, string $actor, string $ip): int
    {
        $ids = self::cleanIds($ids);
        if (!$ids) {
            return 0;
        }
        return (int) Db::tx(function () use ($ids): int {
            $count = 0;
            $macs = [];
            foreach ($ids as $id) {
                $row = self::deviceById($id);
                if (!$row) {
                    continue;
                }
                self::removeRadiusIdentity((string) $row['mac']);
                Db::q('DELETE FROM mab_devices WHERE id = ?', [$id]);
                $macs[] = $row['mac'];
                $count++;
            }
            if ($count > 0) {
                audit('批量删除 MAC', (string) $count . ' 台设备', ['macs' => array_slice($macs, 0, 30)]);
            }
            return $count;
        });
    }

    /**
     * @return array{imported:int}
     */
    public static function importDevices(array $rows, string $actor, string $ip): array
    {
        return Db::tx(function () use ($rows, $actor): array {
            $validGroupIds = [];
            foreach (Db::all('SELECT id FROM mab_groups') as $groupRow) {
                $validGroupIds[(int) $groupRow['id']] = true;
            }
            $imported = 0;
            foreach ($rows as $row) {
                $exists = Db::value('SELECT id FROM mab_devices WHERE mac = ?', [$row['mac']]);
                if ($exists) {
                    continue;
                }
                if (!empty($row['group_id']) && !isset($validGroupIds[(int) $row['group_id']])) {
                    $row['group_id'] = null;
                }
                $status = 'active';
                if (!empty($row['expires_at']) && $row['expires_at'] < date('Y-m-d')) {
                    $status = 'expired';
                }
                try {
                    Db::q(
                        'INSERT INTO mab_devices (mac, label, vendor, group_id, status, expires_at, notes, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                        [
                            $row['mac'],
                            $row['label'] ?? '',
                            $row['vendor'] ?? '',
                            $row['group_id'] ?: null,
                            $status,
                            $row['expires_at'] ?: null,
                            $row['notes'] ?? '',
                            $actor,
                        ]
                    );
                } catch (PDOException $e) {
                    if ((string) $e->getCode() === '23000') {
                        continue;
                    }
                    throw $e;
                }
                $device = self::deviceByMac((string) $row['mac']);
                if ($device) {
                    self::syncDeviceRow($device);
                }
                $imported++;
            }
            audit('批量导入 MAC', (string) $imported . ' 台设备', ['submitted' => count($rows)]);
            return ['imported' => $imported];
        });
    }

    /**
     * Rebuild every FreeRADIUS SQL row owned by MAB from application tables.
     *
     * @return array{groups:int, devices:int}
     */
    public static function resyncAll(): array
    {
        return Db::tx(function (): array {
            $groups = Db::all('SELECT * FROM mab_groups');
            foreach ($groups as $group) {
                self::syncGroupRow($group);
            }
            $devices = Db::all('SELECT * FROM mab_devices');
            foreach ($devices as $device) {
                self::syncDeviceRow($device);
            }
            audit('全量同步 RADIUS', 'MAB 表 → FreeRADIUS 表', [
                'groups' => count($groups),
                'devices' => count($devices),
            ]);
            return ['groups' => count($groups), 'devices' => count($devices)];
        });
    }

    public static function refreshExpired(): int
    {
        $rows = Db::all(
            "SELECT * FROM mab_devices WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at < CURDATE()"
        );
        if (!$rows) {
            return 0;
        }
        return (int) Db::tx(function () use ($rows): int {
            foreach ($rows as $row) {
                Db::q("UPDATE mab_devices SET status = 'expired' WHERE id = ?", [(int) $row['id']]);
                self::removeRadiusIdentity((string) $row['mac']);
            }
            audit('到期自动停用', (string) count($rows) . ' 台设备');
            return count($rows);
        });
    }

    public static function createGroup(array $data, string $actor, string $ip): int
    {
        return (int) Db::tx(function () use ($data): int {
            $isDefault = !empty($data['is_default']);
            $count = (int) Db::value('SELECT COUNT(*) FROM mab_groups');
            if ($count === 0) {
                $isDefault = true;
            }
            if ($isDefault) {
                Db::q('UPDATE mab_groups SET is_default = 0');
            }
            Db::q(
                'INSERT INTO mab_groups
                   (name, label, description, vlan_id, session_timeout, idle_timeout,
                    acct_interim_interval, filter_id, is_default)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $data['name'], $data['label'], $data['description'],
                    $data['vlan_id'], $data['session_timeout'], $data['idle_timeout'],
                    $data['acct_interim_interval'], $data['filter_id'],
                    $isDefault ? 1 : 0,
                ]
            );
            $id = (int) Db::lastId();
            $group = self::groupById($id);
            if (!$group) {
                throw new RuntimeException('分组创建失败。');
            }
            self::syncGroupRow($group);
            audit('新增分组', (string) $data['name']);
            return $id;
        });
    }

    public static function updateGroup(int $id, array $data, string $actor, string $ip): void
    {
        Db::tx(function () use ($id, $data): void {
            $old = self::groupById($id);
            if (!$old) {
                throw new RuntimeException('分组不存在。');
            }
            $isDefault = !empty($data['is_default']);
            if ((int) $old['is_default'] === 1 && !$isDefault) {
                $otherDefaults = (int) Db::value(
                    'SELECT COUNT(*) FROM mab_groups WHERE is_default = 1 AND id <> ?',
                    [$id],
                    0
                );
                if ($otherDefaults === 0) {
                    throw new RuntimeException('至少需要保留一个默认分组。');
                }
            }
            if ($isDefault) {
                Db::q('UPDATE mab_groups SET is_default = 0 WHERE id <> ?', [$id]);
            }
            Db::q(
                'UPDATE mab_groups
                 SET name = ?, label = ?, description = ?, vlan_id = ?, session_timeout = ?,
                     idle_timeout = ?, acct_interim_interval = ?, filter_id = ?, is_default = ?
                 WHERE id = ?',
                [
                    $data['name'], $data['label'], $data['description'],
                    $data['vlan_id'], $data['session_timeout'], $data['idle_timeout'],
                    $data['acct_interim_interval'], $data['filter_id'],
                    $isDefault ? 1 : 0, $id,
                ]
            );
            if ((string) $old['name'] !== (string) $data['name']) {
                Db::q(
                    'UPDATE radusergroup SET groupname = ? WHERE groupname = ?',
                    [$data['name'], $old['name']]
                );
                Db::q(
                    'DELETE FROM radgroupreply WHERE groupname = ?',
                    [$old['name']]
                );
            }
            $group = self::groupById($id);
            if ($group) {
                self::syncGroupRow($group);
            }
            audit('修改分组', (string) $data['name'], ['old_name' => $old['name']]);
        });
    }

    public static function deleteGroup(int $id, string $actor, string $ip): void
    {
        Db::tx(function () use ($id): void {
            $group = self::groupById($id);
            if (!$group) {
                return;
            }
            $used = (int) Db::value('SELECT COUNT(*) FROM mab_devices WHERE group_id = ?', [$id], 0);
            if ($used > 0) {
                throw new RuntimeException('该分组仍有 ' . $used . ' 台设备，请先移动或删除设备。');
            }
            if ((int) $group['is_default'] === 1) {
                throw new RuntimeException('默认分组不能删除，请先把其他分组设为默认。');
            }
            Db::q('DELETE FROM radgroupreply WHERE groupname = ?', [$group['name']]);
            Db::q('DELETE FROM mab_groups WHERE id = ?', [$id]);
            audit('删除分组', (string) $group['name']);
        });
    }

    public static function createNas(array $nas, array $meta, string $actor, string $ip): int
    {
        return (int) Db::tx(function () use ($nas, $meta): int {
            Db::q(
                'INSERT INTO nas (nasname, shortname, type, ports, secret, server, description, require_ma)
                 VALUES (?, ?, ?, NULL, ?, NULL, ?, ?)',
                [
                    $nas['nasname'], $nas['shortname'], $nas['type'] ?? 'other',
                    $nas['secret'], $nas['description'] ?? '', $nas['require_ma'] ?? 'yes',
                ]
            );
            $id = (int) Db::lastId();
            Db::q(
                'INSERT INTO mab_nas_meta (nas_id, vendor, location, port_range, notes)
                 VALUES (?, ?, ?, ?, ?)',
                [$id, $meta['vendor'], $meta['location'], $meta['port_range'], $meta['notes']]
            );
            audit('新增 NAS', (string) $nas['nasname'], [
                'shortname' => $nas['shortname'],
                'vendor' => $meta['vendor'],
            ]);
            return $id;
        });
    }

    public static function updateNas(int $id, array $nas, array $meta, string $actor, string $ip): void
    {
        Db::tx(function () use ($id, $nas, $meta): void {
            $old = Db::one('SELECT * FROM nas WHERE id = ?', [$id]);
            if (!$old) {
                throw new RuntimeException('NAS 不存在。');
            }
            if ($nas['secret'] === null) {
                Db::q(
                    'UPDATE nas SET nasname = ?, shortname = ?, type = ?, description = ?, require_ma = ? WHERE id = ?',
                    [$nas['nasname'], $nas['shortname'], $nas['type'] ?? 'other', $nas['description'] ?? '', $nas['require_ma'] ?? 'yes', $id]
                );
            } else {
                Db::q(
                    'UPDATE nas SET nasname = ?, shortname = ?, type = ?, secret = ?, description = ?, require_ma = ? WHERE id = ?',
                    [$nas['nasname'], $nas['shortname'], $nas['type'] ?? 'other', $nas['secret'], $nas['description'] ?? '', $nas['require_ma'] ?? 'yes', $id]
                );
            }
            Db::q(
                'INSERT INTO mab_nas_meta (nas_id, vendor, location, port_range, notes)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE vendor = VALUES(vendor), location = VALUES(location),
                   port_range = VALUES(port_range), notes = VALUES(notes)',
                [$id, $meta['vendor'], $meta['location'], $meta['port_range'], $meta['notes']]
            );
            audit('修改 NAS', (string) $nas['nasname'], [
                'shortname' => $nas['shortname'],
                'vendor' => $meta['vendor'],
            ]);
        });
    }

    public static function deleteNas(int $id, string $actor, string $ip): void
    {
        Db::tx(function () use ($id): void {
            $old = Db::one('SELECT * FROM nas WHERE id = ?', [$id]);
            if (!$old) {
                return;
            }
            Db::q('DELETE FROM nas WHERE id = ?', [$id]);
            audit('删除 NAS', (string) $old['nasname'], ['shortname' => $old['shortname']]);
        });
    }

    /**
     * @return array{imported:int}
     */
    public static function importNas(array $rows, string $actor, string $ip): array
    {
        return Db::tx(function () use ($rows): array {
            $imported = 0;
            foreach ($rows as $row) {
                $exists = Db::value(
                    'SELECT id FROM nas WHERE nasname = ? OR shortname = ? LIMIT 1',
                    [$row['nasname'], $row['shortname']]
                );
                if ($exists) {
                    continue;
                }
                Db::q(
                    'INSERT INTO nas (nasname, shortname, type, ports, secret, server, description, require_ma)
                     VALUES (?, ?, ?, NULL, ?, NULL, ?, ?)',
                    [$row['nasname'], $row['shortname'], $row['type'] ?? 'other', $row['secret'], $row['description'] ?? '', $row['require_ma'] ?? 'yes']
                );
                $id = (int) Db::lastId();
                Db::q(
                    'INSERT INTO mab_nas_meta (nas_id, vendor, location, port_range, notes)
                     VALUES (?, ?, ?, ?, ?)',
                    [
                        $id, $row['vendor'], $row['location'] ?? '',
                        $row['port_range'] ?? '', $row['notes'] ?? '',
                    ]
                );
                $imported++;
            }
            if ($imported > 0) {
                audit('批量导入 NAS', (string) $imported . ' 台交换机');
            }
            return ['imported' => $imported];
        });
    }

    /**
     * @return array{data:array, errors:array}
     */
    public static function validateDeviceInput(array $in, array $groups, ?array $existing = null): array
    {
        $errors = [];
        $mac = $existing['mac'] ?? Mac::normalize($in['mac'] ?? '');
        if (!$mac) {
            $errors[] = 'MAC 地址格式不正确，或该地址为组播地址。';
        } elseif (!$existing && self::deviceByMac($mac)) {
            $errors[] = '该 MAC 已在设备列表中。';
        }

        $label = trim((string) ($in['label'] ?? ''));
        if (mb_strlen($label) > 120) {
            $errors[] = '备注名称不能超过 120 个字符。';
        }
        $vendor = trim((string) ($in['vendor'] ?? ''));
        if (mb_strlen($vendor) > 64) {
            $errors[] = '设备厂商不能超过 64 个字符。';
        }
        $notes = trim((string) ($in['notes'] ?? ''));
        if (mb_strlen($notes) > 500) {
            $errors[] = '内部备注不能超过 500 个字符。';
        }

        $groupId = null;
        $groupInput = trim((string) ($in['group_id'] ?? ''));
        if ($groupInput !== '') {
            $groupId = int_in_range($groupInput, 1, PHP_INT_MAX);
            if ($groupId === null) {
                $errors[] = '请选择有效的分组。';
            } else {
                $validGroup = false;
                foreach ($groups as $group) {
                    if ((int) $group['id'] === $groupId) {
                        $validGroup = true;
                        break;
                    }
                }
                if (!$validGroup) {
                    $errors[] = '所选分组不存在。';
                }
            }
        }

        $status = (string) ($in['status'] ?? 'active');
        if (!in_array($status, ['active', 'disabled', 'expired'], true)) {
            $status = 'active';
        }
        $expiresRaw = trim((string) ($in['expires_at'] ?? ''));
        $expires = null;
        if ($expiresRaw !== '') {
            $expires = valid_date_string($expiresRaw);
            if (!$expires) {
                $errors[] = '到期日期格式应为 YYYY-MM-DD。';
            }
        }

        return [
            'data' => [
                'mac' => $mac,
                'label' => $label,
                'vendor' => $vendor,
                'group_id' => $groupId,
                'status' => $status,
                'expires_at' => $expires,
                'notes' => $notes,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @return array{data:array, errors:array}
     */
    public static function validateGroupInput(array $in, ?array $existing = null): array
    {
        $errors = [];
        $name = trim((string) ($in['name'] ?? ''));
        if (!valid_group_name($name)) {
            $errors[] = '分组标识只能包含字母、数字、点、下划线和横线，且需以字母或数字开头。';
        } else {
            $dupe = Db::one(
                'SELECT id FROM mab_groups WHERE name = ? AND id <> ? LIMIT 1',
                [$name, $existing['id'] ?? 0]
            );
            if ($dupe) {
                $errors[] = '该分组标识已存在。';
            }
        }
        $label = trim((string) ($in['label'] ?? ''));
        if ($label === '') {
            $label = $name;
        }
        if (mb_strlen($label) > 120) {
            $errors[] = '显示名称不能超过 120 个字符。';
        }
        $description = trim((string) ($in['description'] ?? ''));
        if (mb_strlen($description) > 255) {
            $errors[] = '描述不能超过 255 个字符。';
        }

        $vlanRaw = trim((string) ($in['vlan_id'] ?? ''));
        $vlan = null;
        if ($vlanRaw !== '') {
            $vlan = int_in_range($vlanRaw, 1, 4094);
            if ($vlan === null) {
                $errors[] = 'VLAN ID 必须是 1–4094 之间的整数。';
            }
        }

        $numeric = [];
        foreach ([
            'session_timeout' => [1, 31536000, '会话超时'],
            'idle_timeout' => [1, 31536000, '空闲超时'],
            'acct_interim_interval' => [60, 86400, '计费间隔'],
        ] as $field => [$min, $max, $labelText]) {
            $raw = trim((string) ($in[$field] ?? ''));
            $numeric[$field] = null;
            if ($raw !== '') {
                $value = int_in_range($raw, $min, $max);
                if ($value === null) {
                    $errors[] = $labelText . '超出允许范围。';
                } else {
                    $numeric[$field] = $value;
                }
            }
        }

        $filterId = trim((string) ($in['filter_id'] ?? ''));
        if (mb_strlen($filterId) > 64) {
            $errors[] = 'Filter-Id 不能超过 64 个字符。';
        }

        return [
            'data' => [
                'name' => $name,
                'label' => $label,
                'description' => $description,
                'vlan_id' => $vlan,
                'session_timeout' => $numeric['session_timeout'],
                'idle_timeout' => $numeric['idle_timeout'],
                'acct_interim_interval' => $numeric['acct_interim_interval'],
                'filter_id' => $filterId !== '' ? $filterId : null,
                'is_default' => !empty($in['is_default']),
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @return array{data:array, errors:array}
     */
    public static function validateNasInput(array $in, ?array $existing = null): array
    {
        $errors = [];
        $nasname = trim((string) ($in['nasname'] ?? ''));
        if (!valid_nasname($nasname)) {
            $errors[] = '交换机 IP 必须是有效 IPv4 地址或 IPv4/CIDR，且不能是 0.0.0.0/0。';
        } else {
            $dupe = Db::one(
                'SELECT id FROM nas WHERE nasname = ? AND id <> ? LIMIT 1',
                [$nasname, $existing['id'] ?? 0]
            );
            if ($dupe) {
                $errors[] = '该 IP/CIDR 已存在。';
            }
        }

        $shortname = trim((string) ($in['shortname'] ?? ''));
        if ($shortname === '') {
            $shortname = derived_shortname($nasname);
        }
        if (!valid_shortname($shortname)) {
            $errors[] = '设备短名只能包含字母、数字、点、下划线和横线，最长 32 个字符。';
        } else {
            $dupe = Db::one(
                'SELECT id FROM nas WHERE shortname = ? AND id <> ? LIMIT 1',
                [$shortname, $existing['id'] ?? 0]
            );
            if ($dupe) {
                $errors[] = '该设备短名已存在。';
            }
        }

        $vendor = trim((string) ($in['vendor'] ?? 'generic'));
        if (!SwitchConfig::isVendor($vendor)) {
            $errors[] = '不支持的交换机厂商。';
            $vendor = 'generic';
        }
        $description = trim((string) ($in['description'] ?? ''));
        if (mb_strlen($description) > 200) {
            $errors[] = '描述不能超过 200 个字符。';
        }
        $location = trim((string) ($in['location'] ?? ''));
        if (mb_strlen($location) > 120) {
            $errors[] = '安装位置不能超过 120 个字符。';
        }
        $portRange = trim((string) ($in['port_range'] ?? ''));
        if (!valid_port_range($portRange)) {
            $errors[] = '端口范围包含不允许的字符。';
        }
        $notes = trim((string) ($in['notes'] ?? ''));
        if (mb_strlen($notes) > 500) {
            $errors[] = '内部备注不能超过 500 个字符。';
        }

        $secret = trim((string) ($in['secret'] ?? ''));
        if ($secret === '') {
            $secret = $existing ? null : random_secret(16);
        } elseif (!valid_secret($secret)) {
            $errors[] = '共享密钥需为 8–60 个字符，且不能包含空白或控制字符。';
        }

        $requireMa = strtolower(trim((string) ($in['require_ma'] ?? 'yes')));
        if (!in_array($requireMa, ['yes', 'no'], true)) {
            $requireMa = 'yes';
        }

        return [
            'data' => [
                'nasname' => $nasname,
                'shortname' => $shortname,
                'type' => 'other',
                'secret' => $secret,
                'require_ma' => $requireMa,
                'description' => $description,
                'vendor' => $vendor,
                'location' => $location,
                'port_range' => $portRange,
                'notes' => $notes,
            ],
            'errors' => $errors,
        ];
    }

    private static function cleanIds(array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $int = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($int !== false) {
                $clean[(int) $int] = (int) $int;
            }
        }
        return array_values($clean);
    }
}
