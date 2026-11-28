<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\DataTableService;

/**
 * Names a player has used (tab on the player page).
 */
class AliasesController extends AppController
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
    public function aliasesJson(?string $playerId = null): void
    {
        $aliases = ['sEcho' => (int)$this->request->getQuery('sEcho', 0), 'iTotalRecords' => 0, 'iTotalDisplayRecords' => 0, 'aaData' => []];
        $clientId = $playerId !== null && ctype_digit($playerId)
            ? $this->fetchTable('PlayerStats')->find()->select(['client_id'])->where(['PlayerStats.id' => (int)$playerId])->disableHydration()->first()
            : null;
        if ($clientId) {
            $table = $this->fetchTable('Aliases');
            $query = $table->find()->where(['Aliases.client_id' => $clientId['client_id']]);
            $aliases = (new DataTableService())->respond(
                $table,
                $query,
                ['Aliases.alias', 'Aliases.num_used', 'Aliases.time_add', 'Aliases.time_edit'],
                $this->request->getQueryParams(),
            );
        }
        $this->set('aliases', $aliases);
        $this->viewBuilder()->setLayout('ajax')->setTemplatePath('Aliases/json')->setTemplate('aliases_json');
    }
}
