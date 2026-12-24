<?php
/**
 * XLRstats web front - default (non-secret) configuration.
 *
 * Environment specific values (database, salt, e-mail, debug) are written by the
 * web installer to config/app_local.php, which overrides anything defined here.
 */

use Cake\Cache\Engine\FileEngine;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Log\Engine\FileLog;
use Cake\Mailer\Transport\MailTransport;

return [
    /*
     * Debug level. Keep this OFF on a production server. The original v3 beta forced debug on
     * inside the dashboard; that has been removed.
     */
    'debug' => false,

    'App' => [
        'namespace' => 'App',
        'encoding' => 'UTF-8',
        'defaultLocale' => 'en_US',
        'defaultTimezone' => 'UTC',
        'base' => false,
        'dir' => 'src',
        'webroot' => 'webroot',
        'wwwRoot' => WWW_ROOT,
        'fullBaseUrl' => false,
        'imageBaseUrl' => 'img/',
        'cssBaseUrl' => 'css/',
        'jsBaseUrl' => 'js/',
        'paths' => [
            'plugins' => [ROOT . DS . 'plugins' . DS],
            'templates' => [ROOT . DS . 'templates' . DS],
            'locales' => [RESOURCES . 'locales' . DS],
        ],
    ],

    /*
     * A random string used in security hashing methods. The installer generates a unique value
     * and stores it in config/app_local.php.
     */
    'Security' => [
        'salt' => null,
    ],

    'Asset' => [
        // 'cacheTime' => '+1 year'
    ],

    'Cache' => [
        'default' => [
            'className' => FileEngine::class,
            'path' => CACHE,
        ],
        '_cake_translations_' => [
            'className' => FileEngine::class,
            'prefix' => 'xlrstats_cake_translations_',
            'path' => CACHE . 'persistent' . DS,
            'serialize' => true,
            'duration' => '+1 years',
        ],
        '_cake_model_' => [
            'className' => FileEngine::class,
            'prefix' => 'xlrstats_cake_model_',
            'path' => CACHE . 'models' . DS,
            'serialize' => true,
            'duration' => '+1 years',
        ],
        // Counts of login / password reset / registration attempts per visitor address (src/Middleware/ThrottleMiddleware.php)
        'xlr_throttle' => [
            'className' => FileEngine::class,
            'prefix' => 'xlr_throttle_',
            'path' => CACHE . 'throttle' . DS,
            'serialize' => true,
            'duration' => '+1 days',
        ],
        // Application caches (same names/durations as XLRstats v3 beta)
        '1sec' => [
            'className' => FileEngine::class,
            'prefix' => 'xlr_1sec_',
            'path' => CACHE,
            'duration' => '+1 seconds',
        ],
        '5secs' => [
            'className' => FileEngine::class,
            'prefix' => 'xlr_5sec_',
            'path' => CACHE,
            'duration' => '+5 seconds',
        ],
        '1min' => [
            'className' => FileEngine::class,
            'prefix' => 'xlr_1min_',
            'path' => CACHE,
            'duration' => '+1 minutes',
        ],
        '5min' => [
            'className' => FileEngine::class,
            'prefix' => 'xlr_5min_',
            'path' => CACHE,
            'duration' => '+5 minutes',
        ],
        '1hour' => [
            'className' => FileEngine::class,
            'prefix' => 'xlr_1hour_',
            'path' => CACHE,
            'duration' => '+1 hours',
        ],
        '1week' => [
            'className' => FileEngine::class,
            'prefix' => 'xlr_1week_',
            'path' => CACHE,
            'duration' => '+1 week',
        ],
    ],

    'Error' => [
        'errorLevel' => E_ALL & ~E_USER_DEPRECATED,
        'skipLog' => [],
        'log' => true,
        'trace' => true,
        'ignoredDeprecationPaths' => [],
    ],

    'EmailTransport' => [
        'default' => [
            'className' => MailTransport::class,
        ],
    ],

    'Email' => [
        'default' => [
            'transport' => 'default',
            'from' => 'noreply@xlrstats.com',
        ],
    ],

    'Datasources' => [
        'default' => [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'persistent' => false,
            'host' => 'localhost',
            'username' => '',
            'password' => '',
            'database' => '',
            'timezone' => 'UTC',
            'encoding' => 'utf8mb4',
            'flags' => [],
            'cacheMetadata' => true,
            'log' => false,
            'quoteIdentifiers' => true,
        ],
    ],

    'Log' => [
        'debug' => [
            'className' => FileLog::class,
            'path' => LOGS,
            'file' => 'debug',
            'scopes' => null,
            'levels' => ['notice', 'info', 'debug'],
        ],
        'error' => [
            'className' => FileLog::class,
            'path' => LOGS,
            'file' => 'error',
            'scopes' => null,
            'levels' => ['warning', 'error', 'critical', 'alert', 'emergency'],
        ],
        'cron' => [
            'className' => FileLog::class,
            'path' => LOGS,
            'file' => 'cron',
            'scopes' => ['cron'],
        ],
    ],

    'Session' => [
        'defaults' => 'php',
        'ini' => [
            'session.cookie_httponly' => true,
            // Keep the sessions inside the application (the installer checks that tmp/sessions is writable)
            'session.save_path' => TMP . 'sessions',
        ],
    ],

    /*
     * XLRstats specific settings.
     */
    'Xlr' => [
        'version' => 'v3.1.20',
        // Character set used when connecting to the B3 databases.
        'b3Encoding' => 'utf8mb4',
        // Set to true once the whole site runs on HTTPS (CSRF cookie only over HTTPS). Put it in config/app_local.php.
        'secureCookies' => false,
        // Protective response headers (nosniff, no framing by other sites, referrer policy). false switches them off.
        'securityHeaders' => true,
        // Set to true once the site is HTTPS only: browsers then refuse plain HTTP for it for six months.
        'hsts' => false,
        // Set to true when a reverse proxy sits in front of the site, so that the visitor's own address (X-Forwarded-For) is used.
        'trustProxy' => false,
        // Limits for password guessing and form spam: [attempts, seconds] per visitor address; false switches it off.
        //   'throttle' => ['login' => [10, 600], 'reset' => [5, 900], 'register' => [10, 3600]],
        // Set to false to completely disable the web installer (e.g. after a manual install).
        'installerEnabled' => true,
        // Map on the "Online players" page (Leaflet + OpenStreetMap data, no API key needed).
        //  (map on/off and the player pins are switches in Dashboard > Options > Website Options;
        //   the background style and an optional CARTO key can be set in Dashboard > Map & location data)
        //  style     'dark' (default: standard OpenStreetMap tiles, darkened in the browser, no key),
        //            'light' or 'osm' (standard OpenStreetMap), 'carto-dark' / 'carto-light' (need a free CARTO API key,
        //            see cartoKey; without it they show 'dark'), or 'custom'
        //  tileUrl   tile address for style 'custom', e.g. 'https://tiles.example.com/{z}/{x}/{y}.png'
        //  cartoKey  free key from https://carto.com/basemaps/apikey/ (CARTO asks for one since 2026)
        //  zoom      start zoom (2 = whole world, 5 = a region)
        // Override in config/app_local.php, e.g. 'Xlr' => ['map' => ['style' => 'osm']].
        'map' => [
            'style' => 'dark',
            'tileUrl' => '',
            'cartoKey' => '',
            'zoom' => 3,
        ],
        // Hide B3's built-in "World" client (environment kills such as falling or lava) from leagues, search and lists.
        'hideWorld' => true,
        // Option value (Dashboard > Options > theme) => theme plugin name. 'default' = no theme.
        'themes' => [
            'default' => null,
            'DefaultDark' => 'DefaultDark',
            '10Tr' => 'Theme10Tr',
            'Minimal' => 'Minimal',
        ],
        // If you migrate an existing XLRstats v3 (CakePHP 2) database, put the old
        // Security.salt here so old SHA1 passwords keep working. They are re-hashed on first login.
        'legacyPasswordSalt' => null,
    ],
];
