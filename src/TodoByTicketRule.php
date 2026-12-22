<?php

namespace staabm\PHPStanTodoBy;

use PhpParser\Node;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use ReflectionClass;
use RuntimeException;
use staabm\PHPStanTodoBy\utils\ExpiredCommentErrorBuilder;
use staabm\PHPStanTodoBy\utils\ticket\TicketRuleConfiguration;

use function array_key_exists;
use function in_array;
use function strlen;

/**
 * @implements Rule<CollectedDataNode>
 */
final class TodoByTicketRule implements Rule
{
    public const ERROR_IDENTIFIER = 'ticket';

    private TicketRuleConfiguration $configuration;
    private ExpiredCommentErrorBuilder $errorBuilder;
    private HttpRevalidationResultCacheValueExtension $httpRevalidation;
    private bool $requireUsername;

    public function __construct(
        TicketRuleConfiguration $configuration,
        ExpiredCommentErrorBuilder $errorBuilder,
        HttpRevalidationResultCacheValueExtension $httpRevalidation,
        bool $requireUsername = false
    ) {
        $this->configuration = $configuration;
        $this->errorBuilder = $errorBuilder;
        $this->httpRevalidation = $httpRevalidation;
        $this->requireUsername = $requireUsername;
    }

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @param Scope&DependencyTracker $scope
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $collectorData = $node->get(TodoByTicketCollector::class);

        $ticketKeys = [];
        foreach ($collectorData as $collected) {
            foreach ($collected as $tickets) {
                foreach ($tickets as [,,$ticketKey]) {
                    if ([] !== $this->configuration->getKeyPrefixes() && !$this->hasPrefix($ticketKey)) {
                        continue;
                    }
                    if ('' === $ticketKey) {
                        continue;
                    }
                    // de-duplicate keys
                    $ticketKeys[$ticketKey] = true;
                }
            }
        }

        if ([] === $ticketKeys) {
            return [];
        }

        $fetcher = $this->configuration->getFetcher();
        $keyToTicketStatus = $this->httpRevalidation->fetchStatuses(
            $scope,
            // $fetcher::class requires PHP 8+
            (new ReflectionClass($fetcher))->getName(), /** @phpstan-ignore phpstanApi.runtimeReflection */
            array_keys($ticketKeys),
            static fn (array $tickets): array => $fetcher->fetchTicketStatus($tickets)
        );

        $errors = [];
        foreach ($collectorData as $file => $collected) {
            foreach ($collected as $tickets) {
                foreach ($tickets as [$comment, $startLine, $ticketKey, $todoText, $username, $wholeMatchStartOffset, $line]) {
                    if ([] !== $this->configuration->getKeyPrefixes() && !$this->hasPrefix($ticketKey)) {
                        continue;
                    }

                    if (!array_key_exists($ticketKey, $keyToTicketStatus)) {
                        throw new RuntimeException("Missing ticket-status for key $ticketKey");
                    }
                    $ticketStatus = $keyToTicketStatus[$ticketKey];

                    if (null === $ticketStatus) {
                        $errors[] = $this->errorBuilder->buildFileError(
                            $comment,
                            $startLine,
                            "Ticket $ticketKey doesn't exist or provided credentials do not allow for viewing it.",
                            self::ERROR_IDENTIFIER,
                            null,
                            $wholeMatchStartOffset,
                            $file,
                            $line,
                            $username
                        );

                        continue;
                    }

                    if (!in_array($ticketStatus, $this->configuration->getResolvedStatuses(), true)) {
                        // not yet resolved, but still require attribution when configured
                        if ($this->requireUsername && '' === $username) {
                            $errors[] = $this->errorBuilder->buildMissingUsernameError(
                                $comment,
                                $startLine,
                                $wholeMatchStartOffset,
                                $file,
                                $line
                            );
                        }

                        continue;
                    }

                    if ('' !== $todoText) {
                        $errorMessage = "Should have been resolved in {$ticketKey}: ". rtrim($todoText, '.') .'.';
                    } else {
                        $errorMessage = "Comment should have been resolved in {$ticketKey}.";
                    }

                    $errors[] = $this->errorBuilder->buildFileError(
                        $comment,
                        $startLine,
                        $errorMessage,
                        self::ERROR_IDENTIFIER,
                        "See {$this->configuration->getFetcher()->resolveTicketUrl($ticketKey)}",
                        $wholeMatchStartOffset,
                        $file,
                        $line,
                        $username
                    );
                }
            }
        }

        return $errors;
    }

    private function hasPrefix(string $ticketKey): bool
    {
        foreach ($this->configuration->getKeyPrefixes() as $prefix) {
            if (substr($ticketKey, 0, strlen($prefix)) === $prefix) {
                return true;
            }
        }

        return false;
    }
}
