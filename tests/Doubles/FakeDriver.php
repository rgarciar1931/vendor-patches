<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Tests\Doubles;

use Rgarciar1931\VendorPatches\Git\DriverInterface;
use Rgarciar1931\VendorPatches\Git\GitDriverException;
use Rgarciar1931\VendorPatches\Manifest\Patch;

/**
 * In-memory stand-in for GitPatchDriver: tracks per-patch applied state and
 * lets tests force conflicts or apply/revert failures, without touching git.
 */
final class FakeDriver implements DriverInterface
{
    /** @var array<string, bool> */
    private array $appliedState = [];

    /** @var array<string, true> */
    private array $conflictIds = [];

    /** @var array<string, true> */
    private array $failApplyIds = [];

    /** @var array<string, true> */
    private array $failRevertIds = [];

    /** @var string[] */
    public array $log = [];

    /**
     * @param string[] $initiallyApplied
     */
    public function __construct(array $initiallyApplied = [])
    {
        foreach ($initiallyApplied as $id) {
            $this->appliedState[$id] = true;
        }
    }

    public function markConflict(string $id): void
    {
        $this->conflictIds[$id] = true;
    }

    public function failApply(string $id): void
    {
        $this->failApplyIds[$id] = true;
    }

    public function failRevert(string $id): void
    {
        $this->failRevertIds[$id] = true;
    }

    public function isApplied(string $id): bool
    {
        return $this->appliedState[$id] ?? false;
    }

    public function isRepository(string $directory): bool
    {
        return true;
    }

    public function check(Patch $patch): bool
    {
        if (isset($this->conflictIds[$patch->id])) {
            return false;
        }

        return !($this->appliedState[$patch->id] ?? false);
    }

    public function checkReverse(Patch $patch): bool
    {
        if (isset($this->conflictIds[$patch->id])) {
            return false;
        }

        return $this->appliedState[$patch->id] ?? false;
    }

    public function apply(Patch $patch): void
    {
        if (isset($this->failApplyIds[$patch->id])) {
            throw GitDriverException::fromProcessFailure('apply', $patch->id, 'fake apply', 'forced failure');
        }

        $this->appliedState[$patch->id] = true;
        $this->log[] = 'apply:' . $patch->id;
    }

    public function revert(Patch $patch): void
    {
        if (isset($this->failRevertIds[$patch->id])) {
            throw GitDriverException::fromProcessFailure('revert', $patch->id, 'fake revert', 'forced failure');
        }

        $this->appliedState[$patch->id] = false;
        $this->log[] = 'revert:' . $patch->id;
    }
}
