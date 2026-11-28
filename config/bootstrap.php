<?php
declare(strict_types=1);

/**
 * XLRstats web front - application bootstrap.
 */

require __DIR__ . DIRECTORY_SEPARATOR . 'paths.php';
require CORE_PATH . 'config' . DS . 'bootstrap.php';

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;
use Cake\Datasource\ConnectionManager;
use Cake\Error\ErrorTrap;
use Cake\Error\ExceptionTrap;
use Cake\Log\Log;
use Cake\Mailer\Mailer;
use Cake\Mailer\TransportFactory;
use Cake\Routing\Router;
use Cake\Utility\Security;

require CAKE . 'functions.php';

/*
 * Read configuration: defaults from app.php, environment specific values from app_local.php
 * (written by the installer).
 */
try {
    Configure::config('default', new PhpConfig());
    Configure::load('app', 'default', false);
} catch (\Exception $e) {
    exit($e->getMessage() . "\n");
}
if (file_exists(CONFIG . 'app_local.php')) {
    Configure::load('app_local', 'default');
}

/*
 * XLRstats static configuration: ranks, leagues, levels, games, global settings.
 */
Configure::config('xlrstats', new PhpConfig(CONFIG . 'xlrstats' . DS));
foreach (['globals', 'leagues', 'levels', 'ranks', 'gamelaunchers', 'games', 'permissions'] as $file) {
    Configure::load($file, 'xlrstats');
}
// Game definitions (weapons, maps...) live in config/games/<game>.php and are loaded per server.
Configure::config('xlrstats_games', new PhpConfig(CONFIG . 'games' . DS));

/*
 * The application is "installed" when the installer wrote its lock file and a database config exists.
 */
Configure::write('Xlr.installed', is_file(CONFIG . 'install.lock') && is_file(CONFIG . 'app_local.php'));

if (Configure::read('debug')) {
    Configure::write('Cache._cake_model_.duration', '+2 minutes');
    Configure::write('Cache._cake_translations_.duration', '+2 minutes');
}

date_default_timezone_set((string)Configure::read('App.defaultTimezone'));
mb_internal_encoding((string)Configure::read('App.encoding'));
ini_set('intl.default_locale', (string)Configure::read('App.defaultLocale'));

(new ErrorTrap(Configure::read('Error')))->register();
(new ExceptionTrap(Configure::read('Error')))->register();

if (PHP_SAPI === 'cli') {
    if (Configure::check('Log.debug')) {
        Configure::write('Log.debug.file', 'cli-debug');
    }
    if (Configure::check('Log.error')) {
        Configure::write('Log.error.file', 'cli-error');
    }
}

/*
 * Full base URL (used for e-mails and generated absolute links).
 */
$fullBaseUrl = Configure::read('App.fullBaseUrl');
if (!$fullBaseUrl) {
    $s = null;
    if (\Cake\Core\env('HTTPS') && \Cake\Core\env('HTTPS') !== 'off') {
        $s = 's';
    }
    $httpHost = \Cake\Core\env('HTTP_HOST');
    if ($httpHost) {
        $fullBaseUrl = 'http' . $s . '://' . $httpHost;
    }
    unset($httpHost, $s);
}
if ($fullBaseUrl) {
    Router::fullBaseUrl($fullBaseUrl);
}
unset($fullBaseUrl);

Cache::setConfig(Configure::consume('Cache'));
ConnectionManager::setConfig(Configure::consume('Datasources'));
TransportFactory::setConfig(Configure::consume('EmailTransport'));
Mailer::setConfig(Configure::consume('Email'));
Log::setConfig(Configure::consume('Log'));

// Until the installer has generated a unique salt, fall back to a temporary value so the
// installer itself can run (sessions/CSRF need a salt). It is never used after installation.
$salt = Configure::consume('Security.salt');
Security::setSalt(is_string($salt) && $salt !== '' ? $salt : hash('sha256', ROOT . php_uname() . 'xlrstats-installer'));
