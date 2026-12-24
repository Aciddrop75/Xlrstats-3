<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\UpdateService;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * Look for a newer XLRstats release on GitHub and install it (the same as Dashboard > Updates).
 *
 *   bin/cake update            install the newest release when it is newer
 *   bin/cake update --check    only say whether there is a newer one
 *   bin/cake update --repair   install the files of the newest release again, also when it is installed
 *   bin/cake update --file xlrstats-3.2.0.zip   install a release zip you downloaded (no GitHub needed)
 *
 * Run it as the user that owns the site's files (on Linux often www-data: sudo -u www-data bin/cake update).
 */
class UpdateCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'update';
    }

    /**
     * @inheritDoc
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Look for a newer XLRstats release on GitHub and install it.')
            ->addOption('check', ['boolean' => true, 'help' => 'Only say whether a newer release is available.'])
            ->addOption('repair', ['boolean' => true, 'help' => 'Install the files of the newest release again, also when it is installed.'])
            ->addOption('file', ['help' => 'Install this release zip instead of downloading one.']);
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $service = new UpdateService(null, fn(string $line) => $io->out($line));
        $io->out('Installed version: ' . ($service->installedVersion() ?: 'unknown'));
        try {
            if ($args->getOption('check')) {
                $latest = $service->latest(true);
                $io->out($service->isNewer($latest)
                    ? sprintf('A newer release is available: %s (%s)', $latest['version'], substr($latest['published'], 0, 10))
                    : 'This is the newest release.');

                return static::CODE_SUCCESS;
            }
            $file = (string)$args->getOption('file');
            if ($file !== '') {
                if (!is_file($file)) {
                    $io->err('No such file: ' . $file);

                    return static::CODE_ERROR;
                }
                $result = $service->installZip($file);
            } else {
                $result = $service->update((bool)$args->getOption('repair'));
            }
            if ($result['updated'] && $result['backup'] !== '') {
                $io->out('The previous version was saved in ' . $result['backup']);
            }
        } catch (\RuntimeException $e) {
            $io->err('Update not done: ' . $e->getMessage());

            return static::CODE_ERROR;
        }

        return static::CODE_SUCCESS;
    }
}
