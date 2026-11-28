<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\ServerContext;
use App\Service\XlrFunctions;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Response;

/**
 * Base controller: determines the server the request is about, loads the options and the game
 * configuration, identifies the user and selects the theme.
 *
 * Replaces the 400 line AppController (beforeFilter chain) of XLRstats v3 beta.
 *
 * @property \Authentication\Controller\Component\AuthenticationComponent $Authentication
 * @property \Cake\Controller\Component\FlashComponent $Flash
 */
class AppController extends Controller
{
    /**
     * User information: ['AppUser' => [...], 'Group' => [...], 'ServerGroup' => [[...]]] (empty for guests).
     *
     * @var array<string, mixed>
     */
    protected array $user = [];

    protected XlrFunctions $xlr;

    protected ServerContext $serverContext;

    /**
     * @inheritDoc
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Flash');
        if (Configure::read('Xlr.installed')) {
            $this->loadComponent('Authentication.Authentication', ['requireIdentity' => false]);
        }
        $this->xlr = new XlrFunctions();
        $this->serverContext = new ServerContext();
    }

    /**
     * @inheritDoc
     */
    public function beforeFilter(EventInterface $event): ?Response
    {
        parent::beforeFilter($event);
        // Like the RequestHandler of CakePHP 2: ajax requests are rendered without the page layout
        if ($this->request->is('ajax')) {
            $this->viewBuilder()->setLayout('ajax');
        }
        if (!Configure::read('Xlr.installed')) {
            return null;
        }

        if ($this->isAdminAction()) {
            // Dashboard: anonymous visitors are sent to the login page (and back afterwards)
            $this->Authentication->setConfig('requireIdentity', true);
        }
        $this->user = $this->loadUser();
        $this->serverContext->load($this->request, $this->user, $this->isAdminAction());
        if ($this->user && $this->isAdminAction() && !$this->isDashboardAuthorized()) {
            return $this->redirectHome(__('Did you really think you are allowed to see that?'));
        }
        if ($this->serverContext->unsupportedGame) {
            $this->Flash->set(__('This game is NOT supported!'), ['key' => 'info']);
        }
        $this->applyTheme();

        return null;
    }

    /**
     * @inheritDoc
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $this->set('user', $this->user);
        $this->set('isAuthorized', $this->isServerGroupAuthorized());
        $this->set('serverId', Configure::read('server_id'));
    }

    /**
     * Is this a dashboard request?
     *
     * @return bool
     */
    protected function isAdminAction(): bool
    {
        return $this->request->getParam('prefix') === 'Admin';
    }

    /**
     * Load the data of the logged in user.
     *
     * @return array<string, mixed>
     */
    protected function loadUser(): array
    {
        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return [];
        }

        return $this->fetchTable('AppUsers')->getUserData($identity->getIdentifier());
    }

    /**
     * Select the theme chosen in the options.
     *
     * @return void
     */
    protected function applyTheme(): void
    {
        $theme = (string)Configure::read('options.theme');
        $themes = (array)Configure::read('Xlr.themes');
        if (isset($themes[$theme]) && $themes[$theme] !== null) {
            $this->viewBuilder()->setTheme($themes[$theme]);
        }
    }

    /**
     * Is the logged in user allowed to use the requested dashboard controller?
     *
     * Super admins may use everything. Groups listed in globals.advanced.serverGroupAdmins may use the
     * controllers configured in config/xlrstats/permissions.php, but only for the server groups they belong to.
     * Everybody else has no dashboard access.
     *
     * @return bool
     */
    protected function isDashboardAuthorized(): bool
    {
        if ((int)($this->user['AppUser']['group_id'] ?? 0) === (int)Configure::read('permissions.superAdminGroupId', 1)) {
            return true;
        }
        $groupName = $this->user['Group']['name'] ?? null;
        if ($groupName === null || !in_array($groupName, (array)Configure::read('globals.advanced.serverGroupAdmins'), true)) {
            return false;
        }
        $prefix = (string)$this->request->getParam('prefix');
        $allowed = (array)Configure::read('permissions.dashboard.' . $prefix);

        return in_array($this->request->getParam('controller'), $allowed, true) && $this->isServerGroupAuthorized();
    }

    /**
     * May the user administer the server group of the current server? (Super admins may administer all.)
     *
     * @return bool
     */
    protected function isServerGroupAuthorized(): bool
    {
        if (!$this->user) {
            return false;
        }
        if ((int)($this->user['AppUser']['group_id'] ?? 0) === (int)Configure::read('permissions.superAdminGroupId', 1)) {
            return true;
        }
        $current = $this->request->getSession()->read('server_group_id');
        foreach ($this->user['ServerGroup'] ?? [] as $serverGroup) {
            if ($current !== null && (int)$serverGroup['id'] === (int)$current) {
                return true;
            }
        }

        return false;
    }

    /**
     * Flash an error and send the visitor to the home page of the current server.
     *
     * @param string $message Message
     * @param string $key Flash key (error, info, success, warning)
     * @return \Cake\Http\Response
     */
    protected function redirectHome(string $message, string $key = 'error'): Response
    {
        $this->Flash->set($message, ['key' => $key]);

        return $this->redirect([
            'plugin' => null,
            'prefix' => false,
            'controller' => 'Pages',
            'action' => 'display',
            'home',
            'server' => Configure::read('server_id'),
        ]);
    }

    /**
     * Respond with JSON (DataTables endpoints).
     *
     * @param mixed $data Data
     * @return \Cake\Http\Response
     */
    protected function jsonResponse(mixed $data): Response
    {
        return $this->response
            ->withType('application/json')
            ->withStringBody((string)json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    /**
     * Only ajax calls are allowed (the tab contents on the player page).
     *
     * @return \Cake\Http\Response|null Redirect response when the request is not an ajax call
     */
    protected function requireAjax(): ?Response
    {
        if (!$this->request->is('ajax')) {
            return $this->redirectHome(__('That was not a valid request...'));
        }

        return null;
    }
}
