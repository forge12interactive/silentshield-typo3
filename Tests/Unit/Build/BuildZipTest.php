<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\Build;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * 🔴 SIL-2747: Das ZIP für die klassische Installation muss das PHP-SDK beilegen — sonst weist die Erweiterung dort
 * jede Absendung ab (sdk_unavailable). Geprüft wird das gebaute Paket selbst: Inhalt und, in einem eigenen
 * PHP-Prozess OHNE Composer, ob die Klassen über die `autoload`-Angabe aus ext_emconf.php laden.
 */
final class BuildZipTest extends UnitTestCase
{
    private string $workDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('ext-zip is missing');
        }
        $this->workDir = sys_get_temp_dir() . '/silentshield-typo3-zip-' . bin2hex(random_bytes(4));
        mkdir($this->workDir);
    }

    protected function tearDown(): void
    {
        if ($this->workDir !== '' && is_dir($this->workDir)) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->workDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->workDir);
        }
        parent::tearDown();
    }

    private static function extensionDir(): string
    {
        return dirname(__DIR__, 3);
    }

    /** Das SDK aus dem Repo (Arbeitskopie) oder — in einer Kopie ohne Repo — die per Pfad-Repository installierte Fassung. */
    private static function sdkDir(): string
    {
        foreach ([
            (string) getenv('SILENTSHIELD_SDK_DIR'),
            self::extensionDir() . '/../../sdks/php',
            self::extensionDir() . '/.Build/vendor/forge12interactive/silentshield-sdk',
        ] as $candidate) {
            if ($candidate !== '' && is_file($candidate . '/src/Client.php')) {
                return $candidate;
            }
        }
        self::fail('PHP SDK not found (set SILENTSHIELD_SDK_DIR)');
    }

    /** @return array{int, string} */
    private static function runProcess(array $command): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), (string) $output];
    }

    private function buildZip(): string
    {
        [$status, $output] = self::runProcess([
            PHP_BINARY,
            self::extensionDir() . '/Build/build-zip.php',
            '--sdk=' . self::sdkDir(),
            '--out=' . $this->workDir,
        ]);
        self::assertSame(0, $status, $output);
        $zipPath = trim($output);
        self::assertFileExists($zipPath);
        self::assertMatchesRegularExpression('/silentshield_\d+\.\d+\.\d+\.zip$/', $zipPath);
        return $zipPath;
    }

    #[Test]
    public function zipBundlesTheSdkAndLeavesTestsOut(): void
    {
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($this->buildZip()));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();

        foreach ([
            'ext_emconf.php',
            'ext_localconf.php',
            'composer.json',
            'Classes/Verification/SdkVerifier.php',
            'Configuration/Services.yaml',
            'Configuration/Form/SilentShield/config.yaml',
            'Documentation/Index.rst',
            'Documentation/guides.xml',
            'Resources/Private/PHP/silentshield-sdk/src/Client.php',
            'Resources/Private/PHP/silentshield-sdk/src/Enforcer.php',
            'Resources/Private/PHP/silentshield-sdk/composer.json',
        ] as $expected) {
            self::assertContains($expected, $names);
        }
        foreach ($names as $name) {
            self::assertDoesNotMatchRegularExpression('#^(Tests|Build|\.Build|dist)/#', $name);
        }
    }

    /**
     * SIL-2790 (TER vorbereiten): Lizenztext der Erweiterung (GPL-2.0-or-later) und des beigelegten SDK (MIT) liegen
     * im ZIP, der Extension-Key ist `silentshield`, das ZIP heißt `silentshield_<version>.zip` mit der Version aus
     * ext_emconf.php. Ein Formular-Skript liegt seit SIL-2905 nicht mehr bei (das Widget liest data-ss-form selbst).
     */
    #[Test]
    public function zipIsReadyForTer(): void
    {
        $zipPath = $this->buildZip();
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zipPath));
        $license = (string) $zip->getFromName('LICENSE');
        $sdkLicense = (string) ($zip->getFromName('Resources/Private/PHP/silentshield-sdk/LICENSE')
            ?: $zip->getFromName('Resources/Private/PHP/silentshield-sdk/LICENSE-MIT.txt'));
        $hasScript = $zip->locateName('Resources/Public/JavaScript/form-marker.js') !== false;
        $zip->close();

        self::assertStringContainsString('GNU GENERAL PUBLIC LICENSE', $license);
        self::assertStringContainsString('Version 2', $license);
        self::assertStringContainsString('MIT License', $sdkLicense);
        self::assertFalse($hasScript, 'form-marker.js is gone since SIL-2905');

        $composer = json_decode((string) file_get_contents(self::extensionDir() . '/composer.json'), true);
        self::assertSame('silentshield', $composer['extra']['typo3/cms']['extension-key']);
        self::assertSame('GPL-2.0-or-later', $composer['license']);

        $EM_CONF = [];
        $_EXTKEY = 'silentshield';
        include self::extensionDir() . '/ext_emconf.php';
        self::assertSame(basename($zipPath), 'silentshield_' . $EM_CONF['silentshield']['version'] . '.zip');
    }

    /**
     * Eine klassische Installation hat kein Composer: die Klassen kommen nur über ext_emconf.php `autoload`. Der
     * Kindprozess bildet das nach und prüft, dass SdkVerifier das SDK findet (Ergebnis `transport` gegen einen Port,
     * an dem niemand lauscht — nicht `sdk_unavailable`).
     */
    #[Test]
    public function unpackedZipLoadsTheBundledSdkWithoutComposer(): void
    {
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($this->buildZip()));
        $extDir = $this->workDir . '/silentshield';
        self::assertTrue($zip->extractTo($extDir));
        $zip->close();

        $script = <<<'PHP'
            <?php
            $extDir = $argv[1];
            $_EXTKEY = 'silentshield';
            require $extDir . '/ext_emconf.php';
            foreach ($EM_CONF[$_EXTKEY]['autoload']['psr-4'] as $prefix => $dir) {
                spl_autoload_register(static function (string $class) use ($prefix, $dir, $extDir): void {
                    if (str_starts_with($class, $prefix)) {
                        $file = $extDir . '/' . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                        if (is_file($file)) {
                            require $file;
                        }
                    }
                });
            }
            $settings = \Forge12\Silentshield\Configuration\Settings::fromArray([
                'siteKey' => 'k', 'serverSecret' => 's', 'apiBaseUrl' => 'http://127.0.0.1:9', 'timeout' => '2',
            ]);
            echo (new \Forge12\Silentshield\Verification\SdkVerifier())->verify('n', $settings)->failure;
            PHP;
        file_put_contents($this->workDir . '/classic.php', $script);

        [$status, $output] = self::runProcess([PHP_BINARY, $this->workDir . '/classic.php', $extDir]);
        self::assertSame(0, $status, $output);
        self::assertSame('transport', trim($output));
    }
}
