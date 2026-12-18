<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Verification;

use Forge12\Silentshield\Configuration\Settings;

/** Fragt den Dienst nach dem Urteil zu einer Nonce. Wirft nie; Fehler stehen im Ergebnis. */
interface VerifierInterface
{
    /**
     * @param string $formKey `form_key` des geprüften Formulars (SIL-2786); leer = ohne Bindung, der Rumpf der Anfrage
     *                        bleibt dann wie bisher
     */
    public function verify(string $nonce, Settings $settings, string $formKey = ''): VerifyOutcome;
}
