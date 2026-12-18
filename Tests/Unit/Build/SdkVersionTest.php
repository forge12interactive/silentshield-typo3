<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\Build;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * SIL-3103: Die Erweiterung verlangt das PHP-SDK ^1.6 (SIL-2893). Das SDK im Repo trug bis zur Release-Vorbereitung
 * 1.5.0, der Pfad-Eintrag in composer.json behauptete 1.6.0 und das E2E-Setup fest 1.5.0 — drei Angaben, die still
 * auseinanderliefen. Hier gilt: die Fassung im SDK erfüllt die Forderung, composer.json nennt genau diese Fassung, und
 * das E2E-Setup liest sie aus dem SDK, statt sie fest einzutragen.
 */
final class SdkVersionTest extends UnitTestCase
{
    private const EXTENSION_DIR = __DIR__ . '/../../..';
    private const SDK_CLIENT = self::EXTENSION_DIR . '/../../sdks/php/src/Client.php';

    private static function sdkVersion(): string
    {
        $code = (string) file_get_contents(self::SDK_CLIENT);
        self::assertSame(1, preg_match("/public const VERSION\s*=\s*'(\d+\.\d+\.\d+)'/", $code, $m), 'Client::VERSION');
        return $m[1];
    }

    #[Test]
    public function sdkInTheRepositoryMeetsTheRequirement(): void
    {
        $version = self::sdkVersion();
        self::assertTrue(version_compare($version, '1.6.0', '>=') && version_compare($version, '2.0.0', '<'), $version);
    }

    #[Test]
    public function composerPathRepositoryNamesTheSdkVersion(): void
    {
        $composer = json_decode((string) file_get_contents(self::EXTENSION_DIR . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $named = [];
        foreach ($composer['repositories'] ?? [] as $repository) {
            if (($repository['type'] ?? '') === 'path' && str_ends_with((string) ($repository['url'] ?? ''), 'sdks/php')) {
                $named[] = $repository['options']['versions']['forge12interactive/silentshield-sdk'] ?? null;
            }
        }
        self::assertSame([self::sdkVersion()], $named);
    }

    #[Test]
    public function e2eSetupReadsTheVersionFromTheSdk(): void
    {
        $script = (string) file_get_contents(self::EXTENSION_DIR . '/Tests/E2E/setup-instance.sh');
        self::assertDoesNotMatchRegularExpression('/silentshield-sdk\\\\":\\\\"\d/', $script, 'version must not be hard-coded');
        self::assertStringContainsString('\"forge12interactive/silentshield-sdk\":\"$SDK_VERSION\"', $script);
        self::assertStringContainsString('"$PKG/sdk/src/Client.php"', $script);
    }
}
