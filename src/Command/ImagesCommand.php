<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\GameImageService;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Throwable;

/**
 * Weapon icons and map pictures taken out of your own game files.
 *
 *   bin/cake images                           use the saved settings (Dashboard > Game pictures) and extract
 *   bin/cake images run --dir /path/q3ut4     extract from this folder (several folders: separate with a comma)
 *   bin/cake images list --dir /path/q3ut4    show which pictures were found
 *   bin/cake images status                    show which weapons and maps still have no picture
 *   bin/cake images auto                      like cron: only when the game files or the missing maps changed
 *   bin/cake images set maps ut4_x pic.jpg    use one picture file for one map (or: set weapons 15 pic.png)
 *   bin/cake images save --dir ... --fastdl http://host/q3ut4 --auto yes     keep the settings for later runs
 *
 * See WEAPON_IMAGES.md.
 */
class ImagesCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'images';
    }

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Extract weapon icons and map pictures from your game files.';
    }

    /**
     * @inheritDoc
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return parent::buildOptionParser($parser)
            ->setDescription([
                'Takes the map pictures and weapon icons out of your own game installation (.pk3 files).',
                'Actions: run (default), list, status, auto, set, save, convert.',
            ])
            ->addArgument('action', ['help' => 'run, list, status, auto, set, save or convert', 'required' => false])
            ->addArgument('kind', ['help' => 'set: maps or weapons', 'required' => false])
            ->addArgument('name', ['help' => 'set: map name or weapon id', 'required' => false])
            ->addArgument('file', ['help' => 'set: picture file (JPG, PNG or TGA)', 'required' => false])
            ->addOption('game', ['help' => 'game profile, e.g. iourt43 (default: every game that supports it)'])
            ->addOption('dir', ['help' => 'folder(s) with .pk3 files, separated by a comma (default: the saved ones)'])
            ->addOption('fastdl', ['help' => 'FastDL address of the game server, e.g. https://example.com/q3ut4'])
            ->addOption('auto', ['help' => 'save: yes = also extract automatically from the hourly cron job, no = not'])
            ->addOption('maps-only', ['boolean' => true, 'help' => 'only the map pictures'])
            ->addOption('weapons-only', ['boolean' => true, 'help' => 'only the weapon icons'])
            ->addOption('force', ['short' => 'f', 'boolean' => true, 'help' => 'replace pictures you placed by hand too'])
            ->addOption('dry-run', ['short' => 'n', 'boolean' => true, 'help' => 'only show what would be done']);
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $service = new GameImageService();
        $problems = $service->requirementProblems();
        if ($problems) {
            foreach ($problems as $problem) {
                $io->err($problem);
            }
            $io->err('Install the missing PHP extension(s) and try again (see INSTALL.md).');

            return static::CODE_ERROR;
        }
        $action = strtolower((string)($args->getArgument('action') ?? 'run'));
        $settings = $service->settings();
        $dirs = $args->getOption('dir') !== null
            ? array_values(array_filter(array_map('trim', explode(',', (string)$args->getOption('dir')))))
            : $settings['game_dirs'];
        $fastdl = $args->getOption('fastdl') !== null ? trim((string)$args->getOption('fastdl')) : $settings['fastdl'];

        switch ($action) {
            case 'save':
                $error = $service->saveSettings([
                    'game_dirs' => $dirs,
                    'fastdl' => $fastdl,
                    'auto' => $args->getOption('auto') !== null
                        ? in_array(strtolower((string)$args->getOption('auto')), ['yes', 'y', '1', 'on', 'true'], true)
                        : $settings['auto'],
                ]);
                if ($error !== null) {
                    $io->err($error);

                    return static::CODE_ERROR;
                }
                $io->success('Settings saved.');

                return static::CODE_SUCCESS;
            case 'convert':
                return $this->convertLoose($args, $io, $service);
            case 'set':
                return $this->set($args, $io, $service);
            case 'list':
                return $this->listFound($args, $io, $service, $dirs);
            case 'status':
                return $this->status($args, $io, $service);
            case 'auto':
                return $this->auto($io, $service, (bool)$args->getOption('force'));
            case 'run':
                return $this->runExtract($args, $io, $service, $dirs, $fastdl);
        }
        $io->err('Unknown action "' . $action . '". Use run, list, status, auto, set, save or convert.');

        return static::CODE_ERROR;
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @param \App\Service\GameImageService $service Service
     * @param list<string> $dirs Folders
     * @param string $fastdl FastDL address
     * @return int
     */
    private function runExtract(Arguments $args, ConsoleIo $io, GameImageService $service, array $dirs, string $fastdl): int
    {
        if (!$dirs && $fastdl === '') {
            $io->err('No game folder given. Use --dir /path/to/q3ut4 (the folder with the .pk3 files) or save it once:');
            $io->err('  bin/cake images save --dir /path/to/q3ut4');

            return static::CODE_ERROR;
        }
        $maps = $this->serverMaps($io, $service);
        $games = $args->getOption('game') ? [(string)$args->getOption('game')] : $service->supportedGames();
        $exit = static::CODE_SUCCESS;
        foreach ($games as $game) {
            $io->out('<info>' . $game . '</info>');
            $result = $service->extract($game, [
                'dirs' => $dirs,
                'fastdl' => $fastdl,
                'map_names' => $maps[$game] ?? [],
                'maps' => !$args->getOption('weapons-only'),
                'weapons' => !$args->getOption('maps-only'),
                'force' => (bool)$args->getOption('force'),
                'dry_run' => (bool)$args->getOption('dry-run'),
            ]);
            $this->report($io, $result, (bool)$args->getOption('dry-run'));
            $exit = $result['errors'] && !$result['written'] ? static::CODE_ERROR : $exit;
        }

        return $exit;
    }

    /**
     * @param \Cake\Console\ConsoleIo $io Console
     * @param array<string, mixed> $result Result of GameImageService::extract()
     * @param bool $dry Dry run
     * @return void
     */
    private function report(ConsoleIo $io, array $result, bool $dry = false): void
    {
        foreach ($result['written'] as $line) {
            $io->out('  ' . $line);
        }
        foreach ($result['log'] as $line) {
            $io->out('  ' . $line);
        }
        $io->out(sprintf(
            '  %d %s, %d kept (placed by hand or already extracted).',
            count($result['written']),
            $dry ? 'would be written' : 'written',
            $result['kept'],
        ));
        if ($result['missing']) {
            $io->out('<warning>  No picture found for: ' . implode(', ', $result['missing']) . '</warning>');
            $io->out('  Add the game folder that has them (--dir), a FastDL address (--fastdl) or use: bin/cake images set ...');
        }
        foreach ($result['errors'] as $error) {
            $io->err('  ' . $error);
        }
    }

    /**
     * @param \Cake\Console\ConsoleIo $io Console
     * @param \App\Service\GameImageService $service Service
     * @return array<string, list<string>>
     */
    private function serverMaps(ConsoleIo $io, GameImageService $service): array
    {
        try {
            $this->fetchTable('Options')->load();
            $names = $service->serverMapNames();
            foreach ($names['errors'] as $error) {
                $io->err($error);
            }

            return $names['maps'];
        } catch (Throwable $e) {
            $io->err('Could not read the maps of your servers from the database (' . $e->getMessage() . ').');

            return [];
        }
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @param \App\Service\GameImageService $service Service
     * @param list<string> $dirs Folders
     * @return int
     */
    private function listFound(Arguments $args, ConsoleIo $io, GameImageService $service, array $dirs): int
    {
        if (!$dirs) {
            $io->err('Use --dir /path/to/q3ut4 (or save the folder first).');

            return static::CODE_ERROR;
        }
        foreach ($service->dirProblems($dirs) as $dir => $problem) {
            $io->err($dir . ': ' . $problem);
        }
        $shots = $service->levelshots($dirs);
        foreach ($shots as $name => [$archive, $entry]) {
            $io->out(sprintf('map    %-28s %s', $name, ($archive === null ? '' : basename($archive) . ' :: ') . $entry));
        }
        $games = $args->getOption('game') ? [(string)$args->getOption('game')] : $service->supportedGames();
        foreach ($games as $game) {
            $extract = (array)($service->profile($game)['extract'] ?? []);
            $icons = $service->weaponIcons($dirs, (array)($extract['weapon_keywords'] ?? []), $extract);
            foreach ($icons as $id => [$archive, $entry]) {
                $io->out(sprintf('weapon %-28s %s', $id, ($archive === null ? '' : basename($archive) . ' :: ') . $entry));
            }
        }
        $io->out(sprintf('%d map pictures found.', count($shots)));

        return static::CODE_SUCCESS;
    }

    /**
     * Turn .tga files that were copied into the picture folders into .png files.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @param \App\Service\GameImageService $service Service
     * @return int
     */
    private function convertLoose(Arguments $args, ConsoleIo $io, GameImageService $service): int
    {
        $games = $args->getOption('game') ? [(string)$args->getOption('game')] : $service->supportedGames();
        $failed = false;
        foreach ($games as $game) {
            $result = $service->convertLoose($game, (bool)$args->getOption('force'));
            foreach ($result['converted'] as $file) {
                $io->out(sprintf('%s: converted %s', $game, $file));
            }
            foreach ($result['errors'] as $error) {
                $io->err(sprintf('%s: %s', $game, $error));
                $failed = true;
            }
            $io->out(sprintf('%s: %d converted, %d already up to date.', $game, count($result['converted']), $result['kept']));
        }

        return $failed ? static::CODE_ERROR : static::CODE_SUCCESS;
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @param \App\Service\GameImageService $service Service
     * @return int
     */
    private function status(Arguments $args, ConsoleIo $io, GameImageService $service): int
    {
        $maps = $this->serverMaps($io, $service);
        $games = $args->getOption('game') ? [(string)$args->getOption('game')] : $service->supportedGames();
        foreach ($games as $game) {
            $status = $service->status($game, $maps[$game] ?? []);
            $io->out('<info>' . $game . '</info>');
            foreach (['weapons', 'maps'] as $kind) {
                $counts = array_count_values($status[$kind]);
                $io->out(sprintf(
                    '  %-8s real %d, placeholder %d, missing %d',
                    $kind,
                    $counts['real'] ?? 0,
                    $counts['placeholder'] ?? 0,
                    $counts['missing'] ?? 0,
                ));
                $todo = array_keys(array_filter($status[$kind], static fn (string $s): bool => $s === 'missing' || $s === 'placeholder'));
                if ($todo) {
                    $io->out('    without a real picture: ' . implode(', ', $todo));
                }
            }
        }

        return static::CODE_SUCCESS;
    }

    /**
     * @param \Cake\Console\ConsoleIo $io Console
     * @param \App\Service\GameImageService $service Service
     * @param bool $force Run even if nothing changed
     * @return int
     */
    private function auto(ConsoleIo $io, GameImageService $service, bool $force): int
    {
        try {
            $this->fetchTable('Options')->load();
            $result = $service->runAuto(true, $force);
        } catch (Throwable $e) {
            $io->err($e->getMessage());

            return static::CODE_ERROR;
        }
        if (!$result['ran']) {
            $io->out('Nothing to do (no sources saved, or nothing changed since the last run).');
        }
        foreach ($result['results'] as $game => $one) {
            $io->out('<info>' . $game . '</info>');
            $this->report($io, $one);
        }

        return static::CODE_SUCCESS;
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @param \App\Service\GameImageService $service Service
     * @return int
     */
    private function set(Arguments $args, ConsoleIo $io, GameImageService $service): int
    {
        $kind = (string)$args->getArgument('kind');
        $name = (string)$args->getArgument('name');
        $file = (string)$args->getArgument('file');
        if (!in_array($kind, ['maps', 'weapons'], true) || $name === '' || !is_file($file)) {
            $io->err('Usage: bin/cake images set maps ut4_mymap /path/picture.jpg');
            $io->err('       bin/cake images set weapons 15 /path/picture.png');

            return static::CODE_ERROR;
        }
        $games = $args->getOption('game') ? [(string)$args->getOption('game')] : $service->supportedGames();
        $error = $service->setPicture($games[0] ?? 'iourt43', $kind, $name, (string)file_get_contents($file));
        if ($error !== null) {
            $io->err($error);

            return static::CODE_ERROR;
        }
        $io->success($kind . ' ' . $name . ' updated.');

        return static::CODE_SUCCESS;
    }
}
