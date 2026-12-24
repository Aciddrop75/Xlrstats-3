<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\GameImageService;
use App\Service\GeoIpUpdater;
use App\Service\UpdateService;
use Cake\Core\Configure;
use Cake\Cache\Cache;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Log\Log;
use Throwable;

/**
 * Periodic maintenance, run it from cron: `bin/cake cron`
 *
 * - removes registrations that were never verified and have expired
 * - empties the cached league awards, so they are recalculated on the next page view
 * - extracts new weapon / map pictures from the game files when "automatic" is switched on (Dashboard > Game pictures)
 * - looks for a new XLRstats release, and installs it when "auto_update" is switched on (Dashboard > Updates)
 */
class CronCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'cron';
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $io->out('Start running Cronjobs...');

        $io->out('Removing expired registrations...');
        $this->fetchTable('AppUsers')->removeExpiredRegistrations();

        $io->out('Clearing cached awards...');
        Cache::clear('1hour');

        $this->extractPictures($io);
        $this->updateGeoIp($io);
        $this->checkForUpdate($io);

        Log::info('Cronjobs finished', ['scope' => 'cron']);
        $io->out('Finished running Cronjobs...');

        return static::CODE_SUCCESS;
    }

    /**
     * New map pictures and weapon icons, only when switched on and the game files or the played maps changed.
     *
     * @param \Cake\Console\ConsoleIo $io Console
     * @return void
     */
    private function extractPictures(ConsoleIo $io): void
    {
        try {
            $this->fetchTable('Options')->load();
            $service = new GameImageService();
            if ($service->requirementProblems()) {
                return;
            }
            // pictures copied in by hand as .tga (browsers cannot show them): make the .png files
            foreach ($service->supportedGames() as $game) {
                foreach ($service->convertLoose($game)['converted'] as $file) {
                    $io->out(sprintf('Converted %s picture %s.', $game, $file));
                }
            }
            $result = $service->runAuto();
            foreach ($result['results'] as $game => $one) {
                $io->out(sprintf('Pictures for %s: %d written.', $game, count($one['written'])));
                foreach ($one['errors'] as $error) {
                    Log::warning($error, ['scope' => 'cron']);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Picture extraction failed: ' . $e->getMessage(), ['scope' => 'cron']);
        }
    }

    /**
     * Current IP location data (a download only happens about once a month; see GeoIpUpdater).
     *
     * @param \Cake\Console\ConsoleIo $io Console
     * @return void
     */
    private function updateGeoIp(ConsoleIo $io): void
    {
        try {
            $settings = GeoIpUpdater::settings();
            if ($settings['provider'] === 'off' || !$settings['auto']) {
                return;
            }
            $result = (new GeoIpUpdater())->update();
            if ($result['status'] === 'updated' || $result['status'] === 'error') {
                $io->out('GeoIP: ' . $result['message']);
            }
            if ($result['status'] === 'error') {
                Log::warning('GeoIP update failed: ' . $result['message'], ['scope' => 'cron']);
            }
        } catch (Throwable $e) {
            Log::warning('GeoIP update failed: ' . $e->getMessage(), ['scope' => 'cron']);
        }
    }

    /**
     * Look for a new release (at most every 6 hours) and install it when automatic updates are on.
     * Runs last: an update replaces the program files.
     *
     * @param \Cake\Console\ConsoleIo $io Console
     * @return void
     */
    private function checkForUpdate(ConsoleIo $io): void
    {
        try {
            $this->fetchTable('Options')->load();
            $check = filter_var(Configure::read('options.update_check', '1'), FILTER_VALIDATE_BOOLEAN);
            $auto = filter_var(Configure::read('options.auto_update', '0'), FILTER_VALIDATE_BOOLEAN);
            if (!$check && !$auto) {
                return;
            }
            $service = new UpdateService(null, fn(string $line) => $io->out($line));
            $latest = $service->latest();
            if (!$service->isNewer($latest)) {
                return;
            }
            $io->out(sprintf('XLRstats %s is available (installed: %s).', $latest['version'], $service->installedVersion()));
            if ($auto) {
                $service->update();
            }
        } catch (Throwable $e) {
            Log::warning('Update check failed: ' . $e->getMessage(), ['scope' => 'cron']);
            $io->out('Update: ' . $e->getMessage());
        }
    }
}
