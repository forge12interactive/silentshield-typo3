<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\Verification;

use Forge12\Silentshield\Form\Validator\SilentShieldValidator;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * SIL-2786/SIL-2893: Der Schlüssel muss Zeichen für Zeichen dem des Widgets entsprechen, sonst bindet der Dienst das
 * Urteil an ein anderes Formular. Gerechnet wird im PHP-SDK (`Client::formKeyForMarker`, dessen cyrb53 prüft
 * sdks/php/tests/FormKeyForMarkerTest.php); hier: die Erweiterung nutzt das SDK und kommt auf den Wert des Widgets
 * (aus api/frontend/src/behavior-captcha/utils/form.js, mit Node ausgeführt).
 */
final class FormKeyTest extends UnitTestCase
{
    #[Test]
    public function markerKeyMatchesTheWidget(): void
    {
        self::assertSame('f14b3e320102c98', SilentShieldValidator::formKeyForMarker('typo3:contact-12'));
        self::assertSame('f14b3e320102c98', SilentShieldValidator::formKeyForMarker(' typo3:contact-12 '));
        self::assertSame('', SilentShieldValidator::formKeyForMarker(' '));
    }

    #[Test]
    public function theExtensionCarriesNoOwnCopyOfTheCalculation(): void
    {
        $classes = \dirname(__DIR__, 3) . '/Classes';
        self::assertFileDoesNotExist($classes . '/Verification/FormKey.php');
        $hits = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($classes, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (stripos((string) file_get_contents((string) $file), 'cyrb53') !== false) {
                $hits[] = (string) $file;
            }
        }
        self::assertSame([], $hits);
    }

    #[Test]
    public function anSdkWithoutFormKeyForMarkerMeansNoBinding(): void
    {
        self::assertSame('', SilentShieldValidator::formKeyForMarker('typo3:contact-12', OldSdkClient::class));
        self::assertSame('', SilentShieldValidator::formKeyForMarker('typo3:contact-12', 'SilentShield\\Missing\\Client'));
    }
}

/** Ein SDK vor 1.6: ohne formKeyForMarker. */
final class OldSdkClient
{
}
