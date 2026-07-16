<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Config;

final class PackageConfig
{
    public function __construct(
        public readonly bool $autoApply,
        public readonly bool $strict,
        public readonly string $manifestPath,
        public readonly string $projectRoot,
    ) {
    }
}
