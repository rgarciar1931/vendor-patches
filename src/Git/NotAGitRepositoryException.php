<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Git;

use Rgarciar1931\VendorPatches\Exception\VendorPatchesException;

final class NotAGitRepositoryException extends \RuntimeException implements VendorPatchesException
{
    public static function forDirectory(string $directory): self
    {
        return new self(sprintf(
            'Cannot apply patches: "%s" is not inside a git repository. ' .
            'vendor-patches applies patches via `git apply`, which requires a git working tree.',
            $directory
        ));
    }
}
