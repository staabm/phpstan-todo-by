<?php

namespace staabm\PHPStanTodoBy;

use PhpParser\Node;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use staabm\PHPStanTodoBy\utils\CommentMatcher;
use staabm\PHPStanTodoBy\utils\ExpiredCommentErrorBuilder;

use function trim;

/**
 * @implements Rule<Node>
 */
final class TodoByDateRule implements Rule
{
    private const ERROR_IDENTIFIER = 'date';

    private const PATTERN = <<<'REGEXP'
        {
            @?(?:TODO|FIXME|XXX) # possible @ prefix
            @?(?P<username>[a-zA-Z0-9_-]*) # optional username
            \s*[:-]?\s* # optional colon or hyphen
            \s+ # keyword/date separator
            (?P<date>\d{4}-\d\d?-\d\d?) # date consisting of YYYY-MM-DD format
            \s*[:-]?\s* # optional colon or hyphen
            (?P<comment>(?:(?!\*+/).)*) # rest of line as comment text, excluding block end
        }ix
        REGEXP;

    private DateExpirationResultCacheValueExtension $dateExpiration;
    private ExpiredCommentErrorBuilder $errorBuilder;
    private bool $requireUsername;

    public function __construct(
        DateExpirationResultCacheValueExtension $dateExpiration,
        ExpiredCommentErrorBuilder $errorBuilder,
        bool $requireUsername = false
    ) {
        $this->dateExpiration = $dateExpiration;
        $this->errorBuilder = $errorBuilder;
        $this->requireUsername = $requireUsername;
    }

    public function getNodeType(): string
    {
        return Node::class;
    }

    /**
     * @param Scope&DependencyTracker $scope
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $it = CommentMatcher::matchComments($node, self::PATTERN);

        $errors = [];
        foreach ($it as $comment => $matches) {
            /** @var array<int, array<array{0: string, 1: int}>> $matches */
            foreach ($matches as $match) {
                $date = $match['date'][0];
                $todoText = trim($match['comment'][0]);
                $username = $match['username'][0];

                sscanf($date, '%4d-%2d-%2d', $year, $month, $day);

                if (!checkdate((int) $month, (int) $day, (int) $year)) {
                    $errors[] = $this->errorBuilder->buildError(
                        $comment->getText(),
                        $comment->getStartLine(),
                        'Invalid date "'. $date .'". Expected format "YYYY-MM-DD".',
                        self::ERROR_IDENTIFIER,
                        null,
                        $match[0][1],
                        $username
                    );

                    continue;
                }

                // re-analyse the file when the date expires, even if the file itself did not change
                $scope->trackValueDependency(DateExpirationResultCacheValueExtension::class, $date);

                if (!$this->dateExpiration->isExpired($date)) {
                    // not yet expired, but still require attribution when configured
                    if ($this->requireUsername && '' === $username) {
                        $errors[] = $this->errorBuilder->buildMissingUsernameError(
                            $comment->getText(),
                            $comment->getStartLine(),
                            $match[0][1]
                        );
                    }

                    continue;
                }

                // Have always present date at the start of the message.
                // If there is further text, append it.
                if ('' !== $todoText) {
                    $errorMessage = "Expired on {$date}: ". rtrim($todoText, '.') .'.';
                } else {
                    $errorMessage = "Comment expired on {$date}.";
                }

                $errors[] = $this->errorBuilder->buildError(
                    $comment->getText(),
                    $comment->getStartLine(),
                    $errorMessage,
                    self::ERROR_IDENTIFIER,
                    null,
                    $match[0][1],
                    $username
                );
            }
        }

        return $errors;
    }
}
