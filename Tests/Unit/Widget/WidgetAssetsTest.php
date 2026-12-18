<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\Widget;

use Forge12\Silentshield\Configuration\Settings;
use Forge12\Silentshield\Widget\WidgetAssets;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * SIL-2905: Nur noch das Widget wird eingebunden — den Formularnamen liest es selbst aus dem Partial (data-ss-form im
 * Formular, SIL-2868). Das frühere form-marker.js (SIL-2786) ist weder eingebunden noch im Paket.
 */
final class WidgetAssetsTest extends UnitTestCase
{
    #[Test]
    public function onlyTheWidgetIsIncluded(): void
    {
        $collector = new AssetCollector();
        $settings = Settings::fromArray(['siteKey' => 'site-key', 'serverSecret' => 'secret']);

        self::assertTrue((new WidgetAssets($collector))->include($settings));

        self::assertSame([WidgetAssets::IDENTIFIER], array_keys($collector->getJavaScripts()));
        self::assertSame(
            ['defer' => 'defer', 'crossorigin' => 'anonymous', 'referrerpolicy' => 'origin'],
            $collector->getJavaScripts()[WidgetAssets::IDENTIFIER]['attributes'],
        );
        self::assertFileDoesNotExist(dirname(__DIR__, 3) . '/Resources/Public/JavaScript/form-marker.js');
    }

    #[Test]
    public function nothingWithoutSiteKey(): void
    {
        $collector = new AssetCollector();

        self::assertFalse((new WidgetAssets($collector))->include(Settings::fromArray([])));
        self::assertSame([], $collector->getJavaScripts());
    }
}
