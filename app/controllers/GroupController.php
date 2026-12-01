<?php
declare(strict_types=1);

final class GroupController
{
    public static function index(): void
    {
        render('groups', [
            'page_title' => '准入策略分组',
            'active_nav' => 'devices',
            'groups' => MabService::groups(),
        ]);
    }

    public static function create(): void
    {
        $suggested = 'MAB-Group-1';
        $suffix = 1;
        while (Db::value('SELECT id FROM mab_groups WHERE name = ?', [$suggested])) {
            $suffix++;
            $suggested = 'MAB-Group-' . $suffix;
        }
        $old = [
            'name' => $suggested,
            'label' => '',
            'description' => '',
            'vlan_id' => '',
            'session_timeout' => '',
            'idle_timeout' => '',
            'acct_interim_interval' => '',
            'filter_id' => '',
            'is_default' => !MabService::defaultGroup(),
        ];
        $errors = [];
        if (is_post()) {
            $old = self::postedGroup();
            $result = MabService::validateGroupInput($old);
            $errors = $result['errors'];
            if (!$errors) {
                try {
                    MabService::createGroup($result['data'], (string) Auth::user()['username'], client_ip());
                    flash('success', '分组已创建，VLAN 和超时属性已同步到 FreeRADIUS。');
                    redirect_to('groups');
                } catch (Throwable $e) {
                    error_log('MAB create group: ' . $e->getMessage());
                    $errors[] = '创建失败，请检查分组标识后重试。';
                }
            }
        }
        render('group_form', [
            'page_title' => '新增策略分组',
            'active_nav' => 'devices',
            'mode' => 'new',
            'group' => null,
            'old' => $old,
            'errors' => $errors,
        ]);
    }

    public static function edit(): void
    {
        $id = int_in_range($_GET['id'] ?? null, 1, PHP_INT_MAX);
        $group = $id ? MabService::groupById($id) : null;
        if (!$group) {
            flash('error', '分组不存在。');
            redirect_to('groups');
        }
        $old = $group;
        $errors = [];
        if (is_post()) {
            if (post_string('action') === 'delete') {
                try {
                    MabService::deleteGroup($id, (string) Auth::user()['username'], client_ip());
                    flash('success', '分组已删除。');
                    redirect_to('groups');
                } catch (Throwable $e) {
                    flash('error', $e->getMessage());
                    redirect_to('group_edit', ['id' => $id]);
                }
            }
            $old = self::postedGroup();
            $result = MabService::validateGroupInput($old, $group);
            $errors = $result['errors'];
            if (!$errors) {
                try {
                    MabService::updateGroup($id, $result['data'], (string) Auth::user()['username'], client_ip());
                    flash('success', '分组已更新，RADIUS 属性已同步。');
                    redirect_to('group_edit', ['id' => $id]);
                } catch (Throwable $e) {
                    error_log('MAB update group: ' . $e->getMessage());
                    $errors[] = $e->getMessage();
                }
            }
        }
        $deviceCount = (int) Db::value('SELECT COUNT(*) FROM mab_devices WHERE group_id = ?', [$id], 0);
        render('group_form', [
            'page_title' => '编辑策略分组',
            'active_nav' => 'devices',
            'mode' => 'edit',
            'group' => $group,
            'old' => $old,
            'errors' => $errors,
            'device_count' => $deviceCount,
        ]);
    }

    private static function postedGroup(): array
    {
        return [
            'name' => post_string('name'),
            'label' => post_string('label'),
            'description' => post_string('description'),
            'vlan_id' => post_string('vlan_id'),
            'session_timeout' => post_string('session_timeout'),
            'idle_timeout' => post_string('idle_timeout'),
            'acct_interim_interval' => post_string('acct_interim_interval'),
            'filter_id' => post_string('filter_id'),
            'is_default' => isset($_POST['is_default']) ? '1' : '',
        ];
    }
}
