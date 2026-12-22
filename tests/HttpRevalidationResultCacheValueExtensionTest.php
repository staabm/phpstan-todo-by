<?php

namespace staabm\PHPStanTodoBy\Tests;

use PHPStan\Analyser\DependencyTracker;
use PHPStan\Cache\Cache;
use PHPStan\Testing\PHPStanTestCase;
use RuntimeException;
use staabm\PHPStanTodoBy\HttpRevalidationResultCacheValueExtension;
use staabm\PHPStanTodoBy\utils\ticket\LastKnownStatusStorage;
use staabm\PHPStanTodoBy\utils\ticket\TicketStatusUnavailableException;

/**
 * @internal
 */
final class HttpRevalidationResultCacheValueExtensionTest extends PHPStanTestCase
{
    /**
     * @dataProvider provideIntervals
     */
    public function testValueOnlyChangesAfterInterval(string $revalidateAfter, int $seconds): void
    {
        $fetchedAt = 1_700_000_000;
        $key = (string) $fetchedAt;

        $whenFetched = new HttpRevalidationResultCacheValueExtension($revalidateAfter, $this->createStorage(), $fetchedAt);
        $justBefore = new HttpRevalidationResultCacheValueExtension($revalidateAfter, $this->createStorage(), $fetchedAt + $seconds - 1);
        $reached = new HttpRevalidationResultCacheValueExtension($revalidateAfter, $this->createStorage(), $fetchedAt + $seconds);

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

        new HttpRevalidationResultCacheValueExtension($revalidateAfter, $this->createStorage());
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

    public function testLastKnownStatusIsUsedWhenRequestFails(): void
    {
        $storage = $this->createStorage();
        $now = 1_700_000_000;

        $keys = [];
        $tracker = $this->createMock(DependencyTracker::class);
        $tracker->method('trackValueDependency')->willReturnCallback(static function (string $class, string $key) use (&$keys): void {
            $keys[] = $key;
        });

        $online = new HttpRevalidationResultCacheValueExtension('1 day', $storage, $now);
        $statuses = ['FOO-1' => 'Open', 'FOO-2' => null];
        static::assertSame($statuses, $online->fetchStatuses($tracker, 'jira', ['FOO-1', 'FOO-2'], static fn (): array => $statuses));

        $requests = 0;
        $failing = static function () use (&$requests): array {
            ++$requests;
            throw new TicketStatusUnavailableException('offline');
        };
        $offline = new HttpRevalidationResultCacheValueExtension('1 day', $storage, $now + 100);
        static::assertSame($statuses, $offline->fetchStatuses($tracker, 'jira', ['FOO-1', 'FOO-2'], $failing));
        static::assertSame(['FOO-1' => 'Open'], $offline->fetchStatuses($tracker, 'jira', ['FOO-1'], $failing));
        static::assertSame(1, $requests, 'an unreachable system must only be requested once per process');

        // successful requests are re-used for the whole interval, failed ones are retried on the next run
        $nextRun = new HttpRevalidationResultCacheValueExtension('1 day', $storage, $now + 101);
        static::assertCount(3, $keys);
        static::assertSame('fresh', $nextRun->getValue($keys[0]));
        static::assertSame('fresh', $offline->getValue($keys[1]));
        static::assertSame('stale', $nextRun->getValue($keys[1]));
    }

    public function testFailureIsReportedWithoutLastKnownStatus(): void
    {
        $storage = $this->createStorage();
        $storage->save('jira', ['FOO-1' => 'Open']);
        $extension = new HttpRevalidationResultCacheValueExtension('1 day', $storage);

        $this->expectException(TicketStatusUnavailableException::class);

        $extension->fetchStatuses(
            $this->createMock(DependencyTracker::class),
            'jira',
            ['FOO-1', 'FOO-2'],
            static function (): array {
                throw new TicketStatusUnavailableException('offline');
            }
        );
    }

    public function testOtherErrorsAreNotHidden(): void
    {
        $storage = $this->createStorage();
        $storage->save('jira', ['FOO-1' => 'Open']);
        $extension = new HttpRevalidationResultCacheValueExtension('1 day', $storage);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('invalid credentials');

        $extension->fetchStatuses(
            $this->createMock(DependencyTracker::class),
            'jira',
            ['FOO-1'],
            static function (): array {
                throw new RuntimeException('invalid credentials');
            }
        );
    }

    private function createStorage(): LastKnownStatusStorage
    {
        // unique directory, to not share statuses between tests
        /** @phpstan-ignore-next-line missing bc promise */
        return new LastKnownStatusStorage(self::getContainer()->getByType(Cache::class), uniqid(__CLASS__, true));
    }
}
