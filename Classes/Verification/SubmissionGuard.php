<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Verification;

use Forge12\Silentshield\Configuration\Settings;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Die Prüfregel für eine Absendung — unabhängig von EXT:form, damit sie für weitere Formular-Erweiterungen
 * (powermail) dieselbe bleibt.
 *
 * Regeln:
 *  1. Urteil „human“ → durchlassen.
 *  2. Urteil „bot“/„suspicious“ → im Modus „durchsetzen“ abweisen, im Modus „beobachten“ durchlassen und protokollieren.
 *     Ein Urteil wird NIE vom Ausfallmodus durchgewunken.
 *  3. Keine Nonce → der Dienst wird trotzdem gefragt. Antwortet er (Urteil „missing nonce“), gilt Regel 2 —
 *     das Widget wurde umgangen. Ist er nicht erreichbar, gilt Regel 4 — das Widget konnte gar nicht laden.
 *  4. Kein Urteil wegen AUSFALL (Netz/Zeitüberschreitung, 5xx, unlesbare Antwort, Schlüssel abgewiesen (401),
 *     Kontingent erschöpft, nicht eingerichtet) → Ausfallmodus: fail-open lässt durch, fail-closed weist ab.
 *  5. Jeder andere Grund (429 rate_limited, fehlendes oder kaputtes PHP-SDK, Unbekanntes) ist KEIN Ausfall → im
 *     Modus „durchsetzen“ immer abweisen, unabhängig vom Ausfallmodus.
 *  Im Modus „beobachten“ wird nie abgewiesen.
 *
 * Je Anfrage wird eine Nonce nur EINMAL beim Dienst geprüft (Zwischenspeicher je Nonce und Konfiguration): steht
 * der Validator doppelt am Formular, darf die zweite Prüfung nicht an einer verbrauchten Nonce scheitern.
 */
class SubmissionGuard
{
    /** Längste Nonce, die an den Dienst geht; alles darüber ist keine Nonce des Widgets. */
    public const MAX_NONCE_LENGTH = 512;

    /**
     * Gründe, die einen AUSFALL bedeuten und deshalb dem Ausfallmodus folgen. Keiner davon lässt sich von einem
     * Besucher auslösen. Bewusst NICHT dabei: `rate_limited` (429) — diesen Topf füllt jeder, der oft genug absendet.
     */
    private const OUTAGE_FAILURES = [
        VerifyOutcome::FAILURE_TRANSPORT,
        VerifyOutcome::FAILURE_HTTP,
        VerifyOutcome::FAILURE_MALFORMED,
        VerifyOutcome::FAILURE_AUTH,
        VerifyOutcome::FAILURE_QUOTA_EXCEEDED,
        VerifyOutcome::FAILURE_CONFIGURATION,
    ];

    /** @var array<string, Decision> */
    private array $decisions = [];

    private LoggerInterface $logger;

    public function __construct(
        private readonly VerifierInterface $verifier,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @param string $formKey `form_key` des geprüften Formulars (SIL-2786). Nicht Teil des Zwischenspeichers: eine Nonce
     *                        geht je Anfrage nur einmal an den Dienst, die erste Prüfung (das Element selbst) gewinnt.
     */
    public function check(string $nonce, Settings $settings, string $formKey = ''): Decision
    {
        $nonce = trim($nonce);
        $cacheKey = hash('sha256', $settings->fingerprint() . "\n" . $nonce);
        return $this->decisions[$cacheKey] ??= $this->decide($nonce, $settings, $formKey);
    }

    private function decide(string $nonce, Settings $settings, string $formKey): Decision
    {
        // Eine überlange Nonce stammt nicht vom Widget: sie geht als leere Nonce an den Dienst.
        if (strlen($nonce) > self::MAX_NONCE_LENGTH) {
            $nonce = '';
        }

        // 🔴 Auch OHNE Nonce wird der Dienst gefragt (Regel des Orchestrators, 02.12.2026): fällt die API aus, lädt das
        // Widget nicht, und dessen Failopen gibt das Formular nach 8 s ohne Nonce frei. Ein pauschales „keine Nonce →
        // ablehnen“ legte dann bei jedem API-Ausfall alle Formulare des Kunden still. So entscheidet die Antwort:
        // antwortet der Dienst (400 „missing nonce“ trägt ein Urteil) → abweisen; ist er nicht erreichbar → Ausfallmodus.
        // Bei fail-closed fiele beides auf Abweisen (Urteil wie Ausfall) — dann ohne Aufruf.
        if ($nonce === '' && $settings->isEnforcing() && !$settings->failsOpen()) {
            return Decision::reject(Decision::REASON_NO_NONCE);
        }
        // Ein 401 („Schlüssel/Geheimnis abgewiesen“) ist KEIN Urteil über die Nonce: das SDK meldet ihn als `auth`,
        // er läuft unten in den Ausfallmodus — sonst sperrte ein falsch eingetragenes Geheimnis alle Formulare.
        $outcome = $this->verifier->verify($nonce, $settings, $formKey);
        if ($outcome->human) {
            return Decision::allow(Decision::REASON_HUMAN);
        }
        if ($outcome->failure === VerifyOutcome::FAILURE_BOT) {
            $reason = $nonce === '' ? Decision::REASON_NO_NONCE : Decision::REASON_BOT;
            return $this->onVerdictAgainst($reason, $outcome->failure, $settings);
        }

        // 🔴 SIL-2747 (Sicherheitsreview 02.12.2026): NUR ein echter Ausfall folgt dem Ausfallmodus. Vorher galt jeder
        // Grund außer „bot“ als Ausfall — ein Angreifer füllte mit Absendungen ohne (oder mit erfundener) Nonce den
        // Rate-Topf des Schlüssels, der Dienst antwortete 429 rate_limited, und fail-open ließ danach jeden Bot durch.
        if (in_array($outcome->failure, self::OUTAGE_FAILURES, true)) {
            return $this->onOutage($outcome->failure, $settings);
        }

        // Alles andere (rate_limited, fehlendes/kaputtes SDK, unbekannter Grund) wird nie durchgewunken.
        $context = ['failure' => $outcome->failure, 'mode' => $settings->mode];
        if ($outcome->failure === VerifyOutcome::FAILURE_SDK_UNAVAILABLE) {
            // Ein Fehler der Installation, kein Ausfall des Dienstes: laut melden, nicht still durchlassen.
            $this->logger->error('SilentShield cannot check submissions: the PHP SDK (SilentShield\Client) is missing or broken. Install the extension via Composer or use the release ZIP, which bundles the SDK in Resources/Private/PHP/silentshield-sdk. Submissions are rejected (mode {mode}).', $context);
        } else {
            $this->logger->warning('SilentShield could not check a submission ({failure}); this is not an outage, so the failure mode does not apply (mode {mode}).', $context);
        }
        if (!$settings->isEnforcing()) {
            return Decision::allow(Decision::REASON_UNAVAILABLE, $outcome->failure, true);
        }
        return Decision::reject(Decision::REASON_UNAVAILABLE, $outcome->failure);
    }

    /** Kein Urteil, weil der Dienst gestört ist: Ausfallmodus der Seite. */
    private function onOutage(string $failure, Settings $settings): Decision
    {
        // Sichtbar machen, auch wenn durchgelassen wird — sonst steht das Formular still ungeschützt da.
        if (!$settings->isEnforcing() || $settings->failsOpen()) {
            $this->logger->warning('SilentShield could not check a submission ({failure}); let through ({mode}, failure mode {failureMode}).', [
                'failure' => $failure,
                'mode' => $settings->mode,
                'failureMode' => $settings->failureMode,
            ]);
            return Decision::allow(Decision::REASON_UNAVAILABLE, $failure, !$settings->isEnforcing());
        }
        $this->logger->warning('SilentShield could not check a submission ({failure}); rejected (failure mode closed).', [
            'failure' => $failure,
        ]);
        return Decision::reject(Decision::REASON_UNAVAILABLE, $failure);
    }

    private function onVerdictAgainst(string $reason, string $failure, Settings $settings): Decision
    {
        if ($settings->isEnforcing()) {
            return Decision::reject($reason, $failure);
        }
        $this->logger->notice('SilentShield observe mode: submission would have been rejected ({reason}).', [
            'reason' => $reason,
        ]);
        return Decision::allow($reason, $failure, true);
    }
}
