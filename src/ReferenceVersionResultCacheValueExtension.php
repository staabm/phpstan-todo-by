<?php

namespace staabm\PHPStanTodoBy;

use Composer\Semver\VersionParser;
use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use staabm\PHPStanTodoBy\utils\InvalidTagException;
use staabm\PHPStanTodoBy\utils\LatestTagNotFoundException;
use staabm\PHPStanTodoBy\utils\ReferenceVersionFinder;

use function array_key_exists;
use function dirname;
use function strlen;

/**
 * Resolves the reference version and exposes it to the result cache,
 * so files containing a version are re-analysed as soon as a new git tag leads to a different reference version.
 */
final class ReferenceVersionResultCacheValueExtension implements ResultCacheValueExtension
{
    // same reference shared by all files
    private const GLOBAL_KEY = '__todoby__global__';

    // marks stored paths, which are relative to the working directory
    private const RELATIVE_PREFIX = '%cwd%';

    private bool $singleGitRepo;
    private ReferenceVersionFinder $referenceVersionFinder;
    private string $workingDirectory;

    /**
     * @var array<string, string>
     */
    private array $referenceVersions = [];

    public function __construct(bool $singleGitRepo, ReferenceVersionFinder $referenceVersionFinder, string $workingDirectory)
    {
        $this->singleGitRepo = $singleGitRepo;
        $this->referenceVersionFinder = $referenceVersionFinder;
        $this->workingDirectory = $workingDirectory;
    }

    public function getKey(string $file): string
    {
        // without a single repo, the reference is only shared between files in the same directory.
        // slower but adds support for analyzing codebases with several git clones
        return $this->singleGitRepo ? self::GLOBAL_KEY : dirname($file);
    }

    /**
     * @throws LatestTagNotFoundException
     * @throws InvalidTagException
     */
    public function getReferenceVersion(string $key): string
    {
        if (!array_key_exists($key, $this->referenceVersions)) {
            $versionParser = new VersionParser();
            // lazy get the version, as it might incur subprocess creation
            $this->referenceVersions[$key] = $versionParser->normalize(
                $this->referenceVersionFinder->find(self::GLOBAL_KEY === $key ? null : $key)
            );
        }

        return $this->referenceVersions[$key];
    }

    public function getValue(string $key): string
    {
        // the directory might have been deleted since the last run
        if (self::GLOBAL_KEY !== $key && !is_dir($key)) {
            return 'missing directory';
        }

        try {
            return $this->getReferenceVersion($key);
        } catch (LatestTagNotFoundException|InvalidTagException $e) {
            // reported as an error by the rule, which has to vanish as soon as there is a valid tag
            return 'error: ' . $e->getMessage();
        }
    }

    public function keyToResultCache(string $key): string
    {
        // store relative paths, so the result cache survives a moved checkout
        if ($key === $this->workingDirectory || str_starts_with($key, $this->workingDirectory . DIRECTORY_SEPARATOR)) {
            return self::RELATIVE_PREFIX . substr($key, strlen($this->workingDirectory));
        }

        return $key;
    }

    public function keyFromResultCache(string $storedKey): string
    {
        if (str_starts_with($storedKey, self::RELATIVE_PREFIX)) {
            return $this->workingDirectory . substr($storedKey, strlen(self::RELATIVE_PREFIX));
        }

        return $storedKey;
    }
}
