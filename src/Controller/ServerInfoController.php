<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\ServerStatusService;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;

/**
 * Status of the game server (name, map, players online, favourites...).
 */
class ServerInfoController extends AppController
{
    /**
     * @param string|null $id Server id, default the current server
     * @return void
     */
    public function index(?string $id = null): void
    {
        $serverId = $id ?? Configure::read('server_id');
        if (Configure::read('servers.' . $serverId) === null) {
            throw new NotFoundException(__('Invalid server'));
        }
        $this->set('serverInfo', (new ServerStatusService())->info($serverId));
    }
}
