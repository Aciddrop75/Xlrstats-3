<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Hit zones of a player.
 */
class PlayerHitZonesTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_playerbody', 'xlr_playerbody'));
        $this->setPrimaryKey('id');
        $this->belongsTo('BodyParts', ['foreignKey' => 'bodypart_id']);
    }
}
