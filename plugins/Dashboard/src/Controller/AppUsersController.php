<?php
declare(strict_types=1);

namespace Dashboard\Controller;

use App\Model\Table\UserDetailsTable;
use App\Service\RegistrationPolicy;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Dashboard\Mailer\UserMailer;

/**
 * Account pages: login, logout, registration, e-mail verification, password reset/change, profile.
 *
 * @property \Authentication\Controller\Component\AuthenticationComponent $Authentication
 */
class AppUsersController extends AppController
{
    /**
     * @inheritDoc
     */
    public function beforeFilter(EventInterface $event): ?Response
    {
        $response = parent::beforeFilter($event);
        // The account pages (except the profile) are open to guests.
        if (Configure::read('Xlr.installed')) {
            $this->Authentication->allowUnauthenticated(['login', 'add', 'verify', 'resetPassword', 'index']);
        }
        // Everything but the profile page uses the stand-alone box layout.
        if ($this->request->getParam('action') !== 'edit') {
            $this->viewBuilder()->setLayout('Dashboard.user');
        } else {
            $this->viewBuilder()->setLayout('default');
        }
        $this->set('model', 'AppUser');

        return $response;
    }

    /**
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        return $this->redirectHome(__('That was not a valid request...'), 'info');
    }

    /**
     * Login. The form is processed by the authentication middleware.
     *
     * @return \Cake\Http\Response|null
     */
    public function login(): ?Response
    {
        $result = $this->Authentication->getResult();
        if ($result && $result->isValid()) {
            if ($this->request->is('post')) {
                $this->afterLogin();
                $target = $this->Authentication->getLoginRedirect() ?? $this->homeUrl();

                return $this->redirect($target);
            }
            $this->Flash->set(__('You are already logged in!'), ['key' => 'info']);

            return $this->redirect($this->homeUrl());
        }
        if ($this->request->is('post')) {
            $this->Flash->set(__('Invalid e-mail / password combination.  Please try again'), ['key' => 'error']);
        }
        $this->set('allowRegistration', RegistrationPolicy::isOpen());

        return null;
    }

    /**
     * Housekeeping after a successful login: last login time and upgrade of legacy password hashes.
     *
     * @return void
     */
    private function afterLogin(): void
    {
        $identity = $this->Authentication->getIdentity();
        if (!$identity) {
            return;
        }
        $users = $this->fetchTable('AppUsers');
        $user = $users->get($identity->getIdentifier());
        $user->set('last_login', new DateTime());

        // Passwords hashed by XLRstats v3 beta (SHA1) are replaced by a modern hash
        $plain = (string)$this->request->getData('password');
        $identifier = $this->Authentication->getAuthenticationService()->identifiers()->get('Password');
        if ($plain !== '' && $identifier->needsPasswordRehash()) {
            $user->setAccess('password', true);
            $user->set('password', $plain);
        }
        $users->save($user, ['checkRules' => false, 'validate' => false]);
        $this->Flash->set(
            __('{0} you have successfully logged in', (string)$user->get('username')),
            ['key' => 'success'],
        );
    }

    /**
     * @return \Cake\Http\Response
     */
    public function logout(): Response
    {
        $result = $this->Authentication->getResult();
        if ($result && $result->isValid()) {
            $this->Authentication->logout();
            // a new session: the logout message must be flashed after the old one is gone
            $this->request->getSession()->renew();
            $this->Flash->set(__('You have successfully logged out'), ['key' => 'success']);
        }

        return $this->redirect($this->homeUrl());
    }

    /**
     * Registration.
     *
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        if ($this->Authentication->getIdentity()) {
            $this->Flash->set(__('You are already registered and logged in!'), ['key' => 'info']);

            return $this->redirect('/');
        }
        if (!RegistrationPolicy::isOpen()) {
            // GET and POST alike: a closed site must not create accounts, whatever the form sends
            return $this->redirectHome(__('Registration is closed.'), 'info');
        }
        $users = $this->fetchTable('AppUsers');
        $user = $users->newEmptyEntity();
        if ($this->request->is('post')) {
            $user = $users->newEntity(
                array_intersect_key($this->request->getData(), array_flip(['username', 'email', 'password', 'temppassword', 'tos'])),
            );
            $users->prepareRegistration($user);
            $serverGroup = Configure::read('globals.advanced.subDomains')
                ? (int)$this->request->getSession()->read('server_group_id')
                : 1;
            $group = $users->ServerGroups->find()->where(['ServerGroups.id' => $serverGroup])->first()
                ?? $users->ServerGroups->find()->orderBy(['ServerGroups.id' => 'ASC'])->first();
            if ($group) {
                $user->set('server_groups', [$group]);
                $user->setDirty('server_groups', true);
            }
            if (!$user->getErrors() && $users->save($user, ['associated' => ['ServerGroups']])) {
                // only one message: "e-mail on its way" or, when sending failed, the warning (not both)
                if ($this->sendMail('verification', [$user], __('Your account has been created, but the verification e-mail could not be sent. Please contact the administrator of this site.'))) {
                    $this->Flash->set(
                        __('Your account has been created. You should receive an e-mail shortly to authenticate your account. Once validated you will be able to login.'),
                        ['key' => 'success'],
                    );
                }

                return $this->redirect(['action' => 'login']);
            }
            $user->unset(['password', 'temppassword']);
            $this->Flash->set(__('Your account could not be created. Please, try again.'), ['key' => 'error']);
        }
        $this->set('userEntity', $user);

        return null;
    }

    /**
     * E-mail verification link.
     *
     * @param string $type Always "email"
     * @param string|null $token Token from the e-mail
     * @return \Cake\Http\Response
     */
    public function verify(string $type = 'email', ?string $token = null): Response
    {
        try {
            $this->fetchTable('AppUsers')->verifyEmail($token);
            $this->Flash->set(__('Your e-mail has been validated!'), ['key' => 'success']);

            return $this->redirect(['action' => 'login']);
        } catch (\RuntimeException $e) {
            return $this->redirectHome($e->getMessage());
        }
    }

    /**
     * Forgotten password: without token ask for the e-mail address, with token set a new password.
     *
     * @param string|null $token Password reset token
     * @return \Cake\Http\Response|null
     */
    public function resetPassword(?string $token = null): ?Response
    {
        $users = $this->fetchTable('AppUsers');
        if ($token === null || $token === '') {
            if ($this->request->is('post')) {
                $email = trim((string)$this->request->getData('email'));
                $reset = $email !== '' ? $users->createPasswordResetToken($email) : null;
                if ($reset) {
                    if ($this->sendMail('passwordReset', $reset, __('The e-mail with the instructions could not be sent. Please contact the administrator of this site.'))) {
                        $this->Flash->set(__('You should receive an e-mail with further instructions shortly'), ['key' => 'success']);
                    }

                    return $this->redirect(['action' => 'login']);
                }
                // The same answer whether or not the address belongs to an account: the form must not tell strangers
                // which e-mail addresses are registered here.
                $this->Flash->set(__('If that e-mail address belongs to an account, you will receive an e-mail with further instructions shortly'), ['key' => 'success']);

                return $this->redirect(['action' => 'login']);
            }
            $this->viewBuilder()->setTemplate('request_password_change');

            return null;
        }

        $user = $users->findByPasswordToken($token);
        if (!$user) {
            $this->Flash->set(__('Invalid password reset token, try again.'), ['key' => 'error']);

            return $this->redirect(['action' => 'reset_password']);
        }
        $form = $users->newEmptyEntity();
        if ($this->request->is('post')) {
            $form = $users->newEntity($this->request->getData(), ['validate' => 'resetPassword', 'fields' => ['new_password', 'confirm_password']]);
            if (!$form->getErrors()) {
                $user->setAccess('password', true);
                $user->set('password', (string)$this->request->getData('new_password'));
                $user->set('password_token', null);
                $user->set('email_token_expires', null);
                $users->saveOrFail($user, ['checkRules' => false, 'validate' => false]);
                $this->Flash->set(__('Password changed, you can now login with your new password.'), ['key' => 'success']);

                return $this->redirect(['action' => 'login']);
            }
        }
        $this->set('token', $token);
        $this->set('userEntity', $form);

        return null;
    }

    /**
     * Change the own password.
     *
     * @return \Cake\Http\Response|null
     */
    public function changePassword(): ?Response
    {
        if (!$this->user) {
            $this->Flash->set(__('Hey buddy, you need to login first!'), ['key' => 'info']);

            return $this->redirect(['action' => 'login']);
        }
        $users = $this->fetchTable('AppUsers');
        $form = $users->newEmptyEntity();
        if ($this->request->is('post')) {
            $form = $users->newEntity(
                $this->request->getData(),
                ['validate' => 'changePassword', 'fields' => ['old_password', 'new_password', 'confirm_password']],
            );
            $user = $users->get($this->Authentication->getIdentity()->getIdentifier());
            $hasher = $this->Authentication->getAuthenticationService()->identifiers()->get('Password')->getPasswordHasher();
            if (!$form->getErrors() && !$hasher->check((string)$this->request->getData('old_password'), (string)$user->get('password'))) {
                $form->setError('old_password', ['wrong' => __('Invalid password.')]);
            }
            if (!$form->getErrors()) {
                $user->setAccess('password', true);
                $user->set('password', (string)$this->request->getData('new_password'));
                // a reset link that is still open must not work after the password was changed
                $user->set('password_token', null);
                $users->saveOrFail($user, ['checkRules' => false, 'validate' => false]);
                $this->Flash->set(__('Password changed.'), ['key' => 'success']);

                return $this->redirect('/');
            }
        }
        $this->set('userEntity', $form);

        return null;
    }

    /**
     * The profile page: player token, own soldiers and the details shown on the player page.
     *
     * @return \Cake\Http\Response|null
     */
    public function edit(): ?Response
    {
        if (!$this->user) {
            $this->Flash->set(__('Hey buddy, you need to login first!'), ['key' => 'info']);

            return $this->redirect(['action' => 'login']);
        }
        $details = $this->fetchTable('UserDetails');
        $userId = (int)$this->user['AppUser']['id'];
        if ($this->request->is(['post', 'put'])) {
            $submitted = (array)$this->request->getData('UserDetail', []);
            if ($details->saveDetails($userId, $submitted)) {
                $this->Flash->set(__('Profile saved.'), ['key' => 'success']);
            } else {
                $this->Flash->set(__('Could not save your profile.'), ['key' => 'error']);
            }
        }
        $stored = $details->getDetails($userId);
        $profile = [];
        foreach (UserDetailsTable::PROFILE_FIELDS as $field) {
            $profile[$field] = $stored['User.' . $field] ?? '';
        }
        $this->set('profile', $profile);

        return null;
    }

    /**
     * Send an e-mail with the user mailer; a failure is logged and flashed, but does not stop the request.
     *
     * @param string $action Mailer action
     * @param array<int, mixed> $args Arguments of the mailer action
     * @param string $failureMessage Message flashed when sending fails
     * @return bool The e-mail was handed to the mail server
     */
    private function sendMail(string $action, array $args, string $failureMessage): bool
    {
        try {
            (new UserMailer())->send($action, $args);

            return true;
        } catch (\Throwable $e) {
            $this->log('Could not send e-mail: ' . $e->getMessage(), 'error');
            $this->Flash->set($failureMessage, ['key' => 'warning']);

            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function homeUrl(): array
    {
        return [
            'plugin' => null,
            'prefix' => false,
            'controller' => 'Pages',
            'action' => 'display',
            'home',
            'server' => Configure::read('server_id'),
        ];
    }
}
