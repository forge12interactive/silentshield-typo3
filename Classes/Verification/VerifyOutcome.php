<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Verification;

/**
 * Antwort des Dienstes, roh: Mensch ja/nein und — wenn nein — warum (Grund wie im PHP-SDK, `lastFailure()`).
 *
 * `bot` heißt: der Dienst hat geurteilt und nicht „human“ gesagt (auch `suspicious`). Alle anderen Gründe heißen:
 * kein Urteil. Welche davon ein Ausfall sind (Ausfallmodus) und welche nicht (429, fehlendes SDK), entscheidet
 * SubmissionGuard.
 */
final class VerifyOutcome
{
    public const FAILURE_NONE = '';
    // Gründe wie im PHP-SDK (`Client::FAILURE_*`), hier als Text — diese Klasse muss auch ohne SDK laden.
    public const FAILURE_BOT = 'bot';
    public const FAILURE_QUOTA_EXCEEDED = 'quota_exceeded';
    public const FAILURE_RATE_LIMITED = 'rate_limited';
    public const FAILURE_AUTH = 'auth';
    public const FAILURE_HTTP = 'http';
    public const FAILURE_TRANSPORT = 'transport';
    public const FAILURE_MALFORMED = 'malformed';
    /** Erweiterung nicht eingerichtet (Schlüssel/Geheimnis fehlt, ungültige Endpunkt-Adresse). */
    public const FAILURE_CONFIGURATION = 'configuration';
    /** Das PHP-SDK fehlt oder ist nicht lauffähig (Klasse fehlt, PHP-Erweiterung fehlt): Fehler der Installation. */
    public const FAILURE_SDK_UNAVAILABLE = 'sdk_unavailable';

    private function __construct(
        public readonly bool $human,
        public readonly string $failure,
    ) {
    }

    public static function human(): self
    {
        return new self(true, self::FAILURE_NONE);
    }

    public static function failed(string $failure): self
    {
        return new self(false, $failure === self::FAILURE_NONE ? 'unknown' : $failure);
    }

    /** Der Dienst hat ein Urteil gefällt (Mensch oder nicht). */
    public function isVerdict(): bool
    {
        return $this->human || $this->failure === self::FAILURE_BOT;
    }
}
