<?php

declare(strict_types=1);

namespace Rgarciar1931\VendorPatches\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Rgarciar1931\VendorPatches\Config\ConfigResolver;

final class ConfigResolverTest extends TestCase
{
    public function testDefaultsWhenNothingIsConfigured(): void
    {
        $config = (new ConfigResolver())->resolve([], [], '/project');

        self::assertTrue($config->autoApply);
        self::assertFalse($config->strict);
        self::assertSame('/project/patches/patches.json', $config->manifestPath);
        self::assertSame('/project', $config->projectRoot);
    }

    /**
     * @dataProvider booleanStrings
     */
    public function testEnvVarParsesVariousBooleanCasings(string $raw, bool $expected): void
    {
        $config = (new ConfigResolver())->resolve([], [ConfigResolver::ENV_AUTO_APPLY => $raw], '/project');

        self::assertSame($expected, $config->autoApply);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function booleanStrings(): array
    {
        return [
            'lower true' => ['true', true],
            'upper TRUE' => ['TRUE', true],
            'one' => ['1', true],
            'on' => ['On', true],
            'yes' => ['YES', true],
            'lower false' => ['false', false],
            'zero' => ['0', false],
            'off' => ['Off', false],
            'no' => ['no', false],
        ];
    }

    public function testExtraAutoApplyFalseIsHonoredWithoutEnv(): void
    {
        $config = (new ConfigResolver())->resolve(
            ['vendor-patches' => ['auto-apply' => false]],
            [],
            '/project'
        );

        self::assertFalse($config->autoApply);
    }

    public function testEnvVarTakesPrecedenceOverExtra(): void
    {
        $config = (new ConfigResolver())->resolve(
            ['vendor-patches' => ['auto-apply' => false]],
            [ConfigResolver::ENV_AUTO_APPLY => 'true'],
            '/project'
        );

        self::assertTrue($config->autoApply);
    }

    public function testAnUnrecognizedEnvValueFallsBackToExtraThenDefault(): void
    {
        $config = (new ConfigResolver())->resolve(
            ['vendor-patches' => ['auto-apply' => false]],
            [ConfigResolver::ENV_AUTO_APPLY => 'not-a-bool'],
            '/project'
        );

        self::assertFalse($config->autoApply);
    }

    public function testStrictPrecedence(): void
    {
        $config = (new ConfigResolver())->resolve(
            ['vendor-patches' => ['strict' => true]],
            [],
            '/project'
        );
        self::assertTrue($config->strict);

        $config = (new ConfigResolver())->resolve(
            ['vendor-patches' => ['strict' => true]],
            [ConfigResolver::ENV_STRICT => 'false'],
            '/project'
        );
        self::assertFalse($config->strict);
    }

    public function testManifestPathPrecedenceAndResolution(): void
    {
        $config = (new ConfigResolver())->resolve(
            ['vendor-patches' => ['manifest' => 'custom/manifest.json']],
            [],
            '/project'
        );
        self::assertSame('/project/custom/manifest.json', $config->manifestPath);

        $config = (new ConfigResolver())->resolve(
            ['vendor-patches' => ['manifest' => 'custom/manifest.json']],
            [ConfigResolver::ENV_MANIFEST => 'env/manifest.json'],
            '/project'
        );
        self::assertSame('/project/env/manifest.json', $config->manifestPath);
    }

    public function testAbsoluteManifestPathIsUsedAsIs(): void
    {
        $config = (new ConfigResolver())->resolve(
            ['vendor-patches' => ['manifest' => '/absolute/manifest.json']],
            [],
            '/project'
        );

        self::assertSame('/absolute/manifest.json', $config->manifestPath);
    }
}
