<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Configuration;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Liest die wirksamen Einstellungen für eine Anfrage.
 *
 * Reihenfolge je Wert: Site-Setting `silentshield.<name>` (nicht leer) vor Extension-Konfiguration. Für das
 * Server-Geheimnis zuletzt die Umgebungsvariable SILENTSHIELD_SERVER_SECRET — so muss es in keiner Datei stehen.
 * Site-Keys sind domaingebunden; eine Installation mit mehreren Domains trägt deshalb je Site einen eigenen Schlüssel.
 */
class SettingsProvider
{
    public const EXTENSION_KEY = 'silentshield';
    public const SECRET_ENV = 'SILENTSHIELD_SERVER_SECRET';

    private const KEYS = ['siteKey', 'serverSecret', 'apiRegion', 'apiBaseUrl', 'mode', 'failureMode', 'timeout'];

    public function __construct(private readonly ExtensionConfiguration $extensionConfiguration)
    {
    }

    public function forRequest(?ServerRequestInterface $request): Settings
    {
        $site = $request?->getAttribute('site');
        return $this->forSite($site instanceof Site ? $site : null);
    }

    /** Einstellungen einer Site (null = nur die globale Konfiguration); auch für den Statusbericht (SIL-2792). */
    public function forSite(?Site $site): Settings
    {
        $values = $this->extensionValues();
        if ($site instanceof Site) {
            $siteSettings = $site->getSettings();
            foreach (self::KEYS as $key) {
                $value = $siteSettings->get(self::EXTENSION_KEY . '.' . $key);
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $values[$key] = (string) $value;
                }
            }
        }
        if (trim((string) ($values['serverSecret'] ?? '')) === '') {
            $env = getenv(self::SECRET_ENV);
            if (is_string($env) && $env !== '') {
                $values['serverSecret'] = $env;
            }
        }
        return Settings::fromArray($values);
    }

    /** @return array<string, mixed> */
    private function extensionValues(): array
    {
        try {
            $values = $this->extensionConfiguration->get(self::EXTENSION_KEY);
        } catch (\Throwable) {
            // Noch nie gespeichert: wie leer behandeln (Widget aus, Prüfung nach Ausfallmodus).
            return [];
        }
        return is_array($values) ? $values : [];
    }
}
