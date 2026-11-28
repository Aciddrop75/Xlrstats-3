<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\LeagueService;
use App\Service\StatsService;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;

/**
 * Player pages.
 */
class PlayerStatsController extends AppController
{
    /**
     * @return \Cake\Http\Response|null
     */
    public function index()
    {
        return $this->redirectHome(__('That was not a valid request...'));
    }

    /**
     * Player page.
     *
     * @param string|null $id xlr_playerstats id
     * @return \Cake\Http\Response|null
     */
    public function view(?string $id = null)
    {
        if ($id === null) {
            return $this->redirectHome(__('That was not a valid request...'));
        }
        $data = (new StatsService())->player($id);
        if (!$data) {
            return $this->redirectHome(__('The player with id "%s" does not exist on this server...', $id));
        }
        $stat = &$data['PlayerStat'];
        $data['UserDetails'] = $this->findUserDetails((int)$id);
        $stat['rank'] = $this->xlr->getRank($stat['kills']);
        $stat['league'] = $this->xlr->getLeague($stat['skill']);
        $data['Player']['flag'] = $this->xlr->getFlag($data['Player']['ip']);
        $data['Player']['level'] = $this->xlr->getLevel($data['Player']['group_bits']);
        $stat['ratio'] = $stat['deaths'] != 0 ? $stat['kills'] / $stat['deaths'] : 0;
        $progress = $this->xlr->getRankProgress($stat['kills']);
        // false: the player has reached the highest rank
        $stat['rank_progress'] = $progress ?: 'TopRank';

        $position = (new LeagueService())->rankInLeague($stat['league'], (int)$id);
        if ($position !== null) {
            $stat['top_skill_rank'] = $position;
        } else {
            $stat['top_skill_rank'] = '-';
            $stat['league'] = false;
        }

        // Ratio gauge: the needle sits in the middle at a ratio of 1.
        $ratio = (float)$stat['ratio'];
        $gaugeMax = (int)round($ratio) + 2;
        $stat['gauge_value'] = $ratio <= 1
            ? $ratio * ($gaugeMax / 2)
            : ($gaugeMax / 2) + ((($ratio - 1) / ($gaugeMax - 1)) * ($gaugeMax / 2));
        unset($stat);

        $this->set('gaugeMax', $gaugeMax);
        $this->set('playerStats', $data);
        $this->set('isBookMarked', $this->checkBookmark((int)$id));

        return null;
    }

    /**
     * Has the logged in user bookmarked this player as one of their soldiers?
     *
     * @param int $playerId xlr_playerstats id
     * @return int Number of bookmarks (0 or 1)
     */
    private function checkBookmark(int $playerId): int
    {
        if (empty($this->user['AppUser']['id'])) {
            return 0;
        }

        return $this->fetchTable('UserSoldiers')->find()->where([
            'UserSoldiers.playerstats_id' => $playerId,
            'UserSoldiers.server_id' => Configure::read('server_id'),
            'UserSoldiers.user_id' => $this->user['AppUser']['id'],
        ])->count();
    }

    /**
     * Player search (by name).
     *
     * @return \Cake\Http\Response|null
     */
    public function search()
    {
        $term = $this->request->getData('PlayerStat.q', $this->request->getData('q'));
        if (!is_string($term) || trim($term) === '') {
            return $this->redirectHome(__('Oops, can\'t perform a search without any data. Please try again.'));
        }
        $term = trim($term);
        $escaped = addcslashes($term, '\\%_');
        $searchQuery = $this->fetchTable('PlayerStats')->find()
            ->contain(['Players'])
            ->where(['Players.name LIKE' => '%' . $escaped . '%']);
        (new \App\Service\LeagueService())->hideWorld($searchQuery);
        $rows = $searchQuery
            ->orderBy(['PlayerStats.skill' => 'DESC'])
            ->limit(500)
            ->disableHydration()
            ->all()
            ->toList();
        $result = \App\Utility\LegacyShape::rows($rows, 'PlayerStat');
        $this->set('searchData', $term);
        $this->set('result', $result);

        return null;
    }

    /**
     * Profile details the owner of the soldier chose to show.
     *
     * @param int $playerId xlr_playerstats id
     * @return array<string, mixed>
     */
    private function findUserDetails(int $playerId): array
    {
        $soldier = $this->fetchTable('UserSoldiers')->find()
            ->contain(['AppUsers'])
            ->where(['UserSoldiers.playerstats_id' => $playerId, 'UserSoldiers.server_id' => Configure::read('server_id')])
            ->disableHydration()
            ->first();
        if (!$soldier || empty($soldier['app_user'])) {
            return ['email' => ''];
        }
        $details = $this->fetchTable('UserDetails')->find()
            ->where(['UserDetails.user_id' => $soldier['app_user']['id']])
            ->disableHydration()
            ->all();
        $result = [];
        foreach ($details as $detail) {
            $result[$detail['field']] = $detail['value'];
        }
        $result['email'] = $soldier['app_user']['email'];

        return $result;
    }
}
