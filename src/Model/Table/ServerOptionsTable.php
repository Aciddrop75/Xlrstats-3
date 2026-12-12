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
     * Overrides of options that are locked now (an override saved before the option was locked) and of site wide
     * options (OptionsTable::SITE_WIDE) are ignored, so locking an option in the Dashboard always takes effect.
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
        $ignore = array_merge(OptionsTable::SITE_WIDE, $this->lockedOptionNames());
        foreach ($rows as $row) {
            if (in_array($row['name'], $ignore, true)) {
                continue;
            }
            Configure::write('options.' . $row['name'], $row['value']);
        }
    }

    /**
     * @return array<int, string> Names of the global options that are locked
     */
    private function lockedOptionNames(): array
    {
        try {
            return \Cake\Datasource\FactoryLocator::get('Table')->get('Options')->lockedOptions();
        } catch (\Throwable $e) {
            return [];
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
            if (in_array($row['name'], OptionsTable::SITE_WIDE, true)) {
                continue; // set in the global options only
            }
            if (array_key_exists($row['name'], $overrides)) {
                $row['value'] = $overrides[$row['name']];
            }
            $result[] = $row;
        }

        return $result;
    }
}
