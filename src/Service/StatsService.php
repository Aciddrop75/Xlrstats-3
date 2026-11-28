<?php
declare(strict_types=1);

namespace App\Service;

use App\Utility\LegacyShape;
use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Statistics queries shared by several pages: single player, top maps / weapons, hit zones, history, achievements.
 */
class StatsService
{
    use LocatorAwareTrait;

    private const MAP_ACTIONS = ['kills', 'deaths', 'teamkills', 'teamdeaths', 'suicides'];

    /**
     * A player with its B3 client record in the legacy shape ['PlayerStat' => [...], 'Player' => [...]].
     *
     * @param int|string|null $playerStatId xlr_playerstats id
     * @return array<string, array<string, mixed>>|null Null when the player does not exist
     */
    public function player(int|string|null $playerStatId): ?array
    {
        if (!ctype_digit((string)$playerStatId)) {
            return null;
        }
        $row = $this->fetchTable('PlayerStats')->find()
            ->contain(['Players'])
            ->where(['PlayerStats.id' => (int)$playerStatId])
            ->disableHydration()
            ->first();

        return $row ? LegacyShape::row($row, 'PlayerStat') : null;
    }

    /**
     * @param string $action Column: kills, teamkills, suicides (map/weapon totals)
     * @param string $tableAlias MapStats or WeaponStats
     * @param int $count Number of items
     * @return array<string, int> Name => total (plus "Other" for the remainder)
     */
    private function topOf(string $tableAlias, string $action, int $count): array
    {
        $this->checkAction($action);
        $table = $this->fetchTable($tableAlias);
        $rows = $table->find()
            ->select(['name' => $tableAlias . '.name', 'total' => $tableAlias . '.' . $action])
            ->orderBy([$tableAlias . '.' . $action => 'DESC'])
            ->limit($count)
            ->disableHydration()
            ->all();
        $top = [];
        foreach ($rows as $row) {
            if ($row['total'] > 0) {
                $top[$row['name']] = $row['total'];
            }
        }
        $query = $table->find();
        $totals = $query->select(['totals' => $query->func()->sum($tableAlias . '.' . $action)])->disableHydration()->first();
        $other = (float)($totals['totals'] ?? 0) - array_sum($top);
        if ($other > 0) {
            $top['Other'] = $other;
        }

        return $top;
    }

    /**
     * @param string $action kills, teamkills or suicides
     * @param int $count Number of maps
     * @return array<string, int|float>
     */
    public function topMaps(string $action = 'kills', int $count = 5): array
    {
        return $this->topOf('MapStats', $action, $count);
    }

    /**
     * @param string $action kills, teamkills or suicides
     * @param int $count Number of weapons
     * @return array<string, int|float>
     */
    public function topWeapons(string $action = 'kills', int $count = 5): array
    {
        return $this->topOf('WeaponStats', $action, $count);
    }

    /**
     * Top maps or weapons of one player.
     *
     * @param string $usageAlias PlayerMaps or PlayerWeapons
     * @param string $assoc MapStats or WeaponStats
     * @param int|string $playerId xlr_playerstats id
     * @param string $action kills, deaths, teamkills, teamdeaths or suicides
     * @param int $count Number of items
     * @return array<string, int|float>
     */
    private function playerTopOf(string $usageAlias, string $assoc, int|string $playerId, string $action, int $count): array
    {
        $this->checkAction($action);
        $player = $this->player($playerId);
        $total = (float)($player['PlayerStat'][$action] ?? 0);
        $rows = $this->fetchTable($usageAlias)->find()
            ->select([$usageAlias . '.' . $action, $assoc . '.name'])
            ->leftJoinWith($assoc)
            ->where([$usageAlias . '.player_id' => (int)$playerId])
            ->orderBy([$usageAlias . '.' . $action => 'DESC'])
            ->limit($count)
            ->disableHydration()
            ->all();
        $top = [];
        foreach ($rows as $row) {
            $value = $row[$action];
            if ($value > 0) {
                $top[(string)$row['_matchingData'][$assoc]['name']] = $value;
            }
        }
        $other = $total - array_sum($top);
        if ($other > 0) {
            $top['Other'] = $other;
        }

        return $top;
    }

    /**
     * @param int|string $playerId xlr_playerstats id
     * @param string $action Column
     * @param int $count Number of maps
     * @return array<string, int|float>
     */
    public function playerTopMaps(int|string $playerId, string $action = 'kills', int $count = 5): array
    {
        return $this->playerTopOf('PlayerMaps', 'MapStats', $playerId, $action, $count);
    }

    /**
     * @param int|string $playerId xlr_playerstats id
     * @param string $action Column
     * @param int $count Number of weapons
     * @return array<string, int|float>
     */
    public function playerTopWeapons(int|string $playerId, string $action = 'kills', int $count = 5): array
    {
        return $this->playerTopOf('PlayerWeapons', 'WeaponStats', $playerId, $action, $count);
    }

    /**
     * @param string $action Column name coming from code
     * @return void
     */
    private function checkAction(string $action): void
    {
        if (!in_array($action, self::MAP_ACTIONS, true)) {
            throw new \InvalidArgumentException('Invalid action: ' . $action);
        }
    }

    /**
     * Players with the most kills on a map or with a weapon (top 10, hidden players excluded).
     *
     * @param string $usageAlias PlayerMaps or PlayerWeapons
     * @param string $foreignKey map_id or weapon_id
     * @param int|string $id Map or weapon id
     * @return array<int, array<string, mixed>> Legacy rows ['PlayerMap' => ..., 'PlayerStat' => [..., 'Player' => ...]]
     */
    public function topPlayersFor(string $usageAlias, string $foreignKey, int|string $id): array
    {
        $legacy = $usageAlias === 'PlayerMaps' ? 'PlayerMap' : 'PlayerWeapon';
        $rows = $this->fetchTable($usageAlias)->find()
            ->contain(['PlayerStats' => ['Players']])
            ->where([$usageAlias . '.' . $foreignKey => (int)$id, 'PlayerStats.hide' => 0])
            ->orderBy([$usageAlias . '.kills' => 'DESC'])
            ->limit(10)
            ->disableHydration()
            ->all();

        return LegacyShape::rows($rows, $legacy);
    }

    /**
     * Hit zones of a player with the share of the kills per zone.
     *
     * @param int|string $playerId xlr_playerstats id
     * @return array<int, array<string, mixed>>
     */
    public function hitZones(int|string $playerId): array
    {
        $rows = $this->fetchTable('PlayerHitZones')->find()
            ->contain(['BodyParts'])
            ->where(['PlayerHitZones.player_id' => (int)$playerId])
            ->orderBy(['PlayerHitZones.kills' => 'DESC'])
            ->disableHydration()
            ->all();
        $hitZones = LegacyShape::rows($rows, 'PlayerHitZone');
        $total = 0;
        foreach ($hitZones as $zone) {
            $total += (int)$zone['PlayerHitZone']['kills'];
        }
        foreach ($hitZones as $i => $zone) {
            $hitZones[$i]['PlayerHitZone']['percentage'] = $total > 0 ? $zone['PlayerHitZone']['kills'] / $total : 0;
        }

        return $hitZones;
    }

    /**
     * Monthly or weekly history of a player.
     *
     * @param string $alias MonthlyStats or WeeklyStats
     * @param int|string $playerStatId xlr_playerstats id
     * @return array<int, array<string, mixed>>
     */
    public function history(string $alias, int|string $playerStatId): array
    {
        $player = $this->player($playerStatId);
        if (!$player) {
            return [];
        }
        $legacy = $alias === 'MonthlyStats' ? 'MonthlyStat' : 'WeeklyStat';
        $rows = $this->fetchTable($alias)->find()
            ->where([$alias . '.client_id' => (int)$player['Player']['id']])
            ->disableHydration()
            ->all();

        return LegacyShape::rows($rows, $legacy);
    }

    /**
     * Online times of a player (B3 ctime plugin).
     *
     * @param int|string $playerStatId xlr_playerstats id
     * @return array<int, array<string, mixed>>|null Null when the ctime table is not available
     */
    public function activity(int|string $playerStatId): ?array
    {
        $player = $this->player($playerStatId);
        if (!$player) {
            return null;
        }
        try {
            $rows = $this->fetchTable('PlayerActivities')->find()
                ->where(['PlayerActivities.guid' => $player['Player']['guid']])
                ->orderBy(['PlayerActivities.came' => 'ASC'])
                ->disableHydration()
                ->all();

            return LegacyShape::rows($rows, 'PlayerActivity');
        } catch (\Cake\Database\Exception\QueryException | \PDOException) {
            return null;
        }
    }

    /**
     * Achievements of a player: total kills per configured achievement weapon group plus the top weapons.
     *
     * @param int|string $playerId xlr_playerstats id
     * @return array<string, int|float|string>
     */
    public function achievements(int|string $playerId): array
    {
        $list = (array)Configure::read('achievements');
        $limitIndividualWeapons = max(0, 100 - count($list));
        $achievements = [];
        $table = $this->fetchTable('PlayerWeapons');
        foreach ($list as $key => $weaponName) {
            $query = $table->find()->leftJoinWith('WeaponStats');
            $row = $query
                ->select(['totalkills' => $query->func()->sum('PlayerWeapons.kills')])
                ->where(['PlayerWeapons.player_id' => (int)$playerId, 'WeaponStats.name IN' => array_map('strval', (array)$weaponName) ?: ['']])
                ->disableHydration()
                ->first();
            $achievements[$key] = (int)($row['totalkills'] ?? 0);
        }
        if ($limitIndividualWeapons > 0) {
            $rows = $table->find()
                ->select(['PlayerWeapons.kills', 'WeaponStats.name'])
                ->leftJoinWith('WeaponStats')
                ->where(['PlayerWeapons.player_id' => (int)$playerId])
                ->orderBy(['PlayerWeapons.kills' => 'DESC'])
                ->limit($limitIndividualWeapons)
                ->disableHydration()
                ->all();
            foreach ($rows as $row) {
                $achievements[(string)$row['_matchingData']['WeaponStats']['name']] = $row['kills'];
            }
        }

        return $achievements;
    }
}
