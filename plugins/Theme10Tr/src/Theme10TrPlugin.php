<?php
declare(strict_types=1);

namespace Theme10Tr;

use Cake\Core\BasePlugin;

/**
 * Theme plugin: only provides templates and web assets.
 */
class Theme10TrPlugin extends BasePlugin
{
    protected bool $bootstrapEnabled = false;
    protected bool $routesEnabled = false;
    protected bool $middlewareEnabled = false;
    protected bool $consoleEnabled = false;
}
