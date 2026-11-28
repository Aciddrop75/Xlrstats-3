<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\Chronos\ChronosDate;
use Cake\View\Helper\TimeHelper as CakeTimeHelper;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Time helper that keeps the CakePHP 2 behaviour of format(): the format is a PHP date() format string
 * (for example 'F jS, Y h:i A'), not an ICU pattern as in CakePHP 4 and later.
 */
class TimeHelper extends CakeTimeHelper
{
    /**
     * Format a unix timestamp, date string or date object with a PHP date() format.
     *
     * @param \Cake\Chronos\ChronosDate|\DateTimeInterface|string|int|null $date Timestamp, date string or date object
     * @param array|string|int|null $format PHP date() format (string)
     * @param string|false $invalid Value returned for dates that cannot be parsed
     * @param \DateTimeZone|string|null $timezone Time zone name (default: the PHP default time zone)
     * @return string|int|false
     */
    public function format(
        ChronosDate|DateTimeInterface|string|int|null $date,
        array|string|int|null $format = null,
        string|false $invalid = false,
        DateTimeZone|string|null $timezone = null,
    ): string|int|false {
        if ($date === null || $date === '' || !is_string($format)) {
            return parent::format($date, $format, $invalid, $timezone);
        }
        try {
            if ($date instanceof ChronosDate) {
                $dt = new DateTimeImmutable($date->format('Y-m-d H:i:s'));
            } elseif ($date instanceof DateTimeInterface) {
                $dt = DateTimeImmutable::createFromInterface($date);
            } elseif (is_int($date) || ctype_digit((string)$date)) {
                $dt = new DateTimeImmutable('@' . (int)$date);
            } else {
                $dt = new DateTimeImmutable((string)$date);
            }
            $tz = $timezone instanceof DateTimeZone ? $timezone : new DateTimeZone($timezone ?: date_default_timezone_get());

            return $dt->setTimezone($tz)->format($format);
        } catch (\Exception) {
            return $invalid;
        }
    }
}
