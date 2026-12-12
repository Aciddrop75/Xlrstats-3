<?php
declare(strict_types=1);

namespace App\View\Helper;

use App\Service\LeagueService;
use App\Service\XlrFunctions;
use Cake\Core\Configure;
use Cake\View\Helper;

/**
 * View helper with the game/stat related display functions of XLRstats.
 *
 * @property \Cake\View\Helper\HtmlHelper $Html
 * @property \Cake\View\Helper\NumberHelper $Number
 */
class XlrFunctionsHelper extends Helper
{
    protected array $helpers = ['Html', 'Number'];

    private ?XlrFunctions $xlr = null;

    /**
     * @return \App\Service\XlrFunctions
     */
    private function xlr(): XlrFunctions
    {
        return $this->xlr ??= new XlrFunctions();
    }

    /**
     * Sparkline "bullet" chart for a ratio.
     *
     * @param float|int|string $value Ratio
     * @param array<string, mixed> $options Options: scripts (bool) include the sparkline scripts
     * @return string
     */
    public function ratioSparklineBulletChart(float|int|string $value, array $options = []): string
    {
        $options += ['scripts' => true];
        if ($options['scripts']) {
            echo $this->Html->script(['jquery.sparkline', 'xlrstats.sparkline.player.ratio.bullet']);
        }

        return "<span class='ratiosparkline'>$value,5,5</span>";
    }

    /**
     * Sparkline pie chart for a level.
     *
     * @param float|int|string $value Level in percent
     * @param array<string, mixed> $options Options: scripts (bool) include the sparkline scripts
     * @return string
     */
    public function levelSparklinePieChart(float|int|string $value, array $options = []): string
    {
        $options += ['scripts' => true];
        if ($options['scripts']) {
            echo $this->Html->script(['jquery.sparkline', 'xlrstats.sparkline.player.level.pie']);
        }
        $diff = 100 - (float)$value;

        return "<span class='levelsparkline'>$value,$diff</span>";
    }

    /**
     * Remove the Quake style color codes (^1 ...) from a text.
     *
     * @param string|null $text Text
     * @return string
     */
    public function stripColors(?string $text): string
    {
        return (string)preg_replace('/\^[0-9]/', '', (string)$text);
    }

    /**
     * A server name for HTML: colour codes removed, characters that mean something in HTML escaped. Server names come
     * from the Dashboard and from the game server itself, so they are never trusted.
     *
     * @param string|null $text Server name
     * @return string HTML-safe text
     */
    public function serverLabel(?string $text): string
    {
        return h($this->stripColors($text));
    }

    /**
     * A value as a JavaScript string literal (with the quotes), safe inside an inline <script> block: no way out of the
     * string, no "</script>", no HTML. Use this for every value from the database or the game that goes into a script.
     *
     * @param string|int|float|null $value Value
     * @return string
     */
    public function js(string|int|float|null $value): string
    {
        return (string)json_encode((string)$value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * An address from an option that is safe for a link (http(s) or a path on this site), or null.
     *
     * @param mixed $url Address
     * @return string|null
     */
    public function safeUrl(mixed $url): ?string
    {
        return XlrFunctions::safeUrl($url);
    }

    /**
     * Is the current page the home page?
     *
     * @return bool
     */
    public function isHome(): bool
    {
        $path = trim($this->getView()->getRequest()->getPath(), '/');

        return $path === ''
            || $path === (string)Configure::read('server_id')
            || str_contains(str_replace('/', '_', $path), 'pages_home');
    }

    /**
     * Carousel images for the game of the current server: [first image, remaining images] (as "folder/file").
     *
     * @return array{0: string|null, 1: array<int, string>}
     */
    public function getCarouselImages(): array
    {
        $game = (string)Configure::read('servers.' . Configure::read('server_id') . '.gamename');
        $base = WWW_ROOT . 'img' . DS . 'carousel' . DS;
        $folder = is_dir($base . $game) && $game !== '' ? $game : 'default';
        $files = [];
        foreach (glob($base . $folder . DS . '*') ?: [] as $file) {
            if (is_file($file)) {
                $files[] = $folder . '/' . basename($file);
            }
        }
        sort($files);
        if (!$files) {
            return [null, []];
        }
        $first = array_shift($files);

        return [$first, $files];
    }

    /**
     * @param string|null $weapon Weapon key
     * @return string|null
     */
    public function getWeaponName(?string $weapon = null): ?string
    {
        $weaponList = Configure::read('weapons');
        $name = $weaponList[$weapon][0] ?? $weapon;

        return empty($name) ? $weapon : (string)$name;
    }

    /**
     * @param string $weapon Weapon key
     * @param array<string, mixed> $options Image options
     * @return string|false
     */
    public function getWeaponImage(string $weapon, array $options = []): string|false
    {
        $weaponList = (array)Configure::read('weapons');

        return $this->gameImage('weapons', $weaponList[$weapon][2] ?? null, $options, $weapon);
    }

    /**
     * Image of a weapon or map of the current game.
     *
     * "image_path" of the game profile is either a web address ("https://host/path/") or a folder below webroot/img
     * ("games/iourt43/weapons/"). For a folder the picture is the file named in the game profile, else "<key>.png"
     * (a map or weapon that is not in the profile but has its own picture), else "default.png" of that folder, else
     * no image at all, so a page never shows a broken image.
     *
     * @param string $section "weapons" or "maps"
     * @param string|null $file File name from the game profile
     * @param array<string, mixed> $options Image options
     * @param string|null $key Map name or weapon id, for the "<key>.png" fallback
     * @return string|false
     */
    private function gameImage(string $section, ?string $file, array $options = [], ?string $key = null): string|false
    {
        $base = (string)Configure::read($section . '.image_path');
        $remote = preg_match('#^(https?:)?//#i', $base) === 1;
        $noFile = $file === null || $file === '' || in_array($file, ['image.png', 'image.jpg'], true);
        if ($remote) {
            return $noFile ? false : $this->Html->image($base . $file, $options);
        }
        if ($base === '') {
            return false;
        }
        // local folder: the file of the game profile, else "<key>.png" (a map or weapon that is not in the profile
        // but has its own picture), else default.png, else nothing
        $names = $noFile ? [] : [basename((string)$file)];
        if ($key !== null && preg_match('/^[A-Za-z0-9_.\-]+$/', $key) === 1) {
            $names[] = strtolower($key) . '.png';
        }
        $names[] = 'default.png';
        $folder = WWW_ROOT . 'img' . DS . str_replace('/', DS, trim($base, '/')) . DS;
        foreach ($names as $name) {
            // A picture copied in as .tga (the game's own format) is turned into the .png the browser can show,
            // the first time it is needed and again when the .tga is newer than the .png.
            $stem = pathinfo($name, PATHINFO_FILENAME);
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'png' && $this->tgaIsNewer($folder, $stem)) {
                (new \App\Service\GameImageService())->adoptFile($folder, $stem, $section);
            }
            if (is_file($folder . $name)) {
                return $this->Html->image(rtrim($base, '/') . '/' . $name, $options);
            }
        }

        return false;
    }

    /**
     * Is there a <stem>.tga in the folder that has no up-to-date <stem>.png?
     *
     * @param string $folder Picture folder with a trailing separator
     * @param string $stem File name without extension
     * @return bool
     */
    private function tgaIsNewer(string $folder, string $stem): bool
    {
        $tga = (new \App\Service\GameImageService())->findTga($folder, $stem);

        return $tga !== null && (!is_file($folder . $stem . '.png') || (int)@filemtime($tga) > (int)@filemtime($folder . $stem . '.png'));
    }

    /**
     * @param string $weapon Weapon key
     * @return string|false
     */
    public function getWeaponLink(string $weapon): string|false
    {
        $link = Configure::read('weapons')[$weapon][3] ?? false;

        return empty($link) ? false : (string)$link;
    }

    /**
     * @param string $weapon Weapon key
     * @return string|false
     */
    public function getWeaponDescription(string $weapon): string|false
    {
        $description = Configure::read('weapons')[$weapon][1] ?? false;

        return empty($description) ? false : (string)$description;
    }

    /**
     * @param string $map Map key
     * @return string
     */
    public function getMapName(string $map): string
    {
        $name = Configure::read('maps')[$map][0] ?? null;
        if ($name) {
            return (string)$name;
        }

        return $this->prettyMapName($map);
    }

    /**
     * A readable name for an Urban Terror map that is not in the game profile: "ut4_dressing_room" becomes
     * "Dressing Room". Maps of other games and special values like "unknown" are shown as they are.
     *
     * @param string $map Map key
     * @return string
     */
    private function prettyMapName(string $map): string
    {
        if (preg_match('/^ut4\d*_([a-z0-9]+(?:_[a-z0-9]+)*)$/i', $map, $m) !== 1) {
            return $map;
        }
        $words = array_filter(explode('_', $m[1]), static fn (string $word): bool => $word !== '');

        return $words ? implode(' ', array_map('ucfirst', array_map('strtolower', $words))) : $map;
    }

    /**
     * @param string $map Map key
     * @param array<string, mixed> $options Image options (style)
     * @return string|false
     */
    public function getMapImage(string $map, array $options = []): string|false
    {
        $mapList = (array)Configure::read('maps');
        $imageOptions = isset($options['style']) ? ['style' => $options['style']] : [];

        return $this->gameImage('maps', $mapList[$map][2] ?? null, $imageOptions, $map);
    }

    /**
     * @param string $map Map key
     * @return string|false
     */
    public function getMapLink(string $map): string|false
    {
        $link = Configure::read('maps')[$map][3] ?? false;

        return empty($link) ? false : (string)$link;
    }

    /**
     * @param string $map Map key
     * @return string|false
     */
    public function getMapDescription(string $map): string|false
    {
        $description = Configure::read('maps')[$map][1] ?? false;

        return empty($description) ? false : (string)$description;
    }

    /**
     * @param int|string $team Team key
     * @return string
     */
    public function getTeamName(int|string $team): string
    {
        $name = Configure::read('teams')[$team] ?? null;

        return $name ? (string)$name : (string)$team;
    }

    /**
     * Fixed (normalized) and readable name of a body part.
     *
     * @param string $bodyPart Name as stored by the XLRstats plugin
     * @return array{fixed_name: string|null, body_part_name: string}
     */
    public function getBodyPartName(string $bodyPart): array
    {
        $bodyParts = Configure::read('body_parts');
        if (!$bodyParts) {
            return ['fixed_name' => null, 'body_part_name' => $bodyPart];
        }
        $fixedName = null;
        $name = $bodyPart;
        foreach ($bodyParts as $key => $value) {
            if (array_key_exists($bodyPart, $value)) {
                $fixedName = $key;
                $name = $value[$bodyPart];
            }
        }

        return ['fixed_name' => $fixedName, 'body_part_name' => $name];
    }

    /**
     * @param float|int $percentage Part of the kills (0..1)
     * @return string Color
     */
    public function colorizeHitZone(float|int $percentage): string
    {
        if ($percentage > 0.35) {
            return '#FF0000';
        }

        return $percentage > 0.2 ? 'orange' : 'yellow';
    }

    /**
     * Data to build the league blocks of the home page.
     *
     * @return array{0: array<int, mixed>, 1: array<int, int>, 2: array<int, string>, 3: array<int, bool>}|false
     */
    public function getPopulatedLeagueVars(): array|false
    {
        $service = new LeagueService();
        $leagues = [];
        $leagueNumber = [];
        for ($i = 1; $i <= 5; $i++) {
            $populated = $service->populated($i);
            if ($populated[1] > 0) {
                $leagues[$i] = $populated;
                $leagueNumber[] = $i;
            }
        }
        switch (count($leagues)) {
            case 0:
                return false;
            case 1:
                $span = ['span12'];
                $detailedStats = [true];
                break;
            case 2:
                $span = ['span6', 'span6'];
                $detailedStats = [false, false];
                break;
            case 3:
                $span = ['span12', 'span6', 'span6'];
                $detailedStats = [true, false, false];
                break;
            case 4:
                $span = ['span12', 'span4', 'span4', 'span4'];
                $detailedStats = [true, false, false, false];
                break;
            default:
                // Five populated leagues: the fifth is not shown on the home page
                unset($leagues[5]);
                $span = ['span12', 'span4', 'span4', 'span4'];
                $detailedStats = [true, false, false, false];
        }

        return [$leagues, $leagueNumber, $span, $detailedStats];
    }

    /**
     * JavaScript array data (Highcharts pie chart) of the top weapons/maps.
     *
     * @param array<string, int|float|string> $topActions Name => score
     * @param string|int|null $bestAction Key of the action that is shown pulled out of the pie (null when the list is empty)
     * @param string $option "weapon" or "map"
     * @return string
     */
    public function getTopActionData(array $topActions = [], string|int|null $bestAction = null, string $option = 'weapon'): string
    {
        $bestAction = $bestAction === null ? null : (string)$bestAction;
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
        $data = '';
        foreach ($topActions as $action => $score) {
            $action = (string)$action;
            $actionName = $option === 'map' ? $this->getMapName($action) : $this->getWeaponName($action);
            $name = json_encode((string)$actionName, $flags);
            $score = (float)$score;
            if ($action === $bestAction) {
                $data .= '{ name: ' . $name . ', y: ' . $score . ', sliced: true, selected: true }, ';
            } else {
                $data .= '[' . $name . ', ' . $score . '], ';
            }
        }

        return $data;
    }

    /**
     * @param array<int, string> $data Player names
     * @return string
     */
    public function listPlayers(array $data): string
    {
        $result = '<ul>';
        foreach ($data as $name) {
            $result .= '<li>' . $this->fixName($name) . '</li>';
        }

        return $result . '</ul><small>' . __('...more info on the Online Players and Worldmap page') . '</small>';
    }

    /**
     * @param string|null $playerName Name
     * @param string|null $fixedName Overriding name
     * @param string $defaultName Name when empty
     * @return string HTML-safe name
     */
    public function fixName(?string $playerName, ?string $fixedName = '', string $defaultName = 'Unknown Soldier'): string
    {
        return $this->xlr()->fixName($playerName, $fixedName, $defaultName);
    }

    /**
     * @param string|null $str Text
     * @return string HTML-safe text
     */
    public function sanitizeMe(?string $str): string
    {
        return $this->xlr()->sanitizeMe($str);
    }
}
