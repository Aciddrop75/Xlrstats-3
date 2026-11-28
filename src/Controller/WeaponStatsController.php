<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\DataTableService;
use App\Service\StatsService;
use App\Utility\LegacyShape;
use Cake\Http\Exception\NotFoundException;

/**
 * Weapon statistics.
 */
class WeaponStatsController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $stats = new StatsService();
        $this->set('topKillWeapons', $stats->topWeapons('kills', 5));
        $this->set('topTeamKillWeapons', $stats->topWeapons('teamkills', 5));
        $this->set('topSuicideWeapons', $stats->topWeapons('suicides', 5));
    }

    /**
     * DataTables source of the weapon list.
     *
     * @return void
     */
    public function weaponStatsJson(): void
    {
        $table = $this->fetchTable('WeaponStats');
        $columns = ['WeaponStats.name', 'WeaponStats.kills', 'WeaponStats.teamkills', 'WeaponStats.suicides', 'WeaponStats.id'];
        $data = (new DataTableService())->respond($table, $table->find(), $columns, $this->request->getQueryParams());
        foreach ($data['aaData'] as $k => $row) {
            array_unshift($row, 'pos#');
            $data['aaData'][$k] = $row;
        }
        $this->set('weaponStats', $data);
        $this->viewBuilder()->setLayout('ajax')->setTemplatePath('WeaponStats/json')->setTemplate('weapon_stats_json');
    }

    /**
     * A weapon with its best players.
     *
     * @param string|null $weaponId Weapon id
     * @return void
     */
    public function view(?string $weaponId = null): void
    {
        $weapon = $weaponId !== null && ctype_digit($weaponId)
            ? $this->fetchTable('WeaponStats')->find()->where(['WeaponStats.id' => (int)$weaponId])->disableHydration()->first()
            : null;
        if (!$weapon) {
            throw new NotFoundException(__('Invalid weapon'));
        }
        $this->set('weaponData', LegacyShape::row($weapon, 'WeaponStat'));
        $this->set('playerData', (new StatsService())->topPlayersFor('PlayerWeapons', 'weapon_id', $weaponId));
    }
}
