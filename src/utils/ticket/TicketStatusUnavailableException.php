<?php

namespace staabm\PHPStanTodoBy\utils\ticket;

use RuntimeException;

/**
 * The status could not be determined because of a temporary problem, e.g. a network failure, a rate limit or a server error.
 */
final class TicketStatusUnavailableException extends RuntimeException
{
    public static function isTemporaryFailure(int $responseCode): bool
    {
        // 0: no response at all, e.g. offline, DNS failure or timeout
        return 0 === $responseCode || 429 === $responseCode || $responseCode >= 500;
    }
}
