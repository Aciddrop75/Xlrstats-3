<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\ServerRequest;
use Cake\ORM\Locator\LocatorAwareTrait;
use PDO;

/**
 * Determines the server (and with that the B3 database) a request is about and loads all
 * per-request configuration into Configure:
 *
 *  - options.*                   global options and the options of the current server
 *  - servers.<id>.*              all servers the user may see
 *  - server_id / first_server_id the current / first server
 *  - server.subdomain            sub domain of the request (or "www")
 *  - weapons, maps, teams...     the game configuration of the current server
 *
 * This replaces the long chain of loadX() calls of the AppController::beforeFilter() of XLRstats 3 beta.
 */
class ServerContext
{
    use LocatorAwareTrait;

    /**
     * @var bool Whether the game of the current server has no configuration file.
     */
    public bool $unsupportedGame = false;

    /**
     * Load everything for this request.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @param array<string, mixed> $user User data as returned by AppUsersTable::getUserData() (empty if guest)
     * @param bool $isAdminAction Whether this is a dashboard (admin prefix) request
     * @return void
     */
    public function load(ServerRequest $request, array $user = [], bool $isAdminAction = false): void
    {
        $this->detectSubdomain($request);
        $this->fetchTable('Options')->load();
        $this->fetchTable('Servers')->loadServers($user ?: null, $isAdminAction);
        $serverId = $this->determineServerId($request);
        Configure::write('server_id', $serverId);
        if ($serverId) {
            $this->fetchTable('ServerOptions')->load($serverId);
            $this->loadGameConfig($serverId);
            $this->configureB3Connection($serverId);
            $request->getSession()->write('server_group_id', Configure::read('servers.' . $serverId . '.server_group_id'));
            Configure::write('server.servergroup_id', Configure::read('servers.' . $serverId . '.server_group_id'));
        }
    }

    /**
     * Sub domain of the request: "www" when it has none.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @return void
     */
    private function detectSubdomain(ServerRequest $request): void
    {
        $host = strtolower((string)preg_replace('/:\d+$/', '', $request->host() ?? ''));
        $parts = explode('.', $host, 3);
        $subdomain = count($parts) <= 2 || $parts[0] === 'www' || filter_var($host, FILTER_VALIDATE_IP) ? 'www' : $parts[0];
        Configure::write('server.subdomain', $subdomain);
    }

    /**
     * Server of this request: the `server` route parameter wins, then the one remembered in the session,
     * then the first available server.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @return int|null
     * @throws \Cake\Http\Exception\NotFoundException When the URL names a server that does not exist
     */
    private function determineServerId(ServerRequest $request): ?int
    {
        $session = $request->getSession();
        $known = (array)Configure::read('servers');
        $first = Configure::read('first_server_id');
        $first = $first === null ? null : (int)$first;

        $param = $request->getParam('server');
        if ($param !== null && $param !== '') {
            if (!isset($known[(int)$param])) {
                throw new NotFoundException(__('The server with id "{0}" does not exist.', h((string)$param)));
            }
            $session->write('server_id', (int)$param);

            return (int)$param;
        }
        $remembered = $session->read('server_id');
        if ($remembered !== null && isset($known[(int)$remembered])) {
            return (int)$remembered;
        }

        return $first;
    }

    /**
     * Load the game configuration (weapons, maps, teams, ...) of the current server on top of the defaults.
     *
     * @param int $serverId Server id
     * @return void
     */
    private function loadGameConfig(int $serverId): void
    {
        $this->unsupportedGame = false;
        Configure::load('default', 'xlrstats_games');
        $game = (string)Configure::read('servers.' . $serverId . '.gamename');
        if ($game === '' || $game === 'default') {
            return;
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/', $game) || !is_file(CONFIG . 'games' . DS . $game . '.php')) {
            // A game without a configuration file: show the server with the generic game configuration.
            $this->unsupportedGame = true;
            Configure::write('servers.' . $serverId . '.gamename', 'default');

            return;
        }
        Configure::load($game, 'xlrstats_games');
        // Your own additions (config/games/local/<game>.php) win over the shipped profile and survive upgrades
        foreach (static::localGameOverrides($game) as $key => $value) {
            $current = Configure::read((string)$key);
            Configure::write((string)$key, is_array($current) && is_array($value) ? array_replace($current, $value) : $value);
        }
    }

    /**
     * Your own additions to a game profile: config/games/local/<game>.php returns an array with the same layout as the
     * profile (for example only a 'maps' list with your custom maps). Entries replace the shipped ones by key.
     * The file is never part of a release, so upgrades leave it alone.
     *
     * @param string $game Game name
     * @return array<string, mixed>
     */
    public static function localGameOverrides(string $game): array
    {
        $file = CONFIG . 'games' . DS . 'local' . DS . $game . '.php';
        if (!preg_match('/^[A-Za-z0-9_]+$/', $game) || !is_file($file)) {
            return [];
        }
        $local = (static function (string $file): mixed {
            return require $file;
        })($file);

        return is_array($local) ? $local : [];
    }

    /**
     * (Re)configure the "b3" connection from the credentials of the current server.
     *
     * @param int $serverId Server id
     * @return void
     */
    private function configureB3Connection(int $serverId): void
    {
        if (in_array('b3', ConnectionManager::configured(), true)) {
            ConnectionManager::drop('b3');
        }
        ConnectionManager::setConfig('b3', static::b3ConnectionConfig((array)Configure::read('servers.' . $serverId)));
    }

    /**
     * Connection settings for the B3 database of a server row of the `servers` table.
     *
     * @param array<string, mixed> $server Server row (dbhost, dbuser, dbpass, dbname)
     * @return array<string, mixed>
     */
    public static function b3ConnectionConfig(array $server): array
    {
        $host = (string)($server['dbhost'] ?? 'localhost');
        $port = null;
        if (preg_match('/^([^:]+):(\d{1,5})$/', $host, $m)) {
            [$host, $port] = [$m[1], (int)$m[2]];
        }
        $config = [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'persistent' => false,
            'host' => $host,
            'username' => (string)($server['dbuser'] ?? ''),
            'password' => (string)($server['dbpass'] ?? ''),
            'database' => (string)($server['dbname'] ?? ''),
            'encoding' => (string)Configure::read('Xlr.b3Encoding', 'utf8mb4'),
            'quoteIdentifiers' => true,
            'cacheMetadata' => true,
            'log' => false,
            'flags' => [PDO::ATTR_TIMEOUT => 5],
        ];
        if ($port) {
            $config['port'] = $port;
        }

        return $config;
    }
}
