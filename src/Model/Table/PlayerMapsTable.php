<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Maps played by a player.
 */
class PlayerMapsTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_playermaps', 'xlr_playermaps'));
        $this->setPrimaryKey('id');
        $this->belongsTo('MapStats', ['foreignKey' => 'map_id']);
        $this->belongsTo('PlayerStats', ['foreignKey' => 'player_id']);
    }
}
