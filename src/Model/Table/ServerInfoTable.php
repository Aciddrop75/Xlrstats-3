<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Server variables (B3 status plugin, table current_svars).
 */
class ServerInfoTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_current_svars', 'current_svars'));
        $this->setPrimaryKey('id');
    }
}
