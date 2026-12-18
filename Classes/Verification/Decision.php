<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Verification;

/** Ergebnis der Prüfung einer Absendung: durchlassen ja/nein und der Grund (für Fehlermeldung und Protokoll). */
final class Decision
{
    /** Der Dienst hat „human“ geurteilt. */
    public const REASON_HUMAN = 'human';
    /** Der Dienst hat nicht „human“ geurteilt (bot oder suspicious). */
    public const REASON_BOT = 'bot';
    /** Die Absendung trug keine (brauchbare) Nonce — das Widget lief nicht oder wurde umgangen. */
    public const REASON_NO_NONCE = 'no_nonce';
    /** Kein Urteil möglich (Ausfall, Schlüssel abgelehnt, nicht eingerichtet). */
    public const REASON_UNAVAILABLE = 'unavailable';

    private function __construct(
        public readonly bool $allowed,
        public readonly string $reason,
        public readonly string $failure,
        public readonly bool $observedOnly,
    ) {
    }

    public static function allow(string $reason, string $failure = '', bool $observedOnly = false): self
    {
        return new self(true, $reason, $failure, $observedOnly);
    }

    public static function reject(string $reason, string $failure = ''): self
    {
        return new self(false, $reason, $failure, false);
    }
}
