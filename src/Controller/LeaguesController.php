<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\LeagueService;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;

/**
 * League tables.
 */
class LeaguesController extends AppController
{
    private LeagueService $leagues;

    /**
     * @inheritDoc
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->leagues = new LeagueService();
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function index()
    {
        return $this->redirectHome(__('That was not a valid request...'));
    }

    /**
     * A league table.
     *
     * @param string|null $leagueId League number (0 = all stats)
     * @return \Cake\Http\Response|null
     */
    public function view(?string $leagueId = null)
    {
        $leagueValue = $leagueId === null ? null : $this->leagues->values($leagueId);
        if ($leagueValue === null) {
            return $this->redirectHome(__('That League does not exist...'));
        }
        $this->set('leagueValue', $leagueValue);
        $this->set('leagueID', (int)$leagueId);
        $this->set('minimumConnections', Configure::read('options.min_connections'));
        $this->set('minimumKills', Configure::read('options.min_kills'));

        return null;
    }

    /**
     * DataTables (server-side) source of a league table.
     *
     * @param string|null $leagueId League number (0 = all stats)
     * @return void
     */
    public function leaguesJson(?string $leagueId = null): void
    {
        $leagueValue = $leagueId === null ? null : $this->leagues->values($leagueId);
        if ($leagueValue === null) {
            throw new NotFoundException(__('That League does not exist...'));
        }
        $xlrLeague = $this->leagues->json($leagueId, $this->request->getQueryParams());
        $this->set(compact('xlrLeague', 'leagueValue'));
        $this->viewBuilder()->setLayout('ajax')->setTemplatePath('Leagues/json')->setTemplate('leagues_json');
    }
}
