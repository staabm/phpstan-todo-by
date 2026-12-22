<?php

namespace staabm\PHPStanTodoBy;

use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use RuntimeException;

use function strtotime;

/**
 * Decides whether a date is expired and exposes that decision to the result cache,
 * so files containing a date are re-analysed as soon as the date expires.
 */
final class DateExpirationResultCacheValueExtension implements ResultCacheValueExtension
{
    private int $now;

    public function __construct(string $referenceTime)
    {
        $time = strtotime($referenceTime);

        if (false === $time) {
            throw new RuntimeException('Unable to parse reference time "' . $referenceTime . '"');
        }

        $this->now = $time;
    }

    /**
     * @param string $date a valid date in YYYY-MM-DD format
     */
    public function isExpired(string $date): bool
    {
        /**
         * strtotime() will parse date-only values with time set to 00:00:00.
         * This is fine, because this will count any expiration matching
         * the current date as expired, except when ran exactly at 00:00:00.
         */
        return strtotime($date) <= $this->now;
    }

    public function getValue(string $key): string
    {
        return $this->isExpired($key) ? 'expired' : 'pending';
    }

    public function keyToResultCache(string $key): string
    {
        return $key;
    }

    public function keyFromResultCache(string $storedKey): string
    {
        return $storedKey;
    }
}
