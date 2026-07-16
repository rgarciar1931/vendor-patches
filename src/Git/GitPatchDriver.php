<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Git;

use Rgarciar1931\VendorPatches\Manifest\Patch;
use Symfony\Component\Process\Process;

/**
 * Applies/reverts/checks patches via `git apply`. Status is never persisted:
 * every check re-runs `git apply --check` (and its --reverse counterpart)
 * against the working tree, so it is always accurate even if a patch was
 * applied or reverted outside this tool.
 */
final class GitPatchDriver implements DriverInterface
{
    public function isRepository(string $directory): bool
    {
        $process = new Process(['git', 'rev-parse', '--is-inside-work-tree'], $directory);
        $process->run();

        return $process->isSuccessful() && trim($process->getOutput()) === 'true';
    }

    public function check(Patch $patch): bool
    {
        return $this->run($patch, reverse: false, check: true)->isSuccessful();
    }

    public function checkReverse(Patch $patch): bool
    {
        return $this->run($patch, reverse: true, check: true)->isSuccessful();
    }

    public function apply(Patch $patch): void
    {
        $process = $this->run($patch, reverse: false, check: false);

        if (!$process->isSuccessful()) {
            throw GitDriverException::fromProcessFailure(
                'apply',
                $patch->id,
                $process->getCommandLine(),
                $process->getErrorOutput()
            );
        }
    }

    public function revert(Patch $patch): void
    {
        $process = $this->run($patch, reverse: true, check: false);

        if (!$process->isSuccessful()) {
            throw GitDriverException::fromProcessFailure(
                'revert',
                $patch->id,
                $process->getCommandLine(),
                $process->getErrorOutput()
            );
        }
    }

    private function run(Patch $patch, bool $reverse, bool $check): Process
    {
        $args = ['git', 'apply'];

        if ($check) {
            $args[] = '--check';
        }

        if ($reverse) {
            $args[] = '--reverse';
        }

        $args[] = '-p' . $patch->strip;
        $args[] = '--whitespace=nowarn';
        $args[] = $patch->file;

        $process = new Process($args, $patch->target);
        $process->run();

        return $process;
    }
}
