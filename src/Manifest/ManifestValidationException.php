<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Manifest;

use Rgarciar1931\VendorPatches\Exception\VendorPatchesException;

final class ManifestValidationException extends \RuntimeException implements VendorPatchesException
{
    /**
     * @param string[] $errors
     */
    public static function withErrors(string $manifestPath, array $errors): self
    {
        $formatted = implode("\n", array_map(static fn (string $e): string => " - {$e}", $errors));

        return new self(sprintf(
            "Invalid patch manifest \"%s\":\n%s",
            $manifestPath,
            $formatted
        ));
    }
}
