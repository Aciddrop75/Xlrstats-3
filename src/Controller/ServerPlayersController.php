<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\ServerStatusService;
use Cake\Core\Configure;

/**
 * Players currently on the game server, grouped by team, with their positions on the map.
 */
class ServerPlayersController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $status = new ServerStatusService();
        $result = $status->players(Configure::read('server_id'));
        $geoIp = $this->xlr->geoIp();
        $stats = $this->fetchTable('PlayerStats');

        $positions = [];
        foreach ($result as $team => $players) {
            foreach ($players as $k => $player) {
                $server = $player['ServerPlayer'];
                $ip = (string)($server['IP'] ?? '');
                $positions[] = [
                    'client' => $this->xlr->fixName($server['Name'] ?? ''),
                    'latitude' => $geoIp->latitude($ip),
                    'longitude' => $geoIp->longitude($ip),
                ];
                $server['flag'] = $this->xlr->getFlag($ip);
                $stat = isset($server['DBID']) && ctype_digit((string)$server['DBID'])
                    ? $stats->find()->where(['PlayerStats.client_id' => (int)$server['DBID']])->disableHydration()->first()
                    : null;
                if ($stat) {
                    $server['playerstats_id'] = $stat['id'];
                    $server['rank'] = $this->xlr->getRank($stat['kills']);
                    $server['skilleague'] = $this->xlr->getLeague($stat['skill']);
                    $server['skill'] = $stat['skill'];
                }
                $result[$team][$k]['ServerPlayer'] = $server;
            }
        }
        $serverInfo = $status->info();
        $this->set('serverPlayers', $result);
        $this->set('playerPositions', $positions);
        $this->set('serverLocation', $geoIp->position((string)$serverInfo['Ip']));
        $mapSettings = $this->mapSettings();
        $this->set('mapSettings', $mapSettings);
        // where the players of the last days come from: the map is never empty when nobody is online
        $this->set('recentPlaces', $mapSettings['enabled'] && $mapSettings['recent']
            ? (new \App\Service\PlayerLocationService())->recentPlaces($mapSettings['recentDays'])
            : []);
    }

    /**
     * Map settings with safe defaults (Dashboard page "Map & location data", then Xlr.map in config).
     * The background comes from \App\Service\MapStyles; a style whose key is missing shows the key-less dark map.
     *
     * @return array{enabled: bool, tiles: string, attribution: string, zoom: int, players: bool, dark: bool, maxZoom: int, subdomains: string, recent: bool, recentDays: int}
     */
    private function mapSettings(): array
    {
        $cfg = array_filter((array)Configure::read('Xlr.map', []), static fn ($v): bool => $v !== '' && $v !== null);
        $saved = \App\Service\LocationSettings::all();
        $style = (string)(($saved['mapStyle'] ?? '') !== '' ? $saved['mapStyle'] : ($cfg['style'] ?? 'dark'));
        // values from config/app_local.php are used for what was not saved on the Dashboard page
        foreach (['cartoKey', 'stadiaKey', 'customUrl', 'customAttribution'] as $name) {
            if (($saved[$name] ?? '') === '' && isset($cfg[$name])) {
                $saved[$name] = $cfg[$name];
            }
        }
        if ($style === 'custom' && ($saved['customUrl'] ?? '') === '' && isset($cfg['tileUrl'])) {
            $saved['customUrl'] = $cfg['tileUrl'];
        }
        $resolved = \App\Service\MapStyles::resolve($style, $saved);

        // The switches are options (Dashboard > Options); config values only apply when the option does not exist.
        $flag = static fn (string $option, bool $fallback): bool => filter_var(
            Configure::read('options.' . $option, $fallback ? '1' : '0'),
            FILTER_VALIDATE_BOOLEAN
        );

        return [
            'enabled' => $flag('show_map', (bool)($cfg['enabled'] ?? true)),
            'tiles' => $resolved['url'],
            'attribution' => $resolved['attribution'],
            'zoom' => max(1, min(12, (int)($cfg['zoom'] ?? 3))),
            'players' => $flag('show_players_on_map', (bool)($cfg['players'] ?? true)),
            'dark' => $resolved['dark'],
            'maxZoom' => $resolved['maxZoom'],
            'subdomains' => $resolved['subdomains'],
            'recent' => $flag('show_recent_on_map', true),
            'recentDays' => ($saved['recentDays'] ?? '') === '' ? 30 : (int)$saved['recentDays'],
        ];
    }
}
