<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Core\Configure;
use Cake\Http\Response;

/**
 * Settings requested by the B3 XLRstats plugin: "min_kills,min_connections,max_days".
 */
class PluginreqController extends AppController
{
    /**
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        $result = implode(',', [
            (int)Configure::read('options.min_kills'),
            (int)Configure::read('options.min_connections'),
            (int)Configure::read('options.max_days'),
        ]);

        return $this->response->withType('text/plain')->withStringBody($result);
    }
}
