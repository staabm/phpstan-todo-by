<?php

namespace staabm\PHPStanTodoBy\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use staabm\PHPStanTodoBy\DateExpirationResultCacheValueExtension;

/**
 * @internal
 */
final class DateExpirationResultCacheValueExtensionTest extends TestCase
{
    public function testValueOnlyChangesWhenDateIsReached(): void
    {
        $date = '2023-12-14';

        $longBefore = new DateExpirationResultCacheValueExtension('2023-01-01');
        $dayBefore = new DateExpirationResultCacheValueExtension('2023-12-13 23:59:59');
        $reached = new DateExpirationResultCacheValueExtension('2023-12-14 00:00:00');
        $longAfter = new DateExpirationResultCacheValueExtension('2024-12-14');

        static::assertFalse($dayBefore->isExpired($date));
        static::assertTrue($reached->isExpired($date));

        static::assertSame($longBefore->getValue($date), $dayBefore->getValue($date));
        static::assertNotSame($dayBefore->getValue($date), $reached->getValue($date));
        static::assertSame($reached->getValue($date), $longAfter->getValue($date));
    }

    public function testInvalidReferenceTime(): void
    {
        $this->expectException(RuntimeException::class);

        new DateExpirationResultCacheValueExtension('not a date');
    }
}
