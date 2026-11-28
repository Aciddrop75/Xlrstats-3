<?php
declare(strict_types=1);

namespace App\Routing\Route;

use Cake\Routing\Route\InflectedRoute;
use Cake\Utility\Inflector;

/**
 * Route class of XLRstats: underscored URLs for CamelCase controllers (like the InflectedRoute of CakePHP) and
 * for camelCase actions, for example /1/map_stats/map_stats_json  =>  MapStatsController::mapStatsJson().
 * This keeps all URLs of XLRstats v3 (CakePHP 2) working.
 */
class XlrRoute extends InflectedRoute
{
    /**
     * @inheritDoc
     */
    public function parse(string $url, string $method = ''): ?array
    {
        $params = parent::parse($url, $method);
        if ($params && !empty($params['action']) && is_string($params['action'])) {
            $params['action'] = Inflector::variable($params['action']);
        }

        return $params;
    }

    /**
     * @inheritDoc
     */
    protected function _underscore(array $url): array
    {
        $url = parent::_underscore($url);
        if (!empty($url['action']) && is_string($url['action'])) {
            $url['action'] = Inflector::underscore($url['action']);
        }

        return $url;
    }
}
