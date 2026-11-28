<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * Server groups: collections of servers with the users that may administer them.
 */
class ServerGroupsController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $this->set('serverGroups', $this->fetchTable('ServerGroups')->find()->orderBy(['ServerGroups.id' => 'ASC'])->all());
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $table = $this->fetchTable('ServerGroups');
        $serverGroup = $table->newEmptyEntity();
        if ($this->request->is('post')) {
            $data = array_intersect_key($this->request->getData(), array_flip(['name', 'description']));
            if (isset($data['name'])) {
                $data['name'] = strtolower((string)$data['name']);
            }
            $serverGroup = $table->newEntity($data);
            if ($table->save($serverGroup)) {
                $this->Flash->set(__('The server group has been saved'), ['key' => 'success']);

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->set(__('The server group could not be saved. Please, try again.'), ['key' => 'error']);
        }
        $this->set('serverGroup', $serverGroup);

        return null;
    }

    /**
     * Inline edit (x-editable): pk = id, name = name or description, value = new value.
     *
     * @return \Cake\Http\Response
     */
    public function edit(): Response
    {
        $this->request->allowMethod(['post']);
        $name = (string)$this->request->getData('name');
        $value = (string)$this->request->getData('value');
        $id = $this->request->getData('pk');
        if (!$this->request->is('ajax') || !in_array($name, ['name', 'description'], true) || !is_numeric($id)) {
            return $this->inlineEditResponse(__('Oops, something went wrong!'));
        }
        $table = $this->fetchTable('ServerGroups');
        $serverGroup = $table->find()->where(['ServerGroups.id' => (int)$id])->first();
        if (!$serverGroup) {
            return $this->inlineEditResponse(__('Oops, something went wrong!'));
        }
        if ($name === 'name') {
            $value = strtolower($value);
        }
        $serverGroup->set($name, $value);
        if ($table->save($serverGroup)) {
            return $this->inlineEditResponse('', $value);
        }
        $messages = [];
        foreach ($serverGroup->getError($name) as $error) {
            $messages[] = $error;
        }

        return $this->inlineEditResponse(implode(' ', $messages) ?: __('Oops, something went wrong!'));
    }

    /**
     * @param string|null $id Server group id
     * @return \Cake\Http\Response
     */
    public function delete(?string $id = null): Response
    {
        $this->request->allowMethod(['post', 'delete']);
        if ($id === '1') {
            $this->Flash->set(__('You cannot delete the default server group'), ['key' => 'error']);

            return $this->redirect(['action' => 'index']);
        }
        $table = $this->fetchTable('ServerGroups');
        $serverGroup = $id !== null && ctype_digit($id) ? $table->find()->where(['ServerGroups.id' => (int)$id])->first() : null;
        if (!$serverGroup) {
            throw new NotFoundException(__('Invalid server group'));
        }
        if ($table->delete($serverGroup)) {
            $this->Flash->set(__('Server group deleted'), ['key' => 'success']);
        } else {
            $this->Flash->set(__('Server group was not deleted'), ['key' => 'error']);
        }

        return $this->redirect(['action' => 'index']);
    }
}
