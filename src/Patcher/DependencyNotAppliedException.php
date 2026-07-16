<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Patcher;

use Rgarciar1931\VendorPatches\Exception\VendorPatchesException;

final class DependencyNotAppliedException extends \RuntimeException implements VendorPatchesException
{
    public static function forPatch(string $patchId, string $dependencyId): self
    {
        return new self(sprintf(
            'Cannot apply "%s": dependency "%s" is not applied. ' .
            'Re-run without --no-cascade to apply it automatically, or apply "%s" first.',
            $patchId,
            $dependencyId,
            $dependencyId
        ));
    }
}
