<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Git;

use Rgarciar1931\VendorPatches\Exception\VendorPatchesException;

final class GitDriverException extends \RuntimeException implements VendorPatchesException
{
    public static function fromProcessFailure(string $operation, string $patchId, string $commandLine, string $errorOutput): self
    {
        return new self(sprintf(
            "git %s failed for patch \"%s\".\nCommand: %s\n%s",
            $operation,
            $patchId,
            $commandLine,
            trim($errorOutput)
        ));
    }
}
