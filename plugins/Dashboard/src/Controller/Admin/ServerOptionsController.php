<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use App\Model\Table\OptionsTable;
use Cake\Core\Configure;
use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * Options of one server: they override the global options (except the locked ones).
 */
class ServerOptionsController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $this->fetchTable('Options')->load(); // creates options that were added by a newer release
        $serverId = (int)Configure::read('server_id');
        $this->set('serverOptions', $this->fetchTable('ServerOptions')->effectiveOptions($serverId));
        $this->set('serverName', $this->fetchTable('Servers')->serverName($serverId));
    }

    /**
     * Inline edit (x-editable): pk = option name, value = new value for the current server.
     *
     * @return \Cake\Http\Response
     */
    public function edit(): Response
    {
        $this->request->allowMethod(['post']);
        if (!$this->request->is('ajax') || (string)$this->request->getData('name') !== 'value') {
            return $this->inlineEditResponse(__('Oops, something went wrong!'));
        }
        $optionName = (string)$this->request->getData('pk');
        $value = (string)$this->request->getData('value');
        $serverId = (int)Configure::read('server_id');

        // Only existing, unlocked global options can be overridden
        $global = $this->fetchTable('Options')->find()
            ->where(['Options.name' => $optionName, 'Options.locked IS NOT' => 1])
            ->first();
        if (!$global || in_array($optionName, OptionsTable::SITE_WIDE, true) || !$this->mayEditServer($serverId)) {
            return $this->inlineEditResponse(__('Oops, something went wrong!'));
        }
        $error = OptionsTable::invalidValue($optionName, $value);
        if ($error !== null) {
            return $this->inlineEditResponse($error);
        }
        $value = trim($value);
        $table = $this->fetchTable('ServerOptions');
        $row = $table->find()->where(['ServerOptions.name' => $optionName, 'ServerOptions.server_id' => $serverId])->first()
            ?? $table->newEntity(['server_id' => $serverId, 'name' => $optionName]);
        $row->set('value', $value);
        if (!$table->save($row)) {
            return $this->inlineEditResponse(__('Oops, something went wrong!'));
        }
        \Cake\Cache\Cache::clear('1hour');

        return $this->inlineEditResponse('', $value);
    }

    /**
     * @param int $serverId Server id
     * @return bool
     */
    private function mayEditServer(int $serverId): bool
    {
        $groups = $this->userServerGroupIds();
        if ($groups === null) {
            return true;
        }

        return in_array((int)Configure::read('servers.' . $serverId . '.server_group_id'), $groups, true);
    }
}
