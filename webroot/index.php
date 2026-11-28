<?php
declare(strict_types=1);

/**
 * XLRstats web front - front controller.
 *
 * Point your web server document root at this "webroot" directory.
 */

// Support for the built-in PHP web server (php -S): serve existing static files directly.
if (PHP_SAPI === 'cli-server') {
    $_SERVER['PHP_SELF'] = '/' . basename(__FILE__);
    $url = parse_url(urldecode($_SERVER['REQUEST_URI']));
    $file = __DIR__ . $url['path'];
    if (!str_contains($url['path'], '..') && str_contains($url['path'], '.') && is_file($file)) {
        return false;
    }
}

if (!is_file(dirname(__DIR__) . '/vendor/autoload.php')) {
    http_response_code(500);
    exit('Dependencies are missing. Run "composer install --no-dev" in the XLRstats folder, or upload the complete package including the vendor folder.');
}
require dirname(__DIR__) . '/vendor/autoload.php';

use App\Application;
use Cake\Http\Server;

$server = new Server(new Application(dirname(__DIR__) . '/config'));
$server->emit($server->run());
