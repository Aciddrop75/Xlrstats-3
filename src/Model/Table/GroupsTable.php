<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * User groups (Super Admin, Admin, User).
 */
class GroupsTable extends AppTable
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('groups');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
        $this->hasMany('AppUsers', ['foreignKey' => 'group_id']);
    }
}
