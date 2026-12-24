<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use App\Service\UpdateService;
use Cake\Core\Configure;
use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * Updates: is a newer release published on GitHub, and install it from here (super administrators only:
 * the controller is not in config/xlrstats/permissions.php, so other groups cannot open it).
 */
class UpdatesController extends AppController
{
    /**
     * Installed version, newest release, and the buttons.
     *
     * @return void
     */
    public function index(): void
    {
        $service = new UpdateService();
        $latest = $service->cachedLatest();
        $checkError = null;
        // look again when the last check is old (at most every 6 hours, see UpdateService::latest())
        if (filter_var(Configure::read('options.update_check', '1'), FILTER_VALIDATE_BOOLEAN)) {
            try {
                $latest = $service->latest();
            } catch (\RuntimeException $e) {
                $checkError = $e->getMessage();
            }
        }
        $this->set([
            'installed' => $service->installedVersion(),
            'latest' => $latest,
            'newer' => $latest !== null && $service->isNewer($latest),
            'checkError' => $checkError,
            'blockers' => $service->blockers(),
            'repo' => UpdateService::repo(),
            'backupDir' => $this->safeBackupDir($service),
            'autoUpdate' => filter_var(Configure::read('options.auto_update', '0'), FILTER_VALIDATE_BOOLEAN),
            'updateCheck' => filter_var(Configure::read('options.update_check', '1'), FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    /**
     * Ask GitHub now.
     *
     * @return \Cake\Http\Response
     */
    public function check(): Response
    {
        $this->request->allowMethod(['post']);
        $service = new UpdateService();
        try {
            $latest = $service->latest(true);
            if ($service->isNewer($latest)) {
                $this->Flash->set(__('XLRstats {0} is available.', $latest['version']), ['key' => 'info']);
            } else {
                $this->Flash->set(__('You have the newest version ({0}).', $service->installedVersion()), ['key' => 'success']);
            }
        } catch (\RuntimeException $e) {
            $this->Flash->set($e->getMessage(), ['key' => 'error']);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Download and install the newest release (repair = install the files of the newest release again).
     *
     * @return \Cake\Http\Response
     */
    public function install(): Response
    {
        $this->request->allowMethod(['post']);
        $force = (bool)$this->request->getData('repair');
        // everything the rest of this request needs is loaded before files are replaced
        class_exists(\Cake\Http\Cookie\Cookie::class);
        $service = new UpdateService();
        try {
            $result = $service->update($force);
            if ($result['updated']) {
                $message = __('XLRstats was updated from {0} to {1}: {2} files written, {3} removed.', $result['from'], $result['to'], $result['written'], $result['removed'])
                    . ' ' . __('The previous version was saved in {0}.', $result['backup']);
                $this->request->getSession()->write('XlrUpdate.log', $result['log']);
                $this->Flash->set($message, ['key' => 'success']);
            } else {
                $this->Flash->set(__('You have the newest version ({0}).', $result['from']), ['key' => 'success']);
            }
        } catch (\RuntimeException $e) {
            $this->log('Update failed: ' . $e->getMessage(), 'error');
            $this->Flash->set($e->getMessage(), ['key' => 'error']);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * @param \App\Service\UpdateService $service Updater
     * @return string
     */
    private function safeBackupDir(UpdateService $service): string
    {
        try {
            return $service->backupDir();
        } catch (\RuntimeException $e) {
            return '';
        }
    }
}
