<?php

namespace staabm\PHPStanTodoBy;

use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use RuntimeException;
use staabm\PHPStanTodoBy\utils\ticket\LastKnownStatusStorage;
use staabm\PHPStanTodoBy\utils\ticket\TicketStatusUnavailableException;

use function array_key_exists;
use function count;
use function strlen;
use function strtotime;
use function time;

/**
 * Limits how long results based on HTTP responses are re-used from the result cache.
 *
 * The time of the request is used as the key, so the result cache itself remembers when the data was fetched.
 * Checking whether it is outdated therefore doesn't require a HTTP request.
 *
 * When a request fails temporarily, the last known statuses are used instead, and requested again on the next run.
 */
final class HttpRevalidationResultCacheValueExtension implements ResultCacheValueExtension
{
    private const RETRY_SUFFIX = '-retry';

    private int $revalidateAfterSeconds;
    private LastKnownStatusStorage $lastKnownStatuses;
    private int $now;

    /** @var array<string, TicketStatusUnavailableException> */
    private array $unavailableSources = [];

    public function __construct(string $revalidateAfter, LastKnownStatusStorage $lastKnownStatuses, ?int $now = null)
    {
        $seconds = strtotime($revalidateAfter, 0);

        if (false === $seconds || $seconds <= 0) {
            throw new RuntimeException('Invalid HTTP revalidation interval "' . $revalidateAfter . '". Expected a positive interval, e.g. "1 day"');
        }

        $this->revalidateAfterSeconds = $seconds;
        $this->lastKnownStatuses = $lastKnownStatuses;
        $this->now = $now ?? time();
    }

    /**
     * Has to be used by every rule whose errors depend on a HTTP response.
     *
     * @param string $source identifies the requested system
     * @param non-empty-list<non-empty-string> $tickets
     * @param callable(non-empty-list<non-empty-string>): array<non-empty-string, string|null> $request
     *
     * @throws TicketStatusUnavailableException when the request failed, and there is no last known status
     *
     * @return array<non-empty-string, string|null>
     */
    public function fetchStatuses(DependencyTracker $dependencyTracker, string $source, array $tickets, callable $request): array
    {
        try {
            // don't wait for the timeout of every single request, when the system is not reachable
            if (array_key_exists($source, $this->unavailableSources)) {
                throw $this->unavailableSources[$source];
            }

            $statuses = $request($tickets);
        } catch (TicketStatusUnavailableException $e) {
            $statuses = $this->lastKnownStatuses->load($source, $tickets);
            if (count($statuses) !== count($tickets)) {
                throw $e;
            }

            if (0 === $e->getCode()) {
                $this->unavailableSources[$source] = $e;
            }
            $dependencyTracker->trackValueDependency(self::class, $this->now . self::RETRY_SUFFIX);

            return $statuses;
        }

        $this->lastKnownStatuses->save($source, $statuses);
        $dependencyTracker->trackValueDependency(self::class, (string) $this->now);

        return $statuses;
    }

    public function getValue(string $key): string
    {
        $age = $this->now - (int) $key;
        $isRetry = self::RETRY_SUFFIX === substr($key, -strlen(self::RETRY_SUFFIX));

        // the value has to be "fresh" in the run which tracked it, otherwise later runs would not notice a change
        return $age >= ($isRetry ? 1 : $this->revalidateAfterSeconds) ? 'stale' : 'fresh';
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
