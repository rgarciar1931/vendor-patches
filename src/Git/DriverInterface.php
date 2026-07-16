<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Git;

use Rgarciar1931\VendorPatches\Manifest\Patch;

/**
 * Abstracts the mechanism used to check/apply/revert a single patch, so the
 * patcher classes can be unit-tested with a fake and so a non-git fallback
 * (e.g. the plain `patch` CLI) could be added later without touching them.
 */
interface DriverInterface
{
    public function isRepository(string $directory): bool;

    /**
     * True when the patch would apply cleanly right now (i.e. it is currently NOT applied).
     */
    public function check(Patch $patch): bool;

    /**
     * True when the patch would revert cleanly right now (i.e. it is currently applied).
     */
    public function checkReverse(Patch $patch): bool;

    /**
     * @throws GitDriverException
     */
    public function apply(Patch $patch): void;

    /**
     * @throws GitDriverException
     */
    public function revert(Patch $patch): void;
}
