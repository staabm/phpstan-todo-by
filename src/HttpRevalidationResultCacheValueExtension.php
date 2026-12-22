<?php

namespace staabm\PHPStanTodoBy;

use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use RuntimeException;

use function strtotime;
use function time;

/**
 * Limits how long results based on HTTP responses are re-used from the result cache.
 *
 * The time of the request is used as the key, so the result cache itself remembers when the data was fetched.
 * Checking whether it is outdated therefore doesn't require a HTTP request.
 */
final class HttpRevalidationResultCacheValueExtension implements ResultCacheValueExtension
{
    private int $revalidateAfterSeconds;
    private int $now;

    public function __construct(string $revalidateAfter, ?int $now = null)
    {
        $seconds = strtotime($revalidateAfter, 0);

        if (false === $seconds || $seconds <= 0) {
            throw new RuntimeException('Invalid HTTP revalidation interval "' . $revalidateAfter . '". Expected a positive interval, e.g. "1 day"');
        }

        $this->revalidateAfterSeconds = $seconds;
        $this->now = $now ?? time();
    }

    /**
     * Has to be called by every rule whose errors depend on a HTTP response.
     */
    public function trackRequest(DependencyTracker $dependencyTracker): void
    {
        $dependencyTracker->trackValueDependency(self::class, (string) $this->now);
    }

    public function getValue(string $key): string
    {
        return $this->now - (int) $key >= $this->revalidateAfterSeconds ? 'stale' : 'fresh';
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
