<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Weapons used by a player.
 */
class PlayerWeaponsTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_weaponusage', 'xlr_weaponusage'));
        $this->setPrimaryKey('id');
        $this->belongsTo('WeaponStats', ['foreignKey' => 'weapon_id']);
        $this->belongsTo('PlayerStats', ['foreignKey' => 'player_id']);
    }
}
