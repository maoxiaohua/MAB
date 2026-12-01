<?php
declare(strict_types=1);

final class LogController
{
    public static function auth(): void
    {
        $q = mb_substr(get_string('q'), 0, 100);
        $result = get_string('result', 'all');
        if (!in_array($result, ['all', 'accept', 'reject'], true)) {
            $result = 'all';
        }
        $range = get_string('range', '7d');
        if (!in_array($range, ['today', '7d', '30d', 'all'], true)) {
            $range = '7d';
        }
        $page = int_in_range($_GET['page'] ?? null, 1, 1000000) ?? 1;

        $where = [];
        $params = [];
        if ($q !== '') {
            $normalized = Mac::normalize($q);
            if ($normalized) {
                $where[] = 'p.username = ?';
                $params[] = $normalized;
            } else {
                $like = '%' . $q . '%';
                $where[] = '(p.username LIKE ? OR d.label LIKE ? OR d.notes LIKE ?)';
                array_push($params, $like, $like, $like);
            }
        }
        if ($result === 'accept') {
            $where[] = "p.reply = 'Access-Accept'";
        } elseif ($result === 'reject') {
            $where[] = "p.reply = 'Access-Reject'";
        }
        if ($range === 'today') {
            $where[] = 'p.authdate >= CURDATE()';
        } elseif ($range === '7d') {
            $where[] = 'p.authdate >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
        } elseif ($range === '30d') {
            $where[] = 'p.authdate >= DATE_SUB(NOW(), INTERVAL 30 DAY)';
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $perPage = 30;
        $total = (int) Db::value(
            'SELECT COUNT(*) FROM radpostauth p LEFT JOIN mab_devices d ON d.mac = p.username ' . $whereSql,
            $params,
            0
        );
        $summary = Db::one(
            "SELECT COALESCE(SUM(p.reply = 'Access-Accept'), 0) AS accepts,
                    COALESCE(SUM(p.reply = 'Access-Reject'), 0) AS rejects,
                    COUNT(*) AS total
             FROM radpostauth p LEFT JOIN mab_devices d ON d.mac = p.username {$whereSql}",
            $params
        ) ?: ['accepts' => 0, 'rejects' => 0, 'total' => 0];
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $rows = Db::all(
            "SELECT p.*, d.id AS device_id, d.label AS device_label, g.label AS group_label
             FROM radpostauth p
             LEFT JOIN mab_devices d ON d.mac = p.username
             LEFT JOIN mab_groups g ON g.id = d.group_id
             {$whereSql}
             ORDER BY p.authdate DESC, p.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        $nasNames = [];
        foreach (Db::all('SELECT nasname, shortname FROM nas') as $nas) {
            $nasNames[(string) $nas['nasname']] = (string) $nas['shortname'];
        }

        render('auth_logs', [
            'page_title' => '认证日志',
            'active_nav' => 'monitoring',
            'logs' => $rows,
            'nas_names' => $nasNames,
            'summary' => $summary,
            'filters' => ['q' => $q, 'result' => $result, 'range' => $range],
            'pager' => ['page' => $page, 'pages' => $pages, 'total' => $total, 'per_page' => $perPage],
        ]);
    }

    public static function audit(): void
    {
        $q = mb_substr(get_string('q'), 0, 100);
        $page = int_in_range($_GET['page'] ?? null, 1, 1000000) ?? 1;
        $where = '';
        $params = [];
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where = 'WHERE (actor LIKE ? OR action LIKE ? OR target LIKE ? OR details LIKE ?)';
            $params = [$like, $like, $like, $like];
        }
        $perPage = 30;
        $total = (int) Db::value('SELECT COUNT(*) FROM mab_audit ' . $where, $params, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $rows = Db::all(
            "SELECT * FROM mab_audit {$where} ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}",
            $params
        );
        render('audit_logs', [
            'page_title' => '操作审计',
            'active_nav' => 'monitoring',
            'logs' => $rows,
            'q' => $q,
            'pager' => ['page' => $page, 'pages' => $pages, 'total' => $total, 'per_page' => $perPage],
        ]);
    }
}
