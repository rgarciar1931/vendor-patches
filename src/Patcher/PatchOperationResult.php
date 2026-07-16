<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Patcher;

final class PatchOperationResult
{
    public function __construct(
        public readonly string $patchId,
        public readonly PatchOperationOutcome $outcome,
        public readonly ?string $message = null,
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->outcome !== PatchOperationOutcome::Failed;
    }
}
