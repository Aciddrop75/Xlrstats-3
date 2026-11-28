<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Body parts (hit zone names).
 */
class BodyPartsTable extends B3Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable($this->optionTable('table_bodyparts', 'xlr_bodyparts'));
        $this->setPrimaryKey('id');
    }
}
