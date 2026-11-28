<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Weekly history of a player.
 */
class WeeklyStatsTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_history_weekly', 'xlr_history_weekly'));
        $this->setPrimaryKey('id');
    }
}
