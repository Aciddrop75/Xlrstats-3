<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use RuntimeException;
use ZipArchive;

/**
 * Finds out whether a newer XLRstats release is published on GitHub, and installs it from the site itself
 * (Dashboard > Updates, `bin/cake update`, or the cron job when automatic updates are switched on).
 *
 * How an update works:
 *  1. the newest release is read from the GitHub API (releases/latest of Xlr.update.repo); its zip is downloaded and,
 *     when GitHub gives one, its SHA-256 checksum is compared,
 *  2. the zip is unpacked into tmp/updates and checked (it must be an XLRstats release; no path may leave the folder),
 *  3. it checks that this PHP can run the new release (PHP version and extensions from its composer.json) and that
 *     every file that changes can be written; if not, nothing is touched,
 *  4. the installed version is saved as a zip (Xlr.update.backupDir, by default ../xlrstats-backups next to the site,
 *     else tmp/backups; the newest 3 of these are kept),
 *  5. the program files are replaced and files the new release no longer has are removed; YOUR files are kept, exactly
 *     as bin/upgrade.sh keeps them: config/app_local.php, install.lock, image_sources.json, location.json,
 *     config/games/local/, logs/, tmp/, your logos (webroot/img/branding/) and every picture below webroot/img/games/
 *     (only pictures that do not exist yet are added),
 *  6. if writing fails half way, every file written so far is put back as it was,
 *  7. the cache is emptied. VERSION is written last, so an interrupted update is offered again.
 *
 * The database is not changed here. New options are created by the site itself on the next page view.
 */
class UpdateService
{
    public const DEFAULT_REPO = 'Aciddrop75/Xlrstats-3';
    private const USER_AGENT = 'XLRstats updater';
    private const MAX_DOWNLOAD = 200 * 1024 * 1024;
    private const MAX_UNPACKED = 600 * 1024 * 1024;
    private const CHECK_TTL = 6 * 3600;
    private const KEEP_BACKUPS = 3;

    /**
     * Paths (relative, with /) that belong to the person running the site: never written, never removed.
     *
     * @var array<int, string>
     */
    public const KEEP = [
        'config/app_local.php', 'config/install.lock', 'config/image_sources.json', 'config/location.json',
        'config/games/local/', 'logs/', 'tmp/', 'webroot/img/branding/', '.git/',
    ];

    /**
     * Folders whose files are only added when they do not exist yet (pictures that may have been replaced by own ones).
     *
     * @var array<int, string>
     */
    public const ADD_ONLY = ['webroot/img/games/'];

    /**
     * Top folders that belong to the program: a file in them that the new release does not have is removed.
     *
     * @var array<int, string>
     */
    public const OWNED = ['bin', 'config', 'lib', 'plugins', 'resources', 'src', 'templates', 'tests', 'vendor', 'webroot'];

    private string $root;

    /** @var array<int, string> */
    private array $log = [];

    /** @var callable|null */
    private $output;

    /**
     * @param string|null $root Folder of the site (default: ROOT)
     * @param callable|null $output Receives each progress line (the command line prints them)
     */
    public function __construct(?string $root = null, ?callable $output = null)
    {
        $this->root = rtrim(str_replace('\\', '/', $root ?? ROOT), '/');
        $this->output = $output;
    }

    // ------------------------------------------------------------------------------------------- versions

    /**
     * @return string The installed version, e.g. 3.1.19 ('' if unknown)
     */
    public function installedVersion(): string
    {
        $v = @file_get_contents($this->root . '/VERSION');

        return is_string($v) ? trim($v) : '';
    }

    /**
     * @return string owner/repository the releases come from
     */
    public static function repo(): string
    {
        $repo = (string)Configure::read('Xlr.update.repo', self::DEFAULT_REPO);

        return preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo) ? $repo : self::DEFAULT_REPO;
    }

    /**
     * The newest published release, from a short cache unless $refresh is set.
     *
     * @param bool $refresh Ask GitHub now
     * @return array{version: string, tag: string, name: string, published: string, notes: string, page: string, zip: string, size: int, sha256: string, checked: int}
     * @throws \RuntimeException When GitHub cannot be reached or has no usable release
     */
    public function latest(bool $refresh = false): array
    {
        $cacheFile = $this->workDir() . '/latest.json';
        if (!$refresh && is_file($cacheFile) && filemtime($cacheFile) > time() - self::CHECK_TTL) {
            $cached = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['version'], $cached['zip'])) {
                return $cached;
            }
        }
        $tmp = $this->workDir() . '/latest.download';
        $error = FileDownloader::get('https://api.github.com/repos/' . self::repo() . '/releases/latest', $tmp, 2 * 1024 * 1024, null, self::USER_AGENT);
        if ($error !== null) {
            throw new RuntimeException(__('Could not ask GitHub for the newest release ({0}). Check that this server can reach api.github.com.', $error));
        }
        $data = json_decode((string)file_get_contents($tmp), true);
        @unlink($tmp);
        if (!is_array($data) || empty($data['tag_name'])) {
            throw new RuntimeException(__('GitHub did not answer with a release.'));
        }
        $release = self::parseRelease($data);
        $release['checked'] = time();
        @file_put_contents($cacheFile, json_encode($release, JSON_PRETTY_PRINT));

        return $release;
    }

    /**
     * The fields of a GitHub release that the updater uses.
     *
     * @param array<string, mixed> $data Release as the GitHub API returns it
     * @return array{version: string, tag: string, name: string, published: string, notes: string, page: string, zip: string, size: int, sha256: string}
     * @throws \RuntimeException When the release has no XLRstats zip
     */
    public static function parseRelease(array $data): array
    {
        $tag = (string)$data['tag_name'];
        $version = ltrim($tag, 'vV');
        if (!preg_match('/^\d+(\.\d+){1,3}$/', $version)) {
            throw new RuntimeException(__('The newest release has a tag that is not a version number: {0}', $tag));
        }
        $zip = null;
        foreach ((array)($data['assets'] ?? []) as $asset) {
            $name = (string)($asset['name'] ?? '');
            if (preg_match('/^xlrstats-' . preg_quote($version, '/') . '\.zip$/i', $name)) {
                $zip = $asset;
                break;
            }
        }
        if ($zip === null || !preg_match('#^https://github\.com/#', (string)($zip['browser_download_url'] ?? ''))) {
            throw new RuntimeException(__('Release {0} has no package xlrstats-{1}.zip attached yet.', $tag, $version));
        }
        $digest = (string)($zip['digest'] ?? '');

        return [
            'version' => $version,
            'tag' => $tag,
            'name' => (string)($data['name'] ?? $tag),
            'published' => (string)($data['published_at'] ?? ''),
            'notes' => mb_substr((string)($data['body'] ?? ''), 0, 20000),
            'page' => (string)($data['html_url'] ?? ''),
            'zip' => (string)$zip['browser_download_url'],
            'size' => (int)($zip['size'] ?? 0),
            'sha256' => preg_match('/^sha256:([0-9a-f]{64})$/i', $digest, $m) ? strtolower($m[1]) : '',
        ];
    }

    /**
     * @param array{version: string} $release Release from latest()
     * @return bool The release is newer than the installed version
     */
    public function isNewer(array $release): bool
    {
        $installed = $this->installedVersion();

        return $installed === '' || version_compare($release['version'], $installed, '>');
    }

    /**
     * The cached result of the last check, without asking GitHub (for the notice in the Dashboard).
     *
     * @return array<string, mixed>|null
     */
    public function cachedLatest(): ?array
    {
        $file = $this->workDir(false) . '/latest.json';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string)file_get_contents($file), true);

        return is_array($data) && isset($data['version']) ? $data : null;
    }

    /**
     * Reasons why the site cannot update itself here (empty when it can).
     *
     * @return array<int, string>
     */
    public function blockers(): array
    {
        $problems = [];
        if (!class_exists(ZipArchive::class)) {
            $problems[] = __('The PHP extension "zip" is needed (enable extension=zip in php.ini and restart the web server).');
        }
        if (is_dir($this->root . '/.git')) {
            $problems[] = __('This site is a git checkout: update it with "git pull" instead.');
        }
        if (!is_writable($this->root . '/VERSION') || !is_writable($this->root . '/src')) {
            $problems[] = __('The web server may not change the files of the site (for example {0}). Give its user write access, or update with bin/upgrade.sh / bin\\upgrade.ps1.', 'src/, VERSION');
        }

        return $problems;
    }

    // ------------------------------------------------------------------------------------------- updating

    /**
     * Download the newest release and install it.
     *
     * @param bool $force Also when it is not newer (installs the files of that release again: a repair)
     * @return array{updated: bool, from: string, to: string, written: int, removed: int, added: int, backup: string, log: array<int, string>}
     * @throws \RuntimeException When the update was not done (nothing was changed, or every change was undone)
     */
    public function update(bool $force = false): array
    {
        $result = ['updated' => false, 'from' => $this->installedVersion(), 'to' => '', 'written' => 0, 'removed' => 0, 'added' => 0, 'backup' => '', 'log' => []];
        $blockers = $this->blockers();
        if ($blockers) {
            throw new RuntimeException(implode(' ', $blockers));
        }
        $release = $this->latest(true);
        $result['to'] = $release['version'];
        if (!$force && !$this->isNewer($release)) {
            $this->say(__('Version {0} is installed, that is the newest release.', $result['from']));
            $result['log'] = $this->log;

            return $result;
        }

        $zipFile = $this->workDir() . '/xlrstats-' . $release['version'] . '.zip';
        $this->download($release, $zipFile);
        try {
            return $this->installZip($zipFile, $result['from']);
        } finally {
            @unlink($zipFile);
        }
    }

    /**
     * Install a release package that is on disk (`bin/cake update --file`, for servers that cannot reach GitHub).
     *
     * @param string $zipFile Release zip (xlrstats-x.y.z.zip)
     * @param string|null $from Installed version (read from VERSION when null)
     * @return array{updated: bool, from: string, to: string, written: int, removed: int, added: int, backup: string, log: array<int, string>}
     * @throws \RuntimeException When the update was not done (nothing was changed, or every change was undone)
     */
    public function installZip(string $zipFile, ?string $from = null): array
    {
        $result = ['updated' => false, 'from' => $from ?? $this->installedVersion(), 'to' => '', 'written' => 0, 'removed' => 0, 'added' => 0, 'backup' => '', 'log' => []];
        $blockers = $this->blockers();
        if ($blockers) {
            throw new RuntimeException(implode(' ', $blockers));
        }
        @set_time_limit(0);
        ignore_user_abort(true);
        $lock = fopen($this->workDir() . '/update.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException(__('Another update is running right now.'));
        }
        $stage = $this->workDir() . '/stage';
        try {
            $this->removeTree($stage);
            $files = $this->unpack($zipFile, $stage);
            $result['to'] = trim((string)file_get_contents($stage . '/VERSION'));
            if (!preg_match('/^\d+(\.\d+){1,3}$/', $result['to'])) {
                throw new RuntimeException(__('The release has no valid VERSION file. Nothing was changed.'));
            }
            $this->checkPlatform($stage);
            $plan = $this->plan($stage, $files);
            $this->checkWritable($plan);
            $result['backup'] = $this->backup($result['from']);
            [$result['written'], $result['removed'], $result['added']] = $this->apply($stage, $plan);
        } finally {
            $this->removeTree($stage);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $this->clearCaches();
        $result['updated'] = true;
        $this->say(__('Updated from {0} to {1}: {2} files written, {3} removed, {4} pictures added.', $result['from'], $result['to'], $result['written'], $result['removed'], $result['added']));
        $result['log'] = $this->log;
        \Cake\Log\Log::info(sprintf('Updated from %s to %s (%d written, %d removed)', $result['from'], $result['to'], $result['written'], $result['removed']), ['scope' => 'update']);

        return $result;
    }

    /**
     * @param array{zip: string, size: int, sha256: string, version: string} $release Release
     * @param string $file Target
     * @return void
     */
    private function download(array $release, string $file): void
    {
        $this->say(__('Downloading {0} ...', basename($release['zip'])));
        $error = FileDownloader::get($release['zip'], $file, self::MAX_DOWNLOAD, null, self::USER_AGENT);
        if ($error !== null) {
            throw new RuntimeException(__('The download failed: {0}. Nothing was changed.', $error));
        }
        if ($release['size'] > 0 && filesize($file) !== $release['size']) {
            @unlink($file);
            throw new RuntimeException(__('The download is incomplete. Nothing was changed.'));
        }
        if ($release['sha256'] !== '' && !hash_equals($release['sha256'], (string)hash_file('sha256', $file))) {
            @unlink($file);
            throw new RuntimeException(__('The checksum of the download is wrong. Nothing was changed.'));
        }
    }

    /**
     * Unpack an XLRstats release zip into $stage.
     *
     * @param string $zipFile Zip
     * @param string $stage Empty folder
     * @return array<int, string> Relative paths of the files in the release
     */
    public function unpack(string $zipFile, string $stage): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new RuntimeException(__('The download is not a valid zip file. Nothing was changed.'));
        }
        try {
            // the package has one folder around everything (xlrstats-3.1.19/): find it by bin/cake.php
            $prefix = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                if (preg_match('#^((?:[^/]+/)?)bin/cake\.php$#', $name, $m) && $zip->locateName($m[1] . 'src/Application.php') !== false) {
                    $prefix = $m[1];
                    break;
                }
            }
            if ($prefix === null) {
                throw new RuntimeException(__('The download does not look like an XLRstats release. Nothing was changed.'));
            }
            $files = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string)$stat['name']);
                if (!str_starts_with($name, $prefix) || str_ends_with($name, '/')) {
                    continue;
                }
                $rel = substr($name, strlen($prefix));
                if (!self::safeRelative($rel)) {
                    throw new RuntimeException(__('The release contains an unsafe path ({0}). Nothing was changed.', $rel));
                }
                if (self::isKept($rel)) {
                    continue;
                }
                $total += (int)$stat['size'];
                if ($total > self::MAX_UNPACKED) {
                    throw new RuntimeException(__('The release is larger than expected. Nothing was changed.'));
                }
                $target = $stage . '/' . $rel;
                if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0755, true)) {
                    throw new RuntimeException(__('Could not unpack into {0}.', 'tmp/updates'));
                }
                $in = $zip->getStream($name);
                $out = @fopen($target, 'wb');
                if ($in === false || $out === false) {
                    throw new RuntimeException(__('Could not unpack {0}.', $rel));
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
                $files[] = $rel;
            }
        } finally {
            $zip->close();
        }
        if (!in_array('VERSION', $files, true) || !in_array('src/Application.php', $files, true)) {
            throw new RuntimeException(__('The release is incomplete. Nothing was changed.'));
        }

        return $files;
    }

    /**
     * @param string $rel Relative path from a zip
     * @return bool It stays inside the folder of the site
     */
    public static function safeRelative(string $rel): bool
    {
        if ($rel === '' || str_starts_with($rel, '/') || preg_match('#^[A-Za-z]:#', $rel) || str_contains($rel, "\0")) {
            return false;
        }

        return !in_array('..', explode('/', $rel), true);
    }

    /**
     * @param string $rel Relative path
     * @return bool It belongs to the person running the site
     */
    public static function isKept(string $rel): bool
    {
        foreach (self::KEEP as $keep) {
            if ($rel === rtrim($keep, '/') || (str_ends_with($keep, '/') && str_starts_with($rel, $keep))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $rel Relative path
     * @return bool Only added when it does not exist
     */
    private static function isAddOnly(string $rel): bool
    {
        foreach (self::ADD_ONLY as $dir) {
            if (str_starts_with($rel, $dir)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Can this PHP run the new release? (PHP version and extensions from its composer.json)
     *
     * @param string $stage Unpacked release
     * @return void
     */
    private function checkPlatform(string $stage): void
    {
        $composer = json_decode((string)@file_get_contents($stage . '/composer.json'), true);
        $require = is_array($composer) ? (array)($composer['require'] ?? []) : [];
        $missing = [];
        foreach ($require as $package => $constraint) {
            if ($package === 'php' && preg_match('/>=\s*(\d+\.\d+(?:\.\d+)?)/', (string)$constraint, $m) && version_compare(PHP_VERSION, $m[1], '<')) {
                throw new RuntimeException(__('The new release needs PHP {0} or newer; this server runs PHP {1}. Nothing was changed.', $m[1], PHP_VERSION));
            }
            if (str_starts_with((string)$package, 'ext-') && !extension_loaded(substr((string)$package, 4))) {
                $missing[] = substr((string)$package, 4);
            }
        }
        if ($missing) {
            throw new RuntimeException(__('The new release needs these PHP extensions: {0}. Nothing was changed.', implode(', ', $missing)));
        }
    }

    /**
     * What changes: files to write (new or different), pictures to add, files to remove.
     *
     * @param string $stage Unpacked release
     * @param array<int, string> $files Files of the release
     * @return array{write: array<int, string>, add: array<int, string>, remove: array<int, string>}
     */
    public function plan(string $stage, array $files): array
    {
        $plan = ['write' => [], 'add' => [], 'remove' => []];
        $inRelease = array_flip($files);
        foreach ($files as $rel) {
            $target = $this->root . '/' . $rel;
            if (self::isAddOnly($rel)) {
                if (!file_exists($target)) {
                    $plan['add'][] = $rel;
                }
                continue;
            }
            if (!is_file($target) || filesize($target) !== filesize($stage . '/' . $rel)
                || hash_file('sha256', $target) !== hash_file('sha256', $stage . '/' . $rel)) {
                $plan['write'][] = $rel;
            }
        }
        foreach (self::OWNED as $dir) {
            foreach ($this->listFiles($this->root . '/' . $dir) as $rel) {
                if (!isset($inRelease[$rel]) && !self::isKept($rel) && !self::isAddOnly($rel)
                    && !str_ends_with($rel, '/.htaccess') && basename($rel) !== '.gitkeep') {
                    $plan['remove'][] = $rel;
                }
            }
        }
        // VERSION last: an update that stops half way is offered again
        $plan['write'] = array_values(array_diff($plan['write'], ['VERSION']));
        $plan['write'][] = 'VERSION';

        return $plan;
    }

    /**
     * Refuse before anything is touched when a file that changes cannot be written.
     *
     * @param array{write: array<int, string>, add: array<int, string>, remove: array<int, string>} $plan Plan
     * @return void
     */
    private function checkWritable(array $plan): void
    {
        $problems = [];
        foreach (array_merge($plan['write'], $plan['add'], $plan['remove']) as $rel) {
            $target = $this->root . '/' . $rel;
            $dir = dirname($target);
            while (!is_dir($dir) && $dir !== dirname($dir)) {
                $dir = dirname($dir);
            }
            if ((file_exists($target) && !is_writable($target)) || !is_writable($dir)) {
                $problems[] = $rel;
                if (count($problems) >= 5) {
                    break;
                }
            }
        }
        if ($problems) {
            throw new RuntimeException(__('The web server may not change these files: {0}. Nothing was changed. Give its user write access to the folder of the site, or update with bin/upgrade.sh / bin\\upgrade.ps1.', implode(', ', $problems)));
        }
    }

    /**
     * Save the installed program (not logs, cache, sessions or game pictures) as a zip.
     *
     * @param string $version Installed version
     * @return string Path of the backup
     */
    private function backup(string $version): string
    {
        $dir = $this->backupDir();
        $file = $dir . '/xlrstats-' . preg_replace('/[^0-9A-Za-z.]/', '', $version ?: 'unknown') . '-' . date('Ymd-His') . '-before-update.zip';
        $this->say(__('Saving the installed version to {0} ...', $file));
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException(__('Could not write the backup {0}. Nothing was changed.', $file));
        }
        foreach ($this->listFiles($this->root) as $rel) {
            if (preg_match('#^(tmp|logs|\.git|webroot/img/games)/#', $rel)) {
                continue;
            }
            $zip->addFile($this->root . '/' . $rel, $rel);
        }
        if (!$zip->close()) {
            @unlink($file);
            throw new RuntimeException(__('Could not write the backup {0}. Nothing was changed.', $file));
        }
        @chmod($file, 0600);
        $this->pruneBackups($dir);

        return $file;
    }

    /**
     * @return string Folder for backups (outside the web folder when possible)
     */
    public function backupDir(): string
    {
        $candidates = array_filter([
            (string)Configure::read('Xlr.update.backupDir', ''),
            dirname($this->root) . '/xlrstats-backups',
            $this->root . '/tmp/backups',
        ]);
        foreach ($candidates as $dir) {
            $dir = rtrim(str_replace('\\', '/', $dir), '/');
            if ((is_dir($dir) || @mkdir($dir, 0700, true)) && is_writable($dir)) {
                return $dir;
            }
        }
        throw new RuntimeException(__('There is no folder to save a backup in. Nothing was changed.'));
    }

    /**
     * @param string $dir Backup folder
     * @return void
     */
    private function pruneBackups(string $dir): void
    {
        $own = glob($dir . '/xlrstats-*-before-update.zip') ?: [];
        usort($own, fn($a, $b) => filemtime($a) <=> filemtime($b) ?: strcmp($a, $b));
        foreach (array_slice($own, 0, max(0, count($own) - self::KEEP_BACKUPS)) as $old) {
            @unlink($old);
        }
    }

    /**
     * Write the plan. Every replaced or removed file is kept in tmp/updates/rollback first, and put back on failure.
     *
     * @param string $stage Unpacked release
     * @param array{write: array<int, string>, add: array<int, string>, remove: array<int, string>} $plan Plan
     * @return array{0: int, 1: int, 2: int} Written, removed, added
     */
    private function apply(string $stage, array $plan): array
    {
        $rollback = $this->workDir() . '/rollback';
        $this->removeTree($rollback);
        $done = []; // [relative path, had an old file]
        $this->say(__('Installing: {0} files to write, {1} to remove, {2} pictures to add ...', count($plan['write']), count($plan['remove']), count($plan['add'])));
        try {
            foreach (array_merge($plan['add'], $plan['write']) as $rel) {
                $target = $this->root . '/' . $rel;
                $had = is_file($target);
                if ($had) {
                    $this->copyFile($target, $rollback . '/' . $rel);
                }
                $done[] = [$rel, $had];
                if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0755, true)) {
                    throw new RuntimeException(__('Could not create the folder of {0}.', $rel));
                }
                $this->copyFile($stage . '/' . $rel, $target);
            }
            foreach ($plan['remove'] as $rel) {
                $target = $this->root . '/' . $rel;
                $this->copyFile($target, $rollback . '/' . $rel);
                $done[] = [$rel, true];
                if (!@unlink($target)) {
                    throw new RuntimeException(__('Could not remove {0}.', $rel));
                }
            }
        } catch (\Throwable $e) {
            $this->say(__('Writing failed ({0}); putting the old files back ...', $e->getMessage()));
            $restoreFailed = false;
            foreach (array_reverse($done) as [$rel, $had]) {
                $target = $this->root . '/' . $rel;
                try {
                    if ($had) {
                        $this->copyFile($rollback . '/' . $rel, $target);
                    } else {
                        @unlink($target);
                    }
                } catch (\Throwable $restoreError) {
                    $restoreFailed = true;
                    $this->say(__('Could not put back {0}; the old file is in tmp/updates/rollback and in the backup.', $rel));
                }
            }
            if (!$restoreFailed) {
                $this->removeTree($rollback);
            }
            throw new RuntimeException(__('The update failed and was undone: {0}', $e->getMessage()), 0, $e);
        }
        $this->removeTree($rollback);
        // folders that only held removed files
        $dirs = array_unique(array_map(fn(string $rel): string => dirname($rel), $plan['remove']));
        rsort($dirs);
        foreach ($dirs as $dir) {
            while ($dir !== '.' && $dir !== '' && !in_array($dir, self::OWNED, true) && @rmdir($this->root . '/' . $dir)) {
                $dir = dirname($dir);
            }
        }
        foreach ($this->listFiles($this->root . '/bin') as $rel) {
            if ($rel === 'bin/cake' || str_ends_with($rel, '.sh') || str_ends_with($rel, '.py')) {
                @chmod($this->root . '/' . $rel, 0755);
            }
        }

        return [count($plan['write']), count($plan['remove']), count($plan['add'])];
    }

    /**
     * Copy through a temporary file next to the target, then rename (a file is never half written).
     *
     * @param string $from Source
     * @param string $to Target
     * @return void
     */
    private function copyFile(string $from, string $to): void
    {
        if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0755, true)) {
            throw new RuntimeException('cannot create ' . dirname($to));
        }
        $tmp = $to . '.xlr-update';
        if (!@copy($from, $tmp) || !@rename($tmp, $to)) {
            @unlink($tmp);
            throw new RuntimeException('cannot write ' . substr($to, strlen($this->root) + 1));
        }
        @chmod($to, 0644);
    }

    /**
     * @return void
     */
    private function clearCaches(): void
    {
        foreach ($this->listFiles($this->root . '/tmp/cache') as $rel) {
            if (!str_starts_with(basename($rel), '.')) {
                @unlink($this->root . '/' . $rel);
            }
        }
        try {
            Cache::clearAll();
        } catch (\Throwable $e) {
            // the files are gone anyway
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        @unlink($this->workDir() . '/latest.json');
    }

    // ------------------------------------------------------------------------------------------- helpers

    /**
     * @param bool $create Create it when missing
     * @return string tmp/updates (not reachable from the web: tmp/ answers 403)
     */
    private function workDir(bool $create = true): string
    {
        $dir = $this->root . '/tmp/updates';
        if ($create && !is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new RuntimeException(__('The folder tmp/updates cannot be created. Check that tmp/ is writable.'));
        }

        return $dir;
    }

    /**
     * @param string $dir Folder
     * @return array<int, string> Files below it, relative to the site, with /
     */
    private function listFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() || $file->isLink()) {
                $out[] = substr(str_replace('\\', '/', $file->getPathname()), strlen($this->root) + 1);
            }
        }
        sort($out);

        return $out;
    }

    /**
     * @param string $dir Folder to delete (only below tmp/updates)
     * @return void
     */
    private function removeTree(string $dir): void
    {
        if (!is_dir($dir) || !str_starts_with($dir, $this->root . '/tmp/updates/')) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) {
            $file->isDir() && !$file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($dir);
    }

    /**
     * @param string $line Progress line
     * @return void
     */
    private function say(string $line): void
    {
        $this->log[] = $line;
        if ($this->output) {
            ($this->output)($line);
        }
    }
}
