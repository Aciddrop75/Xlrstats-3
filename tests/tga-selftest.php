<?php
declare(strict_types=1);

/**
 * Self test of TGA pictures and of the limits of the picture code (src/Service/GameImageService.php).
 * Needs php-gd and php-zip, no database.
 *
 *   php tests/tga-selftest.php
 *
 * 1. Every TGA variant the decoder supports is written by a small encoder in this file and read back:
 *    true colour 15/16/24/32 bit, colour mapped 8 bit, grey scale, raw and run-length encoded, all four origins.
 * 2. Broken and hostile files: truncated files, a TGA or PNG that declares a gigantic picture, a .pk3 holding a picture
 *    that unpacks to 64 MB. None of them may use much memory or crash.
 * 3. Pictures copied into the picture folders as .tga: converted to .png when needed, left alone when up to date,
 *    a bad file is reported, a hidden or odd name is refused.
 */

use App\Service\GameImageService;

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/config/paths.php';
require CAKE . 'functions.php';

Cake\Cache\Cache::setConfig('_cake_translations_', ['className' => 'Array']);
ini_set('memory_limit', '256M');

$failures = 0;
$check = static function (string $what, bool $ok) use (&$failures): void {
    echo ($ok ? '  ok    ' : '  FAIL  ') . $what . PHP_EOL;
    $failures += $ok ? 0 : 1;
};
foreach (['gd', 'zip'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "The PHP extension $extension is missing.\n");
        exit(2);
    }
}

$base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xlr-tga-test-' . getmypid();
$web = $base . DIRECTORY_SEPARATOR . 'webroot';
mkdir($web . DIRECTORY_SEPARATOR . 'img', 0777, true);
$service = new GameImageService($web, $base . DIRECTORY_SEPARATOR . 'sources.json');

/**
 * TGA encoder.
 *
 * @param list<list<array{0:int,1:int,2:int,3:int}>> $rows Pixels, rows from the TOP of the picture, [r, g, b, a]
 * @param array<string, mixed> $o type (1,2,3,9,10,11), bpp, topDown, rightToLeft, mapStart, palette (list of [r,g,b,a]), mapBits
 */
$encode = static function (array $rows, array $o): string {
    $h = count($rows);
    $w = count($rows[0]);
    $type = $o['type'];
    $bpp = $o['bpp'];
    $mapBits = $o['mapBits'] ?? 24;
    $palette = $o['palette'] ?? [];
    $rle = $type >= 9;
    $desc = (($o['topDown'] ?? false) ? 0x20 : 0) | (($o['rightToLeft'] ?? false) ? 0x10 : 0) | ($bpp === 32 ? 8 : 0);
    $pack = static function (array $p, int $bits): string {
        [$r, $g, $b, $a] = $p;
        if ($bits === 32) {
            return chr($b) . chr($g) . chr($r) . chr($a);
        }
        if ($bits === 24) {
            return chr($b) . chr($g) . chr($r);
        }
        $v = ((int)round($r * 31 / 255) << 10) | ((int)round($g * 31 / 255) << 5) | (int)round($b * 31 / 255);
        if ($bits === 16 && $a >= 128) {
            $v |= 0x8000;
        }

        return chr($v & 255) . chr($v >> 8);
    };
    $encodePixel = static function (array $p) use ($type, $bpp, $pack, $palette): string {
        if ($type === 1 || $type === 9) {
            foreach ($palette as $i => $c) {
                if ($c === $p) {
                    return chr($i);
                }
            }
            throw new RuntimeException('colour not in palette');
        }
        if ($type === 3 || $type === 11) {
            return chr($p[0]);
        }

        return $pack($p, $bpp);
    };
    // the order the pixels are stored in
    $ordered = [];
    $rowOrder = ($o['topDown'] ?? false) ? range(0, $h - 1) : range($h - 1, 0, -1);
    foreach ($rowOrder as $r) {
        $row = $rows[$r];
        if ($o['rightToLeft'] ?? false) {
            $row = array_reverse($row);
        }
        foreach ($row as $p) {
            $ordered[] = $p;
        }
    }
    $body = '';
    if (!$rle) {
        foreach ($ordered as $p) {
            $body .= $encodePixel($p);
        }
    } else {
        $i = 0;
        $n = count($ordered);
        while ($i < $n) {
            $run = 1;
            while ($i + $run < $n && $run < 128 && $ordered[$i + $run] === $ordered[$i]) {
                $run++;
            }
            if ($run > 1) {
                $body .= chr(0x80 | ($run - 1)) . $encodePixel($ordered[$i]);
                $i += $run;
                continue;
            }
            $raw = [$ordered[$i]];
            $j = $i + 1;
            while ($j < $n && count($raw) < 128 && !($j + 1 < $n && $ordered[$j] === $ordered[$j + 1])) {
                $raw[] = $ordered[$j++];
            }
            $body .= chr(count($raw) - 1);
            foreach ($raw as $p) {
                $body .= $encodePixel($p);
            }
            $i = $j;
        }
    }
    $map = '';
    foreach ($palette as $c) {
        $map .= $pack($c, $mapBits);
    }
    $header = chr(0) . chr($palette ? 1 : 0) . chr($type) . pack('v', $o['mapStart'] ?? 0) . pack('v', count($palette))
        . chr($palette ? $mapBits : 0) . pack('v', 0) . pack('v', 0) . pack('v', $w) . pack('v', $h) . chr($bpp) . chr($desc);

    return $header . $map . $body;
};

/** a 6x4 test picture: every pixel has its own colour so a wrong origin or order is noticed */
$grid = [];
for ($y = 0; $y < 4; $y++) {
    for ($x = 0; $x < 6; $x++) {
        $grid[$y][$x] = [40 * $x + 10, 60 * $y + 15, ($x * 7 + $y * 11) % 3 * 120, 255];
    }
}
$close = static function (array $a, array $b, int $tol): bool {
    return abs($a[0] - $b[0]) <= $tol && abs($a[1] - $b[1]) <= $tol && abs($a[2] - $b[2]) <= $tol;
};
$compare = static function (string $raw, array $expected, int $tol, bool $alpha = false) use ($service, $close): bool {
    $im = $service->decodeTga($raw, $alpha);
    if ($im === null || imagesx($im) !== count($expected[0]) || imagesy($im) !== count($expected)) {
        return false;
    }
    foreach ($expected as $y => $row) {
        foreach ($row as $x => $want) {
            $c = imagecolorat($im, $x, $y);
            $got = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
            if (!$close($got, $want, $tol)) {
                return false;
            }
            if ($alpha) {
                $a = 255 - (int)round(((($c >> 24) & 127) * 255) / 127);
                if (abs($a - $want[3]) > 3) {
                    return false;
                }
            }
        }
    }

    return true;
};

echo "True colour\n";
foreach ([[2, 24], [10, 24], [2, 32], [10, 32]] as [$type, $bpp]) {
    foreach ([[false, false], [true, false], [false, true], [true, true]] as [$top, $rtl]) {
        $check(sprintf('type %d, %d bit, %s, %s', $type, $bpp, $top ? 'top-down' : 'bottom-up', $rtl ? 'right-to-left' : 'left-to-right'),
            $compare($encode($grid, ['type' => $type, 'bpp' => $bpp, 'topDown' => $top, 'rightToLeft' => $rtl]), $grid, 0));
    }
}
foreach ([[2, 16], [10, 16]] as [$type, $bpp]) {
    $check(sprintf('type %d, %d bit (5-5-5, a little rounding)', $type, $bpp), $compare($encode($grid, ['type' => $type, 'bpp' => $bpp]), $grid, 5));
}
$check('type 2, 15 bit', $compare($encode($grid, ['type' => 2, 'bpp' => 15]), $grid, 5));

echo "Grey scale and colour mapped\n";
$greyRows = [];
foreach ($grid as $y => $row) {
    foreach ($row as $x => $p) {
        $v = ($x * 40 + $y * 20) % 256;
        $greyRows[$y][$x] = [$v, $v, $v, 255];
    }
}
$check('grey scale raw', $compare($encode($greyRows, ['type' => 3, 'bpp' => 8]), $greyRows, 0));
$check('grey scale run-length', $compare($encode($greyRows, ['type' => 11, 'bpp' => 8]), $greyRows, 0));
$palette = [];
$mapped = [];
foreach ($grid as $y => $row) {
    foreach ($row as $x => $p) {
        $palette[$p[0] . ',' . $p[1] . ',' . $p[2]] = [$p[0], $p[1], $p[2], 255];
        $mapped[$y][$x] = [$p[0], $p[1], $p[2], 255];
    }
}
$palette = array_values($palette);
foreach ([1, 9] as $type) {
    $check(sprintf('colour mapped, type %d, 24 bit palette starting at index 5', $type),
        $compare($encode($mapped, ['type' => $type, 'bpp' => 8, 'palette' => $palette, 'mapStart' => 0]), $mapped, 0));
}
$flat = array_fill(0, 4, array_fill(0, 6, [200, 100, 50, 255]));
$check('colour mapped with a single colour (run-length)', $compare($encode($flat, ['type' => 9, 'bpp' => 8, 'palette' => [[200, 100, 50, 255]]]), $flat, 0));

echo "Alpha channel\n";
$alphaRows = $grid;
$alphaRows[0][0][3] = 0;
$alphaRows[1][2][3] = 128;
$check('32 bit alpha is kept', $compare($encode($alphaRows, ['type' => 2, 'bpp' => 32]), $alphaRows, 0, true));
$im = $service->decodeTga($encode($alphaRows, ['type' => 2, 'bpp' => 32]), false);
$check('alpha dropped when not wanted (opaque)', $im !== null && ((imagecolorat($im, 0, 0) >> 24) & 127) === 0);

echo "Broken files\n";
$good = $encode($grid, ['type' => 2, 'bpp' => 24]);
$check('truncated raw file is refused', $service->decodeTga(substr($good, 0, strlen($good) - 10)) === null);
$goodRle = $encode($grid, ['type' => 10, 'bpp' => 24]);
$check('truncated run-length file is refused', $service->decodeTga(substr($goodRle, 0, strlen($goodRle) - 10)) === null);
$check('too short file is refused', $service->decodeTga('TRUEVISION') === null);
$check('unknown type is refused', $service->decodeTga(substr_replace($good, chr(7), 2, 1)) === null);
$check('colour mapped without palette is refused', $service->decodeTga(substr_replace($good, chr(1), 2, 1)) === null);
$check('a PNG is not a TGA (decode() sends it to GD)', $service->decode($good) !== null);

echo "Size bombs\n";
$bombTga = substr($good, 0, 12) . pack('v', 65535) . pack('v', 65535) . substr($good, 16);
$mem = memory_get_usage();
$t = microtime(true);
$check('TGA declaring 65535 x 65535 is refused', $service->decodeTga($bombTga) === null);
$check('... at once and with no memory used', microtime(true) - $t < 0.5 && memory_get_usage() - $mem < 4 * 1048576);
// a valid PNG signature and IHDR that declares 40000 x 40000
$ihdr = pack('N', 40000) . pack('N', 40000) . "\x08\x02\x00\x00\x00";
$png = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr)) . pack('N', 0) . 'IEND' . pack('N', crc32('IEND'));
$mem = memory_get_usage();
$check('PNG declaring 40000 x 40000 is refused before GD reserves memory', $service->decode($png) === null && memory_get_usage() - $mem < 4 * 1048576);
$check('mapPlate and weaponPlate refuse it too', $service->mapPlate($png) === null && $service->weaponPlate($png) === null);
$ok = imagecreatetruecolor(300, 200);
ob_start();
imagepng($ok);
$smallPng = (string)ob_get_clean();
$check('a normal PNG still decodes', $service->decode($smallPng) !== null);

// a .pk3 whose levelshot unpacks to 64 MB (it compresses to a few KB)
$dir = $base . DIRECTORY_SEPARATOR . 'q3ut4';
mkdir($dir);
$zip = new ZipArchive();
$zip->open($dir . DIRECTORY_SEPARATOR . 'zz_bomb.pk3', ZipArchive::CREATE);
$zip->addFromString('levelshots/ut4_bomb.jpg', str_repeat("\0", 64 * 1048576));
$zip->addFromString('levelshots/ut4_ok.tga', $encode($grid, ['type' => 2, 'bpp' => 24]));
$zip->close();
$before = memory_get_peak_usage();
$found = $service->levelshots([$dir]);
$check('the archive is listed', isset($found['ut4_bomb']) && isset($found['ut4_ok']));
$data = $service->read($found['ut4_bomb'][0], $found['ut4_bomb'][1]);
$check('a 64 MB entry is not unpacked', $data === null);
$check('... and the memory stayed low', memory_get_peak_usage() - $before < 32 * 1048576);
$check('a normal entry of the same archive is read', $service->read($found['ut4_ok'][0], $found['ut4_ok'][1]) !== null);

echo "TGA files copied into the picture folders\n";
$maps = $web . '/img/games/iourt43/maps/';
$weapons = $web . '/img/games/iourt43/weapons/';
mkdir($maps, 0777, true);
mkdir($weapons, 0777, true);
$map = static function (int $w, int $h) {
    $rows = [];
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $rows[$y][$x] = [($x * 255 / $w) | 0, ($y * 255 / $h) | 0, 90, 255];
        }
    }

    return $rows;
};
file_put_contents($maps . 'ut4_turnpike.tga', $encode($map(256, 256), ['type' => 2, 'bpp' => 24]));
file_put_contents($maps . 'UT4_Abbey.TGA', $encode($map(320, 200), ['type' => 10, 'bpp' => 32]));
file_put_contents($weapons . '42.tga', $encode($map(64, 32), ['type' => 2, 'bpp' => 32]));
file_put_contents($maps . 'broken.tga', 'this is not a picture');
file_put_contents($maps . '.hidden.tga', $good);
$result = $service->convertLoose('iourt43');
sort($result['converted']);
$check('three pictures converted', $result['converted'] === ['maps/UT4_Abbey.TGA', 'maps/ut4_turnpike.tga', 'weapons/42.tga']);
$check('map plate is 240x150', @getimagesize($maps . 'ut4_turnpike.png')[0] === 240 && @getimagesize($maps . 'ut4_turnpike.png')[1] === 150);
$check('upper case file name gives a lower case map name', is_file($maps . 'ut4_abbey.png'));
$weaponSize = @getimagesize($weapons . '42.png');
$check('weapon icon fits 96x48', $weaponSize !== false && $weaponSize[0] <= 96 && $weaponSize[1] <= 48);
$check('the .tga files are left in place', is_file($maps . 'ut4_turnpike.tga') && is_file($weapons . '42.tga'));
$check('a file that is no picture is reported, no png made', count($result['errors']) === 2 && !is_file($maps . 'broken.png'));
$check('a name that starts with a dot is refused', !is_file($maps . '.hidden.png') && str_contains(implode(' ', $result['errors']), '.hidden.tga'));
$again = $service->convertLoose('iourt43');
$check('a second run converts nothing new', $again['converted'] === [] && $again['kept'] === 3);
touch($maps . 'ut4_turnpike.tga', time() + 10);
$third = $service->convertLoose('iourt43');
$check('a newer .tga is converted again', $third['converted'] === ['maps/ut4_turnpike.tga']);
$forced = $service->convertLoose('iourt43', true);
$check('force converts all again', count($forced['converted']) === 3);

echo "Converted on demand (the page asks for the picture)\n";
file_put_contents($maps . 'ut4_algiers.tga', $encode($map(128, 128), ['type' => 2, 'bpp' => 24]));
$check('adoptFile makes the .png', $service->adoptFile($maps, 'ut4_algiers', 'maps') && is_file($maps . 'ut4_algiers.png'));
file_put_contents($maps . 'ut4_bad.tga', 'garbage');
$check('a bad .tga gives false and leaves a marker', !$service->adoptFile($maps, 'ut4_bad', 'maps') && is_file($maps . 'ut4_bad.tga.failed'));
$check('names with a path are refused', !$service->adoptFile($maps, '../x', 'maps') && !$service->adoptFile($maps, 'a/b', 'maps'));
file_put_contents($maps . 'Ut4_MixedCase.Tga', $encode($map(128, 128), ['type' => 2, 'bpp' => 24]));
$check('a .tga whose name differs in case is found for the lower case name', $service->adoptFile($maps, 'ut4_mixedcase', 'maps') && is_file($maps . 'ut4_mixedcase.png'));
$check('no .tga, no picture', !$service->adoptFile($maps, 'ut4_nothing', 'maps'));

// clean up
$remove = static function (string $path) use (&$remove): void {
    foreach (scandir($path) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        is_dir($path . DIRECTORY_SEPARATOR . $name) ? $remove($path . DIRECTORY_SEPARATOR . $name) : @unlink($path . DIRECTORY_SEPARATOR . $name);
    }
    @rmdir($path);
};
$remove($base);

echo PHP_EOL . ($failures === 0 ? 'All checks passed.' : $failures . ' check(s) FAILED.') . PHP_EOL;
exit($failures === 0 ? 0 : 1);
