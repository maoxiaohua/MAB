<?php
declare(strict_types=1);

final class TestController
{
    public static function index(): void
    {
        $macInput = '';
        $error = null;
        $test = null;
        $device = null;

        if (is_post()) {
            $macInput = post_string('mac');
            $mac = Mac::normalize($macInput);
            if (!$mac) {
                $error = '请输入有效的单播 MAC 地址。';
            } else {
                $macInput = $mac;
                $device = MabService::deviceByMac($mac);
                try {
                    $test = SystemService::testAuth($mac);
                    audit('测试认证', $mac, ['result' => $test['result']]);
                } catch (Throwable $e) {
                    $error = '认证测试失败：' . $e->getMessage();
                }
            }
        }

        $samples = Db::all(
            "SELECT mac, label FROM mab_devices
             WHERE status = 'active'
             ORDER BY updated_at DESC
             LIMIT 20"
        );

        render('test_auth', [
            'page_title' => '认证测试',
            'active_nav' => 'monitoring',
            'mac_input' => $macInput,
            'device' => $device,
            'test' => $test,
            'error' => $error,
            'samples' => $samples,
        ]);
    }
}
