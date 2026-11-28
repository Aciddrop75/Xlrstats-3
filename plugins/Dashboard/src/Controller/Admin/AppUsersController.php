<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use App\Service\DataTableService;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * User administration.
 */
class AppUsersController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
    }

    /**
     * DataTables source of the user list.
     *
     * @return void
     */
    public function indexJson(): void
    {
        $table = $this->fetchTable('AppUsers');
        $query = $table->find()->contain(['Groups']);
        $serverGroupId = $this->limitedServerGroup();
        if ($serverGroupId !== null) {
            $members = $table->getConnection()->selectQuery(['user_id'], 'server_groups_users')
                ->where(['server_group_id' => $serverGroupId]);
            $query->where(['AppUsers.id IN' => $members]);
        }
        $columns = [
            'AppUsers.id', 'AppUsers.username', 'Groups.name', 'AppUsers.email', 'AppUsers.email_verified',
            'AppUsers.active', 'AppUsers.created', 'AppUsers.last_login',
        ];
        $data = (new DataTableService())->respond($table, $query, $columns, $this->request->getQueryParams());
        foreach ($data['aaData'] as $k => $row) {
            $row[] = '';
            $data['aaData'][$k] = $row;
        }
        $this->set('users', $data);
        $this->renderJson('index_json');
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $table = $this->fetchTable('AppUsers');
        $user = $table->newEmptyEntity();
        if ($this->request->is('post')) {
            $user = $table->newEntity(
                $this->request->getData(),
                ['fields' => ['username', 'email', 'password', 'temppassword'], 'validate' => 'admin'],
            );
            $groupId = (int)$this->request->getData('group_id', 3);
            if (!isset($this->assignableGroups()[$groupId])) {
                $user->setError('group_id', __('You cannot assign this group.'));
            }
            $user->set([
                'group_id' => $groupId,
                'slug' => $table->makeSlug((string)$user->get('username')),
                'tos' => true,
                'email_verified' => true,
                'active' => (bool)$this->request->getData('active'),
                'role' => 'registered',
            ], ['guard' => false]);
            $this->applyServerGroups($user);
            if (!$user->getErrors() && $table->save($user, ['associated' => ['ServerGroups']])) {
                $this->Flash->set(__('The User has been saved'), ['key' => 'success']);

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->set(__('The User could not be added. Please, try again.'), ['key' => 'error']);
        } else {
            $user->set('active', true);
            $user->set('group_id', 3);
        }
        $this->setFormData($user);

        return null;
    }

    /**
     * @param string|null $id User id
     * @return \Cake\Http\Response|null
     */
    public function edit(?string $id = null): ?Response
    {
        $table = $this->fetchTable('AppUsers');
        $user = $this->findUser($id, ['Groups', 'ServerGroups']);
        if (!$this->mayManage($user)) {
            return $this->redirectBack(__('You are not authorised to edit this user'));
        }
        if ($this->request->is(['post', 'put', 'patch'])) {
            $table->patchEntity($user, $this->request->getData(), ['fields' => ['username', 'email'], 'validate' => 'editAdmin']);
            $groupId = (int)$this->request->getData('group_id', $user->get('group_id'));
            if (!isset($this->assignableGroups()[$groupId])) {
                $user->setError('group_id', __('You cannot assign this group.'));
            } else {
                $user->set('group_id', $groupId);
            }
            // The own account cannot be deactivated here
            $active = (bool)$this->request->getData('active');
            $user->set('active', $active || (int)$user->id === (int)$this->user['AppUser']['id']);
            $this->applyServerGroups($user);
            if (!$user->getErrors() && $table->save($user, ['associated' => ['ServerGroups']])) {
                $this->Flash->set(__('The User has been saved'), ['key' => 'success']);

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->set(__('The User could not be saved. Please, try again.'), ['key' => 'error']);
        }
        $this->setFormData($user);

        return null;
    }

    /**
     * @param string|null $id User id
     * @return \Cake\Http\Response
     */
    public function delete(?string $id = null): Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $table = $this->fetchTable('AppUsers');
        $user = $this->findUser($id, ['Groups', 'ServerGroups']);
        if (!$this->mayManage($user)) {
            return $this->redirectBack(__('You are not authorised to delete this user'));
        }
        if ((int)$user->id === (int)$this->user['AppUser']['id']) {
            return $this->redirectBack(__('You cannot delete your own account.'));
        }
        if ($table->delete($user)) {
            $this->Flash->set(__('User "{0}" is deleted successfully!', (string)$user->get('username')), ['key' => 'success']);
        } else {
            $this->Flash->set(__('Invalid User'), ['key' => 'error']);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * @param string|null $id User id
     * @param array<int, string> $contain Associations to load
     * @return \Cake\Datasource\EntityInterface
     */
    private function findUser(?string $id, array $contain = []): EntityInterface
    {
        $user = $id !== null && ctype_digit($id)
            ? $this->fetchTable('AppUsers')->find()->contain($contain)->where(['AppUsers.id' => (int)$id])->first()
            : null;
        if (!$user) {
            throw new NotFoundException(__('Invalid User'));
        }

        return $user;
    }

    /**
     * May the dashboard user manage this user? (Not users of a higher level, and for sub domain admins only
     * users of the server group of the current sub domain.)
     *
     * @param \Cake\Datasource\EntityInterface $target User
     * @return bool
     */
    private function mayManage(EntityInterface $target): bool
    {
        if ((int)$this->user['Group']['level'] < (int)($target->get('group')->level ?? 0)) {
            return false;
        }
        $serverGroupId = $this->limitedServerGroup();
        if ($serverGroupId !== null) {
            $ids = array_map(fn($group) => (int)$group->id, $target->get('server_groups') ?? []);

            return in_array($serverGroupId, $ids, true);
        }

        return true;
    }

    /**
     * Server group the dashboard user is limited to (sub domain installations, users below super admin level).
     *
     * @return int|null
     */
    private function limitedServerGroup(): ?int
    {
        if (Configure::read('globals.advanced.subDomains') && (int)$this->user['Group']['level'] < 100) {
            return (int)$this->request->getSession()->read('server_group_id');
        }

        return null;
    }

    /**
     * Groups the dashboard user may assign: up to their own level.
     *
     * @return array<int, string> id => name
     */
    private function assignableGroups(): array
    {
        return $this->fetchTable('Groups')->find('list', keyField: 'id', valueField: 'name')
            ->where(['Groups.level <=' => (int)$this->user['Group']['level']])
            ->orderBy(['Groups.id' => 'ASC'])
            ->toArray();
    }

    /**
     * Server groups of a user: super admins choose them, others always use the current server group.
     *
     * @param \Cake\Datasource\EntityInterface $user User
     * @return void
     */
    private function applyServerGroups(EntityInterface $user): void
    {
        $table = $this->fetchTable('ServerGroups');
        if ((int)$this->user['Group']['level'] >= 100) {
            $ids = array_map('intval', (array)$this->request->getData('server_groups._ids', []));
        } else {
            $ids = [Configure::read('globals.advanced.subDomains') ? (int)$this->request->getSession()->read('server_group_id') : 1];
        }
        $ids = array_values(array_filter($ids));
        $user->set('server_groups', $ids ? $table->find()->where(['ServerGroups.id IN' => $ids])->all()->toList() : []);
        $user->setDirty('server_groups', true);
    }

    /**
     * @param \Cake\Datasource\EntityInterface $user User entity
     * @return void
     */
    private function setFormData(EntityInterface $user): void
    {
        $this->set('userEntity', $user);
        $this->set('groups', $this->assignableGroups());
        if ((int)$this->user['Group']['level'] >= 100) {
            $this->set('serverGroups', $this->fetchTable('ServerGroups')->find('list', keyField: 'id', valueField: 'name')->toArray());
        }
    }

    /**
     * @param string $message Error message
     * @return \Cake\Http\Response
     */
    private function redirectBack(string $message): Response
    {
        $this->Flash->set($message, ['key' => 'error']);

        return $this->redirect(['action' => 'index']);
    }
}
