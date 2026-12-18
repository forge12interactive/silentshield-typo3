<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\Report;

use Forge12\Silentshield\Configuration\Settings;
use Forge12\Silentshield\Configuration\SettingsProvider;
use Forge12\Silentshield\Report\SetupCheck;
use Forge12\Silentshield\Report\StatusReport;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\StatusProviderInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * SIL-2792: Fehlt das PHP-SDK oder das Server-Geheimnis, liefen die Formulare still im Ausfallmodus — sichtbar nur im
 * Protokoll (SDK) oder gar nicht (Geheimnis). Der Statusbericht im Modul „Berichte“ zeigt beides als Fehler.
 */
final class StatusReportTest extends UnitTestCase
{
    private const COMPLETE = ['siteKey' => 'site-key', 'serverSecret' => 'secret'];

    protected function setUp(): void
    {
        parent::setUp();
        putenv(SettingsProvider::SECRET_ENV);
    }

    /**
     * @param array<string, string> $configuration
     * @param list<Site> $sites
     */
    private function report(array $configuration, array $sites = [], string $clientClass = 'SilentShield\\Client'): StatusReport
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->with('silentshield')->willReturn($configuration);
        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn($sites);

        return new KeyStatusReport(new SettingsProvider($extensionConfiguration), $siteFinder, new SetupCheck($clientClass));
    }

    #[Test]
    public function isARegisteredStatusProvider(): void
    {
        self::assertInstanceOf(StatusProviderInterface::class, $this->report(self::COMPLETE));
        self::assertSame('SilentShield', $this->report(self::COMPLETE)->getLabel());
    }

    #[Test]
    public function completeSetupIsOk(): void
    {
        $statuses = $this->report(self::COMPLETE)->getStatus();

        self::assertSame(['sdk', 'configuration'], array_keys($statuses));
        self::assertSame(ContextualFeedbackSeverity::OK, $statuses['sdk']->getSeverity());
        self::assertSame(\SilentShield\Client::VERSION, $statuses['sdk']->getValue());
        self::assertSame(ContextualFeedbackSeverity::OK, $statuses['configuration']->getSeverity());
    }

    #[Test]
    public function missingSdkIsAnError(): void
    {
        $status = $this->report(self::COMPLETE, [], 'Missing\\SdkClient')->getStatus()['sdk'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
        self::assertSame('report.sdk.missing', $status->getValue());
    }

    #[Test]
    public function missingSecretIsAnError(): void
    {
        $status = $this->report(['siteKey' => 'site-key'])->getStatus()['configuration'];

        self::assertSame(ContextualFeedbackSeverity::ERROR, $status->getSeverity());
        self::assertStringContainsString('report.problem.' . SetupCheck::PROBLEM_SECRET_MISSING, $status->getMessage());
    }

    #[Test]
    public function secretFromEnvironmentCounts(): void
    {
        putenv(SettingsProvider::SECRET_ENV . '=from-env');
        try {
            $status = $this->report(['siteKey' => 'site-key'])->getStatus()['configuration'];
        } finally {
            putenv(SettingsProvider::SECRET_ENV);
        }

        self::assertSame(ContextualFeedbackSeverity::OK, $status->getSeverity());
    }

    #[Test]
    public function eachSiteIsCheckedWithItsOwnSettings(): void
    {
        $sites = [
            new Site('main', 1, ['settings' => ['silentshield' => ['siteKey' => 'site-main', 'serverSecret' => 'secret-main']]]),
            new Site('shop', 2, ['settings' => ['silentshield' => ['apiBaseUrl' => 'http://foreign.example']]]),
        ];

        $statuses = $this->report(['siteKey' => 'global-key'], $sites)->getStatus();

        self::assertSame(['sdk', 'configuration-main', 'configuration-shop'], array_keys($statuses));
        self::assertSame(ContextualFeedbackSeverity::OK, $statuses['configuration-main']->getSeverity());
        self::assertSame(ContextualFeedbackSeverity::ERROR, $statuses['configuration-shop']->getSeverity());
        self::assertStringContainsString('report.problem.' . SetupCheck::PROBLEM_SECRET_MISSING, $statuses['configuration-shop']->getMessage());
        self::assertStringContainsString('report.problem.' . SetupCheck::PROBLEM_API_URL_INVALID, $statuses['configuration-shop']->getMessage());
    }

    #[Test]
    public function setupCheckNamesEveryGap(): void
    {
        $check = new SetupCheck();

        self::assertSame([], $check->problems(Settings::fromArray(self::COMPLETE)));
        self::assertSame(
            [SetupCheck::PROBLEM_SITE_KEY_MISSING, SetupCheck::PROBLEM_SECRET_MISSING, SetupCheck::PROBLEM_API_URL_INVALID],
            $check->problems(Settings::fromArray(['apiBaseUrl' => 'https://api.example.com/path'])),
        );
    }

    #[Test]
    public function everyReportLabelExistsInBothLanguages(): void
    {
        $keys = ['report.sdk.title', 'report.sdk.available', 'report.sdk.missing', 'report.sdk.missing.message',
            'report.configuration.title', 'report.configuration.title.site', 'report.configuration.complete',
            'report.configuration.incomplete'];
        foreach ([SetupCheck::PROBLEM_SITE_KEY_MISSING, SetupCheck::PROBLEM_SECRET_MISSING, SetupCheck::PROBLEM_API_URL_INVALID] as $problem) {
            $keys[] = 'report.problem.' . $problem;
        }
        $dir = dirname(__DIR__, 3) . '/Resources/Private/Language/';
        foreach (['locallang.xlf' => 'source', 'de.locallang.xlf' => 'target'] as $file => $element) {
            $xml = simplexml_load_file($dir . $file);
            self::assertNotFalse($xml);
            $units = [];
            foreach ($xml->file->body->{'trans-unit'} as $unit) {
                $units[(string) $unit['id']] = trim((string) $unit->{$element});
            }
            foreach ($keys as $key) {
                self::assertNotSame('', $units[$key] ?? '', "$file: $key");
            }
        }
    }
}

/** Ohne TYPO3-Sprachdienst: der Text ist der Sprachschlüssel. */
final class KeyStatusReport extends StatusReport
{
    protected function translate(string $key): string
    {
        return $key;
    }
}
