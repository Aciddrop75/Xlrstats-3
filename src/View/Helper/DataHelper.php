<?php
declare(strict_types=1);

namespace App\View\Helper;

use App\Service\FeedService;
use App\Service\LeagueService;
use App\Service\OpponentService;
use App\Service\PenaltyService;
use App\Service\ServerStatusService;
use App\Service\XlrFunctions;
use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\View\Helper;

/**
 * Gives templates access to the data services. This replaces the CakePHP 2 "requestAction" calls
 * the original templates used to load data for elements.
 */
class DataHelper extends Helper
{
    use LocatorAwareTrait;

    /**
     * @var array<string, string>
     */
    private array $serverNames = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $memo = [];

    /**
     * Display name of a server (default: the current server).
     *
     * @param int|string|null $serverId Server id
     * @return string
     */
    public function serverName(int|string|null $serverId = null): string
    {
        $serverId ??= Configure::read('server_id');
        $key = (string)$serverId;

        return $this->serverNames[$key] ??= $this->fetchTable('Servers')->serverName($serverId);
    }

    /**
     * @param int|string $leagueId League id (0 = all)
     * @param int $limit Maximum number of rows
     * @return array<int, array<string, mixed>>
     */
    public function lastSeen(int|string $leagueId = 0, int $limit = 15): array
    {
        return (new LeagueService())->lastSeen($leagueId, $limit);
    }

    /**
     * @param int|string $leagueId League id (0 = all)
     * @param bool $random Random order
     * @param int $limit Maximum number of rows
     * @return array<int, array<string, mixed>>|null
     */
    public function mia(int|string $leagueId = 0, bool $random = false, int $limit = 15): ?array
    {
        return (new LeagueService())->mia($leagueId, $random, $limit);
    }

    /**
     * @param int|string $leagueId League id (0 = all)
     * @return array<string, mixed>
     */
    public function awards(int|string $leagueId = 0): array
    {
        return (new LeagueService())->awards($leagueId);
    }

    /**
     * Players of a league as the DataTables JSON structure (used by the top skill element).
     *
     * @param int|string $leagueId League id
     * @param array<string, mixed> $params DataTables parameters
     * @return array<string, mixed>|null
     */
    public function leagueJson(int|string $leagueId, array $params = []): ?array
    {
        return (new LeagueService())->json($leagueId, $params);
    }

    /**
     * @param int|string $playerId Player id
     * @return array<int, array<string, mixed>>
     */
    public function opponentShortList(int|string $playerId): array
    {
        return (new OpponentService())->shortList($playerId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function wallOfShame(): array
    {
        return (new PenaltyService())->wallOfShame();
    }

    /**
     * @param int|string|null $serverId Server id
     * @return array<string, mixed>
     */
    public function serverInfo(int|string|null $serverId = null): array
    {
        $key = 'info' . ($serverId ?? '');

        return $this->memo[$key] ??= (new ServerStatusService())->info($serverId);
    }

    /**
     * @param int|string|null $serverId Server id
     * @return array<string, array<int, array<string, array<string, mixed>>>>
     */
    public function serverPlayers(int|string|null $serverId = null): array
    {
        return (new ServerStatusService())->players($serverId);
    }

    /**
     * Names of the players currently on the server.
     *
     * @param int|string|null $serverId Server id
     * @return array<int, string>
     */
    public function serverPlayerNames(int|string|null $serverId = null): array
    {
        $xlr = new XlrFunctions();
        $names = [];
        foreach ($this->serverPlayers($serverId) as $players) {
            foreach ($players as $player) {
                $names[] = $xlr->fixName($player['ServerPlayer']['Name'] ?? '');
            }
        }

        return $names;
    }

    /**
     * Soldiers registered by a user.
     *
     * @param int|string|null $userId User id
     * @return array<int, array<string, mixed>>
     */
    public function userSoldiers(int|string|null $userId): array
    {
        return $this->fetchTable('UserSoldiers')->listUserSoldiers($userId);
    }

    /**
     * @param string $feedId Key in globals.developmentfeed
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}|null
     */
    public function developmentFeed(string $feedId = 'development'): ?array
    {
        return (new FeedService())->development($feedId);
    }

    /**
     * @param string $feedId Key in globals.feed (empty for the default news feed)
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}|null
     */
    public function newsFeed(string $feedId = ''): ?array
    {
        return (new FeedService())->news($feedId);
    }
}
