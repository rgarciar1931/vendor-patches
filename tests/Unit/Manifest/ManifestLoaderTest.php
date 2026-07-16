<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;
use Rgarciar1931\VendorPatches\Manifest\ManifestLoader;
use Rgarciar1931\VendorPatches\Manifest\ManifestValidationException;

final class ManifestLoaderTest extends TestCase
{
    private string $fixturesDir;
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->fixturesDir = dirname(__DIR__, 2) . '/Fixtures';
        $this->tmpDir = sys_get_temp_dir() . '/vendor-patches-test-' . uniqid('', true);
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tmpDir);
    }

    public function testLoadsAValidManifestApplyingDefaults(): void
    {
        $manifestPath = $this->fixturesDir . '/manifests/valid-manifest.json';

        $patches = (new ManifestLoader())->load($manifestPath, $this->fixturesDir);

        self::assertArrayHasKey('sample-fix', $patches);
        $patch = $patches['sample-fix'];
        self::assertSame('Sample fix', $patch->name);
        self::assertSame('fix', $patch->type);
        self::assertSame(10, $patch->sortOrder);
        self::assertSame([], $patch->dependencies);
        self::assertSame(1, $patch->strip);
        self::assertStringEndsWith('sample.patch', $patch->file);
        self::assertTrue(is_file($patch->file));
    }

    public function testAppliesDefaultsWhenOptionalFieldsAreOmitted(): void
    {
        $this->writeManifest(['patches' => [
            ['id' => 'minimal', 'name' => 'Minimal', 'file' => 'p.patch'],
        ]]);
        $this->writePatchFile('p.patch');

        $patches = (new ManifestLoader())->load($this->tmpDir . '/patches.json', $this->tmpDir);

        $patch = $patches['minimal'];
        self::assertSame('', $patch->description);
        self::assertSame('fix', $patch->type);
        self::assertSame(0, $patch->sortOrder);
        self::assertSame([], $patch->dependencies);
        self::assertSame(1, $patch->strip);
        self::assertSame($this->tmpDir, $patch->target);
    }

    public function testRejectsDuplicateIds(): void
    {
        $this->writeManifest(['patches' => [
            ['id' => 'dup', 'name' => 'One', 'file' => 'p.patch'],
            ['id' => 'dup', 'name' => 'Two', 'file' => 'p.patch'],
        ]]);
        $this->writePatchFile('p.patch');

        $this->expectException(ManifestValidationException::class);
        $this->expectExceptionMessageMatches('/duplicate/i');

        (new ManifestLoader())->load($this->tmpDir . '/patches.json', $this->tmpDir);
    }

    public function testRejectsMissingRequiredFields(): void
    {
        $this->writeManifest(['patches' => [
            ['description' => 'no id, name or file here'],
        ]]);

        $this->expectException(ManifestValidationException::class);

        (new ManifestLoader())->load($this->tmpDir . '/patches.json', $this->tmpDir);
    }

    public function testRejectsAnIdThatDoesNotMatchThePattern(): void
    {
        $this->writeManifest(['patches' => [
            ['id' => 'Not Valid!', 'name' => 'Bad id', 'file' => 'p.patch'],
        ]]);
        $this->writePatchFile('p.patch');

        $this->expectException(ManifestValidationException::class);

        (new ManifestLoader())->load($this->tmpDir . '/patches.json', $this->tmpDir);
    }

    public function testRejectsAReferenceToAPatchFileThatDoesNotExist(): void
    {
        $this->writeManifest(['patches' => [
            ['id' => 'missing-file', 'name' => 'Missing file', 'file' => 'does-not-exist.patch'],
        ]]);

        $this->expectException(ManifestValidationException::class);
        $this->expectExceptionMessageMatches('/does not exist/i');

        (new ManifestLoader())->load($this->tmpDir . '/patches.json', $this->tmpDir);
    }

    public function testAggregatesAllValidationErrorsBeforeThrowing(): void
    {
        $this->writeManifest(['patches' => [
            ['id' => 'ok', 'name' => 'Ok', 'file' => 'missing-a.patch'],
            ['id' => 'Also Bad', 'name' => 'Also bad', 'file' => 'missing-b.patch'],
        ]]);

        try {
            (new ManifestLoader())->load($this->tmpDir . '/patches.json', $this->tmpDir);
            self::fail('Expected ManifestValidationException was not thrown.');
        } catch (ManifestValidationException $e) {
            self::assertStringContainsString('missing-a.patch', $e->getMessage());
            self::assertStringContainsString('Also Bad', $e->getMessage());
        }
    }

    public function testRejectsInvalidJson(): void
    {
        file_put_contents($this->tmpDir . '/patches.json', '{ not json');

        $this->expectException(ManifestValidationException::class);

        (new ManifestLoader())->load($this->tmpDir . '/patches.json', $this->tmpDir);
    }

    public function testLoadingACyclicManifestSucceedsAtTheLoaderLevel(): void
    {
        // ManifestLoader itself doesn't validate the dependency graph — cycle
        // detection is DependencyGraph's responsibility, exercised in DependencyGraphTest.
        $manifestPath = $this->fixturesDir . '/manifests/manifest-with-cycle.json';

        $patches = (new ManifestLoader())->load($manifestPath, $this->fixturesDir);

        self::assertCount(2, $patches);
        self::assertSame(['b'], $patches['a']->dependencies);
        self::assertSame(['a'], $patches['b']->dependencies);
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function writeManifest(array $manifest): void
    {
        file_put_contents($this->tmpDir . '/patches.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    private function writePatchFile(string $name): void
    {
        file_put_contents($this->tmpDir . '/' . $name, "--- a/x\n+++ b/x\n");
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
