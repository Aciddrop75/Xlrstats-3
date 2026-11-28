<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * B3 clients table.
 */
class PlayersTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('clients');
        $this->setPrimaryKey('id');
        $this->hasOne('PlayerStats', ['foreignKey' => 'client_id']);
    }
}
