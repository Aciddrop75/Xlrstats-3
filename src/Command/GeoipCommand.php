<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\GeoIpUpdater;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * Current IP location data for the flags, countries and the map.
 *
 *   bin/cake geoip                    show which database is in use
 *   bin/cake geoip update             download the newest database when there is one (--force: always)
 *   bin/cake geoip update --provider maxmind     use MaxMind GeoLite2 (needs accountId and licenseKey, see INSTALL.md)
 *   bin/cake geoip lookup 8.8.8.8     show what the database knows about an address
 *
 * `bin/cake cron` runs the update by itself (at most twice a day, and it only downloads a file once a month).
 */
class GeoipCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'geoip';
    }

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Download and check the IP location database (flags, countries, map).';
    }

    /**
     * @inheritDoc
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return parent::buildOptionParser($parser)
            ->setDescription('Actions: status (default), update, setup, lookup <ip>.')
            ->addArgument('action', ['help' => 'status, update or lookup', 'required' => false])
            ->addArgument('ip', ['help' => 'lookup: IP address', 'required' => false])
            ->addOption('provider', ['help' => 'update: dbip (default) or maxmind', 'default' => ''])
            ->addOption('account-id', ['help' => 'setup: MaxMind account ID', 'default' => ''])
            ->addOption('license-key', ['help' => 'setup: MaxMind license key', 'default' => ''])
            ->addOption('force', ['help' => 'update: download even when the newest release is already installed', 'boolean' => true]);
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $updater = new GeoIpUpdater();
        $action = strtolower((string)($args->getArgument('action') ?? 'status'));

        switch ($action) {
            case 'update':
                $result = $updater->update((bool)$args->getOption('force'), (string)$args->getOption('provider'));
                $io->out($result['message']);

                return $result['status'] === 'error' ? static::CODE_ERROR : static::CODE_SUCCESS;
            case 'setup':
                $current = GeoIpUpdater::settings();
                $account = (string)$args->getOption('account-id');
                $key = (string)$args->getOption('license-key');
                $provider = strtolower((string)$args->getOption('provider'));
                if ($provider === '' && $account === '' && $key === '') {
                    $io->out('IP location data. DB-IP (free, no account, no key) is the default and needs no setup.');
                    $io->out('MaxMind GeoLite2 is an alternative: create a free account at https://www.maxmind.com/en/geolite2/signup,');
                    $io->out('then "Manage license keys" in the account portal. Press Enter to keep DB-IP.');
                    $account = trim((string)$io->ask('MaxMind account ID', ''));
                    if ($account !== '') {
                        $key = trim((string)$io->ask('MaxMind license key', ''));
                    }
                }
                if ($provider === '') {
                    $provider = $account !== '' || $key !== '' ? 'maxmind' : 'dbip';
                }
                $error = GeoIpUpdater::saveSettings([
                    'provider' => $provider,
                    'auto' => $current['auto'],
                    'accountId' => $account,
                    'licenseKey' => $key,
                ]);
                if ($error !== null) {
                    $io->err($error);

                    return static::CODE_ERROR;
                }
                $io->out('Saved (' . \App\Service\LocationSettings::file() . '). Provider: ' . $provider . '. Downloading now ...');
                $result = $updater->update(true);
                $io->out($result['message']);

                return $result['status'] === 'error' ? static::CODE_ERROR : static::CODE_SUCCESS;
            case 'lookup':
                $ip = (string)$args->getArgument('ip');
                if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    $io->err('Give an IP address: bin/cake geoip lookup 8.8.8.8');

                    return static::CODE_ERROR;
                }
                $service = new \App\Service\GeoIpService();
                $io->out('Source:    ' . ($service->mmdb() ? 'current database (city.mmdb)' : 'old files in webroot/ (GeoLiteCity.dat)'));
                $io->out('Country:   ' . $service->countryName($ip) . ' (' . $service->countryCode($ip) . ')');
                $io->out('Region:    ' . $service->region($ip));
                $io->out('City:      ' . $service->city($ip));
                $io->out('Position:  ' . $service->position($ip));

                return static::CODE_SUCCESS;
            case 'status':
                $s = $updater->status();
                $set = $s['settings'];
                $io->out('Provider setting: ' . $set['provider'] . ($set['auto'] ? ' (automatic updates through cron)' : ' (no automatic updates)'));
                if (!$s['present']) {
                    $io->out('Current database: none installed. The old files in webroot/ are used' . ($s['legacy'] ? '' : ' (and they are missing too)') . '.');
                    $io->out('Run: bin/cake geoip update');

                    return static::CODE_SUCCESS;
                }
                if (!$s['readable']) {
                    $io->err('Current database: ' . $s['file'] . ' cannot be used: ' . $s['error']);

                    return static::CODE_ERROR;
                }
                $st = $s['state'];
                $io->out('Current database: ' . $s['type'] . ', built ' . $s['build'] . sprintf(', %.1f MB', $s['size'] / 1048576));
                $io->out('Installed from:   ' . ($st['provider'] ?? 'unknown (placed by hand)')
                    . (isset($st['downloaded_at']) ? ', downloaded ' . gmdate('Y-m-d H:i', (int)$st['downloaded_at']) . ' UTC' : ''));
                $io->out('File:             ' . $s['file']);

                return static::CODE_SUCCESS;
        }
        $io->err('Unknown action "' . $action . '". Use status, update, setup or lookup.');

        return static::CODE_ERROR;
    }
}
