<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Graph;

use Rgarciar1931\VendorPatches\Exception\VendorPatchesException;

final class MissingDependencyException extends \RuntimeException implements VendorPatchesException
{
    public static function forPatch(string $patchId, string $missingDependencyId): self
    {
        return new self(sprintf(
            'Patch "%s" depends on unknown patch "%s".',
            $patchId,
            $missingDependencyId
        ));
    }
}
