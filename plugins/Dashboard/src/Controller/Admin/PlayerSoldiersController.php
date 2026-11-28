<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * Administration of the "My Soldiers" links between users and players.
 */
class PlayerSoldiersController extends AppController
{
    /**
     * @var array<string, mixed>
     */
    protected array $paginate = ['limit' => 25, 'order' => ['UserSoldiers.id' => 'ASC']];

    /**
     * @return void
     */
    public function index(): void
    {
        $query = $this->fetchTable('UserSoldiers')->find()->contain(['AppUsers', 'Servers']);
        $this->set('playerSoldiers', $this->paginate($query));
    }

    /**
     * @param string|null $id Soldier id
     * @return void
     */
    public function view(?string $id = null): void
    {
        $this->set('playerSoldier', $this->findSoldier($id, ['AppUsers', 'Servers']));
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $table = $this->fetchTable('UserSoldiers');
        $soldier = $table->newEmptyEntity();
        if ($this->request->is('post')) {
            $soldier = $table->newEntity($this->request->getData(), ['fields' => ['user_id', 'server_id', 'playerstats_id']]);
            if (!$soldier->getErrors() && $table->save($soldier)) {
                $this->Flash->set(__('The user soldier has been saved'), ['key' => 'success']);

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->set(__('The user soldier could not be saved. Please, try again.'), ['key' => 'error']);
        }
        $this->setFormData($soldier);

        return null;
    }

    /**
     * @param string|null $id Soldier id
     * @return \Cake\Http\Response|null
     */
    public function edit(?string $id = null): ?Response
    {
        $table = $this->fetchTable('UserSoldiers');
        $soldier = $this->findSoldier($id);
        if ($this->request->is(['post', 'put', 'patch'])) {
            $table->patchEntity($soldier, $this->request->getData(), ['fields' => ['user_id', 'server_id', 'playerstats_id']]);
            if (!$soldier->getErrors() && $table->save($soldier)) {
                $this->Flash->set(__('The user soldier has been saved'), ['key' => 'success']);

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->set(__('The user soldier could not be saved. Please, try again.'), ['key' => 'error']);
        }
        $this->setFormData($soldier);

        return null;
    }

    /**
     * @param string|null $id Soldier id
     * @return \Cake\Http\Response
     */
    public function delete(?string $id = null): Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $soldier = $this->findSoldier($id);
        if ($this->fetchTable('UserSoldiers')->delete($soldier)) {
            $this->Flash->set(__('User soldier deleted'), ['key' => 'success']);
        } else {
            $this->Flash->set(__('User soldier was not deleted'), ['key' => 'error']);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * @param string|null $id Soldier id
     * @param array<int, string> $contain Associations
     * @return \Cake\Datasource\EntityInterface
     */
    private function findSoldier(?string $id, array $contain = []): EntityInterface
    {
        $soldier = $id !== null && ctype_digit($id)
            ? $this->fetchTable('UserSoldiers')->find()->contain($contain)->where(['UserSoldiers.id' => (int)$id])->first()
            : null;
        if (!$soldier) {
            throw new NotFoundException(__('Invalid user soldier'));
        }

        return $soldier;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $soldier Soldier
     * @return void
     */
    private function setFormData(EntityInterface $soldier): void
    {
        $this->set('playerSoldier', $soldier);
        $this->set('users', $this->fetchTable('AppUsers')->find('list', keyField: 'id', valueField: 'username')->orderBy(['AppUsers.username' => 'ASC'])->toArray());
        $this->set('servers', $this->fetchTable('Servers')->find('list', keyField: 'id', valueField: 'servername')->orderBy(['Servers.servername' => 'ASC'])->toArray());
    }
}
