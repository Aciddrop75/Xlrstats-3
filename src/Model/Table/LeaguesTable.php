<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * The playerstats table viewed as league standings.
 */
class LeaguesTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_playerstats', 'xlr_playerstats'));
        $this->setPrimaryKey('id');
        $this->belongsTo('Players', ['foreignKey' => 'client_id']);
    }
}
