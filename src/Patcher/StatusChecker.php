<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Patcher;

use Rgarciar1931\VendorPatches\Git\DriverInterface;
use Rgarciar1931\VendorPatches\Manifest\Patch;

/**
 * Computes patch status live against the working tree, every call — no cached
 * or persisted state, so it self-heals if a patch was applied/reverted
 * outside this tool.
 */
final class StatusChecker
{
    public function __construct(private readonly DriverInterface $driver)
    {
    }

    public function check(Patch $patch): PatchStatus
    {
        $canApply = $this->driver->check($patch);
        $canReverse = $this->driver->checkReverse($patch);

        return match (true) {
            $canApply && !$canReverse => PatchStatus::NotApplied,
            !$canApply && $canReverse => PatchStatus::Applied,
            default => PatchStatus::Conflict,
        };
    }

    /**
     * @param array<string, Patch> $patches
     * @return array<string, PatchStatus>
     */
    public function checkAll(array $patches): array
    {
        $result = [];
        foreach ($patches as $id => $patch) {
            $result[$id] = $this->check($patch);
        }

        return $result;
    }
}
