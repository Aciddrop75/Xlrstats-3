<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\Utility\Security;
use Cake\Utility\Text;
use Cake\Validation\Validator;

/**
 * Web front users (table `users`).
 */
class AppUsersTable extends AppTable
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('users');
        $this->setDisplayField('username');
        $this->setPrimaryKey('id');
        $this->setEntityClass(\App\Model\Entity\AppUser::class);
        $this->addBehavior('Timestamp');
        $this->belongsTo('Groups', ['foreignKey' => 'group_id']);
        $this->belongsToMany('ServerGroups', [
            'foreignKey' => 'user_id',
            'targetForeignKey' => 'server_group_id',
            'joinTable' => 'server_groups_users',
            'saveStrategy' => 'replace',
        ]);
        $this->hasMany('UserDetails', ['foreignKey' => 'user_id', 'dependent' => true]);
        $this->hasMany('UserSoldiers', ['foreignKey' => 'user_id', 'dependent' => true]);
    }

    /**
     * @inheritDoc
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('username', 'create', 'Please enter a username.')
            ->notEmptyString('username', 'Please enter a username.')
            ->alphaNumeric('username', 'The username must be alphanumeric.')
            ->minLength('username', 3, 'The username must have at least 3 characters.')
            ->maxLength('username', 255)
            ->add('username', 'unique_username', [
                'rule' => 'validateUnique',
                'provider' => 'table',
                'message' => 'This username is already in use.',
            ]);

        $validator
            ->requirePresence('email', 'create', 'Please enter a valid email address.')
            ->notEmptyString('email', 'Please enter a valid email address.')
            ->email('email', false, 'Please enter a valid email address.')
            ->maxLength('email', 255)
            ->add('email', 'unique_email', [
                'rule' => 'validateUnique',
                'provider' => 'table',
                'message' => 'This email is already in use.',
            ]);

        $validator
            ->requirePresence('password', 'create', 'Please enter a password.')
            ->notEmptyString('password', 'Please enter a password.')
            ->minLength('password', 6, 'The password must have at least 6 characters.');

        $validator
            ->requirePresence('temppassword', 'create', 'The passwords are not equal, please try again.')
            ->notEmptyString('temppassword', 'The passwords are not equal, please try again.')
            ->sameAs('temppassword', 'password', 'The passwords are not equal, please try again.');

        $validator
            ->requirePresence('tos', 'create', 'You must agree to the terms of use.')
            ->equals('tos', '1', 'You must agree to the terms of use.');

        return $validator;
    }

    /**
     * Validation for administrators adding users (no confirmation field and no terms of use).
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationAdmin(Validator $validator): Validator
    {
        $validator = $this->validationDefault($validator);
        $validator->remove('temppassword');
        $validator->remove('tos');

        return $validator;
    }

    /**
     * Validation for editing an existing user in the dashboard: password is optional.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationEditAdmin(Validator $validator): Validator
    {
        $validator = $this->validationAdmin($validator);
        $validator->remove('password');
        $validator->allowEmptyString('password');
        $validator->minLength('password', 6, 'The password must have at least 6 characters.');

        return $validator;
    }

    /**
     * Validation for changing the own password.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationChangePassword(Validator $validator): Validator
    {
        $validator
            ->requirePresence('old_password', true, 'Invalid password.')
            ->notEmptyString('old_password', 'Invalid password.');
        $validator
            ->requirePresence('new_password', true, 'Please enter a password.')
            ->notEmptyString('new_password', 'Please enter a password.')
            ->minLength('new_password', 6, 'The password must have at least 6 characters.');
        $validator
            ->requirePresence('confirm_password', true, 'The passwords are not equal.')
            ->sameAs('confirm_password', 'new_password', 'The passwords are not equal.');

        return $validator;
    }

    /**
     * Validation for resetting a forgotten password.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationResetPassword(Validator $validator): Validator
    {
        $validator
            ->requirePresence('new_password', true, 'Please enter a password.')
            ->notEmptyString('new_password', 'Please enter a password.')
            ->minLength('new_password', 6, 'The password must have at least 6 characters.');
        $validator
            ->requirePresence('confirm_password', true, 'The passwords are not equal.')
            ->sameAs('confirm_password', 'new_password', 'The passwords are not equal.');

        return $validator;
    }

    /**
     * Finder used by the authentication layer: only active users with a verified e-mail address.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findAuth(SelectQuery $query): SelectQuery
    {
        return $query->where(['AppUsers.active' => 1, 'AppUsers.email_verified' => 1]);
    }

    /**
     * Returns user information in the "legacy" array shape that the templates use:
     * ['AppUser' => [...], 'Group' => [...], 'ServerGroup' => [[...], ...]]
     *
     * @param int|string|null $id User id
     * @return array<string, mixed>
     */
    public function getUserData(int|string|null $id): array
    {
        if (!$id) {
            return [];
        }
        $user = $this->find()
            ->contain(['Groups', 'ServerGroups'])
            ->where(['AppUsers.id' => (int)$id])
            ->disableHydration()
            ->first();
        if (!$user) {
            return [];
        }
        $groups = $user['group'] ?? [];
        $serverGroups = array_map(function (array $sg): array {
            unset($sg['_joinData']);

            return $sg;
        }, $user['server_groups'] ?? []);
        unset($user['group'], $user['server_groups'], $user['password'], $user['password_token'], $user['email_token']);

        return ['AppUser' => $user, 'Group' => $groups, 'ServerGroup' => $serverGroups];
    }

    /**
     * Prepare a new account for self registration (needs e-mail verification).
     *
     * @param \Cake\Datasource\EntityInterface $user New user entity (already patched with form data)
     * @return \Cake\Datasource\EntityInterface
     */
    public function prepareRegistration(EntityInterface $user): EntityInterface
    {
        $user->set('email_token', $this->generateToken());
        $user->set('email_token_expires', new DateTime('+1 day'));
        $user->set('email_verified', false);
        $user->set('active', true);
        $user->set('role', Configure::read('Users.defaultRole') ?: 'registered');
        $user->set('group_id', 3);
        $user->set('slug', $this->makeSlug((string)$user->get('username')));

        return $user;
    }

    /**
     * @param string $username Username
     * @return string
     */
    public function makeSlug(string $username): string
    {
        return strtolower(Text::slug($username));
    }

    /**
     * Cryptographically secure URL safe token.
     *
     * @param int $length Number of characters
     * @return string
     */
    public function generateToken(int $length = 32): string
    {
        return substr(bin2hex(Security::randomBytes((int)ceil($length / 2))), 0, $length);
    }

    /**
     * Mark the e-mail address belonging to a token as verified and activate the user.
     *
     * @param string|null $token E-mail token
     * @return \Cake\Datasource\EntityInterface
     * @throws \RuntimeException When the token is unknown or expired
     */
    public function verifyEmail(?string $token): EntityInterface
    {
        $user = $token === null || $token === '' ? null : $this->find()
            ->where(['AppUsers.email_verified' => 0, 'AppUsers.email_token' => $token])
            ->first();
        if (!$user) {
            throw new \RuntimeException(__('Invalid token, please check the email you were sent, and retry the verification link.'));
        }
        if ($user->get('email_token_expires') === null || $user->get('email_token_expires')->isPast()) {
            throw new \RuntimeException(__('The token has expired.'));
        }
        $user->set('active', true);
        $user->set('email_verified', true);
        $user->set('email_token', null);
        $user->set('email_token_expires', null);
        $this->saveOrFail($user, ['checkRules' => false, 'validate' => false]);

        return $user;
    }

    /**
     * Start a password reset: store a reset token for the user with this e-mail address.
     *
     * Only a SHA-256 hash of the token is stored, so a copy of the database (a backup, an SQL injection elsewhere)
     * cannot be used to reset passwords. The token itself goes out in the e-mail only.
     *
     * @param string $email E-mail address
     * @return array{0: \Cake\Datasource\EntityInterface, 1: string}|null The user and the token for the e-mail,
     *   or null if there is no active, verified user
     */
    public function createPasswordResetToken(string $email): ?array
    {
        $user = $this->find()->where(['AppUsers.email' => $email])->find('auth')->first();
        if (!$user) {
            return null;
        }
        $token = $this->generateToken(64);
        $user->set('password_token', self::hashToken($token));
        $user->set('email_token_expires', new DateTime('+12 hours'));
        $this->saveOrFail($user, ['checkRules' => false, 'validate' => false]);

        return [$user, $token];
    }

    /**
     * @param string $token Token as sent by e-mail
     * @return string The value stored in the database
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @param string|null $token Password reset token
     * @return \Cake\Datasource\EntityInterface|null
     */
    public function findByPasswordToken(?string $token): ?EntityInterface
    {
        if ($token === null || $token === '') {
            return null;
        }

        return $this->find('auth')
            ->where([
                'AppUsers.password_token' => self::hashToken($token),
                'AppUsers.email_token_expires >=' => new DateTime(),
            ])
            ->first();
    }

    /**
     * Remove registrations that were never verified and whose token has expired.
     *
     * @return void
     */
    public function removeExpiredRegistrations(): void
    {
        $this->deleteAll([
            'AppUsers.email_verified' => 0,
            'AppUsers.email_token_expires <' => new DateTime(),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        return $rules;
    }
}
