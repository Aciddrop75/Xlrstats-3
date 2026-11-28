<?php
declare(strict_types=1);

namespace DefaultDark;

use Cake\Core\BasePlugin;

/**
 * Theme plugin: only provides templates and web assets.
 */
class DefaultDarkPlugin extends BasePlugin
{
    protected bool $bootstrapEnabled = false;
    protected bool $routesEnabled = false;
    protected bool $middlewareEnabled = false;
    protected bool $consoleEnabled = false;
}
