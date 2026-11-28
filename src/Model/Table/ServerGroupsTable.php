<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Validation\Validator;

/**
 * Server groups: sets of servers that share admins (and optionally a sub domain).
 */
class ServerGroupsTable extends AppTable
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('server_groups');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');
        $this->hasMany('Servers', ['foreignKey' => 'server_group_id']);
        $this->belongsToMany('AppUsers', [
            'foreignKey' => 'server_group_id',
            'targetForeignKey' => 'user_id',
            'joinTable' => 'server_groups_users',
        ]);
    }

    /**
     * @inheritDoc
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('name', 'create', 'Please enter a server group name.')
            ->notEmptyString('name', 'Please enter a server group name.')
            ->alphaNumeric('name', 'Server group name can contain letters and numbers only. No space allowed.')
            ->maxLength('name', 16)
            ->add('name', 'unique', [
                'rule' => 'validateUnique',
                'provider' => 'table',
                'message' => 'This server group name is already in use.',
            ]);
        $validator
            ->requirePresence('description', 'create', 'Please enter a description for this server group.')
            ->notEmptyString('description', 'Please enter a description for this server group.')
            ->maxLength('description', 255);
        $validator->allowEmptyString('active_group');

        return $validator;
    }
}
