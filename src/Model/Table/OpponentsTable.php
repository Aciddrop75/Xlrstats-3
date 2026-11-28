<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Kills between two players.
 */
class OpponentsTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_opponents', 'xlr_opponents'));
        $this->setPrimaryKey('id');
        $this->belongsTo('Killer', ['className' => PlayerStatsTable::class, 'foreignKey' => 'killer_id']);
        $this->belongsTo('Target', ['className' => PlayerStatsTable::class, 'foreignKey' => 'target_id']);
    }
}
