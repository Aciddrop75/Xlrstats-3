<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Core\Configure;
use Cake\ORM\Table;

/**
 * Base class for read-only tables that live in a B3 / XLRstats-plugin database.
 *
 * The connection named "b3" is (re)configured for the active server on every request by
 * \App\Service\ServerContext, using the credentials stored in the `servers` table. The real
 * table names are configurable per installation (Dashboard > Options > "tables" group), so
 * subclasses resolve them through {@see B3Table::optionTable()}.
 */
abstract class B3Table extends Table
{
    public const CONNECTION = 'b3';

    /**
     * @inheritDoc
     */
    public static function defaultConnectionName(): string
    {
        return self::CONNECTION;
    }

    /**
     * Resolve a table name from the options (e.g. options.table_playerstats) or fall back.
     *
     * @param string $option Option name
     * @param string $default Default table name
     * @return string
     */
    protected function optionTable(string $option, string $default): string
    {
        $name = Configure::read('options.' . $option);

        return is_string($name) && preg_match('/^[A-Za-z0-9_]+$/', $name) ? $name : $default;
    }
}
