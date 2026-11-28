<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Map statistics.
 */
class MapStatsTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_mapstats', 'xlr_mapstats'));
        $this->setPrimaryKey('id');
    }
}
