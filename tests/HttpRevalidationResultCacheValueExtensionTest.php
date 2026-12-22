<?php

namespace staabm\PHPStanTodoBy\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use staabm\PHPStanTodoBy\HttpRevalidationResultCacheValueExtension;

/**
 * @internal
 */
final class HttpRevalidationResultCacheValueExtensionTest extends TestCase
{
    /**
     * @dataProvider provideIntervals
     */
    public function testValueOnlyChangesAfterInterval(string $revalidateAfter, int $seconds): void
    {
        $fetchedAt = 1_700_000_000;
        $key = (string) $fetchedAt;

        $whenFetched = new HttpRevalidationResultCacheValueExtension($revalidateAfter, $fetchedAt);
        $justBefore = new HttpRevalidationResultCacheValueExtension($revalidateAfter, $fetchedAt + $seconds - 1);
        $reached = new HttpRevalidationResultCacheValueExtension($revalidateAfter, $fetchedAt + $seconds);

        static::assertSame($whenFetched->getValue($key), $justBefore->getValue($key));
        static::assertNotSame($whenFetched->getValue($key), $reached->getValue($key));
    }

    /**
     * @return iterable<array{string, int}>
     */
    public static function provideIntervals(): iterable
    {
        yield ['1 day', 86400];
        yield ['12 hours', 43200];
        yield ['1 week', 604800];
    }

    /**
     * @dataProvider provideInvalidIntervals
     */
    public function testInvalidInterval(string $revalidateAfter): void
    {
        $this->expectException(RuntimeException::class);

        new HttpRevalidationResultCacheValueExtension($revalidateAfter);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideInvalidIntervals(): iterable
    {
        yield ['not an interval'];
        yield ['0 seconds'];
        yield ['-1 day'];
    }
}
