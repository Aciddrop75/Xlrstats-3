<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\DataTableService;
use App\Service\PenaltyService;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;

/**
 * Penalties of the B3 server: overview, per player tab, details.
 */
class PenaltiesController extends AppController
{
    /**
     * Overview of the active penalties (DataTables, source: penaltiesIndexJson).
     *
     * @return void
     */
    public function index(): void
    {
    }

    /**
     * Details of a penalty.
     *
     * @param string|null $id Penalty id
     * @return void
     */
    public function detail(?string $id = null): void
    {
        $penalty = $id !== null && ctype_digit($id) ? (new PenaltyService())->detail($id) : null;
        if (!$penalty) {
            throw new NotFoundException(__('Invalid penalty'));
        }
        $this->set('penalty', $penalty);
    }

    /**
     * Penalties tab of the player page (loaded with ajax).
     *
     * @param string|null $playerId xlr_playerstats id
     * @return \Cake\Http\Response|null
     */
    public function view(?string $playerId = null)
    {
        if ($redirect = $this->requireAjax()) {
            return $redirect;
        }
        $penalties = [];
        $clientId = $this->clientId($playerId);
        if ($clientId !== null) {
            $penalties = (new PenaltyService())->forClient($clientId);
        }
        $this->set('playerID', $playerId);
        $this->set('penalties', $penalties);
        $this->viewBuilder()->setLayout('ajax');

        return null;
    }

    /**
     * DataTables source of the penalties overview.
     *
     * @return void
     */
    public function penaltiesIndexJson(): void
    {
        $now = (int)gmdate('U');
        $table = $this->fetchTable('Penalties');
        $query = $table->find()
            ->contain(['Players', 'Admins'])
            ->where([
                'OR' => ['Penalties.time_expire IN' => [-1, 0], 'Penalties.time_expire >' => $now],
                'Penalties.inactive' => 0,
                'Penalties.type !=' => 'Notice',
            ]);
        if (Configure::read('options.show_bans_only')) {
            $query->where(['Penalties.type IN' => ['Ban', 'TempBan']]);
        }
        $columns = [
            'Penalties.type', 'Players.name', 'Penalties.time_add', 'Penalties.time_expire', 'Penalties.reason',
            'Penalties.duration', 'Penalties.keyword', 'Admins.name', 'Penalties.data', 'Penalties.client_id',
            'Penalties.time_edit', 'Penalties.id',
        ];
        $data = (new DataTableService())->respond($table, $query, $columns, $this->request->getQueryParams());
        foreach ($data['aaData'] as $k => $row) {
            array_unshift($row, 'pos#');
            $data['aaData'][$k] = $row;
        }
        $this->set('penalties', $data);
        $this->viewBuilder()->setLayout('ajax')->setTemplatePath('Penalties/json')->setTemplate('penalties_index_json');
    }

    /**
     * DataTables source of the penalties of one player.
     *
     * @param string|null $playerId xlr_playerstats id
     * @return void
     */
    public function penaltiesJson(?string $playerId = null): void
    {
        $data = ['sEcho' => (int)$this->request->getQuery('sEcho', 0), 'iTotalRecords' => 0, 'iTotalDisplayRecords' => 0, 'aaData' => []];
        $clientId = $this->clientId($playerId);
        if ($clientId !== null) {
            $table = $this->fetchTable('Penalties');
            $query = $table->find()
                ->contain(['Players'])
                ->where(['Penalties.client_id' => $clientId, 'Penalties.inactive !=' => 1]);
            $columns = [
                'Penalties.type', 'Penalties.reason', 'Penalties.data', 'Penalties.time_add', 'Penalties.time_expire',
                'Penalties.keyword', 'Penalties.time_edit', 'Players.name', 'Penalties.id',
            ];
            $data = (new DataTableService())->respond($table, $query, $columns, $this->request->getQueryParams());
            foreach ($data['aaData'] as $k => $row) {
                array_unshift($row, 'pos#');
                $data['aaData'][$k] = $row;
            }
        }
        $this->set('playerPenalties', $data);
        $this->viewBuilder()->setLayout('ajax')->setTemplatePath('Penalties/json')->setTemplate('penalties_json');
    }

    /**
     * B3 client id of an xlr_playerstats id.
     *
     * @param string|null $playerId xlr_playerstats id
     * @return int|null
     */
    private function clientId(?string $playerId): ?int
    {
        if ($playerId === null || !ctype_digit($playerId)) {
            return null;
        }
        $row = $this->fetchTable('PlayerStats')->find()
            ->select(['client_id'])
            ->where(['PlayerStats.id' => (int)$playerId])
            ->disableHydration()
            ->first();

        return $row ? (int)$row['client_id'] : null;
    }
}
