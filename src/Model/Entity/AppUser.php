<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\ORM\Entity;

/**
 * Web front user (table `users`).
 *
 * @property int $id
 * @property string $username
 * @property string $slug
 * @property string|null $password
 * @property string|null $password_token
 * @property string|null $email
 * @property bool|null $email_verified
 * @property string|null $email_token
 * @property \Cake\I18n\DateTime|null $email_token_expires
 * @property bool|null $tos
 * @property bool|null $active
 * @property \Cake\I18n\DateTime|null $last_login
 * @property \Cake\I18n\DateTime|null $last_action
 * @property bool|null $is_admin
 * @property int $group_id
 * @property string|null $role
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\Group|null $group
 * @property array<\App\Model\Entity\ServerGroup> $server_groups
 */
class AppUser extends Entity
{
    protected array $_accessible = [
        '*' => true,
        'id' => false,
        // Privileged fields are only ever set from trusted controller code via set().
        'group_id' => false,
        'is_admin' => false,
        'role' => false,
        'active' => false,
        'email_verified' => false,
        'email_token' => false,
        'email_token_expires' => false,
        'password_token' => false,
        'last_login' => false,
        'last_action' => false,
        'slug' => false,
    ];

    protected array $_hidden = ['password', 'password_token', 'email_token'];

    /**
     * Hash passwords as they are set.
     *
     * @param string|null $password Plain password
     * @return string|null
     */
    protected function _setPassword(?string $password): ?string
    {
        if ($password === null || $password === '') {
            return $password;
        }

        return (new DefaultPasswordHasher())->hash($password);
    }
}
