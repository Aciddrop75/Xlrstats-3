<?php
declare(strict_types=1);

namespace App\Service;

use App\Utility\LegacyShape;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Database\Expression\QueryExpression;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * Queries for the leagues (league view, home page league blocks, awards, last seen, M.I.A.).
 *
 * Formerly spread over LeaguesController, each action repeating the same qualification rules.
 */
class LeagueService
{
    use LocatorAwareTrait;

    private XlrFunctions $xlr;
    private DataTableService $dataTable;

    /**
     * @param \App\Service\XlrFunctions|null $xlr Helper functions
     * @param \App\Service\DataTableService|null $dataTable Data tables handler
     */
    public function __construct(?XlrFunctions $xlr = null, ?DataTableService $dataTable = null)
    {
        $this->xlr = $xlr ?? new XlrFunctions();
        $this->dataTable = $dataTable ?? new DataTableService();
    }

    /**
     * League definition [field, min, max, name, description, color]; league 0 is "all stats".
     *
     * @param int|string $leagueId League number
     * @return array<int, mixed>|null Null for an unknown league
     */
    public function values(int|string $leagueId): ?array
    {
        if ((string)$leagueId === '0') {
            return ['League.skill', 0, 9999999, __('All stats'), __('A complete list of all qualified players.')];
        }
        $leagues = (array)Configure::read('league');

        return $leagues[(int)$leagueId] ?? null;
    }

    /**
     * Map a legacy "League.field" / "Player.field" column to the table alias used by the queries.
     *
     * @param string $legacyField Field as configured in config/xlrstats/leagues.php
     * @return string
     */
    public function column(string $legacyField): string
    {
        if (!preg_match('/^(League|Player)\.([a-z_]+)$/', $legacyField, $m)) {
            throw new \InvalidArgumentException('Invalid league field: ' . $legacyField);
        }

        return ($m[1] === 'League' ? 'Leagues' : 'Players') . '.' . $m[2];
    }

    /**
     * Query returning the qualified players of a league.
     *
     * @param array<int, mixed> $leagueValue League definition
     * @param int $currentTime Unix time
     * @param bool $limitByDays Whether to apply the "max days since last seen" option
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function qualified(array $leagueValue, int $currentTime, bool $limitByDays = true): SelectQuery
    {
        $field = $this->column((string)$leagueValue[0]);
        $query = $this->fetchTable('Leagues')->find()
            ->contain(['Players'])
            ->where(function (QueryExpression $exp) use ($field, $leagueValue) {
                return $exp->between($field, $leagueValue[1], $leagueValue[2]);
            })
            ->where(['Leagues.hide' => 0]);

        if ($leagueValue[0] !== 'Player.connections') {
            $query->where([
                'Players.connections >' => (int)Configure::read('options.min_connections'),
                'Leagues.kills >' => (int)Configure::read('options.min_kills'),
            ]);
        }
        $maxDays = (int)Configure::read('options.max_days');
        if ($limitByDays && $maxDays > 0) {
            $query->where(['Players.time_edit >=' => $currentTime - ($maxDays * 86400)]);
        }
        $this->hideBanned($query, $currentTime);
        $this->hideWorld($query);

        return $query;
    }

    /**
     * Exclude B3's built-in "World" client (guid and pbid WORLD, used for environment kills such as falling or
     * lava) so it never shows up as a player. Switch off with Xlr.hideWorld = false.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query containing the Players association
     * @return void
     */
    public function hideWorld(SelectQuery $query): void
    {
        if (!(bool)Configure::read('Xlr.hideWorld', true)) {
            return;
        }
        $query->where(['Players.guid <>' => 'WORLD', 'Players.pbid <>' => 'WORLD']);
    }

    /**
     * Exclude clients with an active ban (option hide_banned).
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query containing the Players association
     * @param int $currentTime Unix time
     * @return void
     */
    public function hideBanned(SelectQuery $query, int $currentTime): void
    {
        if (!(bool)Configure::read('options.hide_banned')) {
            return;
        }
        $banned = $this->fetchTable('Penalties')->find()
            ->select(['Penalties.client_id'])
            ->distinct()
            ->where([
                'Penalties.type IN' => ['Ban', 'TempBan'],
                'Penalties.inactive' => 0,
                'OR' => ['Penalties.time_expire' => -1, 'Penalties.time_expire >' => $currentTime],
            ]);
        $query->where(['Players.id NOT IN' => $banned]);
    }

    /**
     * DataTables data of a league ("leaguesJson").
     *
     * @param int|string $leagueId League number
     * @param array<string, mixed> $params DataTables request parameters
     * @param int|null $currentTime Unix time (default now)
     * @return array<string, mixed>|null DataTables response, null for an unknown league
     */
    public function json(int|string $leagueId, array $params = [], ?int $currentTime = null): ?array
    {
        $leagueValue = $this->values($leagueId);
        if ($leagueValue === null) {
            return null;
        }
        $currentTime ??= (int)gmdate('U');
        $query = $this->qualified($leagueValue, $currentTime)->orderBy(['Leagues.skill' => 'DESC']);
        $columns = [
            'Players.name', 'Leagues.skill', 'Leagues.ratio', 'Leagues.kills', 'Leagues.deaths', 'Leagues.teamkills',
            'Leagues.winstreak', 'Leagues.rounds', 'Leagues.suicides', 'Leagues.teamdeaths', 'Leagues.losestreak',
            'Players.connections', 'Players.ip', 'Players.group_bits', 'Leagues.id',
        ];
        // Without paging parameters (home page blocks) only the first 5 players are returned.
        if (!isset($params['iDisplayLength'])) {
            $params['iDisplayLength'] = 5;
            $params['iDisplayStart'] = 0;
        }
        $data = $this->dataTable->respond($this->fetchTable('Leagues'), $query, $columns, $params);

        foreach ($data['aaData'] as $i => $row) {
            array_unshift($row, 'pos#');
            // indexes: 4 = kills, 2 = skill, 13 = ip, 14 = group_bits
            $row[] = $this->xlr->getRank($row[4]);
            $row[] = $this->xlr->getLeague($row[2]);
            $row[] = $this->xlr->getFlag($row[13]);
            $row[] = $this->xlr->getLevel($row[14]);
            $data['aaData'][$i] = $row;
        }

        return $data;
    }

    /**
     * Position of a player within a league, ordered by skill. Replaces the MySQL user-variable ranking of
     * the original (which is not portable and not allowed by strict SQL modes).
     *
     * @param int|string $leagueId League number
     * @param int|string $playerStatId xlr_playerstats id
     * @param int|null $currentTime Unix time (default now)
     * @return int|null Position (1 = best), null when the player does not take part in the league
     */
    public function rankInLeague(int|string $leagueId, int|string $playerStatId, ?int $currentTime = null): ?int
    {
        $leagueValue = $this->values($leagueId);
        if ($leagueValue === null) {
            return null;
        }
        $currentTime ??= (int)gmdate('U');
        $player = $this->qualified($leagueValue, $currentTime)
            ->select(['skill' => 'Leagues.skill'])
            ->where(['Leagues.id' => (int)$playerStatId])
            ->disableHydration()
            ->first();
        if (!$player) {
            return null;
        }
        $better = $this->qualified($leagueValue, $currentTime)
            ->where(['Leagues.skill >' => $player['skill']])
            ->count();

        return $better + 1;
    }

    /**
     * Data for the league blocks on the home page: [DataTables response, number of rows].
     *
     * @param int $leagueNumber League number
     * @return array{0: array<string, mixed>, 1: int}
     */
    public function populated(int $leagueNumber): array
    {
        $data = $this->json($leagueNumber, []) ?? ['aaData' => []];

        return [$data, count($data['aaData'])];
    }

    /**
     * Awards of a league (cached for an hour): list of the best players per category.
     *
     * @param int|string $leagueId League number
     * @param int|null $currentTime Unix time
     * @return array<int, array<string, mixed>|null> Legacy shaped rows, one per award
     */
    public function awards(int|string $leagueId = 0, ?int $currentTime = null): array
    {
        $leagueValue = $this->values($leagueId);
        if ($leagueValue === null) {
            return [];
        }
        $currentTime ??= (int)gmdate('U');
        $cacheKey = 'leagueawards-' . (int)Configure::read('server_id') . '-' . (int)$leagueId;
        $data = Cache::read($cacheKey, '1hour');
        if ($data) {
            return $data;
        }

        $data = [];
        foreach (['skill', 'kills', 'ratio', 'winstreak', 'rounds'] as $field) {
            $query = $this->qualified($leagueValue, $currentTime)
                ->select(['Players.name', 'Leagues.' . $field, 'Leagues.id'])
                ->orderBy(['Leagues.' . $field => 'DESC'])
                ->limit(1)
                ->disableHydration();
            $row = $query->first();
            $data[] = $row ? LegacyShape::row($row, 'League') : null;
        }
        $query = $this->qualified($leagueValue, $currentTime);
        $efficiency = $query->newExpr('Leagues.kills / Leagues.rounds');
        $row = $query
            ->select(['Players.name', 'Leagues.id', 'efficiency' => $efficiency])
            ->orderBy(['efficiency' => 'DESC'])
            ->limit(1)
            ->disableHydration()
            ->first();
        $data[] = $row ? LegacyShape::row($row, 'League', ['efficiency']) : null;

        Cache::write($cacheKey, $data, '1hour');

        return $data;
    }

    /**
     * Players that have not been seen for more than max_days days (the "M.I.A." list).
     *
     * @param int|string $leagueId League number
     * @param bool $random Random order instead of by skill
     * @param int $limit Number of players
     * @param int|null $currentTime Unix time
     * @return array{0: array<int, array<string, mixed>>, 1: int}|null Null when the max_days option is not set
     */
    public function mia(int|string $leagueId = 0, bool $random = false, int $limit = 15, ?int $currentTime = null): ?array
    {
        $leagueValue = $this->values($leagueId);
        $maxDays = (int)Configure::read('options.max_days');
        if ($leagueValue === null || $maxDays <= 0) {
            return null;
        }
        $currentTime ??= (int)gmdate('U');
        $query = $this->qualified($leagueValue, $currentTime, false)
            ->where(['Players.time_edit <' => $currentTime - ($maxDays * 86400)]);
        $query->orderBy($random ? [$query->func()->rand()] : ['Leagues.skill' => 'DESC'])->limit(max(1, $limit));
        $rows = LegacyShape::rows($query->disableHydration()->all(), 'League');

        return [$rows, count($rows)];
    }

    /**
     * Most recently seen players of a league.
     *
     * @param int|string $leagueId League number
     * @param int $limit Number of players
     * @param int|null $currentTime Unix time
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    public function lastSeen(int|string $leagueId = 0, int $limit = 15, ?int $currentTime = null): array
    {
        $leagueValue = $this->values($leagueId);
        if ($leagueValue === null) {
            return [[], 0];
        }
        $currentTime ??= (int)gmdate('U');
        $query = $this->qualified($leagueValue, $currentTime, false)
            ->orderBy(['Players.time_edit' => 'DESC'])
            ->limit(max(1, $limit));
        $rows = LegacyShape::rows($query->disableHydration()->all(), 'League');

        return [$rows, count($rows)];
    }
}
