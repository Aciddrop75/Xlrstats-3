<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Key/value profile details of a user (table `user_details`), stored as field "User.<name>".
 */
class UserDetailsTable extends AppTable
{
    /**
     * Profile fields that can be edited by users (field name without the "User." prefix).
     */
    public const PROFILE_FIELDS = [
        'clan_tag', 'public_email', 'origin_account', 'steam_account', 'facebook', 'googleplus', 'twitter', 'playertoken',
    ];

    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('user_details');
        $this->setDisplayField('field');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
        $this->belongsTo('AppUsers', ['foreignKey' => 'user_id']);
    }

    /**
     * Details of a user as field => value, e.g. ['User.clan_tag' => 'ABC'].
     *
     * @param int|string $userId User id
     * @return array<string, string|null>
     */
    public function getDetails(int|string $userId): array
    {
        return $this->find('list', keyField: 'field', valueField: 'value')
            ->where(['UserDetails.user_id' => (string)$userId])
            ->toArray();
    }

    /**
     * Save the profile details of a user (inserts or updates one row per field).
     *
     * @param int|string $userId User id
     * @param array<string, mixed> $data Form data: field name without prefix => value
     * @return bool
     */
    public function saveDetails(int|string $userId, array $data): bool
    {
        $position = 1;

        return $this->getConnection()->transactional(function () use ($userId, $data, &$position): bool {
            foreach (self::PROFILE_FIELDS as $name) {
                if (!array_key_exists($name, $data)) {
                    continue;
                }
                $value = trim((string)$data[$name]);
                $field = 'User.' . $name;
                $row = $this->find()->where(['UserDetails.user_id' => (string)$userId, 'UserDetails.field' => $field])->first();
                $row ??= $this->newEmptyEntity();
                $row = $this->patchEntity($row, [
                    'user_id' => (string)$userId,
                    'field' => $field,
                    'value' => $value,
                    'input' => 'text',
                    'data_type' => 'string',
                    'label' => $name,
                    'position' => $position++,
                ], ['validate' => false]);
                if (!$this->save($row, ['checkRules' => false])) {
                    return false;
                }
            }

            return true;
        });
    }
}
