<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Tests\Integration\Console;

use PHPUnit\Framework\TestCase;
use Rgarciar1931\VendorPatches\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

final class EndToEndCommandTest extends TestCase
{
    private const ORIGINAL_CONTENT = "line one\nline two\nline three\n";
    private const PATCHED_CONTENT = "line one\nline TWO\nline three\n";

    private string $projectDir;
    private Application $application;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/vendor-patches-e2e-' . uniqid('', true);
        mkdir($this->projectDir);
        mkdir($this->projectDir . '/patches');

        (new Process(['git', 'init', '-q'], $this->projectDir))->mustRun();

        file_put_contents($this->projectDir . '/example.txt', self::ORIGINAL_CONTENT);

        copy(
            dirname(__DIR__, 2) . '/Fixtures/patches/sample.patch',
            $this->projectDir . '/patches/sample.patch'
        );

        file_put_contents($this->projectDir . '/patches/broken.patch', <<<PATCH
        --- a/missing.txt
        +++ b/missing.txt
        @@ -1 +1 @@
        -old
        +new

        PATCH);

        $this->application = new Application();
        $this->application->setAutoExit(false);
        $this->application->setCatchExceptions(false);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->projectDir);
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function writeManifest(array $manifest): void
    {
        file_put_contents(
            $this->projectDir . '/patches/patches.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    private function tester(string $commandName, array $input): CommandTester
    {
        $command = $this->application->find($commandName);
        $tester = new CommandTester($command);
        $tester->execute(array_merge([
            '--project-root' => $this->projectDir,
            '--manifest' => 'patches/patches.json',
        ], $input), ['interactive' => false]);

        return $tester;
    }

    public function testFullApplyStatusRevertCycleForASinglePatch(): void
    {
        $this->writeManifest(['patches' => [
            [
                'id' => 'sample-fix',
                'name' => 'Sample fix',
                'file' => 'sample.patch',
                'target' => '.',
                'strip' => 1,
            ],
        ]]);

        $status = $this->tester('patch:status', []);
        self::assertSame(Command::SUCCESS, $status->getStatusCode());
        self::assertStringContainsString('not_applied', $status->getDisplay());

        $apply = $this->tester('patch:apply', ['ids' => ['sample-fix'], '--yes' => true]);
        self::assertSame(Command::SUCCESS, $apply->getStatusCode());
        self::assertSame(self::PATCHED_CONTENT, file_get_contents($this->projectDir . '/example.txt'));

        $status = $this->tester('patch:status', []);
        self::assertStringContainsString('applied', $status->getDisplay());
        self::assertStringNotContainsString('not_applied', $status->getDisplay());

        $revert = $this->tester('patch:revert', ['ids' => ['sample-fix'], '--yes' => true]);
        self::assertSame(Command::SUCCESS, $revert->getStatusCode());
        self::assertSame(self::ORIGINAL_CONTENT, file_get_contents($this->projectDir . '/example.txt'));

        $status = $this->tester('patch:status', []);
        self::assertStringContainsString('not_applied', $status->getDisplay());
    }

    public function testApplyAllRollsBackAnEarlierPatchWhenALaterOneFails(): void
    {
        $this->writeManifest(['patches' => [
            [
                'id' => 'sample-fix',
                'name' => 'Sample fix',
                'file' => 'sample.patch',
                'target' => '.',
                'strip' => 1,
                'sortOrder' => 10,
            ],
            [
                'id' => 'broken',
                'name' => 'Broken patch',
                'file' => 'broken.patch',
                'target' => '.',
                'strip' => 1,
                'sortOrder' => 20,
            ],
        ]]);

        $apply = $this->tester('patch:apply', ['--all' => true, '--yes' => true]);

        self::assertSame(Command::FAILURE, $apply->getStatusCode());
        self::assertStringContainsString('rolled_back', $apply->getDisplay());
        self::assertSame(
            self::ORIGINAL_CONTENT,
            file_get_contents($this->projectDir . '/example.txt'),
            'sample-fix must be rolled back since broken failed in the same run.'
        );

        $status = $this->tester('patch:status', []);
        self::assertStringContainsString('not_applied', $status->getDisplay());
    }

    public function testNoCascadeFailsFastOnApplyWhenDependencyIsUnapplied(): void
    {
        $this->writeManifest(['patches' => [
            [
                'id' => 'sample-fix',
                'name' => 'Sample fix',
                'file' => 'sample.patch',
                'target' => '.',
                'strip' => 1,
            ],
            [
                'id' => 'dependent',
                'name' => 'Depends on sample-fix',
                'file' => 'sample.patch',
                'target' => '.',
                'strip' => 1,
                'dependencies' => ['sample-fix'],
            ],
        ]]);

        $apply = $this->tester('patch:apply', ['ids' => ['dependent'], '--no-cascade' => true, '--yes' => true]);

        self::assertSame(Command::FAILURE, $apply->getStatusCode());
        self::assertStringContainsString('dependent', $apply->getDisplay());
        self::assertStringContainsString('sample-fix', $apply->getDisplay());
        self::assertSame(self::ORIGINAL_CONTENT, file_get_contents($this->projectDir . '/example.txt'));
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
