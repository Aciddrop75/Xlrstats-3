<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Settings that are saved from the Dashboard page "Map & location data" (and by `bin/cake geoip setup`)
 * in config/location.json, so nobody has to edit config/app_local.php. Upgrades keep the file.
 * Values saved here win over the same settings in config/app_local.php.
 *
 * Keys: provider, auto, accountId, licenseKey (IP location data) and mapStyle, cartoKey, stadiaKey, customUrl,
 * customAttribution, recentDays (map background and the "where players come from" layer).
 */
class LocationSettings
{
    private const KEYS = [
        'provider', 'auto', 'accountId', 'licenseKey',
        'mapStyle', 'cartoKey', 'stadiaKey', 'customUrl', 'customAttribution', 'recentDays',
    ];

    /**
     * @return string
     */
    public static function file(): string
    {
        return CONFIG . 'location.json';
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        $raw = is_file(self::file()) ? @file_get_contents(self::file()) : false;
        $data = $raw === false ? null : json_decode($raw, true);

        return is_array($data) ? array_intersect_key($data, array_flip(self::KEYS)) : [];
    }

    /**
     * Change some of the settings and keep the others.
     *
     * @param array<string, mixed> $changes New values by key
     * @return string|null Problem, null when saved
     */
    public static function save(array $changes): ?string
    {
        $data = array_replace(self::all(), array_intersect_key($changes, array_flip(self::KEYS)));
        $file = self::file();
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (@file_put_contents($file, $json . "\n") === false) {
            return 'Cannot write ' . $file . '. Make the file (or the config folder) writable for the web server user.';
        }
        // the file holds license keys: only the owner reads it
        @chmod($file, 0600);

        return null;
    }
}
