<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * SIL-2899: Das Kundenwort für den Modus, der Bots abweist, ist „Schützen“ / „Protect“ (Glossar plan/235) — wie im
 * Einrichtungsweg des Dashboards. „Durchsetzen“ / „Enforce“ stand nur in den Erweiterungen. Der technische Wert
 * `enforce` bleibt (gespeicherte Einstellungen, Site-Settings).
 */
final class ModeWordingTest extends UnitTestCase
{
    private static function file(string $path): string
    {
        $file = \dirname(__DIR__, 3) . '/' . $path;
        self::assertFileExists($file);
        return (string) file_get_contents($file);
    }

    #[Test]
    public function extensionConfigurationCallsTheModeProtect(): void
    {
        self::assertStringContainsString('type=options[Protect (reject bots)=enforce,', self::file('ext_conf_template.txt'));
        self::assertStringContainsString('mode = enforce', self::file('ext_conf_template.txt'));
    }

    #[Test]
    public function noUserTextSaysEnforce(): void
    {
        foreach (['ext_conf_template.txt', 'Configuration/Sets/SilentShield/settings.definitions.yaml',
            'Resources/Private/Language/locallang.xlf', 'Resources/Private/Language/de.locallang.xlf',
            'README.md', 'CHANGELOG.md'] as $path) {
            $text = self::file($path);
            self::assertDoesNotMatchRegularExpression('/durchsetz/i', $text, $path);
            self::assertDoesNotMatchRegularExpression('/\bEnforce\b/', $text, $path);
            self::assertDoesNotMatchRegularExpression('/\benforce mode\b/i', $text, $path);
        }
    }
}
