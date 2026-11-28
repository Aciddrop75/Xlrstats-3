<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Core\Configure;
use Cake\Validation\Validator;

/**
 * "My Soldiers": a link between a web front user and a player (xlr_playerstats id) on a server.
 */
class UserSoldiersTable extends AppTable
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('user_soldiers');
        $this->setPrimaryKey('id');
        $this->belongsTo('AppUsers', ['foreignKey' => 'user_id']);
        $this->belongsTo('Servers', ['foreignKey' => 'server_id']);
    }

    /**
     * @inheritDoc
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('server_id', 'create')
            ->numeric('server_id');
        $validator
            ->requirePresence('playerstats_id', 'create')
            ->numeric('playerstats_id');
        $validator
            ->requirePresence('user_id', 'create')
            ->notEmptyString('user_id');

        return $validator;
    }

    /**
     * The soldiers of a user in the legacy array shape:
     * [['UserSoldier' => [id, server_id, playerstats_id], 'Server' => [servername, gamename, server_group_id]], ...]
     *
     * @param int|string|null $userId User id
     * @return array<int, array<string, array<string, mixed>>>
     */
    public function listUserSoldiers(int|string|null $userId): array
    {
        if (!$userId) {
            return [];
        }
        $query = $this->find()
            ->select([
                'UserSoldiers.id', 'UserSoldiers.server_id', 'UserSoldiers.playerstats_id',
                'Servers.servername', 'Servers.gamename', 'Servers.server_group_id',
            ])
            ->innerJoinWith('Servers')
            ->where(['UserSoldiers.user_id' => (string)$userId])
            ->disableHydration();

        if (Configure::read('globals.advanced.subDomains') && Configure::read('server.subdomain') !== 'www') {
            $query->where(['Servers.server_group_id' => Configure::read('server.servergroup_id')]);
        }

        $result = [];
        foreach ($query->all() as $row) {
            $server = $row['_matchingData']['Servers'] ?? [];
            unset($row['_matchingData']);
            $result[] = ['UserSoldier' => $row, 'Server' => $server];
        }

        return $result;
    }
}
