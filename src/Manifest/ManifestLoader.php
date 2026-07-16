<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Manifest;

/**
 * Parses and validates a patches.json manifest into a list of Patch value objects.
 */
final class ManifestLoader
{
    private const ID_PATTERN = '/^[a-z0-9][a-z0-9._-]*$/';

    /**
     * @return array<string, Patch> Patches indexed by id, in manifest declaration order.
     */
    public function load(string $manifestPath, string $projectRoot): array
    {
        if (!is_file($manifestPath)) {
            throw ManifestValidationException::withErrors($manifestPath, [
                'Manifest file does not exist.',
            ]);
        }

        $raw = file_get_contents($manifestPath);
        if ($raw === false) {
            throw ManifestValidationException::withErrors($manifestPath, [
                'Manifest file could not be read.',
            ]);
        }

        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw ManifestValidationException::withErrors($manifestPath, [
                'Manifest is not valid JSON: ' . $e->getMessage(),
            ]);
        }

        if (!is_array($data) || !array_key_exists('patches', $data) || !is_array($data['patches'])) {
            throw ManifestValidationException::withErrors($manifestPath, [
                'Manifest must be a JSON object with a "patches" array.',
            ]);
        }

        $manifestDir = (string) dirname((string) (realpath($manifestPath) ?: $manifestPath));
        $projectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');

        $errors = [];
        $patches = [];

        foreach ($data['patches'] as $index => $entry) {
            $prefix = "patches[{$index}]";

            if (!is_array($entry)) {
                $errors[] = "{$prefix} must be an object.";
                continue;
            }

            $entryErrors = [];
            $id = $this->readRequiredString($entry, 'id', $prefix, $entryErrors);
            $name = $this->readRequiredString($entry, 'name', $prefix, $entryErrors);
            $file = $this->readRequiredString($entry, 'file', $prefix, $entryErrors);

            if ($id !== null && !preg_match(self::ID_PATTERN, $id)) {
                $entryErrors[] = "{$prefix}.id \"{$id}\" must match " . self::ID_PATTERN;
            }

            if ($id !== null && isset($patches[$id])) {
                $entryErrors[] = "{$prefix}.id \"{$id}\" is a duplicate of an earlier patch.";
            }

            $description = $this->readOptionalString($entry, 'description', $prefix, '', $entryErrors);
            $type = $this->readOptionalString($entry, 'type', $prefix, 'fix', $entryErrors);
            $sortOrder = $this->readOptionalInt($entry, 'sortOrder', $prefix, 0, $entryErrors);
            $strip = $this->readOptionalInt($entry, 'strip', $prefix, 1, $entryErrors);
            $target = $this->readOptionalString($entry, 'target', $prefix, '.', $entryErrors);
            $dependencies = $this->readDependencies($entry, $prefix, $entryErrors);

            if ($strip !== null && $strip < 0) {
                $entryErrors[] = "{$prefix}.strip must be >= 0.";
            }

            if ($entryErrors !== []) {
                array_push($errors, ...$entryErrors);
                continue;
            }

            /** @var string $id */
            /** @var string $name */
            /** @var string $file */
            $filePath = $this->resolvePath($manifestDir, $file);
            $targetPath = $this->resolvePath($projectRoot, (string) $target);

            if (!is_file($filePath)) {
                $errors[] = "{$prefix}.file \"{$file}\" does not exist (resolved to \"{$filePath}\").";
                continue;
            }

            $patches[$id] = new Patch(
                id: $id,
                name: $name,
                description: (string) $description,
                type: (string) $type,
                sortOrder: (int) $sortOrder,
                dependencies: $dependencies,
                file: $filePath,
                target: $targetPath,
                strip: (int) $strip,
            );
        }

        if ($errors !== []) {
            throw ManifestValidationException::withErrors($manifestPath, $errors);
        }

        return $patches;
    }

    /**
     * @param array<string, mixed> $entry
     * @param string[] $errors
     */
    private function readRequiredString(array $entry, string $key, string $prefix, array &$errors): ?string
    {
        if (!array_key_exists($key, $entry) || !is_string($entry[$key]) || $entry[$key] === '') {
            $errors[] = "{$prefix}.{$key} is required and must be a non-empty string.";

            return null;
        }

        return $entry[$key];
    }

    /**
     * @param array<string, mixed> $entry
     * @param string[] $errors
     */
    private function readOptionalString(array $entry, string $key, string $prefix, string $default, array &$errors): ?string
    {
        if (!array_key_exists($key, $entry)) {
            return $default;
        }

        if (!is_string($entry[$key])) {
            $errors[] = "{$prefix}.{$key} must be a string.";

            return null;
        }

        return str_replace('\\', '/', $entry[$key]);
    }

    /**
     * @param array<string, mixed> $entry
     * @param string[] $errors
     */
    private function readOptionalInt(array $entry, string $key, string $prefix, int $default, array &$errors): ?int
    {
        if (!array_key_exists($key, $entry)) {
            return $default;
        }

        if (!is_int($entry[$key])) {
            $errors[] = "{$prefix}.{$key} must be an integer.";

            return null;
        }

        return $entry[$key];
    }

    /**
     * @param array<string, mixed> $entry
     * @param string[] $errors
     * @return string[]
     */
    private function readDependencies(array $entry, string $prefix, array &$errors): array
    {
        if (!array_key_exists('dependencies', $entry)) {
            return [];
        }

        if (!is_array($entry['dependencies'])) {
            $errors[] = "{$prefix}.dependencies must be an array of patch ids.";

            return [];
        }

        $dependencies = [];
        foreach ($entry['dependencies'] as $depIndex => $dep) {
            if (!is_string($dep) || $dep === '') {
                $errors[] = "{$prefix}.dependencies[{$depIndex}] must be a non-empty string.";
                continue;
            }
            $dependencies[] = $dep;
        }

        return $dependencies;
    }

    private function resolvePath(string $baseDir, string $path): string
    {
        $path = str_replace('\\', '/', $path);

        if ($path === '' || $path === '.') {
            return $baseDir;
        }

        if (str_starts_with($path, '/') || preg_match('#^[A-Za-z]:/#', $path)) {
            return rtrim($path, '/');
        }

        return rtrim($baseDir . '/' . $path, '/');
    }
}
