<?php
declare(strict_types=1);

namespace Dashboard\Controller;

use App\Controller\AppController as BaseController;
use Cake\Event\EventInterface;
use Cake\Core\Configure;
use Cake\Http\Response;

/**
 * Base controller of the Dashboard plugin.
 */
class AppController extends BaseController
{
    /**
     * @inheritDoc
     */
    public function beforeFilter(EventInterface $event): ?Response
    {
        $this->viewBuilder()->setLayout('Dashboard.dashboard');

        return parent::beforeFilter($event);
    }

    /**
     * Server groups the dashboard user may work with: null for super admins (all), otherwise the ids of the
     * server groups the user belongs to (limited to the group of the current sub domain, when sub domains are used).
     *
     * @return array<int, int>|null
     */
    protected function userServerGroupIds(): ?array
    {
        if ((int)($this->user['AppUser']['group_id'] ?? 0) === (int)Configure::read('permissions.superAdminGroupId', 1)) {
            return null;
        }
        $subDomain = Configure::read('globals.advanced.subDomains') ? Configure::read('server.subdomain') : false;
        $ids = [];
        foreach ($this->user['ServerGroup'] ?? [] as $serverGroup) {
            if (!$subDomain || $subDomain === $serverGroup['name']) {
                $ids[] = (int)$serverGroup['id'];
            }
        }

        return $ids;
    }

    /**
     * Render one of the DataTables JSON templates of the controller (without layout).
     *
     * @param string $name Template name below templates/Admin/<Controller>/json
     * @return void
     */
    protected function renderJson(string $name): void
    {
        $this->viewBuilder()
            ->setLayout('ajax')
            ->setTemplatePath('Admin/' . $this->request->getParam('controller') . '/json')
            ->setTemplate($name);
    }

    /**
     * Respond to an x-editable (inline edit) request: the new value on success, HTTP 400 with the error otherwise.
     *
     * @param string $message Error message ('' = success)
     * @param string $value New value
     * @return \Cake\Http\Response
     */
    protected function inlineEditResponse(string $message, string $value = ''): Response
    {
        if ($message !== '') {
            return $this->response->withStatus(400)->withType('text/plain')->withStringBody($message);
        }

        return $this->response->withType('text/plain')->withStringBody($value);
    }
}
