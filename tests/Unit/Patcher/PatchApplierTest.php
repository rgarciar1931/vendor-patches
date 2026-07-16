<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Tests\Unit\Patcher;

use PHPUnit\Framework\TestCase;
use Rgarciar1931\VendorPatches\Graph\DependencyGraph;
use Rgarciar1931\VendorPatches\Patcher\DependencyNotAppliedException;
use Rgarciar1931\VendorPatches\Patcher\PatchApplier;
use Rgarciar1931\VendorPatches\Patcher\PatchOperationOutcome;
use Rgarciar1931\VendorPatches\Patcher\StatusChecker;
use Rgarciar1931\VendorPatches\Tests\Doubles\FakeDriver;
use Rgarciar1931\VendorPatches\Tests\Doubles\PatchFactory;

final class PatchApplierTest extends TestCase
{
    private function makeApplier(FakeDriver $driver, array $patches): PatchApplier
    {
        $graph = new DependencyGraph(PatchFactory::index($patches));

        return new PatchApplier($graph, new StatusChecker($driver), $driver);
    }

    public function testAppliesAllPatchesInDependencyOrder(): void
    {
        $driver = new FakeDriver();
        $applier = $this->makeApplier($driver, [
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $results = $applier->apply(null, true, null);

        self::assertSame(['apply:a', 'apply:b'], $driver->log);
        self::assertSame(['a', 'b'], array_map(fn ($r) => $r->patchId, $results));
        self::assertTrue($driver->isApplied('a'));
        self::assertTrue($driver->isApplied('b'));
    }

    public function testAlreadyAppliedPatchIsSkippedIdempotently(): void
    {
        $driver = new FakeDriver(initiallyApplied: ['a']);
        $applier = $this->makeApplier($driver, [PatchFactory::make('a')]);

        $results = $applier->apply(['a'], true, null);

        self::assertSame(PatchOperationOutcome::AlreadyApplied, $results[0]->outcome);
        self::assertSame([], $driver->log);
    }

    public function testCascadeAutoPullsInAnUnappliedDependency(): void
    {
        $driver = new FakeDriver();
        $applier = $this->makeApplier($driver, [
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $results = $applier->apply(['b'], true, null);

        self::assertSame(['a', 'b'], array_map(fn ($r) => $r->patchId, $results));
        self::assertTrue($driver->isApplied('a'));
    }

    public function testNoCascadeFailsFastNamingTheMissingDependency(): void
    {
        $driver = new FakeDriver();
        $applier = $this->makeApplier($driver, [
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $this->expectException(DependencyNotAppliedException::class);
        $this->expectExceptionMessageMatches('/"b".*"a"/');

        $applier->apply(['b'], false, null);
    }

    public function testNoCascadeSucceedsWhenTheDependencyIsAlreadyApplied(): void
    {
        $driver = new FakeDriver(initiallyApplied: ['a']);
        $applier = $this->makeApplier($driver, [
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $results = $applier->apply(['b'], false, null);

        self::assertCount(1, $results);
        self::assertSame('b', $results[0]->patchId);
        self::assertSame(PatchOperationOutcome::Applied, $results[0]->outcome);
    }

    public function testAMidPlanFailureRollsBackEverythingAppliedEarlierInTheSameRunInReverseOrder(): void
    {
        $driver = new FakeDriver();
        $driver->failApply('c');

        $applier = $this->makeApplier($driver, [
            PatchFactory::make('a', sortOrder: 1),
            PatchFactory::make('b', sortOrder: 2),
            PatchFactory::make('c', sortOrder: 3),
            PatchFactory::make('d', sortOrder: 4),
        ]);

        $results = $applier->apply(null, true, null);

        // a and b applied, c failed, d never attempted; then b and a rolled back in reverse order.
        self::assertSame(
            ['apply:a', 'apply:b', 'revert:b', 'revert:a'],
            $driver->log
        );

        $outcomesById = [];
        foreach ($results as $result) {
            $outcomesById[$result->patchId] = $outcomesById[$result->patchId] ?? [];
            $outcomesById[$result->patchId][] = $result->outcome;
        }

        self::assertContains(PatchOperationOutcome::Failed, $outcomesById['c']);
        self::assertContains(PatchOperationOutcome::RolledBack, $outcomesById['a']);
        self::assertContains(PatchOperationOutcome::RolledBack, $outcomesById['b']);
        self::assertArrayNotHasKey('d', $outcomesById);

        // Final state matches pre-run: nothing left applied.
        self::assertFalse($driver->isApplied('a'));
        self::assertFalse($driver->isApplied('b'));
        self::assertFalse($driver->isApplied('c'));
        self::assertFalse($driver->isApplied('d'));
    }

    public function testAConflictMidPlanAlsoTriggersRollback(): void
    {
        $driver = new FakeDriver();
        $driver->markConflict('b');

        $applier = $this->makeApplier($driver, [
            PatchFactory::make('a', sortOrder: 1),
            PatchFactory::make('b', sortOrder: 2),
        ]);

        $results = $applier->apply(null, true, null);

        self::assertSame(['apply:a', 'revert:a'], $driver->log);
        self::assertFalse($driver->isApplied('a'));
    }

    public function testConfirmationCallbackCanAbortWithoutTouchingAnything(): void
    {
        $driver = new FakeDriver();
        $applier = $this->makeApplier($driver, [PatchFactory::make('a')]);

        $results = $applier->apply(null, true, fn (array $plan): bool => false);

        self::assertSame([], $results);
        self::assertSame([], $driver->log);
    }
}
