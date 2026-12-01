<?php
declare(strict_types=1);

final class DashboardController
{
    public static function index(): void
    {
        $stats = Db::one(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(status = 'active'), 0) AS active,
                    COALESCE(SUM(status = 'disabled'), 0) AS disabled,
                    COALESCE(SUM(status = 'expired'), 0) AS expired,
                    COALESCE(SUM(status = 'active' AND expires_at IS NOT NULL
                                  AND expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)), 0) AS expiring
             FROM mab_devices"
        ) ?: ['total' => 0, 'active' => 0, 'disabled' => 0, 'expired' => 0, 'expiring' => 0];

        $nasCount = (int) Db::value('SELECT COUNT(*) FROM nas', [], 0);
        $groupCount = (int) Db::value('SELECT COUNT(*) FROM mab_groups', [], 0);
        $auth24 = Db::one(
            "SELECT COALESCE(SUM(reply = 'Access-Accept'), 0) AS accepts,
                    COALESCE(SUM(reply = 'Access-Reject'), 0) AS rejects,
                    COUNT(*) AS total
             FROM radpostauth
             WHERE authdate >= DATE_SUB(NOW(), INTERVAL 24 HOUR)"
        ) ?: ['accepts' => 0, 'rejects' => 0, 'total' => 0];
        $accepts = (int) $auth24['accepts'];
        $rejects = (int) $auth24['rejects'];
        $authTotal = (int) $auth24['total'];
        $successRate = $authTotal > 0 ? round($accepts / $authTotal * 100, 1) : null;

        $now = new DateTimeImmutable();
        $start = $now->setTime((int) $now->format('H'), 0, 0)->modify('-23 hours');
        $rows = Db::all(
            "SELECT DATE_FORMAT(authdate, '%Y-%m-%d %H:00:00') AS hr,
                    COALESCE(SUM(reply = 'Access-Accept'), 0) AS accepts,
                    COALESCE(SUM(reply = 'Access-Reject'), 0) AS rejects
             FROM radpostauth
             WHERE authdate >= ?
             GROUP BY hr
             ORDER BY hr",
            [$start->format('Y-m-d H:i:s')]
        );
        $byHour = [];
        foreach ($rows as $row) {
            $byHour[(string) $row['hr']] = [(int) $row['accepts'], (int) $row['rejects']];
        }
        $bins = [];
        $maxBin = 0;
        for ($i = 0; $i < 24; $i++) {
            $time = $start->modify("+{$i} hours");
            $key = $time->format('Y-m-d H:00:00');
            [$a, $r] = $byHour[$key] ?? [0, 0];
            $maxBin = max($maxBin, $a + $r);
            $bins[] = [
                'label' => $time->format('H:00'),
                'full_label' => $time->format('m-d H:00'),
                'accepts' => $a,
                'rejects' => $r,
                'total' => $a + $r,
            ];
        }

        $recent = Db::all(
            'SELECT p.*, d.label AS device_label, d.id AS device_id, g.label AS group_label
             FROM radpostauth p
             LEFT JOIN mab_devices d ON d.mac = p.username
             LEFT JOIN mab_groups g ON g.id = d.group_id
             ORDER BY p.authdate DESC
             LIMIT 8'
        );
        $nasNames = [];
        foreach (Db::all('SELECT nasname, shortname FROM nas') as $nas) {
            $nasNames[(string) $nas['nasname']] = (string) $nas['shortname'];
        }

        $expiring = Db::all(
            "SELECT d.*, g.label AS group_label, g.vlan_id
             FROM mab_devices d
             LEFT JOIN mab_groups g ON g.id = d.group_id
             WHERE d.status = 'active' AND d.expires_at IS NOT NULL
               AND d.expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
             ORDER BY d.expires_at ASC, d.label ASC
             LIMIT 6"
        );

        $topRejected = Db::all(
            "SELECT username, COUNT(*) AS attempts, MAX(authdate) AS last_attempt
             FROM radpostauth
             WHERE reply = 'Access-Reject' AND authdate >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
             GROUP BY username
             ORDER BY attempts DESC, last_attempt DESC
             LIMIT 5"
        );

        $recentAudit = Db::all('SELECT * FROM mab_audit ORDER BY id DESC LIMIT 5');

        $serviceStatus = null;
        $serviceError = null;
        try {
            $serviceStatus = SystemService::status();
        } catch (Throwable $e) {
            $serviceError = '无法读取服务状态。';
        }

        render('dashboard', [
            'page_title' => '运行概览',
            'active_nav' => 'dashboard',
            'stats' => [
                'total' => (int) $stats['total'],
                'active' => (int) $stats['active'],
                'disabled' => (int) $stats['disabled'],
                'expired' => (int) $stats['expired'],
                'expiring' => (int) $stats['expiring'],
                'nas' => $nasCount,
                'groups' => $groupCount,
            ],
            'auth_24' => ['accepts' => $accepts, 'rejects' => $rejects, 'total' => $authTotal],
            'success_rate' => $successRate,
            'bins' => $bins,
            'max_bin' => $maxBin,
            'recent_logs' => $recent,
            'nas_names' => $nasNames,
            'expiring' => $expiring,
            'top_rejected' => $topRejected,
            'recent_audit' => $recentAudit,
            'service_status' => $serviceStatus,
            'service_error' => $serviceError,
        ]);
    }
}
