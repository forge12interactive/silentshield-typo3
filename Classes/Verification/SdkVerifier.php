<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Verification;

use Forge12\Silentshield\Configuration\Settings;

/**
 * Prüfung über das PHP-SDK (`forge12interactive/silentshield-sdk`, POST /v1/verify).
 *
 * Das SDK läuft hier immer fail-closed (`fail_open_on` leer): ob ein Ausfall durchgelassen wird, entscheidet
 * SubmissionGuard nach der Einstellung der Seite — an EINER Stelle, damit Beobachten und Ausfallmodus nicht doppelt
 * und widersprüchlich wirken.
 *
 * 🔴 SIL-2747 (Sicherheitsreview 02.12.2026): Fehlt das SDK (ZIP-/TER-Installation ohne beigelegtes SDK) oder ist es
 * nicht lauffähig (\Error, etwa fehlende PHP-Erweiterung curl), ist das ein Fehler der Installation und KEIN Ausfall
 * des Dienstes: `sdk_unavailable`, im Modus „durchsetzen“ abgewiesen. Vorher wurde jedes \Throwable zu `transport`,
 * und mit fail-open ging auf einer solchen Installation jede Absendung ungeprüft durch.
 */
class SdkVerifier implements VerifierInterface
{
    /** Klasse des SDK-Clients; nur Tests setzen eine andere (fehlende oder kaputte Klasse). */
    private readonly string $clientClass;

    public function __construct(?string $clientClass = null)
    {
        // Als Text, nicht als `Client::class` mit use: diese Klasse muss auch laden, wenn das SDK fehlt.
        $this->clientClass = $clientClass ?? 'SilentShield\\Client';
    }

    public function verify(string $nonce, Settings $settings, string $formKey = ''): VerifyOutcome
    {
        if (!$settings->canVerify()) {
            return VerifyOutcome::failed(VerifyOutcome::FAILURE_CONFIGURATION);
        }
        if (!class_exists($this->clientClass)) {
            return VerifyOutcome::failed(VerifyOutcome::FAILURE_SDK_UNAVAILABLE);
        }
        try {
            $client = new ($this->clientClass)($settings->serverSecret, [
                'verify_url' => $settings->verifyUrl(),
                'verify_timeout' => $settings->timeout,
                'fail_open_on' => [],
            ]);
            // SIL-2786: drittes Argument erst im aktuellen SDK; ein älteres verwirft es still (prüft ohne Bindung).
            if ($client->verify($nonce, null, $formKey !== '' ? $formKey : null)) {
                return VerifyOutcome::human();
            }
            return VerifyOutcome::failed((string) $client->lastFailure());
        } catch (\InvalidArgumentException) {
            // Ungültige Endpunkt-Adresse (das SDK prüft https bzw. Loopback).
            return VerifyOutcome::failed(VerifyOutcome::FAILURE_CONFIGURATION);
        } catch (\Error) {
            // Undefinierte Funktion/Methode, Typfehler: das SDK ist auf dieser Installation nicht lauffähig.
            return VerifyOutcome::failed(VerifyOutcome::FAILURE_SDK_UNAVAILABLE);
        } catch (\Throwable) {
            return VerifyOutcome::failed(VerifyOutcome::FAILURE_TRANSPORT);
        }
    }
}
