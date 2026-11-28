<?php
declare(strict_types=1);

namespace App\Controller;

use App\Utility\SqlSplitter;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Response;
use Cake\Utility\Security;

/**
 * Web installer: server check, database, super admin account, first game server.
 *
 * Only reachable until the installation is finished (config/install.lock exists).
 */
class InstallController extends AppController
{
    public const TOTAL_STEPS = 5;

    /**
     * @inheritDoc
     */
    public function beforeFilter(EventInterface $event): ?Response
    {
        if (Configure::read('Xlr.installed') || Configure::read('Xlr.installerEnabled') === false) {
            return $this->redirect('/');
        }
        $this->viewBuilder()->setLayout('install');
        @set_time_limit(0);

        return null;
    }

    /**
     * @inheritDoc
     */
    public function beforeRender(EventInterface $event): void
    {
        $this->set('installTotalSteps', self::TOTAL_STEPS);
    }

    /**
     * Welcome.
     *
     * @return void
     */
    public function index(): void
    {
        $this->setStep(0);
    }

    /**
     * Step 1: does the server meet the requirements?
     *
     * @return \Cake\Http\Response|null
     */
    public function serverTest(): ?Response
    {
        $this->setStep(1);
        if ($this->request->is('post')) {
            $this->stepSuccess('server_test');

            return $this->redirect(['action' => 'database']);
        }
        $tests = [
            'php' => [
                'test' => version_compare(PHP_VERSION, '8.1.0', '>='),
                'msg' => __('Your PHP version is not supported. Check that your version is 8.1.0 or newer.'),
            ],
            'pdo_mysql' => [
                'test' => extension_loaded('pdo_mysql'),
                'msg' => __('The PDO MySQL extension (pdo_mysql) is not loaded on your server.'),
            ],
            'mbstring' => [
                'test' => extension_loaded('mbstring'),
                'msg' => __('The mbstring extension is not loaded on your server.'),
            ],
            'intl' => [
                'test' => extension_loaded('intl'),
                'msg' => __('The intl extension is not loaded on your server.'),
            ],
            'simplexml' => [
                'test' => extension_loaded('simplexml') && extension_loaded('dom'),
                'msg' => __('The SimpleXML and DOM extensions are needed to read server status files and feeds.'),
            ],
            'url_fopen' => [
                'test' => (bool)ini_get('allow_url_fopen'),
                'msg' => __('"allow_url_fopen" must be enabled in your php.ini to read server status files and feeds.'),
            ],
            'tmp_writable' => [
                'test' => is_writable(TMP),
                'msg' => __('The tmp folder is not writable.'),
            ],
            'cache_writable' => [
                'test' => is_dir(CACHE) && is_writable(CACHE),
                'msg' => __('The tmp/cache folder is not writable.'),
            ],
            'sessions_writable' => [
                'test' => is_dir(TMP . 'sessions') && is_writable(TMP . 'sessions'),
                'msg' => __('The tmp/sessions folder is not writable.'),
            ],
            'logs_writable' => [
                'test' => is_dir(LOGS) && is_writable(LOGS),
                'msg' => __('The logs folder is not writable.'),
            ],
            'config_writable' => [
                'test' => is_writable(CONFIG),
                'msg' => __('The config folder is not writable.'),
            ],
        ];
        $success = !in_array(false, array_column($tests, 'test'), true);
        $this->set(compact('success', 'tests'));

        return null;
    }

    /**
     * Step 2: connect to the database of the web front, create the tables and write the configuration.
     *
     * @return \Cake\Http\Response|null
     */
    public function database(): ?Response
    {
        $this->setStep(2);
        if (!$this->stepSuccess('server_test', true)) {
            return $this->redirect(['action' => 'index']);
        }
        $this->set('data', ['host' => 'localhost', 'port' => '3306', 'database' => '', 'login' => '', 'email_from' => '']);
        if (!$this->request->is('post')) {
            return null;
        }

        $data = [
            'host' => trim((string)$this->request->getData('host', 'localhost')),
            'port' => trim((string)$this->request->getData('port', '3306')),
            'database' => trim((string)$this->request->getData('database')),
            'login' => trim((string)$this->request->getData('login')),
            'password' => (string)$this->request->getData('password'),
            'email_from' => trim((string)$this->request->getData('email_from')),
        ];
        $this->set('data', ['password' => ''] + $data);
        if ($data['host'] === '' || $data['database'] === '' || $data['login'] === '' || !ctype_digit($data['port'])) {
            $this->Flash->set(__('Please fill in the host, port, database name and user name.'), ['key' => 'error']);

            return null;
        }
        if ($data['email_from'] !== '' && !filter_var($data['email_from'], FILTER_VALIDATE_EMAIL)) {
            $this->Flash->set(__('The e-mail "from" address is not a valid e-mail address.'), ['key' => 'error']);

            return null;
        }

        try {
            $pdo = new \PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $data['host'], (int)$data['port'], $data['database']),
                $data['login'],
                $data['password'],
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_TIMEOUT => 5],
            );
        } catch (\PDOException $e) {
            $this->Flash->set(__('Could not connect to the database: {0}', $e->getMessage()), ['key' => 'error']);

            return null;
        }

        try {
            $existing = array_intersect(
                ['users', 'servers', 'options', 'groups'],
                $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN),
            );
            $resume = false;
            if ($existing) {
                // An interrupted installation (tables exist, but no user was created yet) can be resumed.
                $resume = in_array('users', $existing, true) && (int)$pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn() === 0;
                if (!$resume) {
                    $this->Flash->set(
                        __('A previous installation of XLRstats already exists in this database, please empty your database!'),
                        ['key' => 'error'],
                    );

                    return null;
                }
            }
            if (!$resume) {
                $sql = (string)file_get_contents(CONFIG . 'schema' . DS . 'xlrstats.sql');
                foreach (SqlSplitter::split($sql) as $statement) {
                    $pdo->exec($statement);
                }
            }
        } catch (\PDOException $e) {
            $this->Flash->set(__('Could not create the database tables: {0}', $e->getMessage()), ['key' => 'error']);

            return null;
        }

        if (!$this->writeLocalConfig($data)) {
            $this->Flash->set(__('Could not write config/app_local.php. Check the file permissions of the config folder.'), ['key' => 'error']);

            return null;
        }
        $this->stepSuccess('database');

        // The security salt changed, so the CSRF cookie issued earlier no longer validates. Expire it on the
        // path it was set for (the web root of the app, which is not "/" in a sub-folder install) so a new one
        // is issued for the next page.
        $path = (string)$this->request->getAttribute('webroot') ?: '/';
        $response = $this->redirect(['action' => 'user_account'])
            ->withExpiredCookie(new Cookie('csrfToken', '', null, $path));
        if ($path !== '/') {
            $response = $response->withExpiredCookie(new Cookie('csrfToken', '', null, '/'));
        }

        return $response;
    }

    /**
     * Step 3: the super admin account.
     *
     * @return \Cake\Http\Response|null
     */
    public function userAccount(): ?Response
    {
        $this->setStep(3);
        if (!$this->stepSuccess(['server_test', 'database'], true)) {
            return $this->redirect(['action' => 'index']);
        }
        $users = $this->fetchTable('AppUsers');
        $user = $users->newEmptyEntity();
        if ($this->request->is('post')) {
            $user = $users->newEntity(
                ['tos' => '1'] + array_intersect_key($this->request->getData(), array_flip(['username', 'email', 'password', 'temppassword'])),
            );
            $user->set([
                'slug' => strtolower((string)$user->get('username')),
                'email_verified' => true,
                'active' => true,
                'group_id' => 1,
                'role' => 'registered',
            ], ['guard' => false]);
            if (!$user->getErrors() && $users->save($user)) {
                $this->stepSuccess('user_account');

                return $this->redirect(['action' => 'first_server']);
            }
            $this->Flash->set(__('Could not create new user, please try again.'), ['key' => 'error']);
        }
        $this->set('user', $user);

        return null;
    }

    /**
     * Step 4: the first game server.
     *
     * @return \Cake\Http\Response|null
     */
    public function firstServer(): ?Response
    {
        $this->setStep(4);
        if (!$this->stepSuccess(['server_test', 'database', 'user_account'], true)) {
            return $this->redirect(['action' => 'index']);
        }
        $servers = $this->fetchTable('Servers');
        $server = $servers->newEmptyEntity();
        if ($this->request->is('post')) {
            $fields = ['gamename', 'servername', 'dbhost', 'dbuser', 'dbpass', 'dbname', 'statusurl'];
            $server = $servers->newEntity(array_intersect_key($this->request->getData(), array_flip($fields)));
            $server->set(['active' => true, 'server_group_id' => 1], ['guard' => false]);
            if (!isset(Configure::read('games')[$server->get('gamename')])) {
                $server->setError('gamename', __('Please select your game'));
            }
            if (!$server->getErrors() && $servers->save($server)) {
                $this->stepSuccess('first_server');

                return $this->redirect(['action' => 'finish']);
            }
            $this->Flash->set(__('Could not create the server, please try again.'), ['key' => 'error']);
        }
        $this->set('server', $server);
        $this->set('games', Configure::read('games'));

        return null;
    }

    /**
     * Step 5: write the lock file.
     *
     * @return \Cake\Http\Response|null
     */
    public function finish(): ?Response
    {
        $this->setStep(5);
        if (!$this->stepSuccess(['server_test', 'database', 'user_account', 'first_server'], true)) {
            return $this->redirect(['action' => 'index']);
        }
        if (@file_put_contents(CONFIG . 'install.lock', (string)time()) === false) {
            $this->Flash->set(__('Could not write the "install.lock" file. Check the file permissions of the config folder and refresh this page.'), ['key' => 'error']);

            return null;
        }
        $this->request->getSession()->delete('XlrInstall');
        Cache::clearAll();
        try {
            // fetch the free IP location database (DB-IP, no key) in the background; the map and flags need it
            \App\Service\GeoIpUpdater::startBackground(false);
        } catch (\Throwable $e) {
            // not important: the cron job or the Dashboard page "Map & location data" does it later
        }
        $this->Flash->set(__('Installation successful! Please log in to the administration dashboard.'), ['key' => 'success']);

        // The application routes are not loaded in installer mode, so use a literal URL.
        return $this->redirect('/login');
    }

    /**
     * @param int $step Current step (0 = welcome)
     * @return void
     */
    private function setStep(int $step): void
    {
        $this->set('installStep', $step);
        $this->set('installPercentage', $step / self::TOTAL_STEPS * 100);
    }

    /**
     * Mark an installation step as done, or check whether steps are done.
     *
     * @param string|array<int, string> $step Step(s)
     * @param bool $check Check instead of mark
     * @return bool
     */
    private function stepSuccess(string|array $step, bool $check = false): bool
    {
        $session = $this->request->getSession();
        if (!$check) {
            $session->write('XlrInstall.' . $step, 'success');

            return true;
        }
        foreach ((array)$step as $name) {
            if (!$session->check('XlrInstall.' . $name)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Write config/app_local.php with the database connection and a fresh security salt.
     *
     * @param array<string, string> $db Connection data
     * @return bool
     */
    private function writeLocalConfig(array $db): bool
    {
        $config = [
            'debug' => false,
            'Security' => ['salt' => Security::randomString(64)],
            'Datasources' => [
                'default' => [
                    'host' => $db['host'],
                    'port' => (int)$db['port'],
                    'username' => $db['login'],
                    'password' => $db['password'],
                    'database' => $db['database'],
                ],
            ],
        ];
        if (($db['email_from'] ?? '') !== '') {
            $config['Email'] = ['default' => ['from' => [$db['email_from'] => 'XLRstats']]];
        }
        $contents = "<?php\n"
            . "// Written by the XLRstats installer. Safe to edit; do not publish this file.\n"
            . 'return ' . var_export($config, true) . ";\n";

        return @file_put_contents(CONFIG . 'app_local.php', $contents) !== false;
    }
}
