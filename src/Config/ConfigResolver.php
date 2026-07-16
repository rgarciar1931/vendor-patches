<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Config;

/**
 * Resolves package configuration with a fixed precedence, highest first:
 * environment variable, then the consumer's composer.json "extra.vendor-patches"
 * block, then a hardcoded default. Kept free of any Composer runtime
 * dependency so it can be unit-tested with plain arrays.
 */
final class ConfigResolver
{
    public const ENV_AUTO_APPLY = 'VENDOR_PATCHES_AUTO_APPLY';
    public const ENV_MANIFEST = 'VENDOR_PATCHES_MANIFEST';
    public const ENV_STRICT = 'VENDOR_PATCHES_STRICT';

    private const DEFAULT_MANIFEST = 'patches/patches.json';
    private const DEFAULT_AUTO_APPLY = true;
    private const DEFAULT_STRICT = false;

    /**
     * @param array<string, mixed> $extra The consumer's root composer.json "extra" block.
     * @param array<string, mixed> $env Environment variables (e.g. from getenv()), injected for testability.
     */
    public function resolve(array $extra, array $env, string $projectRoot): PackageConfig
    {
        $section = is_array($extra['vendor-patches'] ?? null) ? $extra['vendor-patches'] : [];

        $autoApply = $this->resolveBool(
            $env[self::ENV_AUTO_APPLY] ?? null,
            $section['auto-apply'] ?? null,
            self::DEFAULT_AUTO_APPLY
        );

        $strict = $this->resolveBool(
            $env[self::ENV_STRICT] ?? null,
            $section['strict'] ?? null,
            self::DEFAULT_STRICT
        );

        $manifestRelative = $this->resolveString(
            $env[self::ENV_MANIFEST] ?? null,
            $section['manifest'] ?? null,
            self::DEFAULT_MANIFEST
        );

        $projectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $manifestRelative = str_replace('\\', '/', $manifestRelative);

        $manifestPath = str_starts_with($manifestRelative, '/')
            ? $manifestRelative
            : $projectRoot . '/' . ltrim($manifestRelative, '/');

        return new PackageConfig(
            autoApply: $autoApply,
            strict: $strict,
            manifestPath: $manifestPath,
            projectRoot: $projectRoot,
        );
    }

    private function resolveBool(mixed $envValue, mixed $extraValue, bool $default): bool
    {
        if (is_string($envValue) && $envValue !== '') {
            $parsed = $this->parseBool($envValue);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        if (is_bool($extraValue)) {
            return $extraValue;
        }

        return $default;
    }

    private function parseBool(string $value): ?bool
    {
        return match (strtolower(trim($value))) {
            '1', 'true', 'on', 'yes' => true,
            '0', 'false', 'off', 'no' => false,
            default => null,
        };
    }

    private function resolveString(mixed $envValue, mixed $extraValue, string $default): string
    {
        if (is_string($envValue) && $envValue !== '') {
            return $envValue;
        }

        if (is_string($extraValue) && $extraValue !== '') {
            return $extraValue;
        }

        return $default;
    }
}
