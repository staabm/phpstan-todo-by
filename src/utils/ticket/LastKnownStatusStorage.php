<?php

namespace staabm\PHPStanTodoBy\utils\ticket;

use PHPStan\Cache\Cache;

use function array_key_exists;
use function is_array;

/**
 * Remembers the last known ticket statuses in the PHPStan tmpDir, next to the result cache.
 *
 * PHPStan analyses files in separate worker processes, which don't have access to the results of previous runs.
 * Only the status itself is stored, the ticket is only contained as part of a hash.
 */
final class LastKnownStatusStorage
{
    private const VARIABLE_KEY = 'v1';

    private Cache $cache;
    private string $workingDirectory;

    public function __construct(Cache $cache, string $workingDirectory)
    {
        $this->cache = $cache;
        $this->workingDirectory = $workingDirectory;
    }

    /**
     * @param array<non-empty-string, string|null> $statuses
     */
    public function save(string $source, array $statuses): void
    {
        $known = $this->load($source, array_keys($statuses));

        foreach ($statuses as $ticket => $status) {
            if (array_key_exists($ticket, $known) && $known[$ticket] === $status) {
                continue;
            }

            /** @phpstan-ignore-next-line missing bc promise */
            $this->cache->save($this->getCacheKey($source, $ticket), self::VARIABLE_KEY, ['status' => $status]);
        }
    }

    /**
     * @param list<non-empty-string> $tickets
     *
     * @return array<non-empty-string, string|null> contains only tickets whose status is known
     */
    public function load(string $source, array $tickets): array
    {
        $statuses = [];
        foreach ($tickets as $ticket) {
            /** @phpstan-ignore-next-line missing bc promise */
            $data = $this->cache->load($this->getCacheKey($source, $ticket), self::VARIABLE_KEY);
            if (is_array($data) && array_key_exists('status', $data)) {
                $statuses[$ticket] = $data['status'];
            }
        }

        return $statuses;
    }

    /**
     * @return non-empty-string
     */
    private function getCacheKey(string $source, string $ticket): string
    {
        // the tmpDir might be shared between projects, which use the same ticket keys in different issue trackers
        return 'phpstan-todo-by-' . hash('sha256', $this->workingDirectory . "\0" . $source . "\0" . $ticket);
    }
}
