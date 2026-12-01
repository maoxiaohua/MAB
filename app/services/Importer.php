<?php
declare(strict_types=1);

final class Importer
{
    public const MAX_ROWS = 5000;
    private const MAX_ERRORS = 300;

    /**
     * @return array{0:string, 1:?string}
     */
    public static function readInput(?array $file, string $textarea): array
    {
        $content = '';
        if ($file && isset($file['error']) && (int) $file['error'] !== UPLOAD_ERR_NO_FILE) {
            $error = (int) $file['error'];
            if ($error !== UPLOAD_ERR_OK) {
                $message = match ($error) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '上传文件超过大小限制（最大 2 MB）。',
                    UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => '服务器无法保存上传文件。',
                    default => '文件上传失败。',
                };
                return ['', $message];
            }
            if ((int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
                return ['', '上传文件不能超过 3 MB。'];
            }
            $tmp = (string) ($file['tmp_name'] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                return ['', '上传文件无效。'];
            }
            $content = (string) file_get_contents($tmp);
        } else {
            $content = $textarea;
        }

        $content = str_replace("\0", '', $content);
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (trim($content) === '') {
            return ['', '请粘贴内容或选择 CSV/TXT 文件。'];
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            $converted = @mb_convert_encoding($content, 'UTF-8', 'GB18030');
            if (!is_string($converted) || $converted === '') {
                return ['', '文件编码无法识别，请保存为 UTF-8 或 GB18030 编码。'];
            }
            $content = $converted;
        }
        return [$content, null];
    }

    private static function detectDelimiter(string $text): string
    {
        $firstLine = '';
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (trim($line) !== '') {
                $firstLine = $line;
                break;
            }
        }
        $candidates = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")];
        arsort($candidates);
        $delimiter = (string) array_key_first($candidates);
        return ($candidates[$delimiter] ?? 0) > 0 ? $delimiter : ',';
    }

    /**
     * @return list<list<string>>
     */
    private static function csvRows(string $text, string $delimiter): array
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return [];
        }
        fwrite($handle, $text);
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            $values = [];
            foreach ($row as $value) {
                $values[] = trim((string) $value);
            }
            if (implode('', $values) === '') {
                continue;
            }
            $rows[] = $values;
        }
        fclose($handle);
        return $rows;
    }

    private static function lower(string $value): string
    {
        return mb_strtolower(trim($value), 'UTF-8');
    }

    private static function headerIndexes(array $header, array $aliases): array
    {
        $map = [];
        foreach ($header as $index => $cell) {
            $cell = self::lower($cell);
            foreach ($aliases as $field => $names) {
                if (!isset($map[$field]) && in_array($cell, $names, true)) {
                    $map[$field] = $index;
                }
            }
        }
        return $map;
    }

    private static function valueAt(array $row, array $map, array $positions, string $field): string
    {
        $index = $map[$field] ?? $positions[$field] ?? null;
        return $index !== null && isset($row[$index]) ? trim((string) $row[$index]) : '';
    }

    private static function parseDate(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '' || in_array(self::lower($raw), ['-', 'never', 'none', '永久', '长期', '无'], true)) {
            return [null, null];
        }
        if (preg_match('/^\d{5}(?:\.\d+)?$/', $raw)) {
            $serial = (int) $raw;
            $dt = (new DateTimeImmutable('1899-12-30'))->modify('+' . $serial . ' days');
            return [$dt->format('Y-m-d'), null];
        }
        foreach (['!Y-m-d', '!Y/m/d', '!Y.m.d', '!Ymd'] as $format) {
            $dt = DateTimeImmutable::createFromFormat($format, $raw);
            $errors = DateTimeImmutable::getLastErrors();
            if ($dt instanceof DateTimeImmutable && ($errors === false || ((int) $errors['warning_count'] === 0 && (int) $errors['error_count'] === 0))) {
                return [$dt->format('Y-m-d'), null];
            }
        }
        return [null, '到期日期格式不正确（应为 YYYY-MM-DD，或留空）。'];
    }

    /**
     * @param list<array> $groups
     * @return array{valid:array, errors:array, duplicates:int, total:int, truncated:bool}
     */
    public static function parseDevices(string $text, array $groups, ?int $defaultGroupId): array
    {
        $rows = self::csvRows($text, self::detectDelimiter($text));
        if (!$rows) {
            return ['valid' => [], 'errors' => [['line' => 0, 'message' => '没有可导入的数据。']], 'duplicates' => 0, 'total' => 0, 'truncated' => false];
        }
        if (count($rows) > self::MAX_ROWS + 1) {
            return ['valid' => [], 'errors' => [['line' => 0, 'message' => '单次最多导入 ' . self::MAX_ROWS . ' 行。']], 'duplicates' => 0, 'total' => count($rows), 'truncated' => true];
        }

        $groupMap = [];
        foreach ($groups as $group) {
            $groupMap[self::lower($group['name'])] = (int) $group['id'];
            $groupMap[self::lower($group['label'])] = (int) $group['id'];
        }

        $aliases = [
            'mac' => ['mac', 'mac地址', 'mac_address', 'macaddress', '硬件地址', '客户端mac'],
            'label' => ['label', 'name', 'device', '设备名称', '名称', '备注', '描述', 'description'],
            'group' => ['group', 'group_name', 'groupname', '分组', '组', '策略组'],
            'expires' => ['expires', 'expires_at', 'expiry', '到期', '到期日', '有效期', '截止日期'],
            'vendor' => ['vendor', 'manufacturer', '厂商', '品牌'],
            'notes' => ['notes', 'note', '内部备注', '说明'],
        ];
        $positions = ['mac' => 0, 'label' => 1, 'group' => 2, 'expires' => 3, 'vendor' => 4, 'notes' => 5];
        $map = [];
        $dataRows = $rows;
        $firstMap = self::headerIndexes($rows[0], $aliases);
        if (array_key_exists('mac', $firstMap)) {
            $map = $firstMap;
            array_shift($dataRows);
        } elseif (count($firstMap) >= 2) {
            return ['valid' => [], 'errors' => [['line' => 1, 'message' => '表头中缺少 MAC 列。']], 'duplicates' => 0, 'total' => 0, 'truncated' => false];
        }

        $valid = [];
        $errors = [];
        $seen = [];
        $duplicates = 0;
        $rowNumber = $map ? 2 : 1;
        foreach ($dataRows as $row) {
            $macRaw = self::valueAt($row, $map, $positions, 'mac');
            $label = self::valueAt($row, $map, $positions, 'label');
            $groupRaw = self::valueAt($row, $map, $positions, 'group');
            $expiresRaw = self::valueAt($row, $map, $positions, 'expires');
            $vendor = self::valueAt($row, $map, $positions, 'vendor');
            $notes = self::valueAt($row, $map, $positions, 'notes');
            $requireMaRaw = self::valueAt($row, $map, $positions, 'require_ma');
            $currentLine = $rowNumber++;
            if ($macRaw === '') {
                if (implode('', $row) !== '') {
                    self::addError($errors, $currentLine, 'MAC 不能为空。');
                }
                continue;
            }
            $mac = Mac::normalize($macRaw);
            if (!$mac) {
                self::addError($errors, $currentLine, "MAC 格式无效或为组播地址：{$macRaw}");
                continue;
            }
            if (isset($seen[$mac])) {
                $duplicates++;
                self::addError($errors, $currentLine, "MAC 与第 {$seen[$mac]} 行重复，已忽略。");
                continue;
            }
            $seen[$mac] = $currentLine;

            $groupId = $defaultGroupId;
            if ($groupRaw !== '') {
                $key = self::lower($groupRaw);
                if (!isset($groupMap[$key])) {
                    self::addError($errors, $currentLine, "分组不存在：{$groupRaw}");
                    continue;
                }
                $groupId = $groupMap[$key];
            }
            [$expires, $dateError] = self::parseDate($expiresRaw);
            if ($dateError) {
                self::addError($errors, $currentLine, $dateError);
                continue;
            }
            if (mb_strlen($label) > 120) {
                self::addError($errors, $currentLine, '备注名称不能超过 120 个字符。');
                continue;
            }
            if (mb_strlen($vendor) > 64) {
                self::addError($errors, $currentLine, '厂商不能超过 64 个字符。');
                continue;
            }
            if (mb_strlen($notes) > 500) {
                self::addError($errors, $currentLine, '备注不能超过 500 个字符。');
                continue;
            }

            $valid[] = [
                'line' => $currentLine,
                'mac' => $mac,
                'label' => $label,
                'group_id' => $groupId,
                'expires_at' => $expires,
                'vendor' => $vendor,
                'notes' => $notes,
            ];
            if (count($valid) >= self::MAX_ROWS) {
                break;
            }
        }

        return [
            'valid' => $valid,
            'errors' => $errors,
            'duplicates' => $duplicates,
            'total' => count($valid) + count($errors),
            'truncated' => count($errors) >= self::MAX_ERRORS,
        ];
    }

    private static function resolveVendor(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return 'generic';
        }
        foreach (SwitchConfig::vendors() as $key => $meta) {
            if (strcasecmp($key, $value) === 0 || strcasecmp((string) $meta['label'], $value) === 0) {
                return $key;
            }
        }
        return null;
    }

    /**
     * @return array{valid:array, errors:array, duplicates:int, total:int, truncated:bool}
     */
    public static function parseNas(string $text): array
    {
        $rows = self::csvRows($text, self::detectDelimiter($text));
        if (!$rows) {
            return ['valid' => [], 'errors' => [['line' => 0, 'message' => '没有可导入的数据。']], 'duplicates' => 0, 'total' => 0, 'truncated' => false];
        }
        if (count($rows) > self::MAX_ROWS + 1) {
            return ['valid' => [], 'errors' => [['line' => 0, 'message' => '单次最多导入 ' . self::MAX_ROWS . ' 行。']], 'duplicates' => 0, 'total' => count($rows), 'truncated' => true];
        }

        $aliases = [
            'nasname' => ['ip', 'nasname', 'address', '交换机ip', '交换机地址', 'nas ip', 'radius客户端ip'],
            'shortname' => ['name', 'shortname', '名称', '短名', '设备名', '交换机名称'],
            'vendor' => ['vendor', '厂商', '品牌'],
            'secret' => ['secret', 'shared_secret', '共享密钥', '密钥'],
            'description' => ['description', 'desc', '描述'],
            'port_range' => ['port_range', 'ports', 'portrange', '端口', '端口范围'],
            'location' => ['location', '位置', '安装位置'],
            'notes' => ['notes', 'note', '内部备注', '备注'],
            'require_ma' => ['require_ma', 'message_authenticator', 'message-authenticator', 'ma', 'ma校验', 'ma校验模式'],
        ];
        $positions = ['nasname' => 0, 'shortname' => 1, 'vendor' => 2, 'secret' => 3, 'description' => 4, 'port_range' => 5, 'location' => 6, 'notes' => 7, 'require_ma' => 8];
        $map = [];
        $dataRows = $rows;
        $firstMap = self::headerIndexes($rows[0], $aliases);
        if (array_key_exists('nasname', $firstMap)) {
            $map = $firstMap;
            array_shift($dataRows);
        } elseif (count($firstMap) >= 2) {
            return ['valid' => [], 'errors' => [['line' => 1, 'message' => '表头中缺少交换机 IP 列。']], 'duplicates' => 0, 'total' => 0, 'truncated' => false];
        }

        $valid = [];
        $errors = [];
        $seenIps = [];
        $seenNames = [];
        $rowNumber = $map ? 2 : 1;
        foreach ($dataRows as $row) {
            $nasname = self::valueAt($row, $map, $positions, 'nasname');
            $shortname = self::valueAt($row, $map, $positions, 'shortname');
            $vendorRaw = self::valueAt($row, $map, $positions, 'vendor');
            $secret = self::valueAt($row, $map, $positions, 'secret');
            $description = self::valueAt($row, $map, $positions, 'description');
            $portRange = self::valueAt($row, $map, $positions, 'port_range');
            $location = self::valueAt($row, $map, $positions, 'location');
            $notes = self::valueAt($row, $map, $positions, 'notes');
            $requireMaRaw = self::valueAt($row, $map, $positions, 'require_ma');
            $currentLine = $rowNumber++;
            if ($nasname === '') {
                if (implode('', $row) !== '') {
                    self::addError($errors, $currentLine, '交换机 IP 不能为空。');
                }
                continue;
            }
            if (!valid_nasname($nasname)) {
                self::addError($errors, $currentLine, "交换机 IP 无效：{$nasname}");
                continue;
            }
            if (isset($seenIps[$nasname])) {
                self::addError($errors, $currentLine, "与第 {$seenIps[$nasname]} 行 IP 重复，已忽略。");
                continue;
            }
            if ($shortname === '') {
                $shortname = derived_shortname($nasname);
            }
            if (!valid_shortname($shortname)) {
                self::addError($errors, $currentLine, "设备短名无效：{$shortname}");
                continue;
            }
            if (isset($seenNames[strtolower($shortname)])) {
                self::addError($errors, $currentLine, "与第 {$seenNames[strtolower($shortname)]} 行短名重复，已忽略。");
                continue;
            }
            $vendor = self::resolveVendor($vendorRaw);
            if ($vendor === null) {
                self::addError($errors, $currentLine, "未知厂商：{$vendorRaw}（可用值：cisco_ios、h3c、huawei、aruba_os_switch、aruba_cx、ruijie、juniper、generic）");
                continue;
            }
            if ($secret === '') {
                $secret = random_secret(16);
            } elseif (!valid_secret($secret)) {
                self::addError($errors, $currentLine, '共享密钥需为 8–60 个安全字符，不能含空白。');
                continue;
            }
            if ($portRange === '') {
                $portRange = SwitchConfig::defaultPorts($vendor);
            } elseif (!valid_port_range($portRange)) {
                self::addError($errors, $currentLine, '端口范围包含不允许的字符。');
                continue;
            }
            if (mb_strlen($description) > 200) {
                self::addError($errors, $currentLine, '描述不能超过 200 个字符。');
                continue;
            }
            if (mb_strlen($location) > 120) {
                self::addError($errors, $currentLine, '安装位置不能超过 120 个字符。');
                continue;
            }
            if (mb_strlen($notes) > 500) {
                self::addError($errors, $currentLine, '备注不能超过 500 个字符。');
                continue;
            }
            $requireMa = 'yes';
            if ($requireMaRaw !== '') {
                $maKey = self::lower($requireMaRaw);
                if (in_array($maKey, ['no', '0', 'false', 'compat', '兼容', '否'], true)) {
                    $requireMa = 'no';
                } elseif (!in_array($maKey, ['yes', '1', 'true', 'require', '要求', '是'], true)) {
                    self::addError($errors, $currentLine, 'MA 校验只能是 yes 或 no。');
                    continue;
                }
            }

            $seenIps[$nasname] = $currentLine;
            $seenNames[strtolower($shortname)] = $currentLine;
            $valid[] = [
                'line' => $currentLine,
                'nasname' => $nasname,
                'shortname' => $shortname,
                'vendor' => $vendor,
                'secret' => $secret,
                'description' => $description,
                'port_range' => $portRange,
                'location' => $location,
                'notes' => $notes,
                'require_ma' => $requireMa,
                'type' => 'other',
            ];
            if (count($valid) >= self::MAX_ROWS) {
                break;
            }
        }

        return [
            'valid' => $valid,
            'errors' => $errors,
            'duplicates' => max(0, count($errors)),
            'total' => count($valid) + count($errors),
            'truncated' => count($errors) >= self::MAX_ERRORS,
        ];
    }

    private static function addError(array &$errors, int $line, string $message): void
    {
        if (count($errors) < self::MAX_ERRORS) {
            $errors[] = ['line' => $line, 'message' => $message];
        }
    }
}
