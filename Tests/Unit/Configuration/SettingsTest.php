<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\Configuration;

use Forge12\Silentshield\Configuration\Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SettingsTest extends UnitTestCase
{
    #[Test]
    public function defaultsAreEnforceFailOpenAndTheDefaultEndpoint(): void
    {
        $settings = Settings::fromArray(['siteKey' => 'abc', 'serverSecret' => 's']);

        self::assertTrue($settings->isEnforcing());
        self::assertTrue($settings->failsOpen());
        self::assertSame('https://api.silentshield.io/v1/verify', $settings->verifyUrl());
        self::assertSame('https://api.silentshield.io/client.js?k=abc', $settings->widgetScriptUrl());
        self::assertSame(5, $settings->timeout);
    }

    #[Test]
    public function euRegionUsesTheEuEndpoint(): void
    {
        $settings = Settings::fromArray(['siteKey' => 'abc', 'apiRegion' => 'eu']);

        self::assertSame('https://api-eu.silentshield.io/client.js?k=abc', $settings->widgetScriptUrl());
        self::assertSame('https://api-eu.silentshield.io', $settings->apiOrigin());
    }

    #[Test]
    public function siteKeyIsUrlEncodedInTheScriptUrl(): void
    {
        $settings = Settings::fromArray(['siteKey' => 'a"b&c']);

        self::assertSame('https://api.silentshield.io/client.js?k=a%22b%26c', $settings->widgetScriptUrl());
    }

    /** @return array<string, array{string, bool}> */
    public static function baseUrls(): array
    {
        return [
            'https' => ['https://api.example.test', true],
            'https with port and trailing slash' => ['https://api.example.test:8443/', true],
            'http localhost' => ['http://localhost:8099', true],
            'http loopback' => ['http://127.0.0.1:8099', true],
            'http elsewhere' => ['http://api.example.test', false],
            'with path' => ['https://api.example.test/v1', false],
            'with credentials' => ['https://user:pw@api.example.test', false],
            'with query' => ['https://api.example.test?x=1', false],
            'javascript' => ['javascript:alert(1)', false],
        ];
    }

    #[Test]
    #[DataProvider('baseUrls')]
    public function ownBaseUrlFollowsTheSdkRule(string $url, bool $valid): void
    {
        $settings = Settings::fromArray(['siteKey' => 'abc', 'serverSecret' => 's', 'apiBaseUrl' => $url]);

        self::assertSame($valid, $settings->hasWidget());
        self::assertSame($valid, $settings->canVerify());
    }

    #[Test]
    public function timeoutIsBounded(): void
    {
        self::assertSame(30, Settings::fromArray(['timeout' => '600'])->timeout);
        self::assertSame(5, Settings::fromArray(['timeout' => '-1'])->timeout);
    }

    #[Test]
    public function withoutSecretNothingIsVerifiedAndWithoutSiteKeyNoWidget(): void
    {
        $settings = Settings::fromArray([]);

        self::assertFalse($settings->canVerify());
        self::assertFalse($settings->hasWidget());
    }
}
