<?php
declare(strict_types=1);

namespace Minimal;

use Cake\Core\BasePlugin;

/**
 * Theme plugin: only provides templates and web assets.
 */
class MinimalPlugin extends BasePlugin
{
    protected bool $bootstrapEnabled = false;
    protected bool $routesEnabled = false;
    protected bool $middlewareEnabled = false;
    protected bool $consoleEnabled = false;
}
