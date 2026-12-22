<?php

namespace staabm\PHPStanTodoBy\Tests;

use PHPUnit\Framework\TestCase;
use staabm\PHPStanTodoBy\ReferenceVersionResultCacheValueExtension;
use staabm\PHPStanTodoBy\utils\LatestTagNotFoundException;
use staabm\PHPStanTodoBy\utils\ReferenceVersionFinder;
use staabm\PHPStanTodoBy\utils\TagFetcher;

use function dirname;

/**
 * @internal
 */
final class ReferenceVersionResultCacheValueExtensionTest extends TestCase
{
    public function testValueChangesWithReferenceVersion(): void
    {
        static::assertSame('2.0.0.0', $this->getValue(new StaticTagFetcher('1.0.0')));
        // a new tag which doesn't affect the reference version
        static::assertSame('2.0.0.0', $this->getValue(new StaticTagFetcher('1.1.0')));
        static::assertSame('3.0.0.0', $this->getValue(new StaticTagFetcher('2.0.0')));
    }

    public function testErrorsAreValues(): void
    {
        $values = [
            $this->getValue(new AlwaysThrowingTagFetcher(new LatestTagNotFoundException('Latest tag not found'))),
            $this->getValue(new StaticTagFetcher('testing')),
            $this->getValue(new StaticTagFetcher('1.0.0')),
        ];

        static::assertSame($values, array_unique($values));
    }

    public function testDeletedDirectory(): void
    {
        $extension = $this->createExtension(false, new StaticTagFetcher('1.0.0'), __DIR__);

        static::assertSame('2.0.0.0', $extension->getValue(__DIR__));
        static::assertSame('missing directory', $extension->getValue(__DIR__ . '/does-not-exist'));
    }

    public function testKey(): void
    {
        $singleRepo = $this->createExtension(true, new StaticTagFetcher('1.0.0'), __DIR__);
        static::assertSame($singleRepo->getKey('/a/a.php'), $singleRepo->getKey('/b/b.php'));

        $multiRepo = $this->createExtension(false, new StaticTagFetcher('1.0.0'), __DIR__);
        static::assertSame($multiRepo->getKey('/a/a.php'), $multiRepo->getKey('/a/b.php'));
        static::assertNotSame($multiRepo->getKey('/a/a.php'), $multiRepo->getKey('/b/b.php'));
    }

    public function testStoredKeySurvivesMovedCheckout(): void
    {
        $before = $this->createExtension(false, new StaticTagFetcher('1.0.0'), '/old');
        $after = $this->createExtension(false, new StaticTagFetcher('1.0.0'), '/new');

        $directory = DIRECTORY_SEPARATOR . 'src';
        static::assertSame('/new' . $directory, $after->keyFromResultCache($before->keyToResultCache('/old' . $directory)));
        static::assertSame('/new', $after->keyFromResultCache($before->keyToResultCache('/old')));
        // outside of the working directory
        static::assertSame('/older', $after->keyFromResultCache($before->keyToResultCache('/older')));

        $global = $this->createExtension(true, new StaticTagFetcher('1.0.0'), '/old');
        $key = $global->getKey('/old/src/a.php');
        static::assertSame($key, $global->keyFromResultCache($global->keyToResultCache($key)));
    }

    private function getValue(TagFetcher $tagFetcher): string
    {
        $extension = $this->createExtension(true, $tagFetcher, dirname(__DIR__));

        return $extension->getValue($extension->getKey(__FILE__));
    }

    private function createExtension(bool $singleGitRepo, TagFetcher $tagFetcher, string $workingDirectory): ReferenceVersionResultCacheValueExtension
    {
        return new ReferenceVersionResultCacheValueExtension(
            $singleGitRepo,
            new ReferenceVersionFinder('nextMajor', $tagFetcher),
            $workingDirectory
        );
    }
}
