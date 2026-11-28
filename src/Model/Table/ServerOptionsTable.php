<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Core\Configure;

/**
 * Per server overrides of the global options (table `server_options`).
 */
class ServerOptionsTable extends AppTable
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('server_options');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');
        $this->belongsTo('Servers', ['foreignKey' => 'server_id']);
    }

    /**
     * Override global options with the options of the active server.
     *
     * @param int|string|null $serverId Server id
     * @return void
     */
    public function load(int|string|null $serverId): void
    {
        if (!$serverId) {
            return;
        }
        $rows = $this->find()
            ->select(['name', 'value'])
            ->where(['ServerOptions.server_id' => (int)$serverId])
            ->disableHydration()
            ->all();
        foreach ($rows as $row) {
            Configure::write('options.' . $row['name'], $row['value']);
        }
    }

    /**
     * @param int $serverId Server id
     * @return array<string, string> name => value
     */
    public function getServerOptions(int $serverId): array
    {
        return $this->find('list', keyField: 'name', valueField: 'value')
            ->where(['ServerOptions.server_id' => $serverId])
            ->toArray();
    }

    /**
     * The unlocked global options with the value this server uses (its own override, or else the global value).
     *
     * @param int $serverId Server id
     * @return array<int, array<string, mixed>> Rows of the options table (id, group, name, value, locked, description)
     */
    public function effectiveOptions(int $serverId): array
    {
        $overrides = $this->getServerOptions($serverId);
        $rows = \Cake\Datasource\FactoryLocator::get('Table')->get('Options')->find()
            ->where(['Options.locked IS NOT' => 1])
            ->orderBy(['Options.id' => 'ASC'])
            ->disableHydration()
            ->all();
        $result = [];
        foreach ($rows as $row) {
            if (array_key_exists($row['name'], $overrides)) {
                $row['value'] = $overrides[$row['name']];
            }
            $result[] = $row;
        }

        return $result;
    }
}
