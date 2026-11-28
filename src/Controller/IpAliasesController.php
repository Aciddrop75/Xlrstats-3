<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\DataTableService;

/**
 * IP addresses a player has used (tab on the player page).
 */
class IpAliasesController extends AppController
{
    /**
     * @param string|null $playerId xlr_playerstats id
     * @return \Cake\Http\Response|null
     */
    public function view(?string $playerId = null)
    {
        if ($redirect = $this->requireAjax()) {
            return $redirect;
        }
        $this->set('playerID', $playerId);
        $this->viewBuilder()->setLayout('ajax');

        return null;
    }

    /**
     * DataTables source.
     *
     * @param string|null $playerId xlr_playerstats id
     * @return void
     */
    public function ipAliasesJson(?string $playerId = null): void
    {
        $ipAliases = ['sEcho' => (int)$this->request->getQuery('sEcho', 0), 'iTotalRecords' => 0, 'iTotalDisplayRecords' => 0, 'aaData' => []];
        $clientId = $playerId !== null && ctype_digit($playerId)
            ? $this->fetchTable('PlayerStats')->find()->select(['client_id'])->where(['PlayerStats.id' => (int)$playerId])->disableHydration()->first()
            : null;
        if ($clientId) {
            $table = $this->fetchTable('IpAliases');
            $query = $table->find()->where(['IpAliases.client_id' => $clientId['client_id']]);
            $ipAliases = (new DataTableService())->respond(
                $table,
                $query,
                ['IpAliases.ip', 'IpAliases.num_used', 'IpAliases.time_add', 'IpAliases.time_edit'],
                $this->request->getQueryParams(),
            );
            foreach ($ipAliases['aaData'] as $k => $row) {
                $row[0] = [$this->xlr->getFlag($row[0]), $row[0]];
                $ipAliases['aaData'][$k] = $row;
            }
        }
        $this->set('ipAliases', $ipAliases);
        $this->viewBuilder()->setLayout('ajax')->setTemplatePath('IpAliases/json')->setTemplate('ip_aliases_json');
    }
}
