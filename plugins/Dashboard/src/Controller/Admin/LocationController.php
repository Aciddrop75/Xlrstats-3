<?php
declare(strict_types=1);

namespace Dashboard\Controller\Admin;

use App\Service\GeoIpUpdater;
use App\Service\LocationSettings;
use App\Service\MapStyles;
use Cake\Http\Response;
use Dashboard\Controller\AppController;

/**
 * Map & location data: the background of the player map and the IP location database (DB-IP or MaxMind),
 * with the buttons to download it, so nothing has to be edited in a file. Super admins only.
 */
class LocationController extends AppController
{
    /** Choices for "players of the last N days" (0 = all). */
    private const RECENT_DAYS = [7, 30, 90, 365, 0];

    /**
     * Status and forms.
     *
     * @return void
     */
    public function index(): void
    {
        $updater = new GeoIpUpdater();
        $saved = LocationSettings::all();
        $options = $this->fetchTable('Options');
        $options->load(); // also creates the map options on an installation that never had them
        $this->set([
            'showRecent' => filter_var(\Cake\Core\Configure::read('options.show_recent_on_map', '1'), FILTER_VALIDATE_BOOLEAN),
            'showMap' => filter_var(\Cake\Core\Configure::read('options.show_map', '1'), FILTER_VALIDATE_BOOLEAN),
            'status' => $updater->status(),
            'running' => GeoIpUpdater::isRunning(),
            'lastRun' => GeoIpUpdater::lastRun(),
            'saved' => $saved,
            'mapStyle' => MapStyles::normalise((string)($saved['mapStyle'] ?? 'dark')),
            'styles' => MapStyles::all(),
            'recentDays' => ($saved['recentDays'] ?? '') === '' ? 30 : (int)$saved['recentDays'],
            'recentChoices' => self::RECENT_DAYS,
            // the keys of the tile providers are in the address of every tile on the public page anyway
            'tileKeys' => ['carto' => (string)($saved['cartoKey'] ?? ''), 'stadia' => (string)($saved['stadiaKey'] ?? '')],
            'customUrl' => (string)($saved['customUrl'] ?? ''),
            'customAttribution' => (string)($saved['customAttribution'] ?? ''),
            'hasLicenseKey' => ($saved['licenseKey'] ?? '') !== '',
            'configWritable' => is_writable(CONFIG) || (is_file(LocationSettings::file()) && is_writable(LocationSettings::file())),
        ]);
    }

    /**
     * Choose the map background, its keys and the "where players come from" layer.
     *
     * @return \Cake\Http\Response
     */
    public function saveMap(): Response
    {
        $this->request->allowMethod(['post']);
        $style = (string)$this->request->getData('mapStyle');
        $styles = MapStyles::all();
        if (!isset($styles[$style])) {
            $this->Flash->set(__('Unknown map style.'), ['key' => 'error']);

            return $this->redirect(['action' => 'index']);
        }
        $changes = ['mapStyle' => $style];
        foreach (['carto' => 'CARTO', 'stadia' => 'Stadia Maps'] as $name => $label) {
            $key = trim((string)$this->request->getData($name . 'Key'));
            if ($key !== '') {
                if (!preg_match('/^[A-Za-z0-9_\-]{6,100}$/', $key)) {
                    $this->Flash->set(__('That does not look like a {0} key (letters, digits, - and _ only).', $label), ['key' => 'error']);

                    return $this->redirect(['action' => 'index']);
                }
                $changes[$name . 'Key'] = $key;
            } elseif ($this->request->getData('remove' . ucfirst($name) . 'Key')) {
                $changes[$name . 'Key'] = '';
            }
        }
        $url = trim((string)$this->request->getData('customUrl'));
        if ($url !== '' && (!preg_match('#^https://[^\s"\'<>]+$#i', $url) || !str_contains($url, '{z}'))) {
            $this->Flash->set(__('The tile address must start with https:// and contain {z}, {x} and {y}, for example https://tiles.example.com/{z}/{x}/{y}.png'), ['key' => 'error']);

            return $this->redirect(['action' => 'index']);
        }
        $changes['customUrl'] = $url;
        $changes['customAttribution'] = mb_substr(trim(strip_tags((string)$this->request->getData('customAttribution'))), 0, 200);
        $days = (int)$this->request->getData('recentDays');
        $changes['recentDays'] = in_array($days, self::RECENT_DAYS, true) ? $days : 30;

        $error = LocationSettings::save($changes);
        if ($error !== null) {
            $this->Flash->set($error, ['key' => 'error']);

            return $this->redirect(['action' => 'index']);
        }
        // What the map shows: only the players who are online now, or those plus where recent players came from.
        // These are the global options (Options > Website Options); a server with its own value keeps it.
        $mode = (string)$this->request->getData('mapShows');
        if (in_array($mode, ['online', 'online_recent'], true)) {
            $options = $this->fetchTable('Options');
            $options->load();
            $options->updateAll(['value' => '1'], ['name' => 'show_players_on_map']);
            $options->updateAll(['value' => $mode === 'online_recent' ? '1' : '0'], ['name' => 'show_recent_on_map']);
        }
        $after = LocationSettings::all();
        $resolved = MapStyles::resolve($style, $after);
        if ($resolved['fellBack']) {
            $this->Flash->set(__('Saved, but "{0}" needs a key or address that is missing, so the standard dark map is shown for now.', $styles[$style]['label']), ['key' => 'warning']);
        } else {
            $this->Flash->set(__('Map settings saved.'), ['key' => 'success']);
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Choose the IP location provider and start a download.
     *
     * @return \Cake\Http\Response
     */
    public function saveGeoip(): Response
    {
        $this->request->allowMethod(['post']);
        $saved = LocationSettings::all();
        // two simple switches: "use MaxMind" (Yes/No) and "download at all" (Yes/No)
        $downloads = (bool)$this->request->getData('downloads');
        $provider = !$downloads ? 'off' : ((bool)$this->request->getData('useMaxmind') ? 'maxmind' : 'dbip');
        $key = trim((string)$this->request->getData('licenseKey'));
        if ($key === '') {
            $key = (string)($saved['licenseKey'] ?? ''); // the box stays empty on purpose: keep the saved key
        }
        // MaxMind switched on without credentials is reported by saveSettings(); switched off keeps what is saved
        $error = GeoIpUpdater::saveSettings([
            'provider' => $provider,
            'auto' => (bool)$this->request->getData('auto'),
            'accountId' => (string)$this->request->getData('accountId'),
            'licenseKey' => $key,
        ]);
        if ($error !== null) {
            $this->Flash->set($error, ['key' => 'error']);

            return $this->redirect(['action' => 'index']);
        }
        if ($provider === 'off') {
            $this->Flash->set(__('Saved. Downloads are switched off.'), ['key' => 'success']);

            return $this->redirect(['action' => 'index']);
        }

        return $this->startDownload(true);
    }

    /**
     * Download now.
     *
     * @return \Cake\Http\Response
     */
    public function update(): Response
    {
        $this->request->allowMethod(['post']);

        return $this->startDownload(true);
    }

    /**
     * @param bool $saved True when settings were just saved
     * @return \Cake\Http\Response
     */
    private function startDownload(bool $saved): Response
    {
        if (GeoIpUpdater::isRunning()) {
            $this->Flash->set(__('A download is already running. This page refreshes by itself.'), ['key' => 'info']);

            return $this->redirect(['action' => 'index']);
        }
        if (GeoIpUpdater::startBackground(true)) {
            $this->Flash->set(
                ($saved ? __('Saved. ') : '') . __('The download started in the background (about 100 MB, usually a minute or two). This page refreshes by itself.'),
                ['key' => 'success']
            );

            return $this->redirect(['action' => 'index']);
        }
        // no way to start a separate process on this server: do it inside this request
        @set_time_limit(0);
        @ignore_user_abort(true);
        $result = (new GeoIpUpdater())->update(true);
        $this->Flash->set(h($result['message']), ['key' => $result['status'] === 'error' ? 'error' : 'success']);

        return $this->redirect(['action' => 'index']);
    }
}
