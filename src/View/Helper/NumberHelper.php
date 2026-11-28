<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper\NumberHelper as CakeNumberHelper;

/**
 * Number helper that keeps the CakePHP 2 style options of format() used by the XLRstats templates
 * (places, before, after, thousands, decimals, escape), so numbers look exactly like they did in XLRstats v3.
 * Calls without legacy options are passed on to the CakePHP implementation.
 */
class NumberHelper extends CakeNumberHelper
{
    /**
     * @inheritDoc
     */
    public function format(string|float|int|null $number, array $options = []): string
    {
        // CakePHP 5.3+ accepts null (and a `default` option); CakePHP 5.2 does not, so null is handled here for both
        if ($number === null) {
            return (string)($options['default'] ?? '');
        }
        if (!array_intersect_key($options, ['thousands' => 1, 'decimals' => 1, 'places' => 1])) {
            return parent::format($number, $options);
        }
        $options += [
            'places' => 2,
            'before' => '',
            'after' => '',
            'thousands' => ',',
            'decimals' => '.',
            'escape' => true,
        ];
        $formatted = number_format((float)$number, (int)$options['places'], (string)$options['decimals'], (string)$options['thousands']);
        $formatted = (string)$options['before'] . $formatted . (string)$options['after'];

        return $options['escape'] ? h($formatted) : $formatted;
    }
}
