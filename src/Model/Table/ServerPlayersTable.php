<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Players currently on the server (B3 status plugin, table current_clients).
 */
class ServerPlayersTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_current_clients', 'current_clients'));
        $this->setPrimaryKey('id');
    }
}
