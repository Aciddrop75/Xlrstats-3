<?php
declare(strict_types=1);

namespace App\Service;

use App\Utility\LegacyShape;
use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * Opponent queries (who a player kills / gets killed by), formerly OpponentsController.
 */
class OpponentService
{
    use LocatorAwareTrait;

    private XlrFunctions $xlr;

    /**
     * @param \App\Service\XlrFunctions|null $xlr Helper functions
     */
    public function __construct(?XlrFunctions $xlr = null)
    {
        $this->xlr = $xlr ?? new XlrFunctions();
    }

    /**
     * @param int|string $killerId Killer playerstats id
     * @param int|string|null $targetId Target playerstats id
     * @return \Cake\ORM\Query\SelectQuery
     */
    private function query(int|string $killerId, int|string|null $targetId = null): SelectQuery
    {
        $query = $this->fetchTable('Opponents')->find();
        $query->select(['confrontations' => $query->newExpr('Opponents.kills + Opponents.retals')])
            ->enableAutoFields()
            ->contain(['Killer' => ['Players'], 'Target' => ['Players']])
            ->where(['Opponents.killer_id' => (int)$killerId, 'Target.hide' => 0]);
        if ($targetId !== null) {
            $query->where(['Opponents.target_id' => (int)$targetId]);
        }

        return $query->disableHydration();
    }

    /**
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @return array<int, array<string, mixed>>
     */
    private function rows(SelectQuery $query): array
    {
        return LegacyShape::rows($query->all(), 'Opponent', ['confrontations']);
    }

    /**
     * Opponents of a player ordered by the number of confrontations, with win probabilities and analytics.
     *
     * @param int|string $playerId Playerstats id
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, array<int, mixed>>}
     */
    public function view(int|string $playerId): array
    {
        $count = (int)Configure::read('options.opponents_count') ?: 15;
        $data = $this->rows($this->query($playerId)->orderBy(['confrontations' => 'DESC'])->limit($count));
        if (!$data) {
            return [[], []];
        }
        foreach ($data as $k => $v) {
            $target = $v['Target'];
            $data[$k]['Target']['rank'] = $this->xlr->getRank($target['kills']);
            $data[$k]['Target']['skilleague'] = $this->xlr->getLeague($target['skill']);
            $data[$k]['Target']['flag'] = $this->xlr->getFlag($target['Player']['ip'] ?? null);
            $data[$k]['Target']['level'] = $this->xlr->getLevel($target['Player']['group_bits'] ?? null);
            $probability = 1 / (10 ** (($target['skill'] - $v['Killer']['skill']) / 600) + 1);
            $data[$k][0]['winprobability'] = $probability;
            $data[$k][0]['skillgain'] = 4 * (1 - $probability);
        }

        $name = $id = $skillGain = $winProbability = $winRate = [];
        foreach ($data as $k => $v) {
            $name[$k] = $v['Target']['Player']['name'] ?? '';
            $id[$k] = $v['Target']['id'];
            $skillGain[$k] = $v[0]['skillgain'];
            $winProbability[$k] = $v[0]['winprobability'];
            $winRate[$k] = (int)$v['Opponent']['kills'] === 0 ? 1 : $v[0]['confrontations'] / $v['Opponent']['kills'];
        }
        $analytics = [];
        array_multisort($winRate, SORT_DESC, $skillGain, $winProbability, $name, $id);
        $analytics['worstHistory'] = [$name[0], $id[0], $winProbability[0], 'Worst Enemy', 'Better avoid this opponent next time', 'xlr_pro_killstreak.png'];
        array_multisort($skillGain, SORT_DESC, $winProbability, $winRate, $name, $id);
        $analytics['mostSkillGain'] = [$name[0], $id[0], $skillGain[0], 'Skill Booster', 'Gain optimal skill by winning next confrontation', 'xlr_pro_default.png'];
        array_multisort($winProbability, SORT_DESC, $skillGain, $winRate, $name, $id);
        $analytics['bestChance'] = [$name[0], $id[0], $winProbability[0], 'Push Over', 'Collect your easy points here', 'xlr_shame_loosestreak.png'];
        array_multisort($winRate, SORT_ASC, $skillGain, $winProbability, $name, $id);
        $analytics['bestHistory'] = [$name[0], $id[0], $winProbability[0], 'Skill Sponsor', 'Paid his dues, better thank this opponent next time around', 'xlr_shame_deaths.png'];

        return [$data, $analytics];
    }

    /**
     * Head to head of two players.
     *
     * @param int|string $killerId Killer playerstats id
     * @param int|string $targetId Target playerstats id
     * @return array<int, array<string, mixed>>
     */
    public function compare(int|string $killerId, int|string $targetId): array
    {
        $data = $this->rows($this->query($killerId, $targetId)->orderBy(['confrontations' => 'DESC']));
        foreach ($data as $k => $v) {
            foreach (['Killer', 'Target'] as $side) {
                $data[$k][$side]['rank'] = $this->xlr->getRank($v[$side]['kills']);
                $data[$k][$side]['skilleague'] = $this->xlr->getLeague($v[$side]['skill']);
                $data[$k][$side]['flag'] = $this->xlr->getFlag($v[$side]['Player']['ip'] ?? null);
                $data[$k][$side]['level'] = $this->xlr->getLevel($v[$side]['Player']['group_bits'] ?? null);
            }
            $probability = 1 / (10 ** (($v['Target']['skill'] - $v['Killer']['skill']) / 600) + 1);
            $data[$k]['Killer']['winprobability'] = $probability;
            $data[$k]['Killer']['skillgain'] = 4 * (1 - $probability);
            $data[$k]['Target']['winprobability'] = 1 - $probability;
            $data[$k]['Target']['skillgain'] = 4 * (1 - $data[$k]['Target']['winprobability']);
        }

        return $data;
    }

    /**
     * A random selection of 18 opponents of a player (the opponent block on the player page).
     *
     * @param int|string $playerId Playerstats id
     * @return array<int, array<string, mixed>>
     */
    public function shortList(int|string $playerId): array
    {
        $query = $this->query($playerId);

        return $this->rows($query->orderBy([$query->func()->rand()])->limit(18));
    }
}
