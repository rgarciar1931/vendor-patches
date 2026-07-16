<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Tests\Doubles;

use Rgarciar1931\VendorPatches\Manifest\Patch;

final class PatchFactory
{
    /**
     * @param string[] $dependencies
     */
    public static function make(
        string $id,
        array $dependencies = [],
        int $sortOrder = 0,
        string $type = 'fix',
    ): Patch {
        return new Patch(
            id: $id,
            name: ucfirst(str_replace(['-', '_'], ' ', $id)),
            description: '',
            type: $type,
            sortOrder: $sortOrder,
            dependencies: $dependencies,
            file: '/tmp/' . $id . '.patch',
            target: '/tmp',
            strip: 1,
        );
    }

    /**
     * @param array<int, Patch> $patches
     * @return array<string, Patch>
     */
    public static function index(array $patches): array
    {
        $result = [];
        foreach ($patches as $patch) {
            $result[$patch->id] = $patch;
        }

        return $result;
    }
}
