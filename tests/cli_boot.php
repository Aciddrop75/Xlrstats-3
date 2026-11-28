<?php
/**
 * Boots the application config in a CLI script (dev/test helper).
 */
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/config/bootstrap.php';

use Cake\Core\Configure;
use Cake\Http\ServerRequest;

function xlr_boot_context(int $server = 1): void
{
    $request = new ServerRequest(['url' => '/' . $server, 'params' => ['server' => $server, 'plugin' => null, 'controller' => 'Pages', 'action' => 'display']]);
    $request = $request->withAttribute('session', new \Cake\Http\Session(['defaults' => 'cli']));
    (new \App\Service\ServerContext())->load($request, [], false);
}
