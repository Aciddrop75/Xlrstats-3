<?php
declare(strict_types=1);

use Cake\Routing\RouteBuilder;
use App\Routing\Route\XlrRoute;

/**
 * Routes of the Dashboard plugin. They are connected by config/routes.php of the application
 * ($builder->loadPlugin('Dashboard')), before the generic /{server}/{controller}/{action} routes.
 *
 *   /login /logout /register /users/...     account pages
 *   /dashboard/...  /{server}/dashboard/...  administration (prefix Admin)
 */
return function (RouteBuilder $routes): void {
    // Underscored URLs (/dashboard/server_groups/clear_cache) map to CamelCase controllers and camelCase actions.
    $routes->setRouteClass(XlrRoute::class);

    $admin = ['plugin' => 'Dashboard', 'prefix' => 'Admin'];
    $users = ['plugin' => 'Dashboard', 'controller' => 'AppUsers'];
    $serverRegex = ['server' => '[0-9]+'];

    // User administration lives at /dashboard/users
    $routes->connect('/dashboard/users', $admin + ['controller' => 'AppUsers', 'action' => 'index']);
    $routes->connect('/dashboard/users/{action}/*', $admin + ['controller' => 'AppUsers']);

    // Account pages
    $routes->connect('/users', $users + ['action' => 'index']);
    $routes->connect('/users/index/*', $users + ['action' => 'index']);
    $routes->connect('/users/{action}/*', $users);
    // Legacy URL of CakePHP 2 (only reached when /users/{action} does not match)
    $routes->connect('/users/users/{action}/*', $users);
    $routes->connect('/login/*', $users + ['action' => 'login']);
    $routes->connect('/logout/*', $users + ['action' => 'logout']);
    $routes->connect('/register/*', $users + ['action' => 'add']);

    // Dashboard
    $routes->connect('/{server}/dashboard', $admin + ['controller' => 'Dashboard', 'action' => 'index'], $serverRegex);
    $routes->connect('/dashboard', $admin + ['controller' => 'Dashboard', 'action' => 'index']);

    $routes->connect('/{server}/dashboard/{controller}', $admin + ['action' => 'index'], $serverRegex);
    $routes->connect('/dashboard/{controller}', $admin + ['action' => 'index']);

    $routes->connect('/{server}/dashboard/{controller}/{action}/*', $admin, $serverRegex);
    $routes->connect('/dashboard/{controller}/{action}/*', $admin);
};
