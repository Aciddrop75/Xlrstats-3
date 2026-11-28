<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * Entry point of the dashboard.
 */
class DashboardController extends AppController
{
    /**
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        return $this->redirect(['plugin' => 'Dashboard', 'prefix' => 'Admin', 'controller' => 'Servers', 'action' => 'index']);
    }
}
