<?php
declare(strict_types=1);

namespace App\Utility;

use Cake\Utility\Inflector;

/**
 * Converts ORM result rows (disableHydration) into the array shape the XLRstats 3 templates use:
 *
 *   ['PlayerStat' => ['kills' => 1, ...], 'Player' => ['name' => 'x', ...]]
 *
 * Associations of the main model become siblings, associations of associations are nested
 * inside their parent (like CakePHP 2 "contain" did).
 */
final class LegacyShape
{
    /**
     * @param array<string, mixed> $row Row (as array) of the main model
     * @param string $alias Legacy name of the main model, e.g. "PlayerStat"
     * @param array<int, string> $virtual Names of computed (non table) columns; CakePHP 2 returned them in index "0"
     * @return array<string, mixed>
     */
    public static function row(array $row, string $alias, array $virtual = []): array
    {
        $result = [$alias => []];
        foreach ($row as $key => $value) {
            if (in_array($key, $virtual, true)) {
                $result[0][$key] = $value;
                continue;
            }
            if ($key === '_matchingData') {
                foreach ((array)$value as $assoc => $fields) {
                    $result[self::name((string)$assoc)] = self::nested((array)$fields);
                }
                continue;
            }
            if (is_array($value)) {
                $result[self::name((string)$key)] = self::nested($value);
                continue;
            }
            $result[$alias][$key] = $value;
        }

        return $result;
    }

    /**
     * @param iterable<array<string, mixed>> $rows Rows
     * @param string $alias Legacy name of the main model
     * @param array<int, string> $virtual Names of computed columns (returned in index 0)
     * @return array<int, array<string, mixed>>
     */
    public static function rows(iterable $rows, string $alias, array $virtual = []): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[] = self::row($row, $alias, $virtual);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $fields Fields of an association, possibly containing deeper associations
     * @return array<string, mixed>
     */
    private static function nested(array $fields): array
    {
        $result = [];
        foreach ($fields as $key => $value) {
            if (is_array($value)) {
                $result[self::name((string)$key)] = self::nested($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * "server_group" => "ServerGroup", "players" => "Player" (association property names are singular for belongsTo).
     *
     * @param string $property Association property name
     * @return string
     */
    private static function name(string $property): string
    {
        return Inflector::camelize($property);
    }
}
