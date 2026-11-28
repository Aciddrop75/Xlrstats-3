<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Core\Configure;
use Cake\Validation\Validator;

/**
 * The game servers (B3 databases) that the web front shows statistics for.
 */
class ServersTable extends AppTable
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('servers');
        $this->setDisplayField('servername');
        $this->setPrimaryKey('id');
        $this->belongsTo('ServerGroups', ['foreignKey' => 'server_group_id']);
        $this->hasMany('ServerOptions', ['foreignKey' => 'server_id', 'dependent' => true]);
        $this->hasMany('UserSoldiers', ['foreignKey' => 'server_id', 'dependent' => true]);
    }

    /**
     * @inheritDoc
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('servername', 'create', 'Please enter a server name')
            ->notEmptyString('servername', 'Please enter a server name')
            ->maxLength('servername', 100);
        $validator
            ->requirePresence('gamename', 'create', 'Please select your game')
            ->notEmptyString('gamename', 'Please select your game')
            ->maxLength('gamename', 15);
        $validator
            ->requirePresence('dbhost', 'create', 'Please enter database host IP or URL for your B3 server')
            ->notEmptyString('dbhost', 'Please enter database host IP or URL for your B3 server')
            ->maxLength('dbhost', 255);
        $validator
            ->requirePresence('dbuser', 'create', 'Please enter your B3 database user name')
            ->notEmptyString('dbuser', 'Please enter your B3 database user name')
            ->maxLength('dbuser', 50);
        $validator->allowEmptyString('dbpass')->maxLength('dbpass', 50);
        $validator
            ->requirePresence('dbname', 'create', 'Please enter your B3 database name')
            ->notEmptyString('dbname', 'Please enter your B3 database name')
            ->maxLength('dbname', 50);
        $validator->allowEmptyString('statusurl')->maxLength('statusurl', 255);
        $validator->allowEmptyString('slogan')->maxLength('slogan', 255);
        $validator->allowEmptyString('servername_a')->maxLength('servername_a', 255);
        $validator->allowEmptyString('server_group_id');
        $validator->boolean('active');

        return $validator;
    }

    /**
     * Write the configured servers to Configure under `servers.<id>.<field>` and remember the id of
     * the first one (`first_server_id`).
     *
     * @param array<string, mixed>|null $user Legacy user array (see AppUsersTable::getUserData())
     * @param bool $isAdminAction True when the current request is a dashboard (admin) request
     * @return void
     */
    public function loadServers(?array $user, bool $isAdminAction): void
    {
        $query = $this->find()->disableHydration()->orderBy(['Servers.id' => 'ASC']);

        // Non admins only see active servers
        if (!in_array((int)($user['Group']['id'] ?? 0), [1, 2], true)) {
            $query->where(['Servers.active' => 1]);
        }

        // Sub domain based filtering: only servers whose server group is named like the sub domain (or "all")
        if (
            !$isAdminAction
            && Configure::read('globals.advanced.subDomains')
            && Configure::read('server.subdomain') !== 'www'
        ) {
            $query->contain('ServerGroups')->where([
                'ServerGroups.name IN' => [(string)Configure::read('server.subdomain'), 'all'],
            ]);
        }

        $first = null;
        $servers = [];
        foreach ($query->all() as $server) {
            $servers[(int)$server['id']] = $server;
            $first ??= (int)$server['id'];
        }
        foreach ($servers as $id => $server) {
            unset($server['server_group']);
            foreach ($server as $field => $value) {
                if ($value instanceof \DateTimeInterface) {
                    $value = $value->format('Y-m-d H:i:s');
                }
                Configure::write('servers.' . $id . '.' . $field, $value);
            }
        }
        Configure::write('first_server_id', $first);
    }

    /**
     * Display name of a server: the name announced by the game server if known, else the configured name.
     *
     * @param int|string|null $serverId Server id
     * @return string
     */
    public function serverName(int|string|null $serverId): string
    {
        $row = $this->find()
            ->select(['servername', 'servername_a'])
            ->where(['Servers.id' => (int)$serverId])
            ->disableHydration()
            ->first();
        if (!$row) {
            return '';
        }

        return (string)($row['servername_a'] !== '' && $row['servername_a'] !== null ? $row['servername_a'] : $row['servername']);
    }
}
