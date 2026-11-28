<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Weapon statistics.
 */
class WeaponStatsTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_weaponstats', 'xlr_weaponstats'));
        $this->setPrimaryKey('id');
    }
}
