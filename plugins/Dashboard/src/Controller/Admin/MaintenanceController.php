<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use Cake\Cache\Cache;
use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * Maintenance tasks.
 */
class MaintenanceController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
    }

    /**
     * Empty all caches (query metadata, translations, awards, server status...).
     *
     * @return \Cake\Http\Response
     */
    public function clearCache(): Response
    {
        $this->request->allowMethod(['post']);
        $cleared = [];
        foreach (Cache::configured() as $config) {
            if (Cache::clear($config)) {
                $cleared[] = $config;
            }
        }
        $this->Flash->set(__('Cleared cache engines: {0}', implode(', ', $cleared)), ['key' => 'success']);

        return $this->redirect(['action' => 'index']);
    }
}
