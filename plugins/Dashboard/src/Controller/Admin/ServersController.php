<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use App\Service\DataTableService;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * The game servers (B3 databases) shown by the web front.
 */
class ServersController extends AppController
{
    private const FIELDS = ['active', 'gamename', 'servername', 'dbhost', 'dbuser', 'dbpass', 'dbname', 'server_group_id', 'statusurl', 'slogan'];

    /**
     * @return void
     */
    public function index(): void
    {
    }

    /**
     * DataTables source of the server list.
     *
     * @return void
     */
    public function serversJson(): void
    {
        $table = $this->fetchTable('Servers');
        $query = $table->find()->contain(['ServerGroups']);
        $groups = $this->userServerGroupIds();
        if ($groups !== null) {
            $query->where($groups ? ['Servers.server_group_id IN' => $groups] : ['1 = 0']);
        }
        $columns = ['Servers.id', 'Servers.active', 'Servers.gamename', 'Servers.servername', 'ServerGroups.name'];
        $data = (new DataTableService())->respond($table, $query, $columns, $this->request->getQueryParams());
        foreach ($data['aaData'] as $k => $row) {
            $row[] = '';
            $data['aaData'][$k] = $row;
        }
        $this->set('servers', $data);
        $this->renderJson('servers_json');
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $table = $this->fetchTable('Servers');
        $server = $table->newEmptyEntity();
        if ($this->request->is('post')) {
            $server = $table->newEntity($this->request->getData(), ['fields' => self::FIELDS]);
            if (!$this->mayUseServerGroup($server->get('server_group_id'))) {
                $server->setError('server_group_id', __('You cannot use this server group.'));
            }
            if (!$server->getErrors() && $table->save($server)) {
                $this->Flash->set(__('The server has been saved'), ['key' => 'success']);

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->set(__('The server could not be saved. Please, try again.'), ['key' => 'error']);
        }
        $this->setFormData($server);

        return null;
    }

    /**
     * @param string|null $id Server id
     * @return \Cake\Http\Response|null
     */
    public function edit(?string $id = null): ?Response
    {
        $server = $this->findServer($id);
        if (!$this->checkServerAccess((int)$server->id)) {
            return $this->redirectHome(__('You cannot edit this server.'));
        }
        $table = $this->fetchTable('Servers');
        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = $this->request->getData();
            // The form does not show the stored password; an empty field keeps it. It must be typed again when the
            // database host or user changes, so the stored password is never sent to a host it was not meant for.
            $keepPassword = (string)($data['dbpass'] ?? '') === '';
            if ($keepPassword) {
                unset($data['dbpass']);
            }
            $table->patchEntity($server, $data, ['fields' => self::FIELDS]);
            if ($keepPassword && ($server->isDirty('dbhost') || $server->isDirty('dbuser'))) {
                $server->setError('dbpass', __('Please enter the database password again when you change the host or user.'));
            }
            if (!$this->mayUseServerGroup($server->get('server_group_id'))) {
                $server->setError('server_group_id', __('You cannot use this server group.'));
            }
            if (!$server->getErrors() && $table->save($server)) {
                $this->Flash->set(__('The server has been saved'), ['key' => 'success']);

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->set(__('The server could not be saved. Please, try again.'), ['key' => 'error']);
        }
        $this->setFormData($server);

        return null;
    }

    /**
     * @param string|null $id Server id
     * @return \Cake\Http\Response
     */
    public function delete(?string $id = null): Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $server = $this->findServer($id);
        if (!$this->checkServerAccess((int)$server->id)) {
            return $this->redirectHome(__('You cannot delete this server.'));
        }
        if ($this->fetchTable('Servers')->delete($server)) {
            $this->Flash->set(__('Server deleted'), ['key' => 'success']);
        } else {
            $this->Flash->set(__('Server was not deleted'), ['key' => 'error']);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * @param string|null $id Server id
     * @return \Cake\Datasource\EntityInterface
     */
    private function findServer(?string $id): \Cake\Datasource\EntityInterface
    {
        $server = $id !== null && ctype_digit($id)
            ? $this->fetchTable('Servers')->find()->where(['Servers.id' => (int)$id])->first()
            : null;
        if (!$server) {
            throw new NotFoundException(__('Invalid server'));
        }

        return $server;
    }

    /**
     * May the user manage this server (super admins: all, others: servers of their server groups)?
     *
     * @param int $serverId Server id
     * @return bool
     */
    private function checkServerAccess(int $serverId): bool
    {
        $groups = $this->userServerGroupIds();

        return $groups === null || in_array((int)Configure::read('servers.' . $serverId . '.server_group_id'), $groups, true);
    }

    /**
     * @param mixed $serverGroupId Server group id from the form
     * @return bool
     */
    private function mayUseServerGroup(mixed $serverGroupId): bool
    {
        $groups = $this->userServerGroupIds();

        return $groups === null || in_array((int)$serverGroupId, $groups, true);
    }

    /**
     * @param \Cake\Datasource\EntityInterface $server Server entity
     * @return void
     */
    private function setFormData(\Cake\Datasource\EntityInterface $server): void
    {
        $query = $this->fetchTable('ServerGroups')->find('list', keyField: 'id', valueField: 'name')->orderBy(['ServerGroups.id' => 'ASC']);
        $groups = $this->userServerGroupIds();
        if ($groups !== null) {
            $query->where($groups ? ['ServerGroups.id IN' => $groups] : ['1 = 0']);
        }
        $this->set('server', $server);
        $this->set('serverGroups', $query->toArray());
        $this->set('games', Configure::read('games'));
    }
}
