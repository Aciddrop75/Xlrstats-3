<?php
/**
 * XLRstats web front - routes.
 *
 * URLs keep the same shape as XLRstats v3 beta (CakePHP 2):
 *   /                         home page of the first server
 *   /{server}                 home page of server {server}
 *   /{server}/leagues/view/2  controller/action with the server number in front
 *   /dashboard/...            administration dashboard
 *   /login /logout /register  account pages
 */

use Cake\Core\Configure;
use App\Routing\Route\XlrRoute;
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    // Underscored URLs (/player_stats/view/1), like the original application.
    $routes->setRouteClass(XlrRoute::class);
    $routes->setExtensions(['rss', 'json']);

    $routes->scope('/', function (RouteBuilder $builder): void {
        /*
         * Installer mode: until the installer is completed, everything leads to the installer.
         */
        if (!Configure::read('Xlr.installed')) {
            if (Configure::read('Xlr.installerEnabled') !== false) {
                $builder->connect('/', ['controller' => 'Install', 'action' => 'index']);
                $builder->connect('/install', ['controller' => 'Install', 'action' => 'index']);
                $builder->connect('/install/{action}/*', ['controller' => 'Install']);
                $builder->connect(
                    '/{anything}',
                    ['controller' => 'Install', 'action' => 'index'],
                    ['anything' => '(?!install).*'],
                );
            }

            return;
        }

        $serverRegex = ['server' => '[0-9]+'];
        $home = ['controller' => 'Pages', 'action' => 'display', 'home'];

        // Plugin (dashboard + account) routes must come before the generic controller routes.
        $builder->loadPlugin('Dashboard');

        $builder->connect('/{server}', $home, $serverRegex);
        $builder->connect('/', $home);

        $builder->connect('/{server}/pages/*', ['controller' => 'Pages', 'action' => 'display'], $serverRegex);
        $builder->connect('/pages/*', ['controller' => 'Pages', 'action' => 'display']);

        // Short links to a few static pages
        $builder->connect('/config/*', ['controller' => 'Pages', 'action' => 'display', 'config']);
        $builder->connect('/tos/*', ['controller' => 'Pages', 'action' => 'display', 'tos']);
        $builder->connect('/about/*', ['controller' => 'Pages', 'action' => 'display', 'about', 'index']);
        $builder->connect('/help/*', ['controller' => 'Pages', 'action' => 'display', 'help']);

        // Controllers: /{server}/{controller}[/{action}/*]
        $builder->connect('/{server}/{controller}', ['action' => 'index'], $serverRegex);
        $builder->connect('/{server}/{controller}/{action}/*', [], $serverRegex);

        $builder->fallbacks();
    });
};
