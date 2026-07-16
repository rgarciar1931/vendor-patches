<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Tests\Unit\Patcher;

use PHPUnit\Framework\TestCase;
use Rgarciar1931\VendorPatches\Patcher\PatchStatus;
use Rgarciar1931\VendorPatches\Patcher\StatusChecker;
use Rgarciar1931\VendorPatches\Tests\Doubles\FakeDriver;
use Rgarciar1931\VendorPatches\Tests\Doubles\PatchFactory;

final class StatusCheckerTest extends TestCase
{
    public function testNotAppliedWhenCheckSucceedsAndReverseCheckFails(): void
    {
        $driver = new FakeDriver();
        $patch = PatchFactory::make('a');

        self::assertSame(PatchStatus::NotApplied, (new StatusChecker($driver))->check($patch));
    }

    public function testAppliedWhenCheckFailsAndReverseCheckSucceeds(): void
    {
        $driver = new FakeDriver(initiallyApplied: ['a']);
        $patch = PatchFactory::make('a');

        self::assertSame(PatchStatus::Applied, (new StatusChecker($driver))->check($patch));
    }

    public function testConflictWhenNeitherCheckSucceeds(): void
    {
        $driver = new FakeDriver();
        $driver->markConflict('a');
        $patch = PatchFactory::make('a');

        self::assertSame(PatchStatus::Conflict, (new StatusChecker($driver))->check($patch));
    }

    public function testCheckAllReturnsAMapKeyedByPatchId(): void
    {
        $driver = new FakeDriver(initiallyApplied: ['b']);
        $patches = PatchFactory::index([PatchFactory::make('a'), PatchFactory::make('b')]);

        $statuses = (new StatusChecker($driver))->checkAll($patches);

        self::assertSame(PatchStatus::NotApplied, $statuses['a']);
        self::assertSame(PatchStatus::Applied, $statuses['b']);
    }
}
