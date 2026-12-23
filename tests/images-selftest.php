<?php
declare(strict_types=1);

/**
 * Self test of the picture extraction (src/Service/GameImageService.php). Needs php-gd and php-zip, no database.
 *
 *   php tests/images-selftest.php
 *
 * It builds small made-up game archives in a temporary folder (levelshots as JPG and as TGA, weapon icons as TGA and
 * PNG, a later archive that overrides a map, a broken archive), extracts them into a temporary web root and checks the
 * result. Nothing of your installation is touched.
 */

use App\Service\GameImageService;

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/config/paths.php';
require CAKE . 'functions.php';

// the service uses __() for messages: give the translator an in-memory cache
Cake\Cache\Cache::setConfig('_cake_translations_', ['className' => 'Array']);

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

$base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xlr-images-test-' . getmypid();
$game = $base . DIRECTORY_SEPARATOR . 'q3ut4';
$web = $base . DIRECTORY_SEPARATOR . 'webroot';
mkdir($game, 0777, true);
mkdir($web . DIRECTORY_SEPARATOR . 'img', 0777, true);

/** @return \GdImage a picture: colored background, white frame, red dot */
$picture = static function (int $w, int $h, array $rgb) {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb));
    imagerectangle($im, 5, 5, $w - 6, $h - 6, imagecolorallocate($im, 255, 255, 255));
    imagefilledellipse($im, intdiv($w, 2), intdiv($h, 2), 30, 30, imagecolorallocate($im, 255, 0, 0));

    return $im;
};
$jpeg = static function ($im): string {
    ob_start();
    imagejpeg($im, null, 95);

    return (string)ob_get_clean();
};
/** TGA writer: 24 or 32 bit, optionally run-length encoded, origin bottom-left or top-left */
$tga = static function ($im, int $bpp, bool $rle, bool $topDown) {
    $w = imagesx($im);
    $h = imagesy($im);
    $px = [];
    for ($row = 0; $row < $h; $row++) {
        $y = $topDown ? $row : $h - 1 - $row;
        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($im, $x, $y);
            $px[] = chr($c & 255) . chr(($c >> 8) & 255) . chr(($c >> 16) & 255) . ($bpp === 32 ? chr(255) : '');
        }
    }
    $desc = ($bpp === 32 ? 8 : 0) | ($topDown ? 0x20 : 0);
    $head = pack('CCCvvCvvvvCC', 0, 0, $rle ? 10 : 2, 0, 0, 0, 0, 0, $w, $h, $bpp, $desc);
    if (!$rle) {
        return $head . implode('', $px);
    }
    $out = '';
    for ($i = 0, $n = count($px); $i < $n;) {
        $j = $i;
        while ($j + 1 < $n && $px[$j + 1] === $px[$i] && $j - $i < 127) {
            $j++;
        }
        if ($j > $i) {
            $out .= chr(0x80 | ($j - $i)) . $px[$i];
            $i = $j + 1;
            continue;
        }
        $k = $i;
        while ($k + 1 < $n && $px[$k + 1] !== $px[$k] && $k - $i < 127) {
            $k++;
        }
        $out .= chr($k - $i) . implode('', array_slice($px, $i, $k - $i + 1));
        $i = $k + 1;
    }

    return $head . $out;
};
$icon = static function (array $rgb) {
    $im = imagecreatetruecolor(256, 128);
    imagefill($im, 0, 0, imagecolorallocate($im, 0, 0, 0));
    imagefilledrectangle($im, 30, 40, 220, 80, imagecolorallocate($im, ...$rgb));

    return $im;
};
$zip = static function (string $file, array $entries): void {
    $z = new ZipArchive();
    $z->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($entries as $name => $data) {
        $z->addFromString($name, $data);
    }
    $z->close();
};

$zip($game . '/zpak000.pk3', [
    'levelshots/ut4_abbey.jpg' => $jpeg($picture(512, 256, [0, 80, 160])),
    'levelshots/ut4_turnpike.tga' => $tga($picture(256, 256, [160, 80, 0]), 24, false, false),
    'levelshots/ut4_dressing_room.tga' => $tga($picture(300, 200, [0, 160, 80]), 32, true, true),
    'levelshots/ut4_abbey_cc.jpg' => $jpeg($picture(64, 64, [1, 1, 1])),
    'gfx/icons/deagle.tga' => $tga($icon([200, 200, 50]), 24, true, false),
    'models/weapons/deagle/deagle_skin.tga' => $tga($icon([9, 9, 9]), 24, false, false),
]);
$zip($game . '/zpak001.pk3', ['levelshots/ut4_abbey.jpg' => $jpeg($picture(512, 256, [90, 0, 160]))]);
file_put_contents($game . '/broken.pk3', 'this is not a zip file');

$service = new GameImageService($web, $base . '/settings.json');
$maps = $web . '/img/games/iourt43/maps/';
$weapons = $web . '/img/games/iourt43/weapons/';

echo "Extraction" . PHP_EOL;
$list = $service->levelshots([$game]);
$check('finds 3 map pictures (the _cc one is ignored)', array_keys($list) === ['ut4_abbey', 'ut4_dressing_room', 'ut4_turnpike']);
$check('the later archive wins for ut4_abbey', basename((string)$list['ut4_abbey'][0]) === 'zpak001.pk3');

$result = $service->extract('iourt43', ['dirs' => [$game]]);
$check('no errors', $result['errors'] === []);
$check('writes 3 maps and 1 weapon', count($result['written']) === 4);
$check('reports the broken archive', str_contains(implode(' ', $result['log']), 'broken.pk3'));
foreach (['ut4_abbey', 'ut4_dressing_room', 'ut4_turnpike'] as $name) {
    $size = @getimagesize($maps . $name . '.png');
    $check("map $name is 240x150 PNG", $size !== false && $size[0] === 240 && $size[1] === 150 && $size[2] === IMAGETYPE_PNG);
}
$abbey = imagecreatefrompng($maps . 'ut4_abbey.png');
$rgb = imagecolorat($abbey, 30, 30);
$check('ut4_abbey comes from the later archive (purple)', abs((($rgb >> 16) & 255) - 90) < 12 && abs(($rgb & 255) - 160) < 12);
$room = imagecreatefrompng($maps . 'ut4_dressing_room.png');
$rgb = imagecolorat($room, 30, 30);
$check('top-down RLE 32 bit TGA decoded with the right colors', abs((($rgb >> 8) & 255) - 160) < 12 && (($rgb >> 24) & 127) === 0);
$turnpike = imagecreatefrompng($maps . 'ut4_turnpike.png');
$rgb = imagecolorat($turnpike, 30, 30);
$check('bottom-up 24 bit TGA decoded with the right colors', abs((($rgb >> 16) & 255) - 160) < 12 && abs((($rgb >> 8) & 255) - 80) < 12);

$size = @getimagesize($weapons . '15.png');
$check('weapon 15 (Desert Eagle) is 96x48', $size !== false && $size[0] === 96 && $size[1] === 48);
$icon15 = imagecreatefrompng($weapons . '15.png');
$check('black background is transparent', ((imagecolorat($icon15, 1, 1) >> 24) & 127) === 127);
$centre = imagecolorat($icon15, 48, 24);
$check('the icon itself is opaque and yellow', ((($centre >> 24) & 127) === 0) && ((($centre >> 16) & 255) > 180));
$check('the skin texture is not taken for an icon', !isset($service->weaponIcons([$game], [15 => ['deagle']])['15']) || str_contains($service->weaponIcons([$game], [15 => ['deagle']])['15'][1], 'icons/deagle'));

echo "Keeping and replacing" . PHP_EOL;
$again = $service->extract('iourt43', ['dirs' => [$game]]);
$check('a second run writes nothing', $again['written'] === [] && $again['kept'] === 4);
// a tiny generated placeholder (marked like the tools of the package do) is replaced
$placeholder = imagecreatetruecolor(240, 150);
ob_start();
imagepng($placeholder);
$png = (string)ob_get_clean();
$text = "urt43\0placeholder";
$png = substr($png, 0, 33) . pack('N', strlen($text)) . 'tEXt' . $text . pack('N', crc32('tEXt' . $text)) . substr($png, 33);
file_put_contents($maps . 'ut4_turnpike.png', $png);
$check('a marked placeholder is recognised', $service->isPlaceholder($maps . 'ut4_turnpike.png', 'maps'));
$third = $service->extract('iourt43', ['dirs' => [$game]]);
$check('and replaced by the real picture', $third['written'] === ['map ut4_turnpike']);
file_put_contents($maps . 'ut4_abbey.png', 'MY OWN PICTURE');
$fourth = $service->extract('iourt43', ['dirs' => [$game]]);
$check('a picture of your own is never overwritten', !in_array('map ut4_abbey', $fourth['written'], true) && file_get_contents($maps . 'ut4_abbey.png') === 'MY OWN PICTURE');
$forced = $service->extract('iourt43', ['dirs' => [$game], 'force' => true, 'weapons' => false]);
$check('--force replaces it', in_array('map ut4_abbey', $forced['written'], true));
$dry = $service->extract('iourt43', ['dirs' => [$game], 'force' => true, 'dry_run' => true]);
$check('dry run reports but changes nothing', count($dry['written']) === 4 && filemtime($maps . 'ut4_abbey.png') >= time() - 5);

echo "One picture by hand" . PHP_EOL;
ob_start();
imagejpeg($picture(400, 100, [10, 120, 10]));
$error = $service->setPicture('iourt43', 'maps', 'ut4_custom', (string)ob_get_clean());
$check('setPicture writes a 240x150 map plate', $error === null && @getimagesize($maps . 'ut4_custom.png')[0] === 240);
$check('setPicture refuses a bad name', $service->setPicture('iourt43', 'maps', '../evil', 'x') !== null);
$check('setPicture refuses a file that is no picture', $service->setPicture('iourt43', 'weapons', '15', 'not a picture') !== null);

echo "Game folders" . PHP_EOL;
$check('a readable game folder with .pk3 files has no problem', $service->dirProblems([$game]) === []);
$check('a missing folder is reported', isset($service->dirProblems([$base . '/nope'])[$base . '/nope']));

echo "Settings" . PHP_EOL;
$check('rejects a FastDL address that is not http(s)', $service->saveSettings(['fastdl' => 'ftp://x']) !== null);
$check('saves and reads the settings', $service->saveSettings(['game_dirs' => "/a\n/b", 'fastdl' => 'https://x.example/q3ut4', 'auto' => '1']) === null
    && $service->settings() === ['game_dirs' => ['/a', '/b'], 'fastdl' => 'https://x.example/q3ut4', 'auto' => true]);

// clean up
$remove = static function (string $dir) use (&$remove): void {
    foreach (scandir($dir) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $name;
        is_dir($path) ? $remove($path) : unlink($path);
    }
    rmdir($dir);
};
$remove($base);

echo PHP_EOL . ($failures === 0 ? 'All checks passed.' : $failures . ' check(s) FAILED.') . PHP_EOL;
exit($failures === 0 ? 0 : 1);
