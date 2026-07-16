<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Tests\Integration\Git;

use PHPUnit\Framework\TestCase;
use Rgarciar1931\VendorPatches\Git\GitDriverException;
use Rgarciar1931\VendorPatches\Git\GitPatchDriver;
use Rgarciar1931\VendorPatches\Tests\Doubles\PatchFactory;

final class GitPatchDriverTest extends TestCase
{
    private const ORIGINAL_CONTENT = "line one\nline two\nline three\n";
    private const PATCHED_CONTENT = "line one\nline TWO\nline three\n";

    private string $repoDir;

    protected function setUp(): void
    {
        $this->repoDir = sys_get_temp_dir() . '/vendor-patches-git-' . uniqid('', true);
        mkdir($this->repoDir);

        $process = new \Symfony\Component\Process\Process(['git', 'init', '-q'], $this->repoDir);
        $process->mustRun();

        file_put_contents($this->repoDir . '/example.txt', self::ORIGINAL_CONTENT);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->repoDir);
    }

    private function samplePatchFile(): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/patches/sample.patch';
    }

    public function testIsRepositoryDetectsAGitWorkingTree(): void
    {
        $driver = new GitPatchDriver();

        self::assertTrue($driver->isRepository($this->repoDir));
    }

    public function testIsRepositoryIsFalseForAPlainDirectory(): void
    {
        $plainDir = sys_get_temp_dir() . '/vendor-patches-plain-' . uniqid('', true);
        mkdir($plainDir);

        try {
            $driver = new GitPatchDriver();
            self::assertFalse($driver->isRepository($plainDir));
        } finally {
            rmdir($plainDir);
        }
    }

    public function testCheckReverseApplyAndRevertRoundTripPreservesOriginalBytes(): void
    {
        $driver = new GitPatchDriver();
        $patch = PatchFactory::make('sample-fix');
        $patch = $this->withTargetAndFile($patch, $this->repoDir, $this->samplePatchFile());

        self::assertTrue($driver->check($patch), 'Patch should apply cleanly before being applied.');
        self::assertFalse($driver->checkReverse($patch), 'Patch should not be revertible before being applied.');

        $driver->apply($patch);

        self::assertSame(self::PATCHED_CONTENT, file_get_contents($this->repoDir . '/example.txt'));
        self::assertFalse($driver->check($patch), 'Patch should no longer apply cleanly once already applied.');
        self::assertTrue($driver->checkReverse($patch), 'Patch should now be revertible.');

        $driver->revert($patch);

        self::assertSame(self::ORIGINAL_CONTENT, file_get_contents($this->repoDir . '/example.txt'));
        self::assertTrue($driver->check($patch));
        self::assertFalse($driver->checkReverse($patch));
    }

    public function testApplyingAMismatchingPatchThrowsWithStderrDetail(): void
    {
        file_put_contents($this->repoDir . '/example.txt', "totally different content\n");

        $driver = new GitPatchDriver();
        $patch = PatchFactory::make('sample-fix');
        $patch = $this->withTargetAndFile($patch, $this->repoDir, $this->samplePatchFile());

        self::assertFalse($driver->check($patch));

        $this->expectException(GitDriverException::class);
        $this->expectExceptionMessageMatches('/sample-fix/');

        $driver->apply($patch);
    }

    private function withTargetAndFile(\Rgarciar1931\VendorPatches\Manifest\Patch $patch, string $target, string $file): \Rgarciar1931\VendorPatches\Manifest\Patch
    {
        return new \Rgarciar1931\VendorPatches\Manifest\Patch(
            id: $patch->id,
            name: $patch->name,
            description: $patch->description,
            type: $patch->type,
            sortOrder: $patch->sortOrder,
            dependencies: $patch->dependencies,
            file: $file,
            target: $target,
            strip: 1,
        );
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($dir);
    }
}
