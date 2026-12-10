<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Core\Configure;
use Cake\Validation\Validator;

/**
 * Global options (table `options`).
 */
class OptionsTable extends AppTable
{
    /**
     * Options added after the first release. Rows that are missing in the `options` table are created with these
     * values the first time the site runs, so an upgrade needs no SQL: group, name, value, description.
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: string}>
     */
    public const DEFAULTS = [
        ['website', 'show_map', '1', '<b>[Yes]</b> Show the map on the Online Players page'],
        ['website', 'show_players_on_map', '1', '<b>[Yes]</b> Show a pin on the map for every player that is online (place found from the IP address, approximate)'],
        ['website', 'show_recent_on_map', '1', '<b>[Yes]</b> Also show where the players of the last days came from on the map (places and numbers only, no names), so the map is not empty when nobody is online'],
        ['website', 'allow_registration', '1', '<b>[Yes]</b> Allow visitors to register an account themselves. Set to No to close the Register page (you can still add users in the Dashboard)'],
    ];

    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('options');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');
    }

    /**
     * @inheritDoc
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('name')
            ->minLength('name', 5, 'FATAL: variable name is too short (at least 5 characters).');
        $validator->allowEmptyString('value');

        return $validator;
    }

    /**
     * Write all global options to Configure under `options.<name>`.
     *
     * @return void
     */
    public function load(): void
    {
        $known = [];
        foreach ($this->find()->select(['name', 'value'])->disableHydration()->all() as $row) {
            Configure::write('options.' . $row['name'], $row['value']);
            $known[$row['name']] = true;
        }
        $this->createMissingDefaults($known);
    }

    /**
     * Create the options of self::DEFAULTS that do not exist yet (once per installation) and use their defaults now.
     *
     * @param array<string, bool> $known Names of the options that exist
     * @return void
     */
    private function createMissingDefaults(array $known): void
    {
        foreach (self::DEFAULTS as [$group, $name, $value, $description]) {
            if (isset($known[$name])) {
                continue;
            }
            Configure::write('options.' . $name, $value);
            try {
                $this->getConnection()->insert('options', [
                    'group' => $group,
                    'name' => $name,
                    'value' => $value,
                    'locked' => 0,
                    'description' => $description,
                ]);
            } catch (\Throwable $e) {
                // Read-only database user or a second request created it first: the default value is used anyway.
                \Cake\Log\Log::debug('Option ' . $name . ' not created: ' . $e->getMessage(), ['scope' => 'options']);
            }
        }
    }

    /**
     * Names of options that may not be changed by server admins.
     *
     * @return array<string>
     */
    public function lockedOptions(): array
    {
        return $this->find()
            ->select(['name'])
            ->where(['locked' => 1])
            ->disableHydration()
            ->all()
            ->extract('name')
            ->toList();
    }
}
