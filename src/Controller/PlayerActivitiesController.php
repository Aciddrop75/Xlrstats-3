<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\StatsService;

/**
 * Online times of a player (B3 ctime plugin).
 */
class PlayerActivitiesController extends AppController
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
        $this->set('activity', (new StatsService())->activity($playerId));

        return null;
    }
}
