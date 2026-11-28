<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;

/**
 * Locates IP addresses (country, city, position).
 *
 * Preferred source: a current MaxMind DB city file (`tmp/geoip/city.mmdb`, DB-IP City Lite or GeoLite2), downloaded by
 * `bin/cake geoip update` / `bin/cake cron` (see GeoIpUpdater). Fallback when that file is missing or unreadable: the
 * old GeoIP.dat and GeoLiteCity.dat files that ship in webroot/ (legacy format, no longer updated by anyone).
 *
 * The databases are opened lazily and closed at the end of the request.
 */
class GeoIpService
{
    /**
     * Default map position returned when an address cannot be located (middle of the Atlantic).
     */
    public const DEFAULT_LATITUDE = '41.766667';
    public const DEFAULT_LONGITUDE = '-50.233333';

    /**
     * @var \GeoIP|null
     */
    private ?object $country = null;

    /**
     * @var \GeoIP|null
     */
    private ?object $city = null;

    /**
     * @var \App\Service\MmdbReader|null
     */
    private ?MmdbReader $mmdb = null;

    private bool $mmdbTried = false;

    /**
     * @var bool
     */
    private static bool $loaded = false;

    /**
     * Folder with the downloaded database and its state file.
     *
     * @return string
     */
    public static function dataDir(): string
    {
        return TMP . 'geoip' . DS;
    }

    /**
     * The MaxMind DB city file (Xlr.geoip.file overrides the default location).
     *
     * @return string
     */
    public static function cityFile(): string
    {
        $configured = trim((string)Configure::read('Xlr.geoip.file', ''));

        return $configured !== '' ? $configured : self::dataDir() . 'city.mmdb';
    }

    /**
     * Credit line the data licence asks for, when the downloaded database is in use.
     *
     * @return array{text: string, url: string, label: string}|null
     */
    public static function credit(): ?array
    {
        static $credit = false;
        if ($credit !== false) {
            return $credit;
        }
        $credit = null;
        $state = GeoIpUpdater::readState();
        if (is_file(self::cityFile()) && !empty($state['provider'])) {
            $credit = match ($state['provider']) {
                'dbip' => ['text' => '', 'url' => 'https://db-ip.com', 'label' => 'IP Geolocation by DB-IP'],
                'maxmind' => ['text' => 'This product includes GeoLite2 data created by MaxMind, available from ',
                    'url' => 'https://www.maxmind.com', 'label' => 'https://www.maxmind.com'],
                default => null,
            };
        }

        return $credit;
    }

    /**
     * @return \App\Service\MmdbReader|null The current city database, null when there is none (legacy files are used then)
     */
    public function mmdb(): ?MmdbReader
    {
        if (!$this->mmdbTried) {
            $this->mmdbTried = true;
            $file = self::cityFile();
            if (!is_file($file)) {
                GeoIpUpdater::startIfMissing();
            }
            if (is_file($file)) {
                try {
                    $this->mmdb = new MmdbReader($file);
                } catch (\Throwable $e) {
                    \Cake\Log\Log::warning('GeoIP database ignored: ' . $e->getMessage(), ['scope' => 'geoip']);
                    $this->mmdb = null;
                }
            }
        }

        return $this->mmdb;
    }

    /**
     * Normalised location data of an address from the MaxMind DB file.
     *
     * @param string|null $address IP address
     * @return array{country_code: string, country_name: string, city: string, region: string, latitude: ?float, longitude: ?float}|null
     */
    private function mmdbRecord(?string $address): ?array
    {
        $db = $this->mmdb();
        if ($db === null || !$this->isIp($address)) {
            return null;
        }
        try {
            $data = $db->get((string)$address);
        } catch (\Throwable $e) {
            return null;
        }
        if (!$data) {
            return null;
        }
        $name = static function ($node): string {
            if (!is_array($node) || empty($node['names']) || !is_array($node['names'])) {
                return '';
            }

            return (string)($node['names']['en'] ?? reset($node['names']));
        };
        $country = $data['country'] ?? $data['registered_country'] ?? [];
        $location = $data['location'] ?? [];

        return [
            'country_code' => strtoupper((string)($country['iso_code'] ?? '')),
            'country_name' => $name($country),
            'city' => $name($data['city'] ?? null),
            'region' => $name($data['subdivisions'][0] ?? null),
            'latitude' => isset($location['latitude']) ? (float)$location['latitude'] : null,
            'longitude' => isset($location['longitude']) ? (float)$location['longitude'] : null,
        ];
    }

    /**
     * Load the legacy MaxMind include files once.
     *
     * @return void
     */
    private static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        $dir = ROOT . DS . 'lib' . DS . 'geoip' . DS;
        require_once $dir . 'geoip.inc';
        require_once $dir . 'geoipcity.inc';
        require_once $dir . 'geoipregionvars.php';
        self::$loaded = true;
    }

    /**
     * @return string Path of the database files
     */
    private function dataFile(string $name): string
    {
        return WWW_ROOT . $name;
    }

    /**
     * @return \GeoIP|null
     */
    private function countryDb(): ?object
    {
        if ($this->country === null) {
            self::load();
            $file = $this->dataFile('GeoIP.dat');
            if (!is_file($file)) {
                return null;
            }
            $this->country = geoip_open($file, GEOIP_STANDARD);
        }

        return $this->country;
    }

    /**
     * @return \GeoIP|null
     */
    private function cityDb(): ?object
    {
        if ($this->city === null) {
            self::load();
            $file = $this->dataFile('GeoLiteCity.dat');
            if (!is_file($file)) {
                return null;
            }
            $this->city = geoip_open($file, GEOIP_STANDARD);
        }

        return $this->city;
    }

    /**
     * @param string|null $address IP address
     * @return string Two letter country code or "-" when unknown
     */
    public function countryCode(?string $address): string
    {
        if ($this->mmdb() !== null) {
            $code = $this->mmdbRecord($address)['country_code'] ?? '';

            return $code !== '' && is_file(WWW_ROOT . 'img' . DS . 'flags' . DS . strtolower($code) . '.gif') ? $code : '-';
        }
        $db = $this->countryDb();
        if ($db === null || !$this->isIp($address)) {
            return '-';
        }
        $code = geoip_country_code_by_addr($db, (string)$address);

        return $code === null || $code === '' ? '-' : (string)$code;
    }

    /**
     * @param string|null $address IP address
     * @return string Country name or "Unknown"
     */
    public function countryName(?string $address): string
    {
        if ($this->mmdb() !== null) {
            $name = $this->mmdbRecord($address)['country_name'] ?? '';

            return $name !== '' ? $name : 'Unknown';
        }
        $db = $this->countryDb();
        if ($db === null || !$this->isIp($address)) {
            return 'Unknown';
        }
        $name = geoip_country_name_by_addr($db, (string)$address);

        return $name === null || $name === '' ? 'Unknown' : (string)$name;
    }

    /**
     * @param string|null $address IP address
     * @return object|null City record
     */
    private function record(?string $address): ?object
    {
        $db = $this->cityDb();
        if ($db === null || !$this->isIp($address)) {
            return null;
        }
        $record = GeoIP_record_by_addr($db, (string)$address);

        return empty($record) ? null : $record;
    }

    /**
     * @param string|null $address IP address
     * @return string
     */
    public function latitude(?string $address): string
    {
        if ($this->mmdb() !== null) {
            $lat = $this->mmdbRecord($address)['latitude'] ?? null;

            return $lat === null ? self::DEFAULT_LATITUDE : (string)$lat;
        }
        $record = $this->record($address);

        return $record ? (string)$record->latitude : self::DEFAULT_LATITUDE;
    }

    /**
     * @param string|null $address IP address
     * @return string
     */
    public function longitude(?string $address): string
    {
        if ($this->mmdb() !== null) {
            $lng = $this->mmdbRecord($address)['longitude'] ?? null;

            return $lng === null ? self::DEFAULT_LONGITUDE : (string)$lng;
        }
        $record = $this->record($address);

        return $record ? (string)$record->longitude : self::DEFAULT_LONGITUDE;
    }

    /**
     * @param string|null $address IP address
     * @return string "lat,lng"
     */
    public function position(?string $address): string
    {
        return $this->latitude($address) . ',' . $this->longitude($address);
    }

    /**
     * @param string|null $address IP address
     * @return string
     */
    public function city(?string $address): string
    {
        if ($this->mmdb() !== null) {
            $city = $this->mmdbRecord($address)['city'] ?? '';

            return $city !== '' ? $city : 'Unknown';
        }
        $record = $this->record($address);

        return $record ? $this->toUtf8((string)$record->city) : 'Unknown';
    }

    /**
     * @param string|null $address IP address
     * @return string
     */
    public function region(?string $address): string
    {
        if ($this->mmdb() !== null) {
            $region = $this->mmdbRecord($address)['region'] ?? '';

            return $region !== '' ? $region : 'Unknown';
        }
        $record = $this->record($address);
        if (!$record) {
            return 'Unknown';
        }
        global $GEOIP_REGION_NAME;
        $region = $GEOIP_REGION_NAME[$record->country_code][$record->region] ?? '';

        return $region === '' ? 'Unknown' : $this->toUtf8((string)$region);
    }

    /**
     * @param string|null $address IP address
     * @return string
     */
    public function country(?string $address): string
    {
        if ($this->mmdb() !== null) {
            return $this->countryName($address);
        }
        $record = $this->record($address);

        return $record ? $this->toUtf8((string)$record->country_name) : 'Unknown';
    }

    /**
     * The MaxMind legacy databases store latin1 strings.
     *
     * @param string $value Value from the database
     * @return string
     */
    private function toUtf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') && !preg_match('/[\x80-\xFF]/', $value)
            ? $value
            : mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * @param string|null $address Value to test
     * @return bool
     */
    private function isIp(?string $address): bool
    {
        return $address !== null && $address !== '' && filter_var($address, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Release the opened database files.
     */
    public function __destruct()
    {
        $this->mmdb?->close();
        if ($this->country !== null) {
            geoip_close($this->country);
        }
        if ($this->city !== null) {
            geoip_close($this->city);
        }
    }
}
