<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

require dirname(__DIR__) . '/app/bootstrap.php';

$adminUser = getenv('MAB_ADMIN_USER') ?: 'mabadmin';
$adminPass = getenv('MAB_ADMIN_PASS') ?: '';
if ($adminPass === '') {
    fwrite(STDERR, "MAB_ADMIN_PASS is required.\n");
    exit(1);
}

$admin = Db::one('SELECT id FROM mab_admins WHERE username = ?', [$adminUser]);
if (!$admin) {
    Db::q(
        'INSERT INTO mab_admins (username, password_hash, display_name) VALUES (?, ?, ?)',
        [$adminUser, password_hash($adminPass, PASSWORD_ARGON2ID), 'RADIUS 管理员']
    );
    echo "Created admin: {$adminUser}\n";
} else {
    echo "Admin exists: {$adminUser}\n";
}

$detectedIp = getenv('MAB_SERVER_IP') ?: '';
if (!filter_var($detectedIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
    $ips = preg_split('/\s+/', trim((string) @shell_exec('hostname -I'))) ?: [];
    $detectedIp = '';
    foreach ($ips as $candidate) {
        if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !str_starts_with($candidate, '127.')) {
            $detectedIp = $candidate;
            break;
        }
    }
}

$defaults = [
    'site_name' => 'MAB 准入管理',
    'radius_server_ip' => $detectedIp,
    'radius_auth_port' => '1812',
    'radius_acct_port' => '1813',
    'radius_pending_restart' => '0',
    'schema_version' => '1',
];
foreach ($defaults as $key => $value) {
    $existing = setting($key, null);
    if ($existing === null || $existing === '') {
        set_setting($key, (string) $value);
    }
}

$existingGroups = [];
foreach (Db::all('SELECT name FROM mab_groups') as $row) {
    $existingGroups[(string) $row['name']] = true;
}

$radiusGroups = Db::all(
    'SELECT groupname FROM radusergroup
     UNION
     SELECT groupname FROM radgroupreply
     ORDER BY groupname'
);
foreach ($radiusGroups as $row) {
    $name = trim((string) $row['groupname']);
    if ($name === '' || isset($existingGroups[$name])) {
        continue;
    }
    $vlan = null;
    $session = null;
    $idle = null;
    $interim = null;
    $filter = null;
    foreach (Db::all('SELECT attribute, value FROM radgroupreply WHERE groupname = ?', [$name]) as $attr) {
        $key = strtolower((string) $attr['attribute']);
        $value = trim((string) $attr['value']);
        if ($key === 'tunnel-private-group-id' && preg_match('/^\d+$/', $value)) {
            $vlan = (int) $value;
        } elseif ($key === 'session-timeout' && preg_match('/^\d+$/', $value)) {
            $session = (int) $value;
        } elseif ($key === 'idle-timeout' && preg_match('/^\d+$/', $value)) {
            $idle = (int) $value;
        } elseif ($key === 'acct-interim-interval' && preg_match('/^\d+$/', $value)) {
            $interim = (int) $value;
        } elseif ($key === 'filter-id') {
            $filter = $value;
        }
    }
    Db::q(
        'INSERT INTO mab_groups
           (name, label, description, vlan_id, session_timeout, idle_timeout, acct_interim_interval, filter_id, is_default)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)',
        [$name, $name, '从现有 FreeRADIUS 分组导入', $vlan, $session, $idle, $interim, $filter]
    );
    $existingGroups[$name] = true;
    echo "Imported RADIUS group: {$name}\n";
}

$groupCount = (int) Db::value('SELECT COUNT(*) FROM mab_groups', [], 0);
if ($groupCount === 0) {
    Db::q(
        "INSERT INTO mab_groups (name, label, description, is_default)
         VALUES ('MAB-Devices', '默认 MAB 设备', '未指定其他分组时使用', 1)"
    );
    echo "Created default group: MAB-Devices\n";
} else {
    $hasDefault = (int) Db::value('SELECT COUNT(*) FROM mab_groups WHERE is_default = 1', [], 0);
    if ($hasDefault === 0) {
        $firstGroup = Db::value('SELECT id FROM mab_groups ORDER BY id LIMIT 1');
        if ($firstGroup) {
            Db::q('UPDATE mab_groups SET is_default = 1 WHERE id = ?', [(int) $firstGroup]);
        }
    }
}

// Normalise legacy MAC usernames to AA:BB:CC:DD:EE:FF, matching the FreeRADIUS policy.
$allNames = Db::all(
    'SELECT username FROM radcheck
     UNION
     SELECT username FROM radusergroup
     UNION
     SELECT username FROM radreply'
);
$canonicalMacs = [];
Db::tx(function () use ($allNames, &$canonicalMacs): void {
    foreach ($allNames as $row) {
        $old = (string) $row['username'];
        $mac = Mac::normalize($old);
        if (!$mac) {
            continue;
        }
        $canonicalMacs[$mac] = true;
        if ($old === $mac) {
            continue;
        }
        $alreadyCanonical = (int) Db::value('SELECT COUNT(*) FROM radcheck WHERE username = ?', [$mac], 0);
        if ($alreadyCanonical > 0) {
            continue;
        }
        Db::q('UPDATE radcheck SET username = ? WHERE username = ?', [$mac, $old]);
        Db::q('UPDATE radreply SET username = ? WHERE username = ?', [$mac, $old]);
        Db::q('UPDATE radusergroup SET username = ? WHERE username = ?', [$mac, $old]);
        echo "Normalized MAC: {$old} -> {$mac}\n";
    }
});

$groupNameToId = [];
foreach (Db::all('SELECT id, name FROM mab_groups') as $row) {
    $groupNameToId[(string) $row['name']] = (int) $row['id'];
}
$defaultGroupId = (int) Db::value('SELECT id FROM mab_groups WHERE is_default = 1 ORDER BY id LIMIT 1', [], 0);
$rowsToImport = [];
foreach (array_keys($canonicalMacs) as $mac) {
    if (Db::value('SELECT id FROM mab_devices WHERE mac = ?', [$mac])) {
        continue;
    }
    $groupName = Db::value('SELECT groupname FROM radusergroup WHERE username = ? ORDER BY priority, id LIMIT 1', [$mac]);
    $groupId = is_string($groupName) && isset($groupNameToId[$groupName]) ? $groupNameToId[$groupName] : $defaultGroupId;
    $label = '';
    try {
        $userinfo = Db::one('SELECT firstname, lastname, department FROM userinfo WHERE username = ? LIMIT 1', [$mac]);
        if ($userinfo) {
            $label = trim((string) $userinfo['firstname'] . ' ' . (string) $userinfo['lastname']);
        }
    } catch (Throwable) {
    }
    $rowsToImport[] = [
        'mac' => $mac,
        'label' => mb_substr($label !== '' ? $label : '历史迁移设备', 0, 120),
        'vendor' => '',
        'group_id' => $groupId ?: null,
        'expires_at' => null,
        'notes' => '由现有 FreeRADIUS 数据迁移',
    ];
}

if ($rowsToImport) {
    $result = MabService::importDevices($rowsToImport, 'system', '127.0.0.1');
    echo 'Imported MAC devices: ' . $result['imported'] . "\n";
}

$sync = MabService::resyncAll();
echo "Synchronised groups={$sync['groups']} devices={$sync['devices']}\n";
echo "RADIUS server IP (for switch templates): " . setting('radius_server_ip', '') . "\n";
echo "Seed complete.\n";
