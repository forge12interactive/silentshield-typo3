<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Report;

use Forge12\Silentshield\Configuration\SettingsProvider;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

/**
 * Eintrag „SilentShield“ im Modul Berichte → Statusbericht (SIL-2792): PHP-SDK vorhanden, Site-Key, Server-Geheimnis
 * und API-Adresse je Site gesetzt. Vorher meldete die Erweiterung ein fehlendes SDK nur als Protokolleintrag (Stufe
 * error) bei der ersten Absendung, ein fehlendes Geheimnis gar nicht — die Formulare liefen still im Ausfallmodus.
 *
 * EXT:reports ist optional: fehlt es, bleibt diese Klasse ungenutzt (der Container verwirft den Dienst, weil das
 * Interface fehlt und niemand ihn anfordert). Registriert wird sie über das Interface (Tag `reports.status`).
 */
class StatusReport implements StatusProviderInterface
{
    private const LLL = 'LLL:EXT:silentshield/Resources/Private/Language/locallang.xlf:';

    public function __construct(
        private readonly SettingsProvider $settingsProvider,
        private readonly SiteFinder $siteFinder,
        private readonly SetupCheck $setupCheck = new SetupCheck(),
    ) {
    }

    public function getLabel(): string
    {
        return 'SilentShield';
    }

    /** @return array<string, Status> */
    public function getStatus(): array
    {
        $statuses = ['sdk' => $this->sdkStatus()];

        $sites = $this->siteFinder->getAllSites();
        if ($sites === []) {
            $statuses['configuration'] = $this->configurationStatus(null);
        }
        foreach ($sites as $site) {
            $statuses['configuration-' . $site->getIdentifier()] = $this->configurationStatus($site);
        }
        return $statuses;
    }

    private function sdkStatus(): Status
    {
        if ($this->setupCheck->sdkAvailable()) {
            $version = $this->setupCheck->sdkVersion();
            return new Status(
                $this->translate('report.sdk.title'),
                $version === '' ? $this->translate('report.sdk.available') : $version,
            );
        }
        return new Status(
            $this->translate('report.sdk.title'),
            $this->translate('report.sdk.missing'),
            $this->translate('report.sdk.missing.message'),
            ContextualFeedbackSeverity::ERROR,
        );
    }

    private function configurationStatus(?Site $site): Status
    {
        $title = $site === null
            ? $this->translate('report.configuration.title')
            : sprintf($this->translate('report.configuration.title.site'), $site->getIdentifier());

        $problems = $this->setupCheck->problems($this->settingsProvider->forSite($site));
        if ($problems === []) {
            return new Status($title, $this->translate('report.configuration.complete'));
        }

        $lines = [];
        foreach ($problems as $problem) {
            $lines[] = htmlspecialchars($this->translate('report.problem.' . $problem), ENT_QUOTES, 'UTF-8');
        }
        $lines[] = htmlspecialchars($this->translate('report.configuration.consequence'), ENT_QUOTES, 'UTF-8');

        return new Status(
            $title,
            $this->translate('report.configuration.incomplete'),
            implode('<br>', $lines),
            ContextualFeedbackSeverity::ERROR,
        );
    }

    /** Übersetzt über die Sprache des Backend-Benutzers; ohne Sprachdienst (Tests) der Schlüssel selbst. */
    protected function translate(string $key): string
    {
        $languageService = $GLOBALS['LANG'] ?? null;
        if ($languageService instanceof LanguageService) {
            $label = $languageService->sL(self::LLL . $key);
            if ($label !== '') {
                return $label;
            }
        }
        return $key;
    }
}
