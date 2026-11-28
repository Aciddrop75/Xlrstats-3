<?php
declare(strict_types=1);

namespace App\View;

use Cake\View\View;

/**
 * Application view: loads the helpers all templates use.
 */
class AppView extends View
{
    /**
     * @inheritDoc
     */
    public function initialize(): void
    {
        $this->loadHelper('Html');
        $this->loadHelper('Form');
        $this->loadHelper('Number');
        $this->loadHelper('Text');
        $this->loadHelper('Time');
        $this->loadHelper('Paginator');
        $this->loadHelper('XlrFunctions');
        $this->loadHelper('TwitterBootstrap');
        $this->loadHelper('Gravatar');
        $this->loadHelper('Branding');
        $this->loadHelper('Data');
    }
}
