<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Tests\Unit\Graph;

use PHPUnit\Framework\TestCase;
use Rgarciar1931\VendorPatches\Graph\CircularDependencyException;
use Rgarciar1931\VendorPatches\Graph\DependencyGraph;
use Rgarciar1931\VendorPatches\Graph\MissingDependencyException;
use Rgarciar1931\VendorPatches\Manifest\ManifestLoader;
use Rgarciar1931\VendorPatches\Manifest\Patch;
use Rgarciar1931\VendorPatches\Manifest\PatchNotFoundException;
use Rgarciar1931\VendorPatches\Tests\Doubles\PatchFactory;

final class DependencyGraphTest extends TestCase
{
    /**
     * @param Patch[] $ids
     * @return string[]
     */
    private function ids(array $ids): array
    {
        return array_map(static fn (Patch $p): string => $p->id, $ids);
    }

    public function testLinearChainIsOrderedDependenciesFirst(): void
    {
        $patches = PatchFactory::index([
            PatchFactory::make('c', dependencies: ['b']),
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $graph = new DependencyGraph($patches);

        self::assertSame(['a', 'b', 'c'], $this->ids($graph->getApplyOrder()));
        self::assertSame(['c', 'b', 'a'], $this->ids($graph->getRevertOrder()));
    }

    public function testDiamondDependencyResolvesDeterministically(): void
    {
        // d depends on b and c, both of which depend on a.
        $patches = PatchFactory::index([
            PatchFactory::make('d', dependencies: ['b', 'c']),
            PatchFactory::make('c', dependencies: ['a'], sortOrder: 20),
            PatchFactory::make('b', dependencies: ['a'], sortOrder: 10),
            PatchFactory::make('a'),
        ]);

        $graph = new DependencyGraph($patches);

        self::assertSame(['a', 'b', 'c', 'd'], $this->ids($graph->getApplyOrder()));
    }

    public function testCycleThrowsWithReconstructedPath(): void
    {
        $patches = PatchFactory::index([
            PatchFactory::make('a', dependencies: ['b']),
            PatchFactory::make('b', dependencies: ['c']),
            PatchFactory::make('c', dependencies: ['a']),
        ]);

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessageMatches('/a -> b -> c -> a/');

        new DependencyGraph($patches);
    }

    public function testSelfDependencyIsTreatedAsACycle(): void
    {
        $patches = PatchFactory::index([
            PatchFactory::make('a', dependencies: ['a']),
        ]);

        $this->expectException(CircularDependencyException::class);

        new DependencyGraph($patches);
    }

    public function testMissingDependencyIdThrows(): void
    {
        $patches = PatchFactory::index([
            PatchFactory::make('a', dependencies: ['ghost']),
        ]);

        $this->expectException(MissingDependencyException::class);
        $this->expectExceptionMessageMatches('/"a".*"ghost"/');

        new DependencyGraph($patches);
    }

    public function testRequestingASubsetOnlyPullsInItsTransitiveDependencyClosure(): void
    {
        $patches = PatchFactory::index([
            PatchFactory::make('c', dependencies: ['b']),
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
            PatchFactory::make('unrelated'),
        ]);

        $graph = new DependencyGraph($patches);

        self::assertSame(['a', 'b', 'c'], $this->ids($graph->getApplyOrder(['c'])));
    }

    public function testRequestingASubsetWithoutExpandOrdersOnlyThatSet(): void
    {
        $patches = PatchFactory::index([
            PatchFactory::make('c', dependencies: ['b']),
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $graph = new DependencyGraph($patches);

        self::assertSame(['a', 'c'], $this->ids($graph->getApplyOrder(['a', 'c'], expand: false)));
    }

    public function testRevertOrderPullsInTransitiveDependentsByDefault(): void
    {
        $patches = PatchFactory::index([
            PatchFactory::make('c', dependencies: ['b']),
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $graph = new DependencyGraph($patches);

        // Reverting 'a' cascades to revert its dependents ('b', 'c') first.
        self::assertSame(['c', 'b', 'a'], $this->ids($graph->getRevertOrder(['a'])));
    }

    public function testRevertOrderWithoutExpandOrdersOnlyTheRequestedSet(): void
    {
        $patches = PatchFactory::index([
            PatchFactory::make('c', dependencies: ['b']),
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $graph = new DependencyGraph($patches);

        // 'b' (the intermediary) is excluded, so 'a' and 'c' have no direct edge
        // left between them in the restricted set; order falls back to (sortOrder, id).
        self::assertSame(['a', 'c'], $this->ids($graph->getRevertOrder(['a', 'c'], expand: false)));
    }

    public function testRequestingAnUnknownIdThrowsPatchNotFound(): void
    {
        $patches = PatchFactory::index([PatchFactory::make('a')]);
        $graph = new DependencyGraph($patches);

        $this->expectException(PatchNotFoundException::class);

        $graph->getApplyOrder(['ghost']);
    }

    public function testLoadingRealCyclicAndMissingDependencyFixturesThroughTheLoader(): void
    {
        $fixturesDir = dirname(__DIR__, 2) . '/Fixtures';
        $loader = new ManifestLoader();

        $cyclic = $loader->load($fixturesDir . '/manifests/manifest-with-cycle.json', $fixturesDir);
        $this->expectException(CircularDependencyException::class);
        new DependencyGraph($cyclic);
    }

    public function testLoadingRealMissingDependencyFixtureThroughTheLoader(): void
    {
        $fixturesDir = dirname(__DIR__, 2) . '/Fixtures';
        $loader = new ManifestLoader();

        $missing = $loader->load($fixturesDir . '/manifests/manifest-missing-dependency.json', $fixturesDir);
        $this->expectException(MissingDependencyException::class);
        new DependencyGraph($missing);
    }
}
