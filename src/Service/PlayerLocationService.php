<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;
use Throwable;

/**
 * "Where our players come from": the places of the players that were seen on the server in the last days, found from
 * the IP address B3 stored for them. Only places and numbers are returned, never names or addresses, so the map can
 * show something useful when nobody is online. The result is cached for an hour.
 */
class PlayerLocationService
{
    use LocatorAwareTrait;

    /** Most IP addresses read per run (a safety limit for very large databases). */
    private const MAX_ROWS = 50000;
    /** Most places returned. */
    private const MAX_PLACES = 400;

    /**
     * @param int $days Players seen in the last N days (0 = all)
     * @return list<array{0: float, 1: float, 2: int, 3: string}> Latitude, longitude, number of players, place name
     */
    public function recentPlaces(int $days): array
    {
        $days = max(0, min(3650, $days));
        $key = 'playerplaces-' . (int)Configure::read('server_id') . '-' . $days;
        $cached = Cache::read($key, '1hour');
        if (is_array($cached)) {
            return $cached;
        }
        $places = $this->build($days);
        Cache::write($key, $places, '1hour');

        return $places;
    }

    /**
     * @param int $days Days
     * @return list<array{0: float, 1: float, 2: int, 3: string}>
     */
    private function build(int $days): array
    {
        $geo = new GeoIpService();
        $groups = [];
        try {
            $query = $this->fetchTable('Players')->find()
                ->select(['Players.ip'])
                ->where(['Players.ip !=' => ''])
                ->limit(self::MAX_ROWS)
                ->disableHydration();
            if ($days > 0) {
                $query->where(['Players.time_edit >=' => time() - $days * 86400]);
            }
            if ((bool)Configure::read('Xlr.hideWorld', true)) {
                $query->where(['Players.guid !=' => 'WORLD']);
            }
            foreach ($query as $row) {
                $ip = trim((string)$row['ip']);
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    continue;
                }
                $lat = $geo->latitude($ip);
                $lng = $geo->longitude($ip);
                if ($lat === '' || $lng === '' || ($lat === GeoIpService::DEFAULT_LATITUDE && $lng === GeoIpService::DEFAULT_LONGITUDE)) {
                    continue;
                }
                // players of the same town are one pin
                $id = round((float)$lat, 1) . ',' . round((float)$lng, 1);
                if (!isset($groups[$id])) {
                    $city = $geo->city($ip);
                    $country = $geo->countryName($ip);
                    $groups[$id] = [round((float)$lat, 2), round((float)$lng, 2), 0, trim($city . ($city !== '' && $country !== '' ? ', ' : '') . $country)];
                }
                $groups[$id][2]++;
            }
        } catch (Throwable $e) {
            return [];
        } finally {
            unset($geo);
        }
        usort($groups, static fn (array $a, array $b): int => $b[2] <=> $a[2]);

        return array_slice(array_values($groups), 0, self::MAX_PLACES);
    }
}
