<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Graph;

use Rgarciar1931\VendorPatches\Manifest\Patch;
use Rgarciar1931\VendorPatches\Manifest\PatchNotFoundException;

/**
 * Builds a dependency DAG from the manifest's patches and exposes deterministic
 * apply/revert orderings. Validates missing dependency ids and cycles eagerly,
 * at construction time, so every ordering query is guaranteed to succeed afterwards.
 */
final class DependencyGraph
{
    /** @var array<string, Patch> */
    private readonly array $patches;

    /** @var array<string, string[]> Patch id => ids it depends on (must apply first). */
    private readonly array $dependencies;

    /** @var array<string, string[]> Patch id => ids that depend on it (reverse edges). */
    private readonly array $dependents;

    /**
     * @param array<string, Patch> $patches Patches indexed by id.
     */
    public function __construct(array $patches)
    {
        $this->patches = $patches;

        $dependencies = [];
        $dependents = [];
        foreach ($patches as $id => $patch) {
            $dependencies[$id] = $patch->dependencies;
            $dependents[$id] ??= [];
        }

        foreach ($dependencies as $id => $deps) {
            foreach ($deps as $dep) {
                if (!isset($patches[$dep])) {
                    throw MissingDependencyException::forPatch($id, $dep);
                }
                $dependents[$dep][] = $id;
            }
        }

        $this->dependencies = $dependencies;
        $this->dependents = $dependents;

        $this->assertAcyclic();
    }

    /**
     * @param string[]|null $targetIds Requested patch ids, or null for the whole manifest.
     * @param bool $expand When true (default), auto-pull in transitive dependencies not
     *                      already in the requested set (cascade). When false, order only
     *                      the requested ids among themselves.
     * @return Patch[]
     */
    public function getApplyOrder(?array $targetIds = null, bool $expand = true): array
    {
        $seeds = $targetIds ?? array_keys($this->patches);
        $this->assertKnownIds($seeds);

        $working = $expand ? $this->closure($seeds, $this->dependencies) : $seeds;

        return $this->kahnSort($working, $this->dependencies);
    }

    /**
     * @param string[]|null $targetIds Requested patch ids, or null for the whole manifest.
     * @param bool $expand When true (default), auto-pull in transitive dependents not
     *                      already in the requested set (cascade). When false, order only
     *                      the requested ids among themselves.
     * @return Patch[]
     */
    public function getRevertOrder(?array $targetIds = null, bool $expand = true): array
    {
        $seeds = $targetIds ?? array_keys($this->patches);
        $this->assertKnownIds($seeds);

        $working = $expand ? $this->closure($seeds, $this->dependents) : $seeds;

        return $this->kahnSort($working, $this->dependents);
    }

    /**
     * @return string[] Ids of patches that depend on the given patch (direct only).
     */
    public function getDirectDependents(string $id): array
    {
        return $this->dependents[$id] ?? [];
    }

    public function getPatch(string $id): Patch
    {
        $this->assertKnownIds([$id]);

        return $this->patches[$id];
    }

    /**
     * @return string[] Ids the given patch depends on, transitively (excluding itself).
     */
    public function getTransitiveDependencies(string $id): array
    {
        $this->assertKnownIds([$id]);

        return array_values(array_diff($this->closure([$id], $this->dependencies), [$id]));
    }

    /**
     * @param string[] $ids
     */
    private function assertKnownIds(array $ids): void
    {
        foreach ($ids as $id) {
            if (!isset($this->patches[$id])) {
                throw PatchNotFoundException::withId($id);
            }
        }
    }

    /**
     * Breadth-first closure of $seeds over the given edge map.
     *
     * @param string[] $seeds
     * @param array<string, string[]> $edges
     * @return string[]
     */
    private function closure(array $seeds, array $edges): array
    {
        $seen = [];
        $queue = $seeds;

        while ($queue !== []) {
            $id = array_shift($queue);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach ($edges[$id] ?? [] as $related) {
                if (!isset($seen[$related])) {
                    $queue[] = $related;
                }
            }
        }

        return array_keys($seen);
    }

    /**
     * Kahn's algorithm: emits nodes once all of their predecessors (within $working)
     * have been emitted, breaking ties by (sortOrder, id) for a deterministic order.
     *
     * @param string[] $working
     * @param array<string, string[]> $predecessorEdges Map of id => ids that must precede it.
     * @return Patch[]
     */
    private function kahnSort(array $working, array $predecessorEdges): array
    {
        $workingSet = array_flip($working);

        $inDegree = [];
        $successors = [];
        foreach ($working as $id) {
            $preds = array_values(array_intersect($predecessorEdges[$id] ?? [], array_keys($workingSet)));
            $inDegree[$id] = count($preds);
            foreach ($preds as $pred) {
                $successors[$pred][] = $id;
            }
        }

        $remaining = $working;
        $result = [];

        while ($remaining !== []) {
            $ready = array_values(array_filter($remaining, fn (string $id): bool => $inDegree[$id] === 0));

            if ($ready === []) {
                // Unreachable: the full manifest graph was proven acyclic at construction time,
                // and any subset of a DAG is itself a DAG.
                throw new \LogicException('Unable to determine a valid order: no ready patch found among ' . implode(', ', $remaining));
            }

            usort(
                $ready,
                fn (string $a, string $b): int => [$this->patches[$a]->sortOrder, $a] <=> [$this->patches[$b]->sortOrder, $b]
            );

            $next = $ready[0];
            $result[] = $next;
            $remaining = array_values(array_diff($remaining, [$next]));

            foreach ($successors[$next] ?? [] as $succ) {
                $inDegree[$succ]--;
            }
        }

        return array_map(fn (string $id): Patch => $this->patches[$id], $result);
    }

    private function assertAcyclic(): void
    {
        $state = [];
        $path = [];

        foreach (array_keys($this->patches) as $id) {
            if (($state[$id] ?? 0) === 0) {
                $this->visitForCycle($id, $state, $path);
            }
        }
    }

    /**
     * @param array<string, int> $state
     * @param string[] $path
     */
    private function visitForCycle(string $id, array &$state, array &$path): void
    {
        $state[$id] = 1;
        $path[] = $id;

        foreach ($this->dependencies[$id] as $dep) {
            $depState = $state[$dep] ?? 0;

            if ($depState === 1) {
                $start = array_search($dep, $path, true);
                $cycle = array_slice($path, (int) $start);
                $cycle[] = $dep;
                throw CircularDependencyException::forCycle($cycle);
            }

            if ($depState === 0) {
                $this->visitForCycle($dep, $state, $path);
            }
        }

        array_pop($path);
        $state[$id] = 2;
    }
}
