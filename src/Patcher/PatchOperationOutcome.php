<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Patcher;

enum PatchOperationOutcome: string
{
    case Applied = 'applied';
    case AlreadyApplied = 'already_applied';
    case RolledBack = 'rolled_back';
    case Reverted = 'reverted';
    case AlreadyReverted = 'already_reverted';
    case Skipped = 'skipped';
    case Failed = 'failed';
}
