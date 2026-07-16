<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Patcher;

use Rgarciar1931\VendorPatches\Exception\VendorPatchesException;

final class DependentStillAppliedException extends \RuntimeException implements VendorPatchesException
{
    public static function forPatch(string $patchId, string $dependentId): self
    {
        return new self(sprintf(
            'Cannot revert "%s": patch "%s" depends on it and is currently applied. ' .
            'Revert "%s" first, or re-run without --no-cascade to revert it automatically.',
            $patchId,
            $dependentId,
            $dependentId
        ));
    }
}
