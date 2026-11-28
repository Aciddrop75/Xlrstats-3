<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\DataTableService;
use App\Service\StatsService;

/**
 * Weapon statistics of a player (tab on the player page).
 */
class PlayerWeaponsController extends AppController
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
        $this->set('topKillWeapons', $stats->playerTopWeapons($playerId, 'kills', 5));
        $this->set('topDeathWeapons', $stats->playerTopWeapons($playerId, 'deaths', 5));
        $this->set('topTeamKillWeapons', $stats->playerTopWeapons($playerId, 'teamkills', 5));
        $this->set('topTeamDeathWeapons', $stats->playerTopWeapons($playerId, 'teamdeaths', 5));
        $this->set('topSuicideWeapons', $stats->playerTopWeapons($playerId, 'suicides', 5));
        $this->viewBuilder()->setLayout('ajax');

        return null;
    }

    /**
     * DataTables source.
     *
     * @param string|null $playerId xlr_playerstats id
     * @return void
     */
    public function playerWeaponsJson(?string $playerId = null): void
    {
        $table = $this->fetchTable('PlayerWeapons');
        $query = $table->find()->contain(['WeaponStats'])->where(['PlayerWeapons.player_id' => (int)$playerId]);
        $columns = [
            'WeaponStats.name', 'PlayerWeapons.kills', 'PlayerWeapons.deaths', 'PlayerWeapons.teamkills',
            'PlayerWeapons.teamdeaths', 'PlayerWeapons.suicides', 'WeaponStats.id',
        ];
        $data = (new DataTableService())->respond($table, $query, $columns, $this->request->getQueryParams());
        foreach ($data['aaData'] as $k => $row) {
            array_unshift($row, 'pos#');
            $data['aaData'][$k] = $row;
        }
        $this->set('playerWeapons', $data);
        $this->viewBuilder()->setLayout('ajax')->setTemplatePath('PlayerWeapons/json')->setTemplate('player_weapons_json');
    }
}
