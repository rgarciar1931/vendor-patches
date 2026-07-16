<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Patcher;

/**
 * Live status of a patch against the current working tree. Never persisted —
 * always freshly computed by StatusChecker via `git apply --check`.
 */
enum PatchStatus: string
{
    case Applied = 'applied';
    case NotApplied = 'not_applied';
    /** Neither `git apply --check` nor `--check --reverse` succeeds. */
    case Conflict = 'conflict';
}
