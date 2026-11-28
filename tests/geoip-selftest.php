<?php
/**
 * Self test of the MaxMind DB reader (src/Service/MmdbReader.php).
 *   php tests/geoip-selftest.php
 * The fixtures in tests/fixtures/geoip were made with an independent writer (mmdb-writer) and the expected answers
 * with MaxMind's own Python reader: IPv4 and IPv6 trees with 24, 28 and 32 bit records.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/Service/MmdbReader.php';

use App\Service\MmdbReader;

$dir = __DIR__ . '/fixtures/geoip/';
$expected = json_decode((string)file_get_contents($dir . 'expected.json'), true);
$norm = static function ($v) use (&$norm) {
    if (is_array($v)) {
        ksort($v);

        return array_map($norm, $v);
    }

    return is_float($v) ? round($v, 6) : $v;
};
$checks = 0;
$failed = 0;
$check = static function (bool $ok, string $what) use (&$checks, &$failed): void {
    $checks++;
    if (!$ok) {
        $failed++;
        echo "FAIL: $what\n";
    }
};

foreach ($expected as $name => $cases) {
    $reader = new MmdbReader($dir . $name . '.mmdb');
    $check((int)$reader->metadata()['record_size'] === (int)substr($name, 3), "$name record size");
    foreach ($cases as $ip => $want) {
        $want = is_string($want) ? null : $want; // the Python reader raises for IPv6 in an IPv4 database
        $check(json_encode($norm($reader->get($ip))) === json_encode($norm($want)), "$name $ip");
    }
}

$tmp = sys_get_temp_dir() . '/xlr-geoip-junk-' . getmypid() . '.mmdb';
file_put_contents($tmp, str_repeat('x', 4000));
try {
    new MmdbReader($tmp);
    $check(false, 'a junk file must be rejected');
} catch (InvalidArgumentException $e) {
    $check(true, 'junk rejected');
}
file_put_contents($tmp, substr((string)file_get_contents($dir . 'v4_24.mmdb'), 0, 600));
try {
    new MmdbReader($tmp);
    $check(false, 'a truncated file must be rejected');
} catch (InvalidArgumentException $e) {
    $check(true, 'truncated rejected');
}
unlink($tmp);

echo $failed === 0 ? "All $checks checks passed.\n" : "$failed of $checks checks FAILED.\n";
exit($failed === 0 ? 0 : 1);
