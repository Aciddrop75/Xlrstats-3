<?php
declare(strict_types=1);

namespace Dashboard;

use Cake\Core\BasePlugin;

/**
 * Dashboard plugin: the administration dashboard and the user account pages (login, register, profile).
 */
class DashboardPlugin extends BasePlugin
{
    /**
     * @var bool
     */
    protected bool $bootstrapEnabled = false;

    /**
     * @var bool
     */
    protected bool $middlewareEnabled = false;

    /**
     * @var bool
     */
    protected bool $consoleEnabled = false;
}
