<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches;

use Rgarciar1931\VendorPatches\Git\DriverInterface;
use Rgarciar1931\VendorPatches\Git\GitPatchDriver;
use Rgarciar1931\VendorPatches\Graph\DependencyGraph;
use Rgarciar1931\VendorPatches\Manifest\ManifestLoader;
use Rgarciar1931\VendorPatches\Manifest\Patch;
use Rgarciar1931\VendorPatches\Patcher\PatchApplier;
use Rgarciar1931\VendorPatches\Patcher\PatchReverter;
use Rgarciar1931\VendorPatches\Patcher\StatusChecker;

/**
 * Tiny manual factory (no DI framework) shared by both the CLI entrypoint
 * and the Composer plugin, so the two wire identical dependencies.
 */
final class Container
{
    private function __construct(
        public readonly string $projectRoot,
        public readonly string $manifestPath,
    ) {
    }

    public static function create(string $projectRoot, string $manifestPath): self
    {
        return new self($projectRoot, $manifestPath);
    }

    public function getManifestLoader(): ManifestLoader
    {
        return new ManifestLoader();
    }

    /**
     * @return array<string, Patch>
     */
    public function loadPatches(): array
    {
        return $this->getManifestLoader()->load($this->manifestPath, $this->projectRoot);
    }

    public function getDriver(): DriverInterface
    {
        return new GitPatchDriver();
    }

    public function getStatusChecker(): StatusChecker
    {
        return new StatusChecker($this->getDriver());
    }

    /**
     * @param array<string, Patch> $patches
     */
    public function getDependencyGraph(array $patches): DependencyGraph
    {
        return new DependencyGraph($patches);
    }

    public function getPatchApplier(DependencyGraph $graph): PatchApplier
    {
        return new PatchApplier($graph, $this->getStatusChecker(), $this->getDriver());
    }

    public function getPatchReverter(DependencyGraph $graph): PatchReverter
    {
        return new PatchReverter($graph, $this->getStatusChecker(), $this->getDriver());
    }
}
