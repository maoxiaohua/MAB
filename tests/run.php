<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

require dirname(__DIR__) . '/app/bootstrap.php';

$failures = 0;
$checks = 0;

function check(bool $condition, string $label): void
{
    global $failures, $checks;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

$macCases = [
    'AA:BB:CC:DD:EE:FF' => 'AA:BB:CC:DD:EE:FF',
    'aa-bb-cc-dd-ee-ff' => 'AA:BB:CC:DD:EE:FF',
    'aabb.ccdd.eeff' => 'AA:BB:CC:DD:EE:FF',
    'aabbccddeeff' => 'AA:BB:CC:DD:EE:FF',
    ' 02:1b:1b:a5:03:00 ' => '02:1B:1B:A5:03:00',
    '02 1B 1B A5 03 00' => '02:1B:1B:A5:03:00',
];
foreach ($macCases as $input => $expected) {
    check(Mac::normalize($input) === $expected, 'normalize MAC ' . $input);
}
foreach (['FF:FF:FF:FF:FF:FF', '01:00:5E:00:00:01', '000000000000', 'GG:BB:CC:DD:EE:FF', 'AA:BB:CC:DD:EE', 'hello'] as $invalid) {
    check(Mac::normalize($invalid) === null, 'reject MAC ' . $invalid);
}
check(Mac::isCanonical('AA:BB:CC:DD:EE:FF'), 'canonical MAC validator');
check(!Mac::isCanonical('AA-BB-CC-DD-EE-FF'), 'non-canonical MAC rejected');

check(valid_nasname('192.168.1.1'), 'valid NAS IP');
check(valid_nasname('192.168.1.0/24'), 'valid NAS CIDR');
check(!valid_nasname('0.0.0.0/0'), 'reject all-network NAS');
check(!valid_nasname('999.1.1.1'), 'reject invalid NAS IP');
check(valid_secret('0123456789abcdef'), 'valid secret');
check(!valid_secret('short'), 'reject short secret');
check(!valid_secret('has space 123456'), 'reject whitespace secret');

$groups = [
    ['id' => 1, 'name' => 'MAB-Devices', 'label' => '默认设备'],
    ['id' => 2, 'name' => 'MAB-Printers', 'label' => '打印机'],
];

$deviceCsv = "mac,label,group,expires,vendor,notes\n";
$deviceCsv .= "AA:BB:CC:DD:EE:01,前台电视,MAB-Printers,2027-01-31,Hisense,ok\n";
$deviceCsv .= "aabb.ccdd.ee02,会议室,默认设备,,,\n";
$deviceCsv .= "AA:BB:CC:DD:EE:01,重复行,,,,\n";
$deviceCsv .= "FF:FF:FF:FF:FF:FF,组播,,,,\n";
$parsed = Importer::parseDevices($deviceCsv, $groups, 1);
check(count($parsed['valid']) === 2, 'device CSV valid row count');
check(count($parsed['errors']) === 2, 'device CSV error count');
check($parsed['valid'][0]['mac'] === 'AA:BB:CC:DD:EE:01', 'device CSV normalized MAC');
check($parsed['valid'][0]['group_id'] === 2, 'device CSV group resolution by name');
check($parsed['valid'][1]['group_id'] === 1, 'device CSV group resolution by label');
check($parsed['valid'][0]['expires_at'] === '2027-01-31', 'device CSV date');

$deviceNoHeader = "AA:BB:CC:DD:EE:03,无表头设备\n";
$parsed2 = Importer::parseDevices($deviceNoHeader, $groups, null);
check(count($parsed2['valid']) === 1 && $parsed2['valid'][0]['label'] === '无表头设备', 'device CSV without header');

$nasCsv = "ip,name,vendor,secret,description,port_range,location,notes\n";
$nasCsv .= "192.0.2.1,sw-a,cisco_ios,,Core switch,GigabitEthernet1/0/1-24,Lab,\n";
$nasCsv .= "192.0.2.2,sw-b,理光,0123456789abcdef,,,,vendor label unknown\n";
$nasCsv .= "192.0.2.1,sw-dup,h3c,,duplicate,,,\n";
$nasCsv .= "999.1.1.1,sw-bad,h3c,,bad ip,,,\n";
$parsedNas = Importer::parseNas($nasCsv);
check(count($parsedNas['valid']) === 1, 'NAS CSV valid row count');
check(count($parsedNas['errors']) === 3, 'NAS CSV error count');
check(strlen($parsedNas['valid'][0]['secret']) === 32, 'NAS CSV generated secret');
check($parsedNas['valid'][0]['port_range'] === 'GigabitEthernet1/0/1-24', 'NAS CSV port range');

check(($parsedNas['valid'][0]['require_ma'] ?? '') === 'yes', 'NAS CSV defaults to Message-Authenticator required');
$nasMaCsv = "ip,name,vendor,secret,require_ma\n192.0.2.30,sw-compat,h3c,,no\n";
$parsedMa = Importer::parseNas($nasMaCsv);
check(($parsedMa['valid'][0]['require_ma'] ?? '') === 'no', 'NAS CSV compatibility mode');

$nasRow = ['nasname' => '192.0.2.10', 'shortname' => 'test-sw', 'secret' => '0123456789abcdef', 'description' => ''];
foreach (SwitchConfig::vendors() as $vendor => $meta) {
    $config = SwitchConfig::generate($nasRow, ['vendor' => $vendor, 'port_range' => $meta['default_ports']], '192.0.2.10', 1812, 1813);
    check(str_contains($config, '192.0.2.10'), 'config includes server IP: ' . $vendor);
    check(str_contains($config, '0123456789abcdef'), 'config includes secret: ' . $vendor);
}

$csv = "mac,label,group,expires,vendor,notes\nAA:BB:CC:DD:EE:04,=HYPERLINK(\"bad\"),,,\n";
$parsedInjection = Importer::parseDevices($csv, $groups, 1);
check(csv_safe($parsedInjection['valid'][0]['label'] ?? '') === "'=HYPERLINK(\"bad\")", 'CSV formula injection neutralised');

echo "Checks: {$checks}, failures: {$failures}\n";
exit($failures === 0 ? 0 : 1);
