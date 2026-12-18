<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Configuration;

/**
 * Die wirksame Konfiguration einer Seite: Extension-Konfiguration, überlagert von den Site-Settings.
 *
 * Unveränderlich; alle Werte sind beim Erzeugen auf erlaubte Werte gebracht. Ein unbekannter Modus oder
 * Ausfallmodus fällt auf den Standard zurück (durchsetzen bzw. fail-open), nie still auf „aus“.
 */
final class Settings
{
    public const MODE_ENFORCE = 'enforce';
    public const MODE_OBSERVE = 'observe';

    public const FAILURE_OPEN = 'open';
    public const FAILURE_CLOSED = 'closed';

    public const REGION_DEFAULT = 'default';
    public const REGION_EU = 'eu';

    private const BASE_URLS = [
        self::REGION_DEFAULT => 'https://api.silentshield.io',
        self::REGION_EU => 'https://api-eu.silentshield.io',
    ];

    private const DEFAULT_TIMEOUT = 5;
    private const MAX_TIMEOUT = 30;

    public function __construct(
        public readonly string $siteKey,
        public readonly string $serverSecret,
        public readonly string $apiBaseUrl,
        public readonly string $mode,
        public readonly string $failureMode,
        public readonly int $timeout,
    ) {
    }

    /**
     * Baut die Einstellungen aus einer flachen Liste (Schlüssel wie in ext_conf_template.txt).
     *
     * @param array<string, mixed> $values
     */
    public static function fromArray(array $values): self
    {
        $region = self::stringValue($values, 'apiRegion');
        $baseUrl = rtrim(self::stringValue($values, 'apiBaseUrl'), '/');
        if ($baseUrl === '') {
            $baseUrl = self::BASE_URLS[$region] ?? self::BASE_URLS[self::REGION_DEFAULT];
        } elseif (!self::isValidBaseUrl($baseUrl)) {
            // Eine ungültige eigene Adresse wird NICHT still durch den Standard ersetzt: dann liefe die Prüfung gegen
            // einen Endpunkt, den niemand gewählt hat. Leer heißt: nicht eingerichtet (Widget aus, Prüfung nach
            // Ausfallmodus).
            $baseUrl = '';
        }

        $mode = self::stringValue($values, 'mode');
        $failureMode = self::stringValue($values, 'failureMode');
        $timeout = (int) ($values['timeout'] ?? 0);
        if ($timeout <= 0) {
            $timeout = self::DEFAULT_TIMEOUT;
        }

        return new self(
            siteKey: self::stringValue($values, 'siteKey'),
            serverSecret: self::stringValue($values, 'serverSecret'),
            apiBaseUrl: $baseUrl,
            mode: $mode === self::MODE_OBSERVE ? self::MODE_OBSERVE : self::MODE_ENFORCE,
            failureMode: $failureMode === self::FAILURE_CLOSED ? self::FAILURE_CLOSED : self::FAILURE_OPEN,
            timeout: min($timeout, self::MAX_TIMEOUT),
        );
    }

    public function isEnforcing(): bool
    {
        return $this->mode === self::MODE_ENFORCE;
    }

    public function failsOpen(): bool
    {
        return $this->failureMode === self::FAILURE_OPEN;
    }

    /** Das Widget braucht nur den öffentlichen Site-Key. */
    public function hasWidget(): bool
    {
        return $this->siteKey !== '' && $this->apiBaseUrl !== '';
    }

    /** Die Serverprüfung braucht das Geheimnis. */
    public function canVerify(): bool
    {
        return $this->serverSecret !== '' && $this->apiBaseUrl !== '';
    }

    public function verifyUrl(): string
    {
        return $this->apiBaseUrl . '/v1/verify';
    }

    public function widgetScriptUrl(): string
    {
        return $this->apiBaseUrl . '/client.js?k=' . rawurlencode($this->siteKey);
    }

    /** Herkunft der API für die Content-Security-Policy (Schema, Host, Port). */
    public function apiOrigin(): string
    {
        $parts = parse_url($this->apiBaseUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }
        $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
        if (isset($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
        return $origin;
    }

    /**
     * Fingerabdruck der prüfrelevanten Werte (ohne das Geheimnis im Klartext), damit ein Ergebnis-Zwischenspeicher
     * nie ein Urteil einer anderen Konfiguration wiederverwendet.
     */
    public function fingerprint(): string
    {
        return hash('sha256', implode("\n", [
            $this->serverSecret,
            $this->apiBaseUrl,
            $this->mode,
            $this->failureMode,
        ]));
    }

    /**
     * Gleiche Regel wie das PHP-SDK für verify_url: https, http nur für localhost, 127.0.0.1 und [::1] (Tests).
     * Dazu nur Schema, Host und Port — kein Pfad, keine Anfrage, keine Zugangsdaten.
     */
    public static function isValidBaseUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || (($parts['path'] ?? '') !== '')) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return false;
        }
        return $scheme === 'https'
            || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true));
    }

    /** @param array<string, mixed> $values */
    private static function stringValue(array $values, string $key): string
    {
        $value = $values[$key] ?? '';
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
