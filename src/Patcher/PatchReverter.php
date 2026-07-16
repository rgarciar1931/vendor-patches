<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Patcher;

use Rgarciar1931\VendorPatches\Git\DriverInterface;
use Rgarciar1931\VendorPatches\Git\GitDriverException;
use Rgarciar1931\VendorPatches\Graph\DependencyGraph;
use Rgarciar1931\VendorPatches\Manifest\Patch;

/**
 * Reverts patches in reverse-dependency order (dependents before what they
 * depend on). Unlike PatchApplier, a failure here is reported per-patch and
 * does not roll anything back — reverting is already the "undo" operation.
 * To avoid leaving a dependent applied on top of a reverted prerequisite,
 * any patch that transitively depends on a failed one is skipped rather
 * than reverted.
 */
final class PatchReverter
{
    public function __construct(
        private readonly DependencyGraph $graph,
        private readonly StatusChecker $statusChecker,
        private readonly DriverInterface $driver,
    ) {
    }

    /**
     * @param string[]|null $targetIds Requested patch ids, or null for all.
     * @param bool $cascade Auto-pull applied dependents into the plan (default)
     *                      vs. fail fast naming the first blocking dependent.
     * @param (callable(Patch[]): bool)|null $confirm Called with the full expanded plan
     *                      before anything is touched; returning false aborts with no changes.
     *                      Pass null to always proceed non-interactively.
     * @return PatchOperationResult[]
     */
    public function revert(?array $targetIds = null, bool $cascade = true, ?callable $confirm = null): array
    {
        $plan = $this->graph->getRevertOrder($targetIds, $cascade);

        if (!$cascade) {
            $this->assertNoAppliedDependents($plan, $targetIds);
        }

        if ($confirm !== null && !$confirm($plan)) {
            return [];
        }

        $results = [];
        /** @var array<string, string> $blockedBy patch id => id of the failed patch that blocks it */
        $blockedBy = [];

        foreach ($plan as $patch) {
            if (isset($blockedBy[$patch->id])) {
                $results[] = new PatchOperationResult(
                    $patch->id,
                    PatchOperationOutcome::Skipped,
                    sprintf('Skipped: blocked by failed dependent "%s".', $blockedBy[$patch->id])
                );
                continue;
            }

            $status = $this->statusChecker->check($patch);

            if ($status === PatchStatus::NotApplied) {
                $results[] = new PatchOperationResult($patch->id, PatchOperationOutcome::AlreadyReverted);
                continue;
            }

            if ($status === PatchStatus::Conflict) {
                $results[] = new PatchOperationResult(
                    $patch->id,
                    PatchOperationOutcome::Failed,
                    'Patch is in conflict with the current file state (neither applies nor reverse-applies cleanly).'
                );
                $this->blockDependencies($patch, $blockedBy);
                continue;
            }

            try {
                $this->driver->revert($patch);
                $results[] = new PatchOperationResult($patch->id, PatchOperationOutcome::Reverted);
            } catch (GitDriverException $e) {
                $results[] = new PatchOperationResult($patch->id, PatchOperationOutcome::Failed, $e->getMessage());
                $this->blockDependencies($patch, $blockedBy);
            }
        }

        return $results;
    }

    /**
     * @param array<string, string> $blockedBy
     */
    private function blockDependencies(Patch $failed, array &$blockedBy): void
    {
        foreach ($this->graph->getTransitiveDependencies($failed->id) as $dependencyId) {
            $blockedBy[$dependencyId] ??= $failed->id;
        }
    }

    /**
     * @param Patch[] $plan
     * @param string[]|null $targetIds
     */
    private function assertNoAppliedDependents(array $plan, ?array $targetIds): void
    {
        $requested = array_flip($targetIds ?? array_map(static fn (Patch $p): string => $p->id, $plan));

        foreach ($plan as $patch) {
            foreach ($this->graph->getDirectDependents($patch->id) as $dependentId) {
                if (isset($requested[$dependentId])) {
                    continue;
                }

                $dependent = $this->graph->getPatch($dependentId);
                if ($this->statusChecker->check($dependent) === PatchStatus::Applied) {
                    throw DependentStillAppliedException::forPatch($patch->id, $dependentId);
                }
            }
        }
    }
}
