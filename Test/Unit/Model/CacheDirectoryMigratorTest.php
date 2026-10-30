<?php

declare(strict_types=1);

namespace RunAsRoot\ImageCacheMigration\Test\Unit\Model;

use RunAsRoot\ImageCacheMigration\Model\CacheDirectoryMigrator;
use PHPUnit\Framework\TestCase;

final class CacheDirectoryMigratorTest extends TestCase
{
    private const HASH_MAP = ['oldhash' => 'newhash'];

    private string $cacheDirectory;
    private CacheDirectoryMigrator $sut;

    protected function setUp(): void
    {
        $this->cacheDirectory = sys_get_temp_dir() . '/image-cache-' . uniqid('', true);
        mkdir($this->cacheDirectory . '/oldhash/a/b', 0775, true);
        file_put_contents($this->cacheDirectory . '/oldhash/a/b/image.jpg', 'old image');
        mkdir($this->cacheDirectory . '/unknown');
        $this->sut = new CacheDirectoryMigrator();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->cacheDirectory));
    }

    public function testDirectoryIsRenamedAndOldNameBecomesRelativeSymlink(): void
    {
        $result = $this->sut->migrate($this->cacheDirectory, self::HASH_MAP, false);

        $this->assertDirectoryExists($this->cacheDirectory . '/newhash');
        $this->assertFalse(is_link($this->cacheDirectory . '/newhash'));
        $this->assertTrue(is_link($this->cacheDirectory . '/oldhash'));
        $this->assertSame('newhash', readlink($this->cacheDirectory . '/oldhash'));
        $this->assertSame('old image', file_get_contents($this->cacheDirectory . '/oldhash/a/b/image.jpg'));
        $this->assertSame('old image', file_get_contents($this->cacheDirectory . '/newhash/a/b/image.jpg'));
        $this->assertSame(1, $result['renamed']);
        $this->assertSame(0, $result['failed']);
        $this->assertSame(['unknown'], $result['unmapped']);
    }

    public function testSecondRunChangesNothing(): void
    {
        $this->sut->migrate($this->cacheDirectory, self::HASH_MAP, false);

        $result = $this->sut->migrate($this->cacheDirectory, self::HASH_MAP, false);

        $this->assertSame(0, $result['renamed']);
        $this->assertSame(1, $result['alreadyLinked']);
        $this->assertSame(0, $result['failed']);
        $this->assertSame('old image', file_get_contents($this->cacheDirectory . '/newhash/a/b/image.jpg'));
    }

    public function testExistingNewDirectoryIsDeletedAndReplacedWithTheOldOne(): void
    {
        mkdir($this->cacheDirectory . '/newhash/a/b', 0775, true);
        file_put_contents($this->cacheDirectory . '/newhash/a/b/image.jpg', 'regenerated');
        file_put_contents($this->cacheDirectory . '/newhash/a/b/only-new.jpg', 'only new');

        $result = $this->sut->migrate($this->cacheDirectory, self::HASH_MAP, false);

        $this->assertFalse(is_link($this->cacheDirectory . '/newhash'));
        $this->assertTrue(is_link($this->cacheDirectory . '/oldhash'));
        $this->assertSame('old image', file_get_contents($this->cacheDirectory . '/newhash/a/b/image.jpg'));
        $this->assertFileDoesNotExist($this->cacheDirectory . '/newhash/a/b/only-new.jpg');
        $this->assertSame(1, $result['replaced']);
        $this->assertSame(0, $result['renamed']);
        $this->assertSame(0, $result['failed']);
    }

    public function testSymlinksInTheExistingNewDirectoryAreRemovedWithoutFollowingThem(): void
    {
        mkdir($this->cacheDirectory . '/outside');
        file_put_contents($this->cacheDirectory . '/outside/keep.jpg', 'keep');
        mkdir($this->cacheDirectory . '/newhash');
        symlink($this->cacheDirectory . '/outside', $this->cacheDirectory . '/newhash/link');

        $this->sut->migrate($this->cacheDirectory, self::HASH_MAP, false);

        $this->assertFileExists($this->cacheDirectory . '/outside/keep.jpg');
        $this->assertFileDoesNotExist($this->cacheDirectory . '/newhash/link');
    }

    public function testDryRunDoesNotChangeAnything(): void
    {
        $result = $this->sut->migrate($this->cacheDirectory, self::HASH_MAP, true);

        $this->assertDirectoryDoesNotExist($this->cacheDirectory . '/newhash');
        $this->assertFalse(is_link($this->cacheDirectory . '/oldhash'));
        $this->assertSame(1, $result['renamed']);
    }

    public function testDryRunDoesNotDeleteTheExistingNewDirectory(): void
    {
        mkdir($this->cacheDirectory . '/newhash');
        file_put_contents($this->cacheDirectory . '/newhash/image.jpg', 'regenerated');

        $result = $this->sut->migrate($this->cacheDirectory, self::HASH_MAP, true);

        $this->assertFileExists($this->cacheDirectory . '/newhash/image.jpg');
        $this->assertSame(1, $result['replaced']);
    }

    public function testNewNameOccupiedByFileIsReportedAsFailure(): void
    {
        file_put_contents($this->cacheDirectory . '/newhash', 'not a directory');

        $result = $this->sut->migrate($this->cacheDirectory, self::HASH_MAP, false);

        $this->assertSame(1, $result['failed']);
        $this->assertDirectoryExists($this->cacheDirectory . '/oldhash');
        $this->assertFalse(is_link($this->cacheDirectory . '/oldhash'));
    }
}
