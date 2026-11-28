<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\StatsService;

/**
 * Monthly history of a player (tab on the player page).
 */
class MonthlyStatsController extends AppController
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
        $this->set('monthlyStats', (new StatsService())->history('MonthlyStats', $playerId));
        $this->viewBuilder()->setLayout('ajax');

        return null;
    }
}
