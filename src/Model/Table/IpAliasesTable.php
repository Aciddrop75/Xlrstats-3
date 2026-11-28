<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * B3 ipaliases table.
 */
class IpAliasesTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('ipaliases');
        $this->setPrimaryKey('id');
        $this->belongsTo('Players', ['foreignKey' => 'client_id']);
    }
}
