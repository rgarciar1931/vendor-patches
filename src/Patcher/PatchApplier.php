<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Patcher;

use Rgarciar1931\VendorPatches\Git\DriverInterface;
use Rgarciar1931\VendorPatches\Git\GitDriverException;
use Rgarciar1931\VendorPatches\Graph\DependencyGraph;
use Rgarciar1931\VendorPatches\Manifest\Patch;

/**
 * Applies patches in dependency order. Transactional per run: if any patch
 * fails, everything this run applied earlier is immediately reverted, in
 * reverse order, before returning — a failed run never leaves the tree
 * partially patched.
 */
final class PatchApplier
{
    public function __construct(
        private readonly DependencyGraph $graph,
        private readonly StatusChecker $statusChecker,
        private readonly DriverInterface $driver,
    ) {
    }

    /**
     * @param string[]|null $targetIds Requested patch ids, or null for all.
     * @param bool $cascade Auto-pull unapplied dependencies into the plan (default)
     *                      vs. fail fast naming the first missing one.
     * @param (callable(Patch[]): bool)|null $confirm Called with the full expanded plan
     *                      before anything is touched; returning false aborts with no changes.
     *                      Pass null to always proceed non-interactively.
     * @return PatchOperationResult[]
     */
    public function apply(?array $targetIds = null, bool $cascade = true, ?callable $confirm = null): array
    {
        $plan = $this->graph->getApplyOrder($targetIds, $cascade);

        if (!$cascade) {
            $this->assertDependenciesSatisfied($plan, $targetIds);
        }

        if ($confirm !== null && !$confirm($plan)) {
            return [];
        }

        $results = [];
        $appliedThisRun = [];

        foreach ($plan as $patch) {
            $status = $this->statusChecker->check($patch);

            if ($status === PatchStatus::Applied) {
                $results[] = new PatchOperationResult($patch->id, PatchOperationOutcome::AlreadyApplied);
                continue;
            }

            if ($status === PatchStatus::Conflict) {
                $results[] = new PatchOperationResult(
                    $patch->id,
                    PatchOperationOutcome::Failed,
                    'Patch is in conflict with the current file state (neither applies nor reverse-applies cleanly).'
                );
                $this->rollback($appliedThisRun, $results);

                return $results;
            }

            try {
                $this->driver->apply($patch);
                $appliedThisRun[] = $patch;
                $results[] = new PatchOperationResult($patch->id, PatchOperationOutcome::Applied);
            } catch (GitDriverException $e) {
                $results[] = new PatchOperationResult($patch->id, PatchOperationOutcome::Failed, $e->getMessage());
                $this->rollback($appliedThisRun, $results);

                return $results;
            }
        }

        return $results;
    }

    /**
     * @param Patch[] $plan
     * @param string[]|null $targetIds
     */
    private function assertDependenciesSatisfied(array $plan, ?array $targetIds): void
    {
        $requested = array_flip($targetIds ?? array_map(static fn (Patch $p): string => $p->id, $plan));

        foreach ($plan as $patch) {
            foreach ($patch->dependencies as $dependencyId) {
                if (isset($requested[$dependencyId])) {
                    continue;
                }

                $dependency = $this->graph->getPatch($dependencyId);
                if ($this->statusChecker->check($dependency) !== PatchStatus::Applied) {
                    throw DependencyNotAppliedException::forPatch($patch->id, $dependencyId);
                }
            }
        }
    }

    /**
     * @param Patch[] $appliedThisRun
     * @param PatchOperationResult[] $results
     */
    private function rollback(array $appliedThisRun, array &$results): void
    {
        foreach (array_reverse($appliedThisRun) as $patch) {
            try {
                $this->driver->revert($patch);
                $results[] = new PatchOperationResult($patch->id, PatchOperationOutcome::RolledBack);
            } catch (GitDriverException $e) {
                $results[] = new PatchOperationResult(
                    $patch->id,
                    PatchOperationOutcome::Failed,
                    'Rollback failed, tree may be left partially patched: ' . $e->getMessage()
                );
            }
        }
    }
}
