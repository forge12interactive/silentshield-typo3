<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Report;

use Forge12\Silentshield\Configuration\Settings;

/**
 * Was an der Einrichtung fehlt, ohne TYPO3 prüfbar (SIL-2792). Vorher stand ein fehlendes SDK oder Geheimnis nur als
 * Protokolleintrag da, und das erst bei der ersten Absendung; StatusReport zeigt das Ergebnis im Modul „Berichte“.
 */
final class SetupCheck
{
    public const PROBLEM_SITE_KEY_MISSING = 'site_key_missing';
    public const PROBLEM_SECRET_MISSING = 'secret_missing';
    public const PROBLEM_API_URL_INVALID = 'api_url_invalid';

    public function __construct(private readonly string $clientClass = 'SilentShield\\Client')
    {
    }

    /** true, wenn das PHP-SDK geladen werden kann (Composer oder dem ZIP beigelegt, ext_localconf.php). */
    public function sdkAvailable(): bool
    {
        return class_exists($this->clientClass);
    }

    /** Version des SDK (`Client::VERSION`), leer wenn unbekannt oder nicht vorhanden. */
    public function sdkVersion(): string
    {
        $constant = $this->clientClass . '::VERSION';
        if (!$this->sdkAvailable() || !defined($constant)) {
            return '';
        }
        $version = constant($constant);
        return is_string($version) ? $version : '';
    }

    /**
     * Fehlende oder ungültige Einstellungen. Jede davon schickt Absendungen in den Ausfallmodus (Prüfung nicht
     * möglich) bzw. lässt das Widget nicht laden — still, ohne Fehler im Formular.
     *
     * @return list<string> PROBLEM_*-Codes, leer = vollständig
     */
    public function problems(Settings $settings): array
    {
        $problems = [];
        if ($settings->siteKey === '') {
            $problems[] = self::PROBLEM_SITE_KEY_MISSING;
        }
        if ($settings->serverSecret === '') {
            $problems[] = self::PROBLEM_SECRET_MISSING;
        }
        if ($settings->apiBaseUrl === '') {
            $problems[] = self::PROBLEM_API_URL_INVALID;
        }
        return $problems;
    }
}
