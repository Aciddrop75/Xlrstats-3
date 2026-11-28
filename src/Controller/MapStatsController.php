<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\DataTableService;
use App\Service\StatsService;
use App\Utility\LegacyShape;
use Cake\Http\Exception\NotFoundException;

/**
 * Map statistics.
 */
class MapStatsController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $stats = new StatsService();
        $this->set('topKillMaps', $stats->topMaps('kills', 5));
        $this->set('topTeamKillMaps', $stats->topMaps('teamkills', 5));
        $this->set('topSuicideMaps', $stats->topMaps('suicides', 5));
    }

    /**
     * DataTables source of the map list.
     *
     * @return void
     */
    public function mapStatsJson(): void
    {
        $table = $this->fetchTable('MapStats');
        $columns = ['MapStats.name', 'MapStats.kills', 'MapStats.teamkills', 'MapStats.suicides', 'MapStats.id'];
        $data = (new DataTableService())->respond($table, $table->find(), $columns, $this->request->getQueryParams());
        foreach ($data['aaData'] as $k => $row) {
            array_unshift($row, 'pos#');
            $data['aaData'][$k] = $row;
        }
        $this->set('mapStats', $data);
        $this->viewBuilder()->setLayout('ajax')->setTemplatePath('MapStats/json')->setTemplate('map_stats_json');
    }

    /**
     * A map with its best players.
     *
     * @param string|null $mapId Map id
     * @return void
     */
    public function view(?string $mapId = null): void
    {
        $map = $mapId !== null && ctype_digit($mapId)
            ? $this->fetchTable('MapStats')->find()->where(['MapStats.id' => (int)$mapId])->disableHydration()->first()
            : null;
        if (!$map) {
            throw new NotFoundException(__('Invalid map'));
        }
        $this->set('mapData', LegacyShape::row($map, 'MapStat'));
        $this->set('playerData', (new StatsService())->topPlayersFor('PlayerMaps', 'map_id', $mapId));
    }
}
