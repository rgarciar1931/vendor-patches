<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Tests\Unit\Patcher;

use PHPUnit\Framework\TestCase;
use Rgarciar1931\VendorPatches\Graph\DependencyGraph;
use Rgarciar1931\VendorPatches\Patcher\DependentStillAppliedException;
use Rgarciar1931\VendorPatches\Patcher\PatchOperationOutcome;
use Rgarciar1931\VendorPatches\Patcher\PatchReverter;
use Rgarciar1931\VendorPatches\Patcher\StatusChecker;
use Rgarciar1931\VendorPatches\Tests\Doubles\FakeDriver;
use Rgarciar1931\VendorPatches\Tests\Doubles\PatchFactory;

final class PatchReverterTest extends TestCase
{
    private function makeReverter(FakeDriver $driver, array $patches): PatchReverter
    {
        $graph = new DependencyGraph(PatchFactory::index($patches));

        return new PatchReverter($graph, new StatusChecker($driver), $driver);
    }

    public function testRevertsInReverseDependencyOrder(): void
    {
        $driver = new FakeDriver(initiallyApplied: ['a', 'b']);
        $reverter = $this->makeReverter($driver, [
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $results = $reverter->revert(null, true, null);

        self::assertSame(['revert:b', 'revert:a'], $driver->log);
        self::assertSame(['b', 'a'], array_map(fn ($r) => $r->patchId, $results));
    }

    public function testAlreadyRevertedPatchIsSkippedIdempotently(): void
    {
        $driver = new FakeDriver();
        $reverter = $this->makeReverter($driver, [PatchFactory::make('a')]);

        $results = $reverter->revert(['a'], true, null);

        self::assertSame(PatchOperationOutcome::AlreadyReverted, $results[0]->outcome);
        self::assertSame([], $driver->log);
    }

    public function testCascadeAutoRevertsAnAppliedDependent(): void
    {
        $driver = new FakeDriver(initiallyApplied: ['a', 'b']);
        $reverter = $this->makeReverter($driver, [
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $results = $reverter->revert(['a'], true, null);

        self::assertSame(['b', 'a'], array_map(fn ($r) => $r->patchId, $results));
        self::assertFalse($driver->isApplied('b'));
        self::assertFalse($driver->isApplied('a'));
    }

    public function testNoCascadeFailsFastWhenADependentIsStillApplied(): void
    {
        $driver = new FakeDriver(initiallyApplied: ['a', 'b']);
        $reverter = $this->makeReverter($driver, [
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $this->expectException(DependentStillAppliedException::class);
        $this->expectExceptionMessageMatches('/"a".*"b"/');

        $reverter->revert(['a'], false, null);
    }

    public function testNoCascadeSucceedsWhenTheDependentIsNotApplied(): void
    {
        $driver = new FakeDriver(initiallyApplied: ['a']);
        $reverter = $this->makeReverter($driver, [
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
        ]);

        $results = $reverter->revert(['a'], false, null);

        self::assertCount(1, $results);
        self::assertSame(PatchOperationOutcome::Reverted, $results[0]->outcome);
    }

    public function testAFailedRevertBlocksTransitiveDependenciesButNotUnrelatedPatches(): void
    {
        $driver = new FakeDriver(initiallyApplied: ['a', 'b', 'unrelated']);
        $driver->failRevert('b');

        $reverter = $this->makeReverter($driver, [
            PatchFactory::make('b', dependencies: ['a']),
            PatchFactory::make('a'),
            PatchFactory::make('unrelated'),
        ]);

        $results = $reverter->revert(null, true, null);

        $byId = [];
        foreach ($results as $result) {
            $byId[$result->patchId] = $result;
        }

        self::assertSame(PatchOperationOutcome::Failed, $byId['b']->outcome);
        self::assertSame(PatchOperationOutcome::Skipped, $byId['a']->outcome);
        self::assertSame(PatchOperationOutcome::Reverted, $byId['unrelated']->outcome);

        // 'a' was never actually reverted since it was blocked.
        self::assertTrue($driver->isApplied('a'));
        self::assertFalse($driver->isApplied('unrelated'));
    }

    public function testConfirmationCallbackCanAbortWithoutTouchingAnything(): void
    {
        $driver = new FakeDriver(initiallyApplied: ['a']);
        $reverter = $this->makeReverter($driver, [PatchFactory::make('a')]);

        $results = $reverter->revert(null, true, fn (array $plan): bool => false);

        self::assertSame([], $results);
        self::assertSame([], $driver->log);
    }
}
