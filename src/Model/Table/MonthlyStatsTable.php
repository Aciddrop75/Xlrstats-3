<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Monthly history of a player.
 */
class MonthlyStatsTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_history_monthly', 'xlr_history_monthly'));
        $this->setPrimaryKey('id');
    }
}
