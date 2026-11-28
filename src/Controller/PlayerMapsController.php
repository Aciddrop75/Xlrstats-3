<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\DataTableService;
use App\Service\StatsService;

/**
 * Map statistics of a player (tab on the player page).
 */
class PlayerMapsController extends AppController
{
    /**
     * @param string|null $playerId xlr_playerstats id
     * @return \Cake\Http\Response|null
     */
    public function view(?string $playerId = null)
    {
        if ($playerId === null || !ctype_digit($playerId)) {
            return $this->redirectHome(__('That was not a valid request...'));
        }
        $stats = new StatsService();
        $this->set('playerID', $playerId);
        $this->set('topKillMaps', $stats->playerTopMaps($playerId, 'kills', 5));
        $this->set('topDeathMaps', $stats->playerTopMaps($playerId, 'deaths', 5));
        $this->set('topTeamKillMaps', $stats->playerTopMaps($playerId, 'teamkills', 5));
        $this->set('topTeamDeathMaps', $stats->playerTopMaps($playerId, 'teamdeaths', 5));
        $this->set('topSuicideMaps', $stats->playerTopMaps($playerId, 'suicides', 5));
        $this->viewBuilder()->setLayout('ajax');

        return null;
    }

    /**
     * DataTables source.
     *
     * @param string|null $playerId xlr_playerstats id
     * @return void
     */
    public function playerMapsJson(?string $playerId = null): void
    {
        $table = $this->fetchTable('PlayerMaps');
        $query = $table->find()->contain(['MapStats'])->where(['PlayerMaps.player_id' => (int)$playerId]);
        $columns = [
            'MapStats.name', 'PlayerMaps.kills', 'PlayerMaps.deaths', 'PlayerMaps.teamkills', 'PlayerMaps.teamdeaths',
            'PlayerMaps.suicides', 'PlayerMaps.map_id',
        ];
        $data = (new DataTableService())->respond($table, $query, $columns, $this->request->getQueryParams());
        foreach ($data['aaData'] as $k => $row) {
            array_unshift($row, 'pos#');
            $data['aaData'][$k] = $row;
        }
        $this->set('playerMaps', $data);
        $this->viewBuilder()->setLayout('ajax')->setTemplatePath('PlayerMaps/json')->setTemplate('player_maps_json');
    }
}
