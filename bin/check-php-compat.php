<?php
/**
 * Scans the application's own PHP files (not vendor/) for code that does not run on PHP 8.1, and for code that
 * PHP 8.4 / 8.5 report as deprecated. It does not run the code; it reads it.
 *
 *   php bin/check-php-compat.php
 *
 * Exit code 0 = nothing found, 1 = findings. Run it after you changed or added PHP files.
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$folders = ['src', 'plugins', 'config', 'templates', 'bin', 'tests', 'webroot'];

// name => first PHP version that has it (these do not exist in PHP 8.1)
$newFunctions = [
    'json_validate' => '8.3', 'mb_str_pad' => '8.3', 'str_increment' => '8.3', 'str_decrement' => '8.3',
    'ini_parse_quantity' => '8.2', 'memory_reset_peak_usage' => '8.2', 'curl_upkeep' => '8.2', 'mysqli_execute_query' => '8.2',
    'array_find' => '8.4', 'array_find_key' => '8.4', 'array_any' => '8.4', 'array_all' => '8.4',
    'mb_trim' => '8.4', 'mb_ltrim' => '8.4', 'mb_rtrim' => '8.4', 'mb_ucfirst' => '8.4', 'mb_lcfirst' => '8.4',
    'bcdivmod' => '8.4', 'fpow' => '8.4', 'request_parse_body' => '8.4',
    'array_first' => '8.5', 'array_last' => '8.5',
];
$newClasses = ['Random\\Randomizer' => '8.2', 'Random\\Engine' => '8.2', 'SensitiveParameter' => '8.2', 'AllowDynamicProperties' => '8.2',
    'Override' => '8.3', 'Deprecated' => '8.4', 'NoDiscard' => '8.5'];

// text patterns: [regex, version it needs, description]
$patterns = [
    ['/\breadonly\s+class\b/', '8.2', 'readonly class'],
    ['/\bconst\s+(?:string|int|float|bool|array)\s+[A-Z_]+\s*=/', '8.3', 'typed class constant'],
    ['/#\[\\\\?Override\]/', '8.3', '#[Override] attribute'],
    ['/\|>/', '8.5', 'pipe operator'],
    ['/\b(?:public|protected|private)\s+(?:private|protected)\(set\)/', '8.4', 'asymmetric visibility'],
    ['/\bpublic\s+(?:string|int|float|bool|array|\?\w+)\s+\$\w+\s*\{\s*(?:get|set)/', '8.4', 'property hook'],
    ['/\bnew\s+[A-Za-z_\\\\]+\([^)]*\)\s*(?:->|::)/', '8.4', 'new without parentheses chain / (check by hand)'],
];

$problems = [];
$it = static function (string $dir) {
    if (!is_dir($dir)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php' && !str_contains($file->getPathname(), DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
            yield $file->getPathname();
        }
    }
};

$count = 0;
foreach ($folders as $folder) {
    foreach ($it($root . DIRECTORY_SEPARATOR . $folder) as $path) {
        $rel = substr($path, strlen($root) + 1);
        if ($path === __FILE__) {
            continue; // this file names the patterns it looks for
        }
        $count++;
        $code = (string)file_get_contents($path);
        $tokens = token_get_all($code);
        $n = count($tokens);

        for ($i = 0; $i < $n; $i++) {
            $t = $tokens[$i];
            if (!is_array($t)) {
                continue;
            }
            [$id, $text, $line] = $t;

            // function calls: name followed by "("
            if ($id === T_STRING && isset($newFunctions[strtolower($text)])) {
                $prev = $tokens[$i - 1] ?? null;
                $isMember = is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true);
                $j = $i + 1;
                while (isset($tokens[$j]) && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                    $j++;
                }
                if (!$isMember && ($tokens[$j] ?? null) === '(' && !function_exists_guard($code, $text)) {
                    $problems[] = "$rel:$line  {$text}() needs PHP {$newFunctions[strtolower($text)]}";
                }
            }

            // new classes / attributes
            if (in_array($id, [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING], true)) {
                $name = ltrim($text, '\\');
                if (isset($newClasses[$name]) && !str_contains($code, "class_exists('$name'") && !str_contains($code, "class_exists(\\$name")) {
                    $problems[] = "$rel:$line  $name needs PHP {$newClasses[$name]}";
                }
            }

            // PHP 8.4: implicit nullable parameter  (Type $x = null  without a "?" or "null" in the type)
            if ($id === T_VARIABLE) {
                // look back over the type
                $j = $i - 1;
                while (isset($tokens[$j]) && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                    $j--;
                }
                $typeTokens = [];
                while (isset($tokens[$j]) && (
                    (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE, T_STATIC], true))
                    || $tokens[$j] === '|' || $tokens[$j] === '?' || $tokens[$j] === '&')) {
                    array_unshift($typeTokens, is_array($tokens[$j]) ? strtolower($tokens[$j][1]) : $tokens[$j]);
                    $j--;
                }
                if ($typeTokens) {
                    // next significant tokens: "= null"
                    $k = $i + 1;
                    while (isset($tokens[$k]) && is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE) {
                        $k++;
                    }
                    if (($tokens[$k] ?? null) === '=') {
                        $k++;
                        while (isset($tokens[$k]) && is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE) {
                            $k++;
                        }
                        $isNull = is_array($tokens[$k] ?? null) && strtolower($tokens[$k][1]) === 'null';
                        // it must be inside a parameter list: the token before the type is "(" or ","
                        $b = $j;
                        while (isset($tokens[$b]) && is_array($tokens[$b]) && $tokens[$b][0] === T_WHITESPACE) {
                            $b--;
                        }
                        $beforeType = $tokens[$b] ?? null;
                        $inParams = $beforeType === '(' || $beforeType === ',' ||
                            (is_array($beforeType) && in_array($beforeType[0], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY], true));
                        if ($isNull && $inParams && !in_array('?', $typeTokens, true) && !in_array('null', $typeTokens, true) && !in_array('mixed', $typeTokens, true)) {
                            $problems[] = "$rel:$line  implicit nullable parameter " . $t[1] . ' (deprecated in PHP 8.4; write ?Type)';
                        }
                    }
                }
            }
        }

        foreach ($patterns as [$regex, $version, $label]) {
            if (preg_match_all($regex, $code, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$match, $offset]) {
                    $line = substr_count(substr($code, 0, $offset), "\n") + 1;
                    $problems[] = "$rel:$line  $label (PHP $version)";
                }
            }
        }

        // PHP 8.5 deprecations that are easy to spot
        if (preg_match_all('/`[^`\n]+`/', $code, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$match, $offset]) {
                // backtick shell execution (deprecated in 8.5); only count it outside of comments/strings by a simple test
                $line = substr_count(substr($code, 0, $offset), "\n") + 1;
                $lineText = explode("\n", $code)[$line - 1] ?? '';
                if (!preg_match('/^\s*(\*|\/\/|#)/', $lineText) && !str_contains($lineText, "'") && !str_contains($lineText, '"')) {
                    $problems[] = "$rel:$line  backtick operator (deprecated in PHP 8.5)";
                }
            }
        }
        if (preg_match_all('/\(\s*(?:boolean|integer|double|binary)\s*\)/', $code, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$match, $offset]) {
                $line = substr_count(substr($code, 0, $offset), "\n") + 1;
                $problems[] = "$rel:$line  cast $match (deprecated in PHP 8.5)";
            }
        }
    }
}

/** True when the code checks function_exists() for this function (a guarded fallback is fine). */
function function_exists_guard(string $code, string $name): bool
{
    return str_contains($code, "function_exists('" . strtolower($name) . "')") || str_contains($code, "function_exists('$name')");
}

if ($problems) {
    echo "Found " . count($problems) . " thing(s) to look at in $count files:\n";
    foreach ($problems as $p) {
        echo "  $p\n";
    }
    exit(1);
}

echo "OK: $count PHP files checked, nothing that needs PHP newer than 8.1 and no PHP 8.4/8.5 deprecation patterns found.\n";
exit(0);
