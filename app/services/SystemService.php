<?php
declare(strict_types=1);

final class SystemService
{
    /**
     * @param list<string> $args
     * @return array{code:int, output:string, timed_out:bool}
     */
    public static function helper(array $args, int $timeout = 20): array
    {
        $sudo = (string) config('radius.sudo', '/usr/bin/sudo');
        $helper = (string) config('radius.helper', '/usr/local/sbin/mab-radiusctl');
        $command = array_merge([$sudo, '-n', $helper], $args);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $pipes = [];
        $process = @proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            return ['code' => -1, 'output' => '无法启动系统管理助手。', 'timed_out' => false];
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $output = '';
        $timedOut = false;
        $start = microtime(true);
        $status = proc_get_status($process);
        while (true) {
            $output .= (string) stream_get_contents($pipes[1]);
            $output .= (string) stream_get_contents($pipes[2]);
            if (strlen($output) > 200000) {
                $output = substr($output, -200000);
            }
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            if (microtime(true) - $start > $timeout) {
                $timedOut = true;
                proc_terminate($process, 9);
                break;
            }
            usleep(50000);
        }
        $output .= (string) stream_get_contents($pipes[1]);
        $output .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $closeCode = proc_close($process);
        $exitCode = isset($status['exitcode']) && (int) $status['exitcode'] >= 0
            ? (int) $status['exitcode']
            : (int) $closeCode;

        return [
            'code' => $timedOut ? -1 : $exitCode,
            'output' => trim($output),
            'timed_out' => $timedOut,
        ];
    }

    /**
     * @return array{ok:bool, services:array, radius_udp:int, output:string}
     */
    public static function status(): array
    {
        $result = self::helper(['status'], 10);
        $services = [];
        $radiusUdp = 0;
        foreach (preg_split('/\R/', $result['output']) ?: [] as $line) {
            $parts = explode("\t", $line);
            if (count($parts) < 2) {
                continue;
            }
            if ($parts[0] === 'radius_udp') {
                $radiusUdp = (int) $parts[1];
                continue;
            }
            if (in_array($parts[0], ['freeradius', 'mariadb', 'apache2'], true)) {
                $services[$parts[0]] = trim($parts[1]);
            }
        }
        $dbOk = false;
        try {
            $dbOk = (int) Db::value('SELECT 1') === 1;
        } catch (Throwable $e) {
            $dbOk = false;
        }
        $services['database'] = $dbOk ? 'active' : 'down';
        $ok = $result['code'] === 0 && ($services['freeradius'] ?? '') === 'active';
        return [
            'ok' => $ok,
            'services' => $services,
            'radius_udp' => $radiusUdp,
            'output' => $result['output'],
        ];
    }

    /**
     * @return array{ok:bool, output:string}
     */
    public static function checkConfig(): array
    {
        $result = self::helper(['check'], 30);
        $ok = $result['code'] === 0 && !str_contains(strtolower($result['output']), 'error');
        return ['ok' => $ok, 'output' => $result['output']];
    }

    /**
     * @return array{ok:bool, output:string}
     */
    public static function restart(): array
    {
        $result = self::helper(['restart'], 60);
        $status = self::status();
        $ok = $result['code'] === 0 && $status['ok'];
        return [
            'ok' => $ok,
            'output' => trim($result['output'] . "\n" . $status['output']),
        ];
    }

    /**
     * Clear the dynamic client cache for specific NAS addresses.
     * The next packet from each address is resolved again from SQL.
     *
     * @param list<string> $ips
     * @return array{ok:bool, output:string}
     */
    public static function clearRadiusClientCache(array $ips): array
    {
        $ips = array_values(array_unique(array_filter($ips, static fn ($ip): bool => is_string($ip) && $ip !== '')));
        if (!$ips) {
            return ['ok' => true, 'output' => 'No addresses to clear.'];
        }
        $result = self::helper(array_merge(['clear-client'], $ips), 30);
        return ['ok' => $result['code'] === 0, 'output' => $result['output']];
    }

    /**
     * @return array{ok:bool, result:string, output:string, attributes:array}
     */
    public static function testAuth(string $mac): array
    {
        if (!Mac::isCanonical($mac)) {
            return ['ok' => false, 'result' => 'invalid', 'output' => 'MAC 格式无效。', 'attributes' => []];
        }
        $result = self::helper(['test-auth', $mac], 20);
        $output = $result['output'];
        $authResult = 'unknown';
        if (str_contains($output, 'Access-Accept')) {
            $authResult = 'accept';
        } elseif (str_contains($output, 'Access-Reject')) {
            $authResult = 'reject';
        }
        $attributes = [];
        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            if (preg_match('/^\s*([A-Za-z0-9_.-]+)\s*=\s*(.+)$/', $line, $m)) {
                if (in_array($m[1], ['User-Password', 'Message-Authenticator'], true)) {
                    continue;
                }
                $attributes[] = ['name' => $m[1], 'value' => trim($m[2])];
            }
        }
        return [
            'ok' => $result['code'] === 0 && $authResult !== 'unknown',
            'result' => $authResult,
            'output' => $output,
            'attributes' => array_slice($attributes, 0, 40),
        ];
    }
}
