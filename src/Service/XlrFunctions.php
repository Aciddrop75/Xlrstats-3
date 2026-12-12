<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;

/**
 * Pure helper functions of XLRstats (ranks, levels, leagues, flags, name sanitation).
 * Formerly the XlrFunctionsComponent.
 */
class XlrFunctions
{
    private ?GeoIpService $geoIp = null;

    /**
     * @param \App\Service\GeoIpService|null $geoIp GeoIP service
     */
    public function __construct(?GeoIpService $geoIp = null)
    {
        $this->geoIp = $geoIp;
    }

    /**
     * A web address that is safe to put into a link: an absolute http(s) address, or a path on this site that starts
     * with a single "/". Anything else (javascript:, data:, "//host", text with spaces or quotes) gives null.
     * Use it for every address that an administrator can type into an option (home link, dispute link, footer links).
     *
     * @param mixed $url Address
     * @return string|null The address, trimmed, or null if it is empty or not safe
     */
    public static function safeUrl(mixed $url): ?string
    {
        if (!is_string($url)) {
            return null;
        }
        $url = trim($url);
        if ($url === '' || preg_match('/[\s"\'<>`\\\\]|[\x00-\x1f\x7f]/', $url)) {
            return null;
        }
        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '//') ? null : $url;
        }
        if (!preg_match('#^https?://[^/?\#]+#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return $url;
    }

    /**
     * @return \App\Service\GeoIpService
     */
    public function geoIp(): GeoIpService
    {
        return $this->geoIp ??= new GeoIpService();
    }

    /**
     * Rank identifier for a number of kills (ranks are configured in config/xlrstats/ranks.php).
     *
     * @param int|float|string|null $kills Number of kills
     * @return int
     */
    public function getRank(int|float|string|null $kills): int
    {
        $kills = (float)$kills;
        $result = 0;
        foreach ((array)Configure::read('rank') as $rank => $value) {
            if ($value[1] <= $kills) {
                $result = (int)$rank;
            }
        }

        return $result;
    }

    /**
     * Kills still needed for the next rank and the progress in percent, or false for the highest rank.
     *
     * @param int|float|string|null $kills Number of kills
     * @return array<string, int|float>|false
     */
    public function getRankProgress(int|float|string|null $kills): array|false
    {
        $kills = (float)$kills;
        $currentRank = $this->getRank($kills);
        $ranks = (array)Configure::read('rank');
        $highestRank = array_key_last($ranks);
        if ($currentRank === $highestRank || !isset($ranks[$currentRank + 1])) {
            return false;
        }
        $killsForCurrentRank = (float)$ranks[$currentRank][1];
        $killsForNextRank = (float)$ranks[$currentRank + 1][1];
        $span = $killsForNextRank - $killsForCurrentRank;

        return [
            'kills_needed' => $killsForNextRank - $kills,
            'progress' => $span > 0 ? (($kills - $killsForCurrentRank) / $span) * 100 : 100,
        ];
    }

    /**
     * Flag image name (lowercase country code) and country name for an IP address.
     *
     * @param string|null $ip IP address
     * @return array{0: string, 1: string}
     */
    public function getFlag(?string $ip): array
    {
        if ($ip === null || $ip === '') {
            return ['-', __('Unknown')];
        }

        return [strtolower($this->geoIp()->countryCode($ip)), $this->geoIp()->countryName($ip)];
    }

    /**
     * Player level for a group_bits value (levels are configured in config/xlrstats/levels.php).
     *
     * @param int|string|null $groupBits B3 group bits
     * @return array{level: int, name: string}
     */
    public function getLevel(int|string|null $groupBits): array
    {
        $playerLevel = ['level' => 0, 'name' => __('Undefined Level')];
        foreach ((array)Configure::read('level') as $key => $value) {
            if ((string)$groupBits === (string)$value[0]) {
                $playerLevel['level'] = $key;
                $playerLevel['name'] = $value[1];
            }
        }

        return $playerLevel;
    }

    /**
     * League identifier for a skill value, or -1 when the skill is in no league.
     *
     * @param int|float|string|null $skill Skill
     * @return int
     */
    public function getLeague(int|float|string|null $skill = 0): int
    {
        $skill = (float)$skill;
        $result = -1;
        foreach ((array)Configure::read('league') as $l => $v) {
            if ($v[0] === 'League.skill' && $v[1] < $skill && $skill < $v[2]) {
                $result = (int)$l;
            }
        }

        return $result;
    }

    /**
     * Replace a name by a fixed name or the default name and make it safe to display in HTML.
     *
     * @param string|null $playerName Name
     * @param string|null $fixedName Overriding name
     * @param string $defaultName Name used when empty
     * @return string
     */
    public function fixName(?string $playerName, ?string $fixedName = '', string $defaultName = 'Unknown Soldier'): string
    {
        if ($fixedName !== null && $fixedName !== '') {
            $playerName = $fixedName;
        }
        if ($playerName === null || $playerName === '') {
            $playerName = $defaultName;
        }

        return $this->sanitizeMe($playerName);
    }

    /**
     * @param string|null $str Value from the database
     * @return string HTML-safe value
     */
    public function sanitizeMe(?string $str): string
    {
        return htmlentities((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
