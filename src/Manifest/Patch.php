<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Manifest;

/**
 * Immutable description of a single patch, resolved from the manifest.
 */
final class Patch
{
    /**
     * @param string[] $dependencies Ids of patches that must be applied before this one.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $description,
        public readonly string $type,
        public readonly int $sortOrder,
        public readonly array $dependencies,
        public readonly string $file,
        public readonly string $target,
        public readonly int $strip,
    ) {
    }
}
