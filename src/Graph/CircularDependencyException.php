<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Graph;

use Rgarciar1931\VendorPatches\Exception\VendorPatchesException;

final class CircularDependencyException extends \RuntimeException implements VendorPatchesException
{
    /**
     * @param string[] $cycle Patch ids forming the cycle, in traversal order (first id repeated at the end).
     */
    public static function forCycle(array $cycle): self
    {
        return new self('Circular dependency detected: ' . implode(' -> ', $cycle));
    }
}
