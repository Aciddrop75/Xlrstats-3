<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use App\Service\GameImageService;
use Cake\Http\Response;
use Dashboard\Controller\AppController;
use Throwable;

/**
 * Game pictures: takes the weapon icons and map pictures out of your own game files
 * (the same function as `bin/cake images`). Super admins only.
 */
class GameImagesController extends AppController
{
    /** Maps that are downloaded from FastDL per click (the hourly cron job has no limit). */
    private const WEB_DOWNLOAD_LIMIT = 15;

    /**
     * Settings, state of the pictures and the buttons.
     *
     * @return void
     */
    public function index(): void
    {
        $service = new GameImageService();
        $settings = $service->settings();
        $names = ['maps' => [], 'errors' => []];
        try {
            $names = $service->serverMapNames();
        } catch (Throwable $e) {
            $names['errors'][] = $e->getMessage();
        }
        $games = [];
        foreach ($service->supportedGames() as $game) {
            $profile = $service->profile($game);
            $games[$game] = [
                'title' => (string)($profile['gameName'] ?? $game),
                'status' => $service->status($game, $names['maps'][$game] ?? []),
                'weaponNames' => array_map(static fn ($w): string => is_array($w) ? (string)$w[0] : (string)$w, (array)($profile['weapons'] ?? [])),
            ];
        }
        $this->set([
            'settings' => $settings,
            'games' => $games,
            'problems' => $service->requirementProblems(),
            'dirProblems' => $service->dirProblems($settings['game_dirs']),
            'mapErrors' => $names['errors'],
            'hasCurl' => function_exists('curl_init'),
        ]);
    }

    /**
     * Save the sources.
     *
     * @return \Cake\Http\Response
     */
    public function settings(): Response
    {
        $this->request->allowMethod(['post']);
        $error = (new GameImageService())->saveSettings([
            'game_dirs' => (string)$this->request->getData('game_dirs'),
            'fastdl' => (string)$this->request->getData('fastdl'),
            'auto' => (bool)$this->request->getData('auto'),
        ]);
        if ($error !== null) {
            $this->Flash->set($error, ['key' => 'error']);
        } else {
            $this->Flash->set(__('Settings saved.'), ['key' => 'success']);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Extract the pictures now.
     *
     * @return \Cake\Http\Response
     */
    public function extract(): Response
    {
        $this->request->allowMethod(['post']);
        @set_time_limit(300);
        $service = new GameImageService();
        $settings = $service->settings();
        if (!$settings['game_dirs'] && $settings['fastdl'] === '') {
            $this->Flash->set(__('Save a game folder or a FastDL address first.'), ['key' => 'error']);

            return $this->redirect(['action' => 'index']);
        }
        $names = $service->serverMapNames();
        $written = 0;
        $messages = [];
        foreach ($service->supportedGames() as $game) {
            $result = $service->extract($game, [
                'dirs' => $settings['game_dirs'],
                'fastdl' => $settings['fastdl'],
                'map_names' => $names['maps'][$game] ?? [],
                'fastdl_limit' => self::WEB_DOWNLOAD_LIMIT,
                'force' => (bool)$this->request->getData('force'),
            ]);
            $written += count($result['written']);
            $messages = array_merge($messages, $result['errors'], $result['log']);
            if ($result['missing']) {
                $shown = array_slice($result['missing'], 0, 8);
                $more = count($result['missing']) - count($shown);
                $messages[] = __('No picture found for: {0}', implode(', ', $shown) . ($more > 0 ? ' ' . __('and {0} more', $more) : ''));
            }
        }
        $this->Flash->set(__('{0} picture(s) written.', $written), ['key' => $written > 0 ? 'success' : 'info']);
        foreach (array_slice($messages, 0, 5) as $message) {
            $this->Flash->set(h($message), ['key' => 'warning']);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Turn the .tga files that were copied into the picture folders into .png files.
     *
     * @return \Cake\Http\Response
     */
    public function convert(): Response
    {
        $this->request->allowMethod(['post']);
        @set_time_limit(300);
        $service = new GameImageService();
        $converted = 0;
        $errors = [];
        foreach ($service->supportedGames() as $game) {
            $result = $service->convertLoose($game, (bool)$this->request->getData('force'));
            $converted += count($result['converted']);
            $errors = array_merge($errors, $result['errors']);
        }
        $this->Flash->set(__('{0} TGA picture(s) converted.', $converted), ['key' => $converted > 0 ? 'success' : 'info']);
        foreach (array_slice($errors, 0, 5) as $error) {
            $this->Flash->set($error, ['key' => 'warning']);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Use an uploaded picture for one weapon or map.
     *
     * @return \Cake\Http\Response
     */
    public function upload(): Response
    {
        $this->request->allowMethod(['post']);
        $file = $this->request->getUploadedFile('picture');
        $kind = (string)$this->request->getData('kind') === 'weapons' ? 'weapons' : 'maps';
        $name = (string)$this->request->getData('name');
        $game = (string)$this->request->getData('game');
        if ($file === null || $file->getError() !== UPLOAD_ERR_OK || $file->getSize() > 5 * 1024 * 1024 || $name === '') {
            $this->Flash->set(__('Choose a picture (up to 5 MB) and a name.'), ['key' => 'error']);

            return $this->redirect(['action' => 'index']);
        }
        $service = new GameImageService();
        if (!in_array($game, $service->supportedGames(), true)) {
            $this->Flash->set(__('Unknown game.'), ['key' => 'error']);

            return $this->redirect(['action' => 'index']);
        }
        $error = $service->setPicture($game, $kind, $name, (string)$file->getStream());
        if ($error !== null) {
            $this->Flash->set($error, ['key' => 'error']);
        } else {
            $this->Flash->set(__('Picture saved.'), ['key' => 'success']);
        }

        return $this->redirect(['action' => 'index']);
    }
}
