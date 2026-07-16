<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Manifest;

use Rgarciar1931\VendorPatches\Exception\VendorPatchesException;

final class PatchNotFoundException extends \RuntimeException implements VendorPatchesException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('No patch with id "%s" is declared in the manifest.', $id));
    }
}
