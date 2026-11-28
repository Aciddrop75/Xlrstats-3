<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\OpponentService;

/**
 * Opponents of a player and head-to-head comparison.
 */
class OpponentsController extends AppController
{
    /**
     * @return \Cake\Http\Response|null
     */
    public function index()
    {
        return $this->redirectHome(__('That was not a valid request...'));
    }

    /**
     * Opponents tab of the player page (loaded with ajax).
     *
     * @param string|null $playerId xlr_playerstats id
     * @return \Cake\Http\Response|null
     */
    public function view(?string $playerId = null)
    {
        if ($playerId === null || !ctype_digit($playerId)) {
            return $this->redirectHome(__('That was not a valid request...'));
        }
        [$opponents, $analytics] = (new OpponentService())->view($playerId);
        $this->set(compact('opponents', 'analytics'));
        $this->viewBuilder()->setLayout('ajax');

        return null;
    }

    /**
     * Compare two players.
     *
     * @param string|null $killerId Killer xlr_playerstats id
     * @param string|null $targetId Target xlr_playerstats id
     * @return \Cake\Http\Response|null
     */
    public function compare(?string $killerId = null, ?string $targetId = null)
    {
        if ($killerId === null || $targetId === null || !ctype_digit($killerId) || !ctype_digit($targetId)) {
            return $this->redirectHome(__('That was not a valid request...'));
        }
        $opponents = (new OpponentService())->compare($killerId, $targetId);
        if (!$opponents) {
            return $this->redirectHome(__('That was not a valid request...'));
        }
        $this->set('opponents', $opponents);

        return null;
    }
}
