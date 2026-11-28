<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Throwable;

/**
 * Downloads and installs a current IP geolocation database (city level, MaxMind DB format).
 *
 * Providers:
 *  - dbip    DB-IP "IP to City Lite" (free, no account, monthly, CC BY 4.0: needs a credit link, shown in the footer)
 *  - maxmind MaxMind GeoLite2 City (free account + license key, twice a week, GeoLite2 EULA)
 *  - off     never download, keep what is there (or the old files in webroot/)
 *
 * Settings (config/app_local.php):
 *   'Xlr' => ['geoip' => ['provider' => 'dbip', 'auto' => true, 'accountId' => '', 'licenseKey' => '']]
 * (more: 'file' = path of your own .mmdb file, 'dbipUrl' / 'maxmindUrl' = your own https mirror)
 *
 * The new file is downloaded next to the old one, checked (it must open, be a city database and find well known
 * addresses) and only then moved into place, so a failed or broken download never changes what the site uses.
 */
class GeoIpUpdater
{
    public const DBIP_URL = 'https://download.db-ip.com/free/dbip-city-lite-%s.mmdb.gz';
    public const MAXMIND_URL = 'https://download.maxmind.com/geoip/databases/GeoLite2-City/download?suffix=tar.gz';
    private const MAX_DOWNLOAD = 400 * 1024 * 1024;
    private const MAX_UNPACKED = 900 * 1024 * 1024;
    /** Do not ask the provider more often than this (seconds), also after a failure. */
    private const CHECK_INTERVAL = 12 * 3600;

    /**
     * @return array{provider: string, auto: bool, accountId: string, licenseKey: string, dbipUrl: string, maxmindUrl: string}
     */
    public static function settings(): array
    {
        $cfg = (array)Configure::read('Xlr.geoip', []);
        // what is saved on the Dashboard page "Map & location data" (config/location.json) wins over config/app_local.php
        $cfg = LocationSettings::all() + $cfg;
        $provider = strtolower((string)($cfg['provider'] ?? 'dbip'));
        if (!in_array($provider, ['dbip', 'maxmind', 'off'], true)) {
            $provider = 'dbip';
        }

        return [
            'provider' => $provider,
            'auto' => (bool)($cfg['auto'] ?? true),
            'accountId' => trim((string)($cfg['accountId'] ?? '')),
            'licenseKey' => trim((string)($cfg['licenseKey'] ?? '')),
            // Advanced: your own mirror (https only). dbipUrl must contain %s where the month (YYYY-MM) goes.
            'dbipUrl' => (string)($cfg['dbipUrl'] ?? self::DBIP_URL),
            'maxmindUrl' => (string)($cfg['maxmindUrl'] ?? self::MAXMIND_URL),
        ];
    }

    /**
     * Save the choice of provider and the MaxMind login without editing any file by hand.
     *
     * @param array<string, mixed> $input provider (dbip, maxmind, off), auto (bool), accountId, licenseKey
     * @return string|null Problem, null when saved
     */
    public static function saveSettings(array $input): ?string
    {
        $provider = strtolower(trim((string)($input['provider'] ?? 'dbip')));
        if (!in_array($provider, ['dbip', 'maxmind', 'off'], true)) {
            return 'Unknown provider.';
        }
        $account = trim((string)($input['accountId'] ?? ''));
        $key = trim((string)($input['licenseKey'] ?? ''));
        if ($account !== '' && !preg_match('/^\d{1,12}$/', $account)) {
            return 'The MaxMind account ID is a number (it is shown in your MaxMind account portal).';
        }
        if ($key !== '' && !preg_match('/^[A-Za-z0-9_]{8,80}$/', $key)) {
            return 'The license key may only contain letters, digits and underscores.';
        }
        if ($provider === 'maxmind' && ($account === '' || $key === '')) {
            return 'MaxMind needs both the account ID and the license key. Use DB-IP if you do not want to create a MaxMind account.';
        }
        $problem = LocationSettings::save([
            'provider' => $provider,
            'auto' => !empty($input['auto']),
            'accountId' => $account,
            'licenseKey' => $key,
        ]);
        if ($problem !== null) {
            return $problem;
        }
        // a new choice must be tried at once, not after the 12 hour pause
        $state = self::readState();
        unset($state['checked_at'], $state['checked_provider']);
        if ($state) {
            self::writeState($state);
        }

        return null;
    }

    /**
     * @return string Result of the last run (written by update())
     */
    private static function lastRunFile(): string
    {
        return GeoIpService::dataDir() . 'last-run.json';
    }

    /**
     * @return array{status: string, message: string, at: int}|null Outcome of the last update run, or null
     */
    public static function lastRun(): ?array
    {
        $raw = is_file(self::lastRunFile()) ? @file_get_contents(self::lastRunFile()) : false;
        $data = $raw === false ? null : json_decode($raw, true);

        return is_array($data) && isset($data['status'], $data['message']) ? $data + ['at' => 0] : null;
    }

    /**
     * @return bool True while an update is running (in cron, in a shell or in the background)
     */
    public static function isRunning(): bool
    {
        $file = GeoIpService::dataDir() . 'update.lock';
        if (!is_file($file)) {
            return false;
        }
        $handle = @fopen($file, 'c');
        if ($handle === false) {
            return false;
        }
        $free = flock($handle, LOCK_EX | LOCK_NB);
        if ($free) {
            flock($handle, LOCK_UN);
        }
        fclose($handle);

        return !$free;
    }

    /**
     * Start `bin/cake geoip update` as a separate process, so a download of 100+ MB never runs inside a web request.
     *
     * @param bool $force Download even when the newest release is installed
     * @return bool False when no process could be started (functions disabled, no PHP command line program found)
     */
    public static function startBackground(bool $force = true): bool
    {
        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        if (!function_exists('proc_open') || in_array('proc_open', $disabled, true)) {
            return false;
        }
        $php = null;
        $candidates = [PHP_BINARY];
        $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . (DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php');
        foreach ($candidates as $candidate) {
            // under Apache or PHP-FPM, PHP_BINARY is the server program, not the command line program
            if ($candidate && is_file($candidate) && preg_match('/^php(\d[\d.]*)?(\.exe)?$/i', basename($candidate))) {
                $php = $candidate;
                break;
            }
        }
        if ($php === null) {
            return false;
        }
        $dir = GeoIpService::dataDir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $args = [$php, ROOT . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'cake.php', 'geoip', 'update'];
        if ($force) {
            $args[] = '--force';
        }
        $log = $dir . 'background.log';
        if (DIRECTORY_SEPARATOR === '\\') {
            $cmd = 'start "" /B ' . implode(' ', array_map(static fn (string $a): string => '"' . $a . '"', $args))
                . ' > "' . $log . '" 2>&1';
            $process = @proc_open($cmd, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        } else {
            $cmd = 'nohup ' . implode(' ', array_map('escapeshellarg', $args)) . ' > ' . escapeshellarg($log) . ' 2>&1 &';
            $process = @proc_open(['/bin/sh', '-c', $cmd], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        }
        if (!is_resource($process)) {
            return false;
        }
        foreach ($pipes as $pipe) {
            @fclose($pipe);
        }
        // the shell returns at once (the command runs in the background); do not wait for it
        @proc_close($process);

        return true;
    }

    /**
     * Safety net for installations where nothing has downloaded the location database yet (for example after an
     * upgrade with an older upgrade script): start the download in the background, but only once in six hours.
     * Called from web requests that need the database; does nothing when the file exists, when downloads are
     * switched off, or when your own file is configured.
     *
     * @return void
     */
    public static function startIfMissing(): void
    {
        try {
            if (PHP_SAPI === 'cli' || trim((string)Configure::read('Xlr.geoip.file', '')) !== '' || is_file(GeoIpService::cityFile())) {
                return;
            }
            $settings = self::settings();
            if ($settings['provider'] === 'off' || !$settings['auto']) {
                return;
            }
            $dir = GeoIpService::dataDir();
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                return;
            }
            $marker = $dir . 'autostart.txt';
            if (is_file($marker) && time() - (int)@filemtime($marker) < 6 * 3600) {
                return;
            }
            if (@file_put_contents($marker, (string)time()) === false || self::isRunning()) {
                return;
            }
            self::startBackground(false);
        } catch (Throwable $e) {
            // never break a page because of this
        }
    }

    /**
     * @return string Path of the state file
     */
    public static function stateFile(): string
    {
        return GeoIpService::dataDir() . 'state.json';
    }

    /**
     * @return array<string, mixed> What the last successful update recorded (provider, release, build, size, ...)
     */
    public static function readState(): array
    {
        $raw = is_file(self::stateFile()) ? @file_get_contents(self::stateFile()) : false;
        $state = $raw === false ? null : json_decode($raw, true);

        return is_array($state) ? $state : [];
    }

    /**
     * @param array<string, mixed> $state State to keep
     * @return void
     */
    private static function writeState(array $state): void
    {
        $tmp = self::stateFile() . '.tmp';
        if (@file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false) {
            @rename($tmp, self::stateFile());
        }
    }

    /**
     * Describe the database that is in use.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $file = GeoIpService::cityFile();
        $state = self::readState();
        $info = [
            'settings' => self::settings(),
            'file' => $file,
            'present' => is_file($file),
            'state' => $state,
            'readable' => false,
            'type' => null,
            'build' => null,
            'size' => is_file($file) ? (int)filesize($file) : 0,
            'error' => null,
            'legacy' => is_file(WWW_ROOT . 'GeoLiteCity.dat'),
        ];
        if ($info['present']) {
            try {
                $reader = new MmdbReader($file);
                $meta = $reader->metadata();
                $info['readable'] = true;
                $info['type'] = (string)($meta['database_type'] ?? '');
                $info['build'] = isset($meta['build_epoch']) ? gmdate('Y-m-d', (int)$meta['build_epoch']) : null;
                $reader->close();
            } catch (Throwable $e) {
                $info['error'] = $e->getMessage();
            }
        }

        return $info;
    }

    /**
     * Look an address up in the installed database (for `bin/cake geoip lookup`).
     *
     * @param string $address IP address
     * @return array<string, mixed>|null
     */
    public function lookup(string $address): ?array
    {
        $reader = (new GeoIpService())->mmdb();

        return $reader?->get($address);
    }

    /**
     * Install a new database when there is one.
     *
     * @param bool $force Ignore the age and the check interval
     * @param string|null $provider Override the configured provider (dbip or maxmind)
     * @return array{status: string, message: string}
     *   status: updated, current (already the newest), skipped (off or too early), error
     */
    public function update(bool $force = false, ?string $provider = null): array
    {
        $settings = self::settings();
        $provider = $provider !== null && $provider !== '' ? strtolower($provider) : $settings['provider'];
        if ($provider === 'off') {
            return ['status' => 'skipped', 'message' => 'GeoIP updates are switched off (Xlr.geoip.provider = off).'];
        }
        if (!in_array($provider, ['dbip', 'maxmind'], true)) {
            return ['status' => 'error', 'message' => 'Unknown provider "' . $provider . '" (use dbip or maxmind).'];
        }
        if ($provider === 'maxmind' && ($settings['accountId'] === '' || $settings['licenseKey'] === '')) {
            return ['status' => 'error', 'message' => 'MaxMind needs an account ID and a license key: enter them in the Dashboard under Map & location data, or run bin/cake geoip setup.'];
        }
        if (!function_exists('gzopen')) {
            return ['status' => 'error', 'message' => 'PHP extension zlib is missing (enable extension=zlib in php.ini).'];
        }
        $dir = GeoIpService::dataDir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return ['status' => 'error', 'message' => 'Cannot create ' . $dir . ' (check the permissions of tmp/).'];
        }
        $lock = @fopen($dir . 'update.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return ['status' => 'skipped', 'message' => 'Another update is running.'];
        }
        try {
            $result = $this->run($provider, $settings, $force, $dir);
        } catch (Throwable $e) {
            $result = ['status' => 'error', 'message' => $e->getMessage()];
        }
        try {
            // so the Dashboard can show what happened in a run that nobody watched
            if ($result['status'] !== 'skipped') {
                @file_put_contents(self::lastRunFile(), json_encode($result + ['at' => time()]));
            }

            return $result;
        } finally {
            foreach (['download.part', 'city.new'] as $leftover) {
                if (is_file($dir . $leftover)) {
                    @unlink($dir . $leftover);
                }
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @param string $provider dbip or maxmind
     * @param array<string, mixed> $settings Settings
     * @param bool $force Force
     * @param string $dir Data folder
     * @return array{status: string, message: string}
     */
    private function run(string $provider, array $settings, bool $force, string $dir): array
    {
        $state = self::readState();
        $present = is_file(GeoIpService::cityFile());
        $sameProvider = ($state['provider'] ?? '') === $provider && $present;
        $now = time();

        $checkedProvider = (string)($state['checked_provider'] ?? $state['provider'] ?? '');
        if (!$force && $checkedProvider === $provider && $now - (int)($state['checked_at'] ?? 0) < self::CHECK_INTERVAL) {
            return ['status' => 'skipped', 'message' => 'Checked less than 12 hours ago.'];
        }
        if (!$force && $sameProvider) {
            if ($provider === 'maxmind' && $now - (int)($state['downloaded_at'] ?? 0) < 6 * 86400) {
                return ['status' => 'current', 'message' => 'The GeoLite2 database is less than a week old.'];
            }
        }

        $part = $dir . 'download.part';
        $new = $dir . 'city.new';
        $release = '';

        if ($provider === 'dbip') {
            $months = [gmdate('Y-m'), gmdate('Y-m', strtotime('first day of last month'))];
            if ($sameProvider && !$force && ($state['release'] ?? '') === $months[0]) {
                self::writeState(['checked_at' => $now, 'checked_provider' => $provider] + $state);

                return ['status' => 'current', 'message' => 'Already have the ' . $months[0] . ' release.'];
            }
            $error = 'no release found';
            foreach ($months as $month) {
                if ($sameProvider && !$force && ($state['release'] ?? '') === $month) {
                    self::writeState(['checked_at' => $now, 'checked_provider' => $provider] + $state);

                    return ['status' => 'current', 'message' => 'Already have the ' . $month . ' release (the new one is not out yet).'];
                }
                $error = FileDownloader::get(sprintf($settings['dbipUrl'], $month), $part, self::MAX_DOWNLOAD);
                if ($error === null) {
                    $release = $month;
                    break;
                }
            }
            if ($release === '') {
                self::writeState(['checked_at' => $now, 'checked_provider' => $provider] + $state);

                return ['status' => 'error', 'message' => 'Download from db-ip.com failed: ' . $error];
            }
            $problem = $this->gunzip($part, $new);
        } else {
            $error = FileDownloader::get($settings['maxmindUrl'], $part, self::MAX_DOWNLOAD, $settings['accountId'] . ':' . $settings['licenseKey']);
            if ($error !== null) {
                self::writeState(['checked_at' => $now, 'checked_provider' => $provider] + $state);

                return ['status' => 'error', 'message' => 'Download from maxmind.com failed: ' . $error
                    . ($error === 'HTTP 401' ? ' (check accountId and licenseKey)' : '')];
            }
            $problem = $this->untar($part, $new, 'GeoLite2-City.mmdb');
        }
        if ($problem !== null) {
            return ['status' => 'error', 'message' => $problem];
        }
        @unlink($part);

        $problem = $this->check($new);
        if ($problem !== null) {
            return ['status' => 'error', 'message' => 'The downloaded file was rejected: ' . $problem . ' The old database was kept.'];
        }

        $target = GeoIpService::cityFile();
        if (is_file($target)) {
            @unlink($target);
        }
        if (!@rename($new, $target)) {
            // Windows keeps files open that a web request is reading: try once more after a moment.
            usleep(500000);
            clearstatcache();
            if (is_file($target)) {
                @unlink($target);
            }
            if (!@rename($new, $target)) {
                return ['status' => 'error', 'message' => 'Could not put the new database in place (file in use?). Try again later.'];
            }
        }
        $reader = new MmdbReader($target);
        $meta = $reader->metadata();
        $reader->close();
        self::writeState([
            'provider' => $provider,
            'release' => $release !== '' ? $release : gmdate('Y-m', (int)($meta['build_epoch'] ?? $now)),
            'build_epoch' => (int)($meta['build_epoch'] ?? 0),
            'downloaded_at' => $now,
            'checked_at' => $now,
            'checked_provider' => $provider,
            'size' => (int)filesize($target),
        ]);

        return ['status' => 'updated', 'message' => sprintf(
            'Installed the %s city database (built %s, %.1f MB).',
            $provider === 'dbip' ? 'DB-IP' : 'GeoLite2',
            gmdate('Y-m-d', (int)($meta['build_epoch'] ?? $now)),
            filesize($target) / 1048576
        )];
    }

    /**
     * A usable city database: opens, says "City", and knows some well known addresses.
     *
     * @param string $file Candidate file
     * @return string|null Problem, null when the file is fine
     */
    public function check(string $file): ?string
    {
        if (!is_file($file) || filesize($file) < 1024 * 1024) {
            return 'it is too small to be a city database.';
        }
        try {
            $reader = new MmdbReader($file);
            $type = (string)($reader->metadata()['database_type'] ?? '');
            if (stripos($type, 'city') === false) {
                return 'it is a "' . $type . '" database, not a city database.';
            }
            $hits = 0;
            foreach (['8.8.8.8', '1.1.1.1', '81.2.69.142', '2001:4860:4860::8888'] as $ip) {
                $record = $reader->get($ip);
                if (!empty($record['country']['iso_code']) || !empty($record['registered_country']['iso_code'])) {
                    $hits++;
                }
            }
            $reader->close();
            if ($hits < 2) {
                return 'well known addresses were not found in it.';
            }
        } catch (Throwable $e) {
            return $e->getMessage() . '.';
        }

        return null;
    }

    /**
     * @param string $source .gz file
     * @param string $target Output file
     * @return string|null Problem
     */
    private function gunzip(string $source, string $target): ?string
    {
        $in = @gzopen($source, 'rb');
        $out = @fopen($target, 'wb');
        if ($in === false || $out === false) {
            return 'Cannot unpack the download.';
        }
        $size = 0;
        while (!gzeof($in)) {
            $chunk = gzread($in, 262144);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $size += strlen($chunk);
            if ($size > self::MAX_UNPACKED) {
                fclose($out);
                gzclose($in);

                return 'The unpacked file is unexpectedly large.';
            }
            fwrite($out, $chunk);
        }
        gzclose($in);
        fclose($out);

        return $size > 0 ? null : 'The download was empty or not a gzip file.';
    }

    /**
     * Copy one file out of a .tar.gz (own tar reader, no phar extension needed).
     *
     * @param string $source .tar.gz file
     * @param string $target Output file
     * @param string $wanted File name to extract (any folder)
     * @return string|null Problem
     */
    private function untar(string $source, string $target, string $wanted): ?string
    {
        $in = @gzopen($source, 'rb');
        if ($in === false) {
            return 'Cannot open the download (not a .tar.gz file?).';
        }
        $read = static function (int $length) use ($in): string {
            $data = '';
            while (strlen($data) < $length && !gzeof($in)) {
                $chunk = gzread($in, $length - strlen($data));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $data .= $chunk;
            }

            return $data;
        };
        $result = 'The archive does not contain ' . $wanted . '.';
        while (true) {
            $header = $read(512);
            if (strlen($header) < 512 || trim($header, "\0") === '') {
                break;
            }
            $name = rtrim(substr($header, 0, 100), "\0");
            $prefix = rtrim(substr($header, 345, 155), "\0");
            $size = (int)octdec(trim(substr($header, 124, 12), "\0 "));
            $type = substr($header, 156, 1);
            $isFile = $type === '0' || $type === "\0";
            $base = basename(($prefix !== '' ? $prefix . '/' : '') . $name);
            if ($isFile && $base === $wanted && $size > 0 && $size <= self::MAX_UNPACKED) {
                $out = @fopen($target, 'wb');
                if ($out === false) {
                    $result = 'Cannot write the unpacked file.';
                    break;
                }
                $left = $size;
                while ($left > 0) {
                    $chunk = $read(min($left, 262144));
                    if ($chunk === '') {
                        break;
                    }
                    fwrite($out, $chunk);
                    $left -= strlen($chunk);
                }
                fclose($out);
                $result = $left === 0 ? '' : 'The archive is incomplete.';
                break;
            }
            $skip = (int)(ceil($size / 512) * 512);
            while ($skip > 0) {
                $chunk = $read(min($skip, 262144));
                if ($chunk === '') {
                    break 2;
                }
                $skip -= strlen($chunk);
            }
        }
        gzclose($in);

        return $result === '' ? null : $result;
    }
}
