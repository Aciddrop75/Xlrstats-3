<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * B3 penalties table.
 */
class PenaltiesTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('penalties');
        $this->setPrimaryKey('id');
        $this->belongsTo('Players', ['foreignKey' => 'client_id']);
        $this->belongsTo('Admins', ['className' => PlayersTable::class, 'foreignKey' => 'admin_id']);
    }
}
