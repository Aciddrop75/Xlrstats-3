<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Core\Configure;
use Cake\Http\Exception\MethodNotAllowedException;
use Cake\Http\Exception\NotFoundException;

/**
 * "My Soldiers": bookmark players as your own soldiers.
 */
class UserSoldiersController extends AppController
{
    /**
     * @return \Cake\Http\Response
     */
    public function index()
    {
        return $this->redirectHome(__('That was not a valid request...'), 'info');
    }

    /**
     * Bookmark a player as one of your soldiers (the user is always the logged in user).
     *
     * @return \Cake\Http\Response
     */
    public function add()
    {
        if (!$this->request->is('post')) {
            return $this->redirectHome(__('Request not valid!'));
        }
        if (empty($this->user['AppUser']['id'])) {
            return $this->redirectHome(__('You need to be logged in to do that.'));
        }
        $playerStatsId = (string)$this->request->getData('UserSoldier.playerstats_id', $this->request->getData('playerstats_id'));
        $table = $this->fetchTable('UserSoldiers');
        $exists = ctype_digit($playerStatsId)
            && $this->fetchTable('PlayerStats')->find()->where(['PlayerStats.id' => (int)$playerStatsId])->count() > 0;
        if (!$exists) {
            return $this->redirectHome(__('That was not a valid request...'));
        }
        $conditions = [
            'UserSoldiers.user_id' => (string)$this->user['AppUser']['id'],
            'UserSoldiers.server_id' => (int)Configure::read('server_id'),
            'UserSoldiers.playerstats_id' => (int)$playerStatsId,
        ];
        if (!$table->find()->where($conditions)->count()) {
            $soldier = $table->newEntity([
                'user_id' => (string)$this->user['AppUser']['id'],
                'server_id' => (int)Configure::read('server_id'),
                'playerstats_id' => (int)$playerStatsId,
            ]);
            if (!$table->save($soldier)) {
                $this->Flash->set(__('"My Soldier" could not be saved. Please, try again.'), ['key' => 'error']);

                return $this->redirect($this->playerUrl((int)$playerStatsId));
            }
        }
        $this->Flash->set(__('"My Soldier" has been saved'), ['key' => 'success']);

        return $this->redirect($this->playerUrl((int)$playerStatsId));
    }

    /**
     * Remove one of your soldiers.
     *
     * @param string|null $id Soldier id
     * @return \Cake\Http\Response
     */
    public function delete(?string $id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        if (empty($this->user['AppUser']['id'])) {
            throw new MethodNotAllowedException();
        }
        $table = $this->fetchTable('UserSoldiers');
        $soldier = $id !== null && ctype_digit($id) ? $table->find()->where(['UserSoldiers.id' => (int)$id])->first() : null;
        // Users can only remove their own soldiers
        if (!$soldier || (string)$soldier->user_id !== (string)$this->user['AppUser']['id']) {
            throw new NotFoundException(__('Invalid user soldier'));
        }
        if ($table->delete($soldier)) {
            $this->Flash->set(__('Soldier deleted'), ['key' => 'success']);
        } else {
            $this->Flash->set(__('Soldier was not deleted'), ['key' => 'error']);
        }

        return $this->redirect(['plugin' => 'Dashboard', 'prefix' => false, 'controller' => 'AppUsers', 'action' => 'edit']);
    }

    /**
     * @param int $playerStatsId xlr_playerstats id
     * @return array<string, mixed>
     */
    private function playerUrl(int $playerStatsId): array
    {
        return [
            'plugin' => null,
            'prefix' => false,
            'controller' => 'PlayerStats',
            'action' => 'view',
            $playerStatsId,
            'server' => Configure::read('server_id'),
        ];
    }
}
