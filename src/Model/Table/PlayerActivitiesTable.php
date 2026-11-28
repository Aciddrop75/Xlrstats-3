<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Online time of a player (B3 ctime plugin).
 */
class PlayerActivitiesTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_ctime', 'ctime'));
        $this->setPrimaryKey('id');
    }
}
