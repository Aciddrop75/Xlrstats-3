<?php
declare(strict_types=1);

namespace App\Utility;

/**
 * Splits an SQL script (as shipped in config/schema) into single statements. Understands quoted strings,
 * backtick identifiers and "--" / "#" / block comments, so semicolons inside data are not statement ends.
 */
class SqlSplitter
{
    /**
     * @param string $sql SQL script
     * @return array<int, string> Statements without the trailing semicolon
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $current = '';
        $length = strlen($sql);
        $quote = null;
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';
            if ($quote !== null) {
                $current .= $char;
                if ($char === '\\' && $quote !== '`') {
                    $current .= $next;
                    $i++;
                } elseif ($char === $quote) {
                    if ($next === $quote) {
                        // doubled quote inside a string
                        $current .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $current .= $char;
            } elseif (($char === '-' && $next === '-' && in_array($sql[$i + 2] ?? '', [' ', "\t", "\r", "\n", ''], true)) || $char === '#') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $length : $end;
            } elseif ($char === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $length : $end + 1;
            } elseif ($char === ';') {
                $statement = trim($current);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $current = '';
            } else {
                $current .= $char;
            }
        }
        $statement = trim($current);
        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }
}
