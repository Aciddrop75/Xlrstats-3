<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Live server information (name, map, players online...) from the B3 status plugin: either the
 * current_svars / current_clients tables of the B3 database or the B3 status XML file.
 */
class ServerStatusService
{
    use LocatorAwareTrait;

    private XlrFunctions $xlr;

    /**
     * @param \App\Service\XlrFunctions|null $xlr Helper functions
     */
    public function __construct(?XlrFunctions $xlr = null)
    {
        $this->xlr = $xlr ?? new XlrFunctions();
    }

    /**
     * @param int|string $serverId Server id
     * @return string|null The XML status URL, null when the status tables are used
     */
    private function statusUrl(int|string $serverId): ?string
    {
        $url = Configure::read('servers.' . $serverId . '.statusurl');

        return $url === null || $url === '' || $url === 'none' ? null : (string)$url;
    }

    /**
     * Default values when the server status is not available.
     *
     * @param int|string $serverId Server id
     * @return array<string, string|null>
     */
    private function emptyInfo(int|string $serverId): array
    {
        return [
            'sv_hostname' => '',
            'serverDescription' => Configure::read('servers.' . $serverId . '.slogan'),
            'Ip' => '0.0.0.0',
            'Port' => '0000',
            'Map' => 'Not Available',
            'OnlinePlayers' => '-',
            'sv_maxclients' => '-',
            'Rounds' => '-',
            'totalplayers' => 'Not Available',
            'totalkills' => 'Not Available',
        ];
    }

    /**
     * Server status: variables of the status plugin plus statistics of the XLRstats database.
     *
     * @param int|string|null $serverId Server id, default the current server
     * @return array<string, mixed>
     */
    public function info(int|string|null $serverId = null): array
    {
        $serverId ??= Configure::read('server_id');
        $url = $this->statusUrl($serverId);
        $result = $url === null ? $this->infoFromTable($serverId) : $this->infoFromXml($serverId, $url);

        $this->rememberServerName($serverId, (string)($result['sv_hostname'] ?? ''));

        $players = $this->fetchTable('PlayerStats');
        $result['total_players'] = $players->find()->count();
        $query = $players->find();
        $totals = $query->select(['total_kills' => $query->func()->sum('PlayerStats.kills')])->disableHydration()->first();
        $result['total_kills'] = $totals['total_kills'] ?? 0;
        $result['server_country_code'] = strtolower($this->xlr->geoIp()->countryCode((string)$result['Ip']));
        $result['server_location'] = $this->xlr->geoIp()->countryName((string)$result['Ip']);

        $weapon = $this->fetchTable('WeaponStats')->find()->orderBy(['WeaponStats.kills' => 'DESC'])->disableHydration()->first();
        $result['favorite_weapon'] = $weapon['name'] ?? 'n.a.';
        $result['favorite_weapon_id'] = $weapon['id'] ?? '';

        $maps = $this->fetchTable('MapStats');
        $current = $maps->find()->where(['MapStats.name' => (string)$result['Map']])->disableHydration()->first();
        $result['current_map_id'] = $current['id'] ?? '';
        $favorite = $maps->find()->orderBy(['MapStats.rounds' => 'DESC'])->disableHydration()->first();
        $result['favorite_map'] = $favorite['name'] ?? 'n.a.';
        $result['favorite_map_id'] = $favorite['id'] ?? '';

        return $result;
    }

    /**
     * Keep the name the game server reports as the alternative server name (only written when it changed).
     *
     * @param int|string $serverId Server id
     * @param string $hostname Name reported by the game server
     * @return void
     */
    private function rememberServerName(int|string $serverId, string $hostname): void
    {
        $hostname = trim($hostname);
        if ($hostname === '' || $hostname === (string)Configure::read('servers.' . $serverId . '.servername_a')) {
            return;
        }
        $this->fetchTable('Servers')->updateAll(['servername_a' => mb_substr($hostname, 0, 255)], ['id' => (int)$serverId]);
        Configure::write('servers.' . $serverId . '.servername_a', $hostname);
    }

    /**
     * @param int|string $serverId Server id
     * @return array<string, mixed>
     */
    private function infoFromTable(int|string $serverId): array
    {
        $result = $this->emptyInfo($serverId);
        try {
            $rows = $this->fetchTable('ServerInfo')->find()
                ->select(['name' => 'ServerInfo.name', 'value' => 'ServerInfo.value'])
                ->disableHydration()
                ->all();
            foreach ($rows as $row) {
                $result[$row['name']] = $row['value'];
            }
            $listed = $this->fetchTable('ServerPlayers')->find()->count();
            $result['OnlinePlayersReported'] = $result['OnlinePlayers'] ?? null;
            if ($listed > 0 || !isset($result['OnlinePlayers']) || (int)$result['OnlinePlayers'] === 0) {
                $result['OnlinePlayers'] = $listed;
            }
        } catch (\Throwable) {
            $result['serverDescription'] = 'Current status of this server is not available.';
        }

        return $result;
    }

    /**
     * @param int|string $serverId Server id
     * @param string $url Status XML url
     * @return array<string, mixed>
     */
    private function infoFromXml(int|string $serverId, string $url): array
    {
        $result = $this->emptyInfo($serverId);
        try {
            $document = (new RemoteXml())->fetch($url);
            $game = $document['B3Status']['Game'] ?? null;
            if (!$game) {
                return $result;
            }
            foreach ($game as $key => $value) {
                if (is_string($key) && str_starts_with($key, '@')) {
                    $result[substr($key, 1)] = $value;
                }
            }
            $data = $game['Data'] ?? [];
            if ($data && !array_is_list($data)) {
                $data = [$data];
            }
            foreach ($data as $item) {
                if (isset($item['@Name'])) {
                    $result[$item['@Name']] = $item['@Value'] ?? '';
                }
            }
            $this->useListedPlayerCount($result, $document['B3Status']['Clients']['Client'] ?? null);
        } catch (\Throwable) {
            $result['serverDescription'] = 'Current status of this server is not available.';
        }

        return $result;
    }

    /**
     * The number of players is the number of players that are listed, so the figure in the header always matches the
     * tables and the map. The count that the status plugin reports itself (`OnlinePlayers`) is kept as
     * `OnlinePlayersReported`, and is only used when the plugin does not send a client list at all.
     *
     * @param array<string, mixed> $result Server information, changed
     * @param mixed $clients The `Client` elements of the status XML, or null when there are none
     * @return void
     */
    private function useListedPlayerCount(array &$result, mixed $clients): void
    {
        $reported = $result['OnlinePlayers'] ?? null;
        $result['OnlinePlayersReported'] = $reported;
        if (is_array($clients) && $clients !== []) {
            $result['OnlinePlayers'] = array_is_list($clients) ? count($clients) : 1;
        } elseif ($reported === null || $reported === '' || $reported === '-' || (int)$reported === 0) {
            $result['OnlinePlayers'] = 0; // the plugin lists nobody and does not claim anybody
        }
    }

    /**
     * Players currently on the server, grouped by team: team => [['ServerPlayer' => [...]], ...].
     *
     * @param int|string|null $serverId Server id, default the current server
     * @return array<string, array<int, array<string, array<string, mixed>>>>
     */
    public function players(int|string|null $serverId = null): array
    {
        $serverId ??= Configure::read('server_id');
        $url = $this->statusUrl($serverId);

        return $url === null ? $this->playersFromTable() : $this->playersFromXml($url);
    }

    /**
     * @return array<string, array<int, array<string, array<string, mixed>>>>
     */
    private function playersFromTable(): array
    {
        try {
            $table = $this->fetchTable('ServerPlayers');
            $teams = [];
            $teamIds = $table->find()->select(['Team' => 'ServerPlayers.Team'])->distinct()->orderBy(['ServerPlayers.Team' => 'ASC'])
                ->disableHydration()->all()->extract('Team')->toList();
            foreach ($teamIds as $team) {
                $rows = $table->find()->where(['ServerPlayers.Team' => $team])->orderBy(['ServerPlayers.Score' => 'DESC'])
                    ->disableHydration()->all();
                foreach ($rows as $row) {
                    $teams[(string)$team][] = ['ServerPlayer' => $row];
                }
            }

            return $teams;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param string $url Status XML url
     * @return array<string, array<int, array<string, array<string, mixed>>>>
     */
    private function playersFromXml(string $url): array
    {
        try {
            $document = (new RemoteXml())->fetch($url);
            $clients = $document['B3Status']['Clients'] ?? null;
            if (!$clients || !isset($clients['Client'])) {
                return [];
            }
            $list = $clients['Client'];
            if (!array_is_list($list)) {
                $list = [$list];
            }
            $teams = [];
            foreach ($list as $client) {
                $player = [];
                foreach ($client as $key => $value) {
                    if (is_string($key) && str_starts_with($key, '@')) {
                        $player[trim($key, '@')] = $value;
                    }
                }
                $teams[(string)($client['@Team'] ?? '0')][] = ['ServerPlayer' => $player];
            }
            ksort($teams);

            return $teams;
        } catch (\Throwable) {
            return [];
        }
    }
}
