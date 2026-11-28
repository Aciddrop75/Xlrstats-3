<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Player statistics (XLRstats plugin table xlr_playerstats).
 */
class PlayerStatsTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_playerstats', 'xlr_playerstats'));
        $this->setPrimaryKey('id');
        $this->belongsTo('Players', ['foreignKey' => 'client_id']);
    }
}
