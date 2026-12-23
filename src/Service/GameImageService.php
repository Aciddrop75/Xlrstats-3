<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Locator\LocatorAwareTrait;
use GdImage;
use Throwable;
use ZipArchive;

/**
 * Takes the weapon icons and map pictures out of YOUR OWN game installation and the map files (.pk3) of your servers
 * and stores them in webroot/img/games/<game>/ as small PNG files.
 *
 *  - Map pictures: the "levelshots/<map>.jpg|tga|png" file inside the map's .pk3 (a .pk3 is a zip file).
 *  - Weapon icons: the picture of every weapon is looked up in all .pk3 files by the key words of the game profile
 *    (config/games/<game>.php, section 'extract') and ranked by how likely the path is an icon.
 *  - Sources: folders with .pk3 files (the game folder "q3ut4", a downloads folder, ...) and optionally the FastDL
 *    web address of a game server: the map files of the maps your servers played that no local folder has are fetched
 *    from there, the picture is taken out and the download is deleted again.
 *
 * The game's artwork belongs to its makers and is not shipped with XLRstats; this class only converts pictures of a
 * game installation the administrator has, for the stats site of that administrator (see WEAPON_IMAGES.md).
 *
 * Requires the PHP extensions gd and zip (curl is used for FastDL when present). Works on Windows and Linux.
 */
class GameImageService
{
    use LocatorAwareTrait;

    public const MAP_SIZE = [240, 150];
    public const WEAPON_SIZE = [96, 48];

    /** @var list<string> Words in a path that make a picture more likely to be a weapon icon. */
    private const GOOD = ['icon', 'hud', 'gfx', 'inv', 'select', 'weapon'];

    /** @var list<string> Words in a path that make a picture less likely to be a weapon icon. */
    private const BAD = [
        'skin', 'bump', 'normal', 'spec', '_n.', '_s.', 'shader', 'map', 'flash', 'mark', 'shell', 'decal',
        'bullet', 'muzzle', 'sound', 'viewmodel',
    ];

    private const SHOT = '#^levelshots/([^/]+)\.(jpg|jpeg|tga|png)$#i';
    private const SAFE_NAME = '/^[a-z0-9_][a-z0-9_.\-]*$/';
    private const PICTURE = '/\.(tga|jpe?g|png)$/i';
    /** TGA files are decoded pixel by pixel in PHP: 2048x1024 at most */
    private const MAX_PIXELS = 2097152;
    /** PNG/JPEG/GIF: the size the file declares is checked before GD allocates memory for it */
    private const MAX_DECODE_PIXELS = 12000000;
    /** One picture inside a .pk3 (the unpacked size is read from the archive before it is unpacked) */
    private const MAX_ENTRY = 16777216;
    /** A picture file that was copied into the picture folders by hand */
    private const MAX_LOOSE = 12582912;
    private const MAX_DOWNLOAD = 157286400; // 150 MB: larger map files are skipped

    private string $webRoot;

    private string $settingsFile;

    private string $stateFile;

    /** @var array<string, list<array{0: string|null, 1: string}>> Picture index per folder set (see pictureIndex()) */
    private array $indexCache = [];

    /** @var array<string, true> Archives that could not be opened (not a zip file) */
    private array $unreadable = [];

    /**
     * @param string|null $webRoot Web root folder (default WWW_ROOT)
     * @param string|null $settingsFile Settings file (default config/image_sources.json)
     */
    public function __construct(?string $webRoot = null, ?string $settingsFile = null)
    {
        $this->webRoot = rtrim($webRoot ?? WWW_ROOT, '/\\') . DIRECTORY_SEPARATOR;
        $this->settingsFile = $settingsFile ?? CONFIG . 'image_sources.json';
        $this->stateFile = TMP . 'images_state.json';
    }

    // ------------------------------------------------------------------------------------------------------------
    // Requirements and settings
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Problems that stop the extraction (missing PHP extensions).
     *
     * @return list<string>
     */
    public function requirementProblems(): array
    {
        $problems = [];
        foreach (['gd' => 'GD (php-gd)', 'zip' => 'Zip (php-zip)'] as $extension => $label) {
            if (!extension_loaded($extension)) {
                $problems[] = __('The PHP extension {0} is not installed.', $label);
            }
        }

        return $problems;
    }

    /**
     * @return array{game_dirs: list<string>, fastdl: string, auto: bool}
     */
    public function settings(): array
    {
        $data = [];
        if (is_file($this->settingsFile)) {
            $decoded = json_decode((string)file_get_contents($this->settingsFile), true);
            $data = is_array($decoded) ? $decoded : [];
        }
        $dirs = [];
        foreach ((array)($data['game_dirs'] ?? []) as $dir) {
            if (is_string($dir) && trim($dir) !== '') {
                $dirs[] = trim($dir);
            }
        }

        return [
            'game_dirs' => $dirs,
            'fastdl' => is_string($data['fastdl'] ?? null) ? $data['fastdl'] : '',
            'auto' => !empty($data['auto']),
        ];
    }

    /**
     * Save the settings. Returns an error message, or null on success.
     *
     * @param array<string, mixed> $input game_dirs (list or text with one folder per line), fastdl, auto
     * @return string|null
     */
    public function saveSettings(array $input): ?string
    {
        $dirs = $input['game_dirs'] ?? [];
        if (is_string($dirs)) {
            $dirs = preg_split('/\R/', $dirs) ?: [];
        }
        $clean = [];
        foreach ((array)$dirs as $dir) {
            $dir = trim((string)$dir);
            if ($dir !== '' && !str_contains($dir, "\0")) {
                $clean[] = $dir;
            }
        }
        $fastdl = trim((string)($input['fastdl'] ?? ''));
        if ($fastdl !== '' && !preg_match('#^https?://[^\s]+$#i', $fastdl)) {
            return __('The FastDL address must start with http:// or https://');
        }
        $json = json_encode([
            'game_dirs' => array_values(array_unique($clean)),
            'fastdl' => $fastdl,
            'auto' => !empty($input['auto']),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (@file_put_contents($this->settingsFile, $json . "\n") === false) {
            return __('Cannot write {0}. Make the file (or its folder) writable for the web server user.', $this->settingsFile);
        }

        return null;
    }

    // ------------------------------------------------------------------------------------------------------------
    // Game profile
    // ------------------------------------------------------------------------------------------------------------

    /**
     * The profile (config/games/<game>.php) of a game, or an empty array.
     *
     * @param string $game Game name as stored with the server (e.g. iourt43)
     * @return array<string, mixed>
     */
    public function profile(string $game): array
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $game) || !is_file(CONFIG . 'games' . DIRECTORY_SEPARATOR . $game . '.php')) {
            return [];
        }
        $profile = (static function (string $file): mixed {
            return require $file;
        })(CONFIG . 'games' . DIRECTORY_SEPARATOR . $game . '.php');

        if (!is_array($profile)) {
            return [];
        }
        foreach (ServerContext::localGameOverrides($game) as $key => $value) {
            $profile[$key] = is_array($profile[$key] ?? null) && is_array($value) ? array_replace($profile[$key], $value) : $value;
        }

        return $profile;
    }

    /**
     * Games that have a profile with an 'extract' section.
     *
     * @return list<string>
     */
    public function supportedGames(): array
    {
        $games = [];
        foreach (glob(CONFIG . 'games' . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
            $game = basename($file, '.php');
            if ($game !== 'default' && !empty($this->profile($game)['extract'])) {
                $games[] = $game;
            }
        }
        sort($games);

        return $games;
    }

    /**
     * Local folder of a profile image section ('maps' or 'weapons'), null when the images are remote.
     *
     * @param array<string, mixed> $profile Game profile
     * @param string $section maps|weapons
     * @return string|null Folder with trailing separator
     */
    public function imageFolder(array $profile, string $section): ?string
    {
        $path = (string)($profile[$section]['image_path'] ?? '');
        if ($path === '' || preg_match('#^(https?:)?//#i', $path) || str_contains($path, '..')) {
            return null;
        }

        return $this->webRoot . 'img' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, trim($path, '/')) . DIRECTORY_SEPARATOR;
    }

    // ------------------------------------------------------------------------------------------------------------
    // Maps of the servers
    // ------------------------------------------------------------------------------------------------------------

    /**
     * The map names the servers played, per game: the rows of the map statistics table in the B3 databases.
     * Needs the global options to be loaded (Options->load()).
     *
     * @return array{maps: array<string, list<string>>, errors: list<string>}
     */
    public function serverMapNames(): array
    {
        $maps = [];
        $errors = [];
        $servers = $this->fetchTable('Servers')->find()->disableHydration()->orderBy(['Servers.id' => 'ASC'])->all();
        foreach ($servers as $server) {
            $game = (string)$server['gamename'];
            if ($game === '' || $game === 'default') {
                continue;
            }
            $table = (string)Configure::read('options.table_mapstats', 'xlr_mapstats');
            $own = $this->fetchTable('ServerOptions')->getServerOptions((int)$server['id']);
            if (!empty($own['table_mapstats'])) {
                $table = (string)$own['table_mapstats'];
            }
            if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                $table = 'xlr_mapstats';
            }
            $alias = 'images_b3';
            try {
                if (in_array($alias, ConnectionManager::configured(), true)) {
                    ConnectionManager::drop($alias);
                }
                ConnectionManager::setConfig($alias, ServerContext::b3ConnectionConfig($server));
                $rows = ConnectionManager::get($alias)->execute('SELECT DISTINCT `name` FROM `' . $table . '`')->fetchAll('assoc');
                foreach ($rows as $row) {
                    $name = strtolower(trim((string)$row['name']));
                    if (preg_match(self::SAFE_NAME, $name)) {
                        $maps[$game][$name] = $name;
                    }
                }
            } catch (Throwable $e) {
                $errors[] = __('Server {0}: cannot read the maps ({1}).', $server['id'], $e->getMessage());
            }
        }
        foreach ($maps as $game => $names) {
            $list = array_values($names);
            sort($list);
            $maps[$game] = $list;
        }

        return ['maps' => $maps, 'errors' => $errors];
    }

    // ------------------------------------------------------------------------------------------------------------
    // Reading the game files
    // ------------------------------------------------------------------------------------------------------------

    /**
     * All .pk3 files of the folders, in the order the game loads them (by file name, later files win).
     *
     * @param list<string> $dirs Folders
     * @return list<string>
     */
    public function archives(array $dirs): array
    {
        $files = [];
        foreach ($dirs as $dir) {
            $dir = rtrim($dir, '/\\');
            foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $name) {
                if (strtolower(substr($name, -4)) === '.pk3' && is_file($dir . DIRECTORY_SEPARATOR . $name)) {
                    $files[] = $dir . DIRECTORY_SEPARATOR . $name;
                }
            }
        }
        usort($files, static fn (string $a, string $b): int => strcasecmp(basename($a), basename($b)));

        return $files;
    }

    /**
     * Folders from the list that do not exist or contain no .pk3 file, with the reason.
     *
     * @param list<string> $dirs Folders
     * @return array<string, string>
     */
    public function dirProblems(array $dirs): array
    {
        $problems = [];
        foreach ($dirs as $dir) {
            if (!$this->canOpen($dir)) {
                $problems[$dir] = $this->accessProblem($dir);
            } elseif (!$this->archives([$dir])) {
                $problems[$dir] = __('No .pk3 files in this folder. Use the "q3ut4" folder of the game.');
            }
        }

        return $problems;
    }

    /**
     * Whether this process can list the folder. On Windows, PHP's is_executable() is false for every folder (it
     * only knows .exe, .bat and similar files), so there the test is whether the folder can be listed.
     *
     * @param string $dir Folder
     * @return bool
     */
    private function canOpen(string $dir): bool
    {
        if (!is_dir($dir) || !is_readable($dir)) {
            return false;
        }
        if (DIRECTORY_SEPARATOR === '/') {
            return is_executable($dir);
        }

        return @scandir($dir) !== false;
    }

    /**
     * Why a game folder cannot be used: it does not exist, or the web server user may not enter it (typical for a
     * folder inside a home folder such as /home/urt). The second case names the command that fixes it.
     *
     * @param string $dir Folder
     * @return string
     */
    private function accessProblem(string $dir): string
    {
        $generic = __('Folder not found (or not readable for the web server user).');
        if (DIRECTORY_SEPARATOR !== '/' || !str_starts_with($dir, '/')) {
            return $generic;
        }
        // the deepest folder in the path that this process can see
        $visible = rtrim($dir, '/');
        while ($visible !== '' && $visible !== '/' && !is_dir($visible)) {
            $visible = dirname($visible);
        }
        $visible = $visible === '' ? '/' : $visible;
        $user = function_exists('posix_getpwuid') && function_exists('posix_geteuid')
            ? (posix_getpwuid(posix_geteuid())['name'] ?? '')
            : get_current_user();
        $blocked = null;
        if ($visible === rtrim($dir, '/')) {
            $blocked = $visible; // the folder itself is there but cannot be opened
        } elseif (!is_executable($visible)) {
            $blocked = $visible; // the way down is closed at this folder
        }
        if ($blocked === null) {
            return __('The folder {0} does not exist on this server (the last folder that exists is {1}). Check the spelling.', $dir, $visible);
        }
        $command = 'sudo bash ' . ROOT . '/bin/grant-web-access.sh ' . escapeshellarg($dir) . ($user !== '' ? ' ' . $user : '');

        return __('The web server user{0} is not allowed to open {1} (or the folder does not exist). If it exists, run this on the server as an administrator and reload: {2}', $user !== '' ? ' "' . $user . '"' : '', $blocked, $command);
    }

    /**
     * Every picture inside the .pk3 files of the folders: list of [archive, entry].
     *
     * @param list<string> $dirs Folders
     * @return list<array{0: string|null, 1: string}>
     */
    private function pictureIndex(array $dirs): array
    {
        $key = implode('|', $dirs);
        if (isset($this->indexCache[$key])) {
            return $this->indexCache[$key];
        }
        $index = [];
        foreach ($this->archives($dirs) as $archive) {
            $zip = new ZipArchive();
            if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
                $this->unreadable[basename($archive)] = true;
                continue;
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if (preg_match(self::PICTURE, $name)) {
                    $index[] = [$archive, str_replace('\\', '/', $name)];
                }
            }
            $zip->close();
        }

        return $this->indexCache[$key] = $index;
    }

    /**
     * Map name => [archive, entry] of every levelshot in the folders (later archives win, like in the game).
     * Loose "levelshots" folders inside a game folder are used too.
     *
     * @param list<string> $dirs Folders
     * @return array<string, array{0: string|null, 1: string}>
     */
    public function levelshots(array $dirs): array
    {
        $found = [];
        foreach ($this->pictureIndex($dirs) as [$archive, $entry]) {
            if ($this->isLevelshot($entry, $name)) {
                $found[$name] = [$archive, $entry];
            }
        }
        foreach ($dirs as $dir) {
            foreach (glob(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'levelshots' . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                if ($this->isLevelshot('levelshots/' . basename($file), $name)) {
                    $found[$name] = [null, $file];
                }
            }
        }
        ksort($found);

        return $found;
    }

    /**
     * @param string $entry Path inside the archive
     * @param string|null $name Map name (lower case) when it is a levelshot
     * @return bool
     */
    private function isLevelshot(string $entry, ?string &$name = null): bool
    {
        if (!preg_match(self::SHOT, $entry, $m)) {
            return false;
        }
        $name = strtolower($m[1]);

        return preg_match(self::SAFE_NAME, $name) === 1 && !str_ends_with($name, '_cc') && !str_ends_with($name, '_small');
    }

    /**
     * Rank a picture path for a weapon: -1 = not a candidate, higher = more likely the icon.
     *
     * @param string $path Path inside the archive
     * @param list<string> $words Key words of the weapon
     * @param list<string> $good Extra words that raise the rank
     * @param list<string> $bad Extra words that lower the rank
     * @return int
     */
    public function score(string $path, array $words, array $good = [], array $bad = []): int
    {
        $low = strtolower($path);
        $base = basename($low);
        $hit = false;
        $inBase = false;
        foreach ($words as $word) {
            if (str_contains($low, $word)) {
                $hit = true;
            }
            if (str_contains($base, $word)) {
                $inBase = true;
            }
        }
        if (!$hit) {
            return -1;
        }
        $score = 1 + ($inBase ? 3 : 0);
        foreach ($good ?: self::GOOD as $word) {
            $score += str_contains($low, $word) ? 2 : 0;
        }
        foreach ($bad ?: self::BAD as $word) {
            $score -= str_contains($low, $word) ? 3 : 0;
        }

        return $score;
    }

    /**
     * Best picture for every weapon: weapon id => [archive, entry]. Weapons without a candidate are left out.
     *
     * @param list<string> $dirs Folders
     * @param array<int|string, list<string>> $keywords Weapon id => key words
     * @param array<string, mixed> $extract The 'extract' section of the game profile
     * @return array<string, array{0: string|null, 1: string}>
     */
    public function weaponIcons(array $dirs, array $keywords, array $extract = []): array
    {
        $good = array_map('strtolower', (array)($extract['good'] ?? []));
        $bad = array_map('strtolower', (array)($extract['bad'] ?? []));
        $index = $this->pictureIndex($dirs);
        $best = [];
        foreach ($keywords as $id => $words) {
            $words = array_map('strtolower', (array)$words);
            $top = null;
            foreach ($index as [$archive, $entry]) {
                $score = $this->score($entry, $words, $good, $bad);
                if ($score <= 0) {
                    continue;
                }
                // same tie-break as the Python tool: highest score, then the later archive / path
                $candidate = [$score, (string)$archive, $entry];
                if ($top === null || $candidate > $top) {
                    $top = $candidate;
                }
            }
            if ($top !== null) {
                $best[(string)$id] = [$top[1], $top[2]];
            }
        }

        return $best;
    }

    /**
     * Content of a file inside an archive (or of a loose file when archive is null).
     *
     * @param string|null $archive Archive path
     * @param string $entry Entry or file path
     * @return string|null
     */
    public function read(?string $archive, string $entry): ?string
    {
        if ($archive === null) {
            $data = @file_get_contents($entry);

            return $data === false ? null : $data;
        }
        $zip = new ZipArchive();
        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            return null;
        }
        $data = $this->zipEntry($zip, $entry);
        $zip->close();

        return $data;
    }

    /**
     * One entry of an archive, unless it unpacks to more than MAX_ENTRY (a "zip bomb" must not fill the memory).
     *
     * @param \ZipArchive $zip Open archive
     * @param int|string $entry Index or name of the entry
     * @return string|null
     */
    private function zipEntry(ZipArchive $zip, int|string $entry): ?string
    {
        $stat = is_int($entry) ? $zip->statIndex($entry) : $zip->statName($entry);
        if ($stat === false || (int)($stat['size'] ?? 0) > self::MAX_ENTRY) {
            return null;
        }
        $data = is_int($entry) ? $zip->getFromIndex($entry, self::MAX_ENTRY + 1) : $zip->getFromName($entry, self::MAX_ENTRY + 1);

        return $data === false || strlen($data) > self::MAX_ENTRY ? null : $data;
    }

    // ------------------------------------------------------------------------------------------------------------
    // Picture conversion
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Decode a picture file (TGA, JPEG, PNG, GIF) into a GD image.
     *
     * @param string $raw File content
     * @param bool $keepAlpha Keep the alpha channel (false = fully opaque result)
     * @return \GdImage|null
     */
    public function decode(string $raw, bool $keepAlpha = true): ?GdImage
    {
        if (str_starts_with($raw, "\x89PNG") || str_starts_with($raw, "\xFF\xD8") || str_starts_with($raw, 'GIF8')) {
            // a tiny file can declare a gigantic picture: look at the declared size before GD allocates the memory
            $info = @getimagesizefromstring($raw);
            if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_DECODE_PIXELS) {
                return null;
            }
            $image = @imagecreatefromstring($raw);
            if ($image === false) {
                return null;
            }
            if (!imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }

            return $image;
        }

        return $this->decodeTga($raw, $keepAlpha);
    }

    /**
     * Decoder for Targa (.tga) files: uncompressed and run-length encoded true colour (15/16/24/32 bit), colour mapped
     * (8 bit index) and grey scale pictures, any origin. GD cannot read TGA everywhere, so this is done here. The
     * pixels are written to the picture while the file is read (nothing is collected in an array), and a file that
     * declares more than MAX_PIXELS is refused before any memory is reserved for it.
     *
     * @param string $raw File content
     * @param bool $keepAlpha Keep the alpha channel
     * @return \GdImage|null
     */
    public function decodeTga(string $raw, bool $keepAlpha = true): ?GdImage
    {
        $length = strlen($raw);
        if ($length < 18) {
            return null;
        }
        $h = unpack('CidLen/CmapType/Ctype/vmapStart/vmapLen/CmapBits/vx0/vy0/vw/vh/Cbpp/Cdesc', $raw);
        if ($h === false) {
            return null;
        }
        $type = $h['type'];
        $w = $h['w'];
        $height = $h['h'];
        $bpp = $h['bpp'];
        if (!in_array($type, [1, 2, 3, 9, 10, 11], true) || $w < 1 || $height < 1 || $w * $height > self::MAX_PIXELS) {
            return null;
        }
        $rle = $type >= 9;
        $mapped = $type === 1 || $type === 9;
        $grey = $type === 3 || $type === 11;
        if ($mapped) {
            // 8 bit indexes into a palette of 15/16/24/32 bit entries
            if ($bpp !== 8 || $h['mapType'] !== 1 || $h['mapLen'] < 1 || !in_array($h['mapBits'], [15, 16, 24, 32], true)) {
                return null;
            }
        } elseif ($grey) {
            if ($bpp !== 8) {
                return null;
            }
        } elseif (!in_array($bpp, [15, 16, 24, 32], true)) {
            return null;
        }
        $bytes = intdiv($bpp + 7, 8);
        $attrBits = $h['desc'] & 0x0F;

        // colour of one pixel or palette entry: $p holds $bits/8 bytes
        $convert = static function (string $p, int $bits) use ($attrBits, $keepAlpha): int {
            if ($bits === 24) {
                return (ord($p[2]) << 16) | (ord($p[1]) << 8) | ord($p[0]);
            }
            if ($bits === 32) {
                $a = $attrBits > 0 && $keepAlpha ? ord($p[3]) : 255;

                return ((127 - ($a >> 1)) << 24) | (ord($p[2]) << 16) | (ord($p[1]) << 8) | ord($p[0]);
            }
            $v = ord($p[0]) | (ord($p[1]) << 8);
            $r = (($v >> 10) & 31) * 255 / 31;
            $g = (($v >> 5) & 31) * 255 / 31;
            $b = ($v & 31) * 255 / 31;
            $a = ($attrBits > 0 && $keepAlpha && ($v & 0x8000) === 0) ? 0 : 255;

            return ((127 - ($a >> 1)) << 24) | ((int)$r << 16) | ((int)$g << 8) | (int)$b;
        };

        $pos = 18 + $h['idLen'];
        $palette = [];
        if ($h['mapType'] === 1) {
            $entry = intdiv($h['mapBits'] + 7, 8);
            if ($pos + $h['mapLen'] * $entry > $length) {
                return null;
            }
            if ($mapped) {
                for ($i = 0; $i < $h['mapLen']; $i++) {
                    $palette[$h['mapStart'] + $i] = $convert(substr($raw, $pos + $i * $entry, $entry), $h['mapBits']);
                }
            }
            $pos += $h['mapLen'] * $entry;
        }
        // colour of one pixel from its bytes
        $pixel = $mapped
            ? static fn (string $p): int => $palette[ord($p[0])] ?? 0
            : ($grey
                ? static function (string $p): int {
                    $v = ord($p[0]);

                    return ($v << 16) | ($v << 8) | $v;
                }
                : static fn (string $p): int => $convert($p, $bpp));

        $total = $w * $height;
        if (!$rle && $pos + $total * $bytes > $length) {
            return null;
        }
        $image = imagecreatetruecolor($w, $height);
        if ($image === false) {
            return null;
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $topDown = ($h['desc'] & 0x20) !== 0;
        $rightToLeft = ($h['desc'] & 0x10) !== 0;
        $put = static function (int $n, int $color) use ($image, $w, $height, $topDown, $rightToLeft): void {
            $row = intdiv($n, $w);
            $col = $n - $row * $w;
            imagesetpixel($image, $rightToLeft ? $w - 1 - $col : $col, $topDown ? $row : $height - 1 - $row, $color);
        };

        $n = 0;
        if (!$rle) {
            for (; $n < $total; $n++) {
                $put($n, $pixel(substr($raw, $pos + $n * $bytes, $bytes)));
            }

            return $image;
        }
        while ($n < $total && $pos < $length) {
            $packet = ord($raw[$pos++]);
            $count = ($packet & 0x7F) + 1;
            if ($packet & 0x80) {
                if ($pos + $bytes > $length) {
                    return null;
                }
                $color = $pixel(substr($raw, $pos, $bytes));
                $pos += $bytes;
                for ($i = 0; $i < $count && $n < $total; $i++, $n++) {
                    $put($n, $color);
                }
            } else {
                if ($pos + $count * $bytes > $length) {
                    return null;
                }
                for ($i = 0; $i < $count && $n < $total; $i++, $n++) {
                    $put($n, $pixel(substr($raw, $pos, $bytes)));
                    $pos += $bytes;
                }
            }
        }

        return $n < $total ? null : $image;
    }

    /**
     * Map picture: cut to the aspect ratio of the plate and scale to 240x150. Returns PNG data.
     *
     * @param string $raw Picture file content
     * @return string|null
     */
    public function mapPlate(string $raw): ?string
    {
        $source = $this->decode($raw, false);
        if ($source === null) {
            return null;
        }
        [$tw, $th] = self::MAP_SIZE;
        $w = imagesx($source);
        $h = imagesy($source);
        $want = $tw / $th;
        if ($w / $h > $want) {
            $cw = (int)round($h * $want);
            $cx = intdiv($w - $cw, 2);
            [$cy, $ch] = [0, $h];
        } else {
            $ch = (int)round($w / $want);
            $cy = intdiv($h - $ch, 2);
            [$cx, $cw] = [0, $w];
        }
        $out = imagecreatetruecolor($tw, $th);
        imagecopyresampled($out, $source, 0, 0, $cx, $cy, $tw, $th, max(1, $cw), max(1, $ch));

        return $this->png($out);
    }

    /**
     * Weapon icon: black background becomes transparent (when the picture has no alpha channel), cropped to the
     * drawing, shrunk to fit 96x48 (never enlarged) and centered on a transparent plate. Returns PNG data.
     *
     * @param string $raw Picture file content
     * @return string|null
     */
    public function weaponPlate(string $raw): ?string
    {
        $source = $this->decode($raw, true);
        if ($source === null) {
            return null;
        }
        imagealphablending($source, false);
        imagesavealpha($source, true);
        $w = imagesx($source);
        $h = imagesy($source);
        if ($w * $h > self::MAX_PIXELS) {
            return null;
        }
        $hasAlpha = false;
        for ($y = 0; $y < $h && !$hasAlpha; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if ((imagecolorat($source, $x, $y) >> 24) & 0x7F) {
                    $hasAlpha = true;
                    break;
                }
            }
        }
        $clear = 127 << 24;
        [$minX, $minY, $maxX, $maxY] = [$w, $h, -1, -1];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($source, $x, $y);
                $alpha = ($c >> 24) & 0x7F;
                if (!$hasAlpha && ((($c >> 16) & 0xFF) + (($c >> 8) & 0xFF) + ($c & 0xFF)) < 24) {
                    imagesetpixel($source, $x, $y, $clear);
                    $alpha = 127;
                }
                if ($alpha < 127) {
                    $minX = min($minX, $x);
                    $maxX = max($maxX, $x);
                    $minY = min($minY, $y);
                    $maxY = max($maxY, $y);
                }
            }
        }
        if ($maxX < 0) {
            return null; // nothing visible
        }
        $cw = $maxX - $minX + 1;
        $ch = $maxY - $minY + 1;
        [$tw, $th] = self::WEAPON_SIZE;
        $scale = min(1.0, $tw / $cw, $th / $ch);
        $nw = max(1, (int)round($cw * $scale));
        $nh = max(1, (int)round($ch * $scale));
        $out = imagecreatetruecolor($tw, $th);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, $clear);
        imagecopyresampled($out, $source, intdiv($tw - $nw, 2), intdiv($th - $nh, 2), $minX, $minY, $nw, $nh, $cw, $ch);

        return $this->png($out);
    }

    /**
     * @param \GdImage $image Image
     * @return string|null PNG data
     */
    private function png(GdImage $image): ?string
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        $ok = imagepng($image, null, 9);
        $data = (string)ob_get_clean();
        if (!$ok || strlen($data) < 33) {
            return null;
        }

        // Mark the file as extracted from the game, so it is never mistaken for a (tiny) generated placeholder.
        // A PNG text chunk goes right behind the 33 bytes of signature and IHDR chunk.
        $text = 'urt43' . "\0" . 'extracted';
        $chunk = pack('N', strlen($text)) . 'tEXt' . $text . pack('N', crc32('tEXt' . $text));

        return substr($data, 0, 33) . $chunk . substr($data, 33);
    }

    /**
     * Write a file safely: into a temporary file first, then renamed over the target.
     *
     * @param string $target Target file
     * @param string $data Content
     * @return bool
     */
    private function store(string $target, string $data): bool
    {
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $tmp = $target . '.tmp' . getmypid();
        if (@file_put_contents($tmp, $data) === false) {
            return false;
        }
        if (!@rename($tmp, $target)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    // ------------------------------------------------------------------------------------------------------------
    // What may be replaced
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Whether a picture is a generated placeholder (or missing) and may be replaced by a real one.
     * Pictures you placed by hand are never reported as placeholders.
     *
     * @param string $path Picture file
     * @param string $kind maps|weapons
     * @return bool
     */
    public function isPlaceholder(string $path, string $kind): bool
    {
        if (!is_file($path)) {
            return true;
        }
        $info = @getimagesize($path);
        if ($info === false) {
            return false;
        }
        $mark = $this->textMark($path);
        if ($mark !== null) {
            return $mark === 'placeholder';
        }
        $size = filesize($path);
        if ($kind === 'maps') {
            return [$info[0], $info[1]] === self::MAP_SIZE && $size !== false && $size < 6000;
        }
        if ([$info[0], $info[1]] !== self::WEAPON_SIZE || $size === false || $size >= 3000 || $info[2] !== IMAGETYPE_PNG) {
            return false;
        }
        $image = @imagecreatefrompng($path);
        if ($image === false) {
            return false;
        }

        return ((imagecolorat($image, intdiv(self::WEAPON_SIZE[0], 2), 2) >> 24) & 0x7F) === 0;
    }

    /**
     * The picture tools write the PNG text chunk "urt43" = "placeholder" (generated stand-in) or "extracted".
     *
     * @param string $path PNG file
     * @return string|null The marker, null when the file has none
     */
    private function textMark(string $path): ?string
    {
        $head = (string)@file_get_contents($path, false, null, 0, 4096);
        if (!str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
            return null;
        }
        if (str_contains($head, "tEXturt43\0placeholder")) {
            return 'placeholder';
        }

        return str_contains($head, "tEXturt43\0extracted") ? 'extracted' : null;
    }

    // ------------------------------------------------------------------------------------------------------------
    // Extraction
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Extract the pictures of one game.
     *
     * Options: dirs (list of folders), fastdl (URL), maps (bool), weapons (bool), force (bool), dry_run (bool),
     * map_names (list of map names the servers played, used for the FastDL download), only_maps (list),
     * fastdl_limit (max. number of map files to download in this run, 0 = no limit).
     *
     * @param string $game Game name
     * @param array<string, mixed> $options Options
     * @return array{written: list<string>, kept: int, missing: list<string>, errors: list<string>, log: list<string>}
     */
    public function extract(string $game, array $options): array
    {
        $result = ['written' => [], 'kept' => 0, 'missing' => [], 'errors' => [], 'log' => []];
        $problems = $this->requirementProblems();
        if ($problems) {
            $result['errors'] = $problems;

            return $result;
        }
        $profile = $this->profile($game);
        $extract = (array)($profile['extract'] ?? []);
        if (!$extract) {
            $result['errors'][] = __('The game "{0}" has no picture extraction settings (section \'extract\' in its profile).', $game);

            return $result;
        }
        $dirs = array_values((array)($options['dirs'] ?? []));
        $force = !empty($options['force']);
        $dry = !empty($options['dry_run']);
        $wantMaps = $options['maps'] ?? true;
        $wantWeapons = $options['weapons'] ?? true;
        foreach ($this->dirProblems($dirs) as $dir => $problem) {
            $result['errors'][] = $dir . ': ' . $problem;
        }

        if ($wantWeapons) {
            $this->extractWeapons($profile, $extract, $dirs, $force, $dry, $result);
        }
        if ($wantMaps) {
            $this->extractMaps($profile, $dirs, $options, $force, $dry, $result);
        }
        if ($this->unreadable) {
            $result['log'][] = __('Skipped files that are not valid .pk3 archives: {0}', implode(', ', array_keys($this->unreadable)));
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $profile Game profile
     * @param array<string, mixed> $extract Extract section
     * @param list<string> $dirs Folders
     * @param bool $force Replace pictures that were placed by hand
     * @param bool $dry Only report
     * @param array<string, mixed> $result Result (modified)
     * @return void
     */
    private function extractWeapons(array $profile, array $extract, array $dirs, bool $force, bool $dry, array &$result): void
    {
        $folder = $this->imageFolder($profile, 'weapons');
        $keywords = (array)($extract['weapon_keywords'] ?? []);
        if ($folder === null || !$keywords) {
            return;
        }
        $icons = $this->weaponIcons($dirs, $keywords, $extract);
        foreach ($keywords as $id => $words) {
            $id = (string)$id;
            $target = $folder . $id . '.png';
            if (!$force && !$this->isPlaceholder($target, 'weapons')) {
                $result['kept']++;
                continue;
            }
            if (!isset($icons[$id])) {
                $result['missing'][] = 'weapon ' . $id;
                continue;
            }
            [$archive, $entry] = $icons[$id];
            $label = sprintf('weapon %s <- %s :: %s', $id, $archive === null ? '' : basename($archive), $entry);
            if ($dry) {
                $result['written'][] = $label;
                continue;
            }
            $png = $this->convert('weaponPlate', $this->read($archive, $entry));
            if ($png !== null && $this->store($target, $png)) {
                $result['written'][] = $label;
            } else {
                $result['errors'][] = __('Weapon {0}: cannot convert or write the picture.', $id);
            }
        }
    }

    /**
     * @param array<string, mixed> $profile Game profile
     * @param list<string> $dirs Folders
     * @param array<string, mixed> $options Options of extract()
     * @param bool $force Replace pictures that were placed by hand
     * @param bool $dry Only report
     * @param array<string, mixed> $result Result (modified)
     * @return void
     */
    private function extractMaps(array $profile, array $dirs, array $options, bool $force, bool $dry, array &$result): void
    {
        $folder = $this->imageFolder($profile, 'maps');
        if ($folder === null) {
            return;
        }
        $only = array_map('strtolower', (array)($options['only_maps'] ?? []));
        $shots = $this->levelshots($dirs);
        foreach ($shots as $name => [$archive, $entry]) {
            if ($only && !in_array($name, $only, true)) {
                continue;
            }
            $target = $folder . $name . '.png';
            if (!$force && !$this->isPlaceholder($target, 'maps')) {
                $result['kept']++;
                continue;
            }
            if ($dry) {
                $result['written'][] = 'map ' . $name;
                continue;
            }
            $png = $this->convert('mapPlate', $this->read($archive, $entry));
            if ($png !== null && $this->store($target, $png)) {
                $result['written'][] = 'map ' . $name;
            } else {
                $result['errors'][] = __('Map {0}: cannot convert or write the picture.', $name);
            }
        }

        // Maps the servers played that no local folder has: take them from the FastDL server
        $fastdl = trim((string)($options['fastdl'] ?? ''));
        if ($fastdl === '') {
            return;
        }
        $limit = (int)($options['fastdl_limit'] ?? 0);
        $fetched = 0;
        foreach ((array)($options['map_names'] ?? []) as $name) {
            $name = strtolower((string)$name);
            if (!preg_match(self::SAFE_NAME, $name) || isset($shots[$name]) || ($only && !in_array($name, $only, true))) {
                continue;
            }
            if (!$force && !$this->isPlaceholder($folder . $name . '.png', 'maps')) {
                continue;
            }
            if ($limit > 0 && $fetched >= $limit) {
                $result['log'][] = __('Download limit reached; the rest follows with the next run.');
                break;
            }
            $fetched++;
            $url = rtrim($fastdl, '/') . '/' . rawurlencode($name) . '.pk3';
            if ($dry) {
                $result['written'][] = 'map ' . $name . ' (would download ' . $url . ')';
                continue;
            }
            $png = $this->levelshotFromDownload($url, $name, $error);
            if ($png !== null && $this->store($folder . $name . '.png', $png)) {
                $result['written'][] = 'map ' . $name . ' (from FastDL)';
            } else {
                $result['missing'][] = 'map ' . $name . ($error ? ' (' . $error . ')' : '');
            }
        }
    }

    /**
     * @param string $method mapPlate|weaponPlate
     * @param string|null $raw Picture file content
     * @return string|null
     */
    private function convert(string $method, ?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        try {
            return $this->{$method}($raw);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Download <fastdl>/<map>.pk3, take the levelshot out and delete the download again.
     *
     * @param string $url Address of the map file
     * @param string $map Map name
     * @param string|null $error Reason when nothing was found
     * @return string|null PNG data of the map plate
     */
    private function levelshotFromDownload(string $url, string $map, ?string &$error = null): ?string
    {
        $dir = TMP . 'images';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            $error = 'no temp folder';

            return null;
        }
        $file = $dir . DIRECTORY_SEPARATOR . $map . '.pk3.part';
        try {
            $error = $this->download($url, $file);
            if ($error !== null) {
                return null;
            }
            $zip = new ZipArchive();
            if ($zip->open($file, ZipArchive::RDONLY) !== true) {
                $error = 'not a pk3 file';

                return null;
            }
            $raw = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                if ($this->isLevelshot($name, $found) && $found === $map) {
                    $raw = $this->zipEntry($zip, $i);
                }
            }
            $zip->close();
            if ($raw === null || $raw === false) {
                $error = 'no levelshot inside';

                return null;
            }
            $png = $this->convert('mapPlate', $raw);
            $error = $png === null ? 'cannot convert' : null;

            return $png;
        } finally {
            @unlink($file);
        }
    }

    /**
     * Download a file. Returns an error text, or null when done.
     *
     * @param string $url http(s) address
     * @param string $file Target file
     * @return string|null
     */
    private function download(string $url, string $file): ?string
    {
        if (!preg_match('#^https?://#i', $url)) {
            return 'only http(s) addresses';
        }
        if (function_exists('curl_init')) {
            $handle = @fopen($file, 'wb');
            if ($handle === false) {
                return 'cannot write temp file';
            }
            $curl = curl_init($url);
            $options = [
                CURLOPT_FILE => $handle,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 300,
                CURLOPT_FAILONERROR => true,
                CURLOPT_NOPROGRESS => false,
                CURLOPT_USERAGENT => 'XLRstats image extractor',
                CURLOPT_PROGRESSFUNCTION => static fn ($r, $total, $now): int => $now > self::MAX_DOWNLOAD || $total > self::MAX_DOWNLOAD ? 1 : 0,
            ];
            if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
                $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            }
            curl_setopt_array($curl, $options);
            $ok = curl_exec($curl);
            $code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $message = curl_error($curl);
            curl_close($curl);
            fclose($handle);
            if ($ok === false) {
                return $code ? 'HTTP ' . $code : ($message !== '' ? $message : 'download failed');
            }

            return null;
        }
        $context = stream_context_create(['http' => ['timeout' => 60, 'follow_location' => 1, 'max_redirects' => 3,
            'user_agent' => 'XLRstats image extractor', 'ignore_errors' => false]]);
        $in = @fopen($url, 'rb', false, $context);
        if ($in === false) {
            return 'not available (HTTP error or no connection)';
        }
        $out = @fopen($file, 'wb');
        if ($out === false) {
            fclose($in);

            return 'cannot write temp file';
        }
        $size = 0;
        $error = null;
        while (!feof($in)) {
            $chunk = fread($in, 65536);
            if ($chunk === false) {
                $error = 'download failed';
                break;
            }
            $size += strlen($chunk);
            if ($size > self::MAX_DOWNLOAD) {
                $error = 'file too large';
                break;
            }
            fwrite($out, $chunk);
        }
        fclose($in);
        fclose($out);

        return $error;
    }

    /**
     * The .tga that belongs to a (lower case) picture name: "<stem>.tga", "<stem>.TGA", and, when the .png is still
     * missing, a file whose name differs only in upper/lower case ("UT4_Abbey.TGA" for "ut4_abbey").
     */
    public function findTga(string $folder, string $stem): ?string
    {
        if (preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.\-]*$/', $stem) !== 1) {
            return null;
        }
        foreach (['.tga', '.TGA'] as $ext) {
            if (is_file($folder . $stem . $ext)) {
                return $folder . $stem . $ext;
            }
        }
        if (is_file($folder . $stem . '.png')) {
            return null;
        }
        $pattern = '';
        foreach (str_split($stem) as $ch) {
            $pattern .= ctype_alpha($ch) ? '[' . strtolower($ch) . strtoupper($ch) . ']' : ($ch === '.' ? '.' : $ch);
        }
        $found = glob($folder . $pattern . '.[tT][gG][aA]') ?: [];

        return $found !== [] ? $found[0] : null;
    }

    /**
     * Turn one picture that was copied into a picture folder as a .tga file into the .png file the pages use
     * (browsers cannot show TGA). Used by the image helper the first time such a picture is needed.
     *
     * A file that cannot be read is remembered (<name>.tga.failed) so that it is not decoded again on every page view.
     *
     * @param string $folder Picture folder with a trailing separator
     * @param string $stem File name without extension, as the page looks for it
     * @param string $kind maps|weapons
     * @return bool True when <stem>.png exists now
     */
    public function adoptFile(string $folder, string $stem, string $kind): bool
    {
        if (!extension_loaded('gd') || !in_array($kind, ['maps', 'weapons'], true) || preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.\-]*$/', $stem) !== 1) {
            return false;
        }
        $tga = $this->findTga($folder, $stem);
        if ($tga === null) {
            return false;
        }
        $png = $folder . $stem . '.png';
        $failed = $folder . $stem . '.tga.failed';
        $time = (int)@filemtime($tga);
        if (is_file($png) && (int)@filemtime($png) >= $time) {
            return true;
        }
        if (is_file($failed) && (int)@filemtime($failed) >= $time) {
            return false;
        }
        $size = (int)@filesize($tga);
        $data = $size > 0 && $size <= self::MAX_LOOSE ? @file_get_contents($tga) : false;
        $converted = $data === false ? null : $this->convert($kind === 'maps' ? 'mapPlate' : 'weaponPlate', $data);
        if ($converted !== null && $this->store($png, $converted)) {
            @unlink($failed);

            return true;
        }
        @touch($failed);

        return false;
    }

    /**
     * Convert every .tga file in the map and weapon picture folders of a game that has no up-to-date .png yet
     * (the files you copied in by hand: levelshots from the game, your own pictures). The .tga files stay where they are.
     *
     * @param string $game Game name
     * @param bool $force Convert again even when the .png is newer
     * @return array{converted: list<string>, kept: int, errors: list<string>}
     */
    public function convertLoose(string $game, bool $force = false): array
    {
        $out = ['converted' => [], 'kept' => 0, 'errors' => []];
        if (!extension_loaded('gd')) {
            $out['errors'][] = __('The PHP extension {0} is not installed.', 'GD (php-gd)');

            return $out;
        }
        $profile = $this->profile($game);
        foreach (['maps', 'weapons'] as $kind) {
            $folder = $this->imageFolder($profile, $kind);
            if ($folder === null || !is_dir($folder)) {
                continue;
            }
            foreach (scandir($folder) ?: [] as $file) {
                if (strtolower(substr($file, -4)) !== '.tga' || !is_file($folder . $file)) {
                    continue;
                }
                $stem = strtolower(substr($file, 0, -4));
                if (!preg_match(self::SAFE_NAME, $stem)) {
                    $out['errors'][] = $kind . '/' . $file . ': ' . __('Invalid name.');
                    continue;
                }
                $png = $folder . $stem . '.png';
                $time = (int)@filemtime($folder . $file);
                if (!$force && is_file($png) && (int)@filemtime($png) >= $time && !$this->isPlaceholder($png, $kind)) {
                    $out['kept']++;
                    continue;
                }
                $size = (int)@filesize($folder . $file);
                if ($size < 1 || $size > self::MAX_LOOSE) {
                    $out['errors'][] = $kind . '/' . $file . ': ' . __('The file is empty or larger than {0} MB.', (int)(self::MAX_LOOSE / 1048576));
                    continue;
                }
                $data = @file_get_contents($folder . $file);
                $converted = $data === false ? null : $this->convert($kind === 'maps' ? 'mapPlate' : 'weaponPlate', $data);
                if ($converted !== null && $this->store($png, $converted)) {
                    @unlink($folder . $stem . '.tga.failed');
                    $out['converted'][] = $kind . '/' . $file;
                } else {
                    $out['errors'][] = $kind . '/' . $file . ': ' . __('The picture could not be read or written.');
                }
            }
        }

        return $out;
    }

    /**
     * Use one picture file for one map or weapon (the "set" command and the upload form of the dashboard).
     *
     * @param string $game Game name
     * @param string $kind maps|weapons
     * @param string $name Map name or weapon id
     * @param string $raw Picture file content
     * @return string|null Error text, null on success
     */
    public function setPicture(string $game, string $kind, string $name, string $raw): ?string
    {
        $problems = $this->requirementProblems();
        if ($problems) {
            return $problems[0];
        }
        $folder = $this->imageFolder($this->profile($game), $kind);
        $name = strtolower(trim($name));
        if ($folder === null || !in_array($kind, ['maps', 'weapons'], true)) {
            return __('This game keeps its {0} pictures somewhere else.', $kind);
        }
        if (!preg_match(self::SAFE_NAME, $name)) {
            return __('Invalid name.');
        }
        $png = $this->convert($kind === 'maps' ? 'mapPlate' : 'weaponPlate', $raw);
        if ($png === null) {
            return __('The picture could not be read (use a JPG, PNG or TGA file).');
        }

        return $this->store($folder . $name . '.png', $png) ? null : __('Cannot write to {0}', $folder);
    }

    // ------------------------------------------------------------------------------------------------------------
    // Status and automatic runs
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Picture state of the weapons and maps of a game for the dashboard: name => real|placeholder|missing.
     *
     * @param string $game Game name
     * @param list<string> $mapNames Maps the servers played
     * @return array{weapons: array<string, string>, maps: array<string, string>}
     */
    public function status(string $game, array $mapNames = []): array
    {
        $profile = $this->profile($game);
        $state = static function (?string $folder, string $name, GameImageService $self, string $kind): string {
            if ($folder === null) {
                return 'remote';
            }
            $file = $folder . $name . '.png';
            if (!is_file($file)) {
                return 'missing';
            }

            return $self->isPlaceholder($file, $kind) ? 'placeholder' : 'real';
        };
        $weapons = [];
        $folder = $this->imageFolder($profile, 'weapons');
        foreach (array_keys((array)($profile['extract']['weapon_keywords'] ?? [])) as $id) {
            $weapons[(string)$id] = $state($folder, (string)$id, $this, 'weapons');
        }
        $maps = [];
        $folder = $this->imageFolder($profile, 'maps');
        foreach ($mapNames as $name) {
            $maps[$name] = $state($folder, $name, $this, 'maps');
        }

        return ['weapons' => $weapons, 'maps' => $maps];
    }

    /**
     * Run for every supported game with the saved settings; skipped when nothing changed since the last run
     * (same game files, same missing maps). Used by `bin/cake cron` and `bin/cake images auto`.
     *
     * @param bool $ignoreAuto Run even when "automatic" is switched off in the settings
     * @param bool $force Run even when nothing changed
     * @return array{ran: bool, results: array<string, array<string, mixed>>, errors: list<string>}
     */
    public function runAuto(bool $ignoreAuto = false, bool $force = false): array
    {
        $out = ['ran' => false, 'results' => [], 'errors' => []];
        $settings = $this->settings();
        if (!$ignoreAuto && !$settings['auto']) {
            return $out;
        }
        if (!$settings['game_dirs'] && $settings['fastdl'] === '') {
            return $out;
        }
        $names = $this->serverMapNames();
        $out['errors'] = $names['errors'];
        $state = is_file($this->stateFile) ? (array)json_decode((string)file_get_contents($this->stateFile), true) : [];
        foreach ($this->supportedGames() as $game) {
            $maps = $names['maps'][$game] ?? [];
            $profile = $this->profile($game);
            $fingerprint = $this->fingerprint($settings, $game, $this->missingMaps($profile, $maps));
            if (!$force && ($state[$game] ?? '') === $fingerprint) {
                continue;
            }
            $out['ran'] = true;
            $out['results'][$game] = $this->extract($game, [
                'dirs' => $settings['game_dirs'],
                'fastdl' => $settings['fastdl'],
                'map_names' => $maps,
                'fastdl_limit' => 0,
            ]);
            // after the run: remember what is still missing, so unchanged sources are not scanned every hour
            $state[$game] = $this->fingerprint($settings, $game, $this->missingMaps($profile, $maps));
        }
        if ($out['ran']) {
            @file_put_contents($this->stateFile, json_encode($state));
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $profile Game profile
     * @param list<string> $maps Map names
     * @return list<string> Maps without a real picture
     */
    private function missingMaps(array $profile, array $maps): array
    {
        $folder = $this->imageFolder($profile, 'maps');
        $missing = [];
        foreach ($maps as $name) {
            if ($folder !== null && $this->isPlaceholder($folder . $name . '.png', 'maps')) {
                $missing[] = $name;
            }
        }

        return $missing;
    }

    /**
     * @param array<string, mixed> $settings Saved settings
     * @param string $game Game
     * @param list<string> $missing Maps without a picture
     * @return string
     */
    private function fingerprint(array $settings, string $game, array $missing): string
    {
        $parts = [$game, $settings['fastdl'], implode(',', $missing)];
        foreach ($this->archives($settings['game_dirs']) as $archive) {
            $parts[] = $archive . ':' . filesize($archive) . ':' . filemtime($archive);
        }

        return md5(implode("\n", $parts));
    }
}
