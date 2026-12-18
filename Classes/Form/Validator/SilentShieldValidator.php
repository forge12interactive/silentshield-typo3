<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Form\Validator;

use Forge12\Silentshield\Configuration\SettingsProvider;
use Forge12\Silentshield\Verification\Decision;
use Forge12\Silentshield\Verification\SubmissionGuard;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Extbase\Validation\Validator\AbstractValidator;

/**
 * EXT:form-Validator: prüft die Absendung beim Dienst.
 *
 * Die Nonce setzt das Widget als verstecktes Feld `behavior_nonce` direkt in das <form> — außerhalb des
 * EXT:form-Namensraums. Der Wert des Formularelements selbst ist deshalb bedeutungslos; gelesen wird der Rumpf der
 * Anfrage. Leere Werte prüft der Validator trotzdem (`acceptsEmptyValues = false`), sonst ließe Extbase die
 * Prüfung bei leerem Element still aus.
 */
class SilentShieldValidator extends AbstractValidator
{
    public const NONCE_FIELD = 'behavior_nonce';

    /** Marker-Präfix: `data-ss-form="typo3:<Formular-Kennung>"` (Partial SilentShield.html, SIL-2786). */
    public const FORM_MARKER_PREFIX = 'typo3:';

    /** @var bool */
    protected $acceptsEmptyValues = false;

    /**
     * `formIdentifier`: Kennung des Formulars zur Laufzeit (EXT:form, mit Inhaltselement-UID, etwa `contact-12`).
     * Setzt das Formularelement selbst (SilentShieldElement) — nie aus der Anfrage, die wählt der Besucher.
     *
     * @var array<string, array{0: mixed, 1: string, 2: string}>
     */
    protected $supportedOptions = [
        'formIdentifier' => ['', 'EXT:form identifier of the protected form (set by the form element)', 'string'],
    ];

    public function __construct(
        private readonly SubmissionGuard $guard,
        private readonly SettingsProvider $settingsProvider,
    ) {
    }

    protected function isValid(mixed $value): void
    {
        $request = $this->currentRequest();
        $decision = $this->guard->check(
            self::nonceFrom($request),
            $this->settingsProvider->forRequest($request),
            $this->formKey(),
        );
        if ($decision->allowed) {
            return;
        }
        [$key, $code] = match ($decision->reason) {
            Decision::REASON_NO_NONCE => ['validator.no_nonce', 1764662401],
            Decision::REASON_UNAVAILABLE => ['validator.unavailable', 1764662402],
            default => ['validator.rejected', 1764662403],
        };
        $this->addError($this->translateErrorMessage($key, 'silentshield'), $code);
    }

    /**
     * SIL-2786: `form_key` des geschützten Formulars, so wie das Widget ihn aus `data-ss-form` bildet. Leer, wenn die
     * Kennung fehlt (Validator ohne Formularelement) — dann prüft der Dienst wie bisher ohne Bindung.
     */
    public function formKey(): string
    {
        $identifier = trim((string) ($this->options['formIdentifier'] ?? ''));
        return $identifier === '' ? '' : self::formKeyForMarker(self::FORM_MARKER_PREFIX . $identifier);
    }

    /**
     * SIL-2893: den Schlüssel rechnet das PHP-SDK (`Client::formKeyForMarker`, ab SDK 1.6) — vorher trug die
     * Erweiterung eine eigene Kopie der Widget-Rechnung. Fehlt das SDK oder ist es älter, prüft der Dienst ohne
     * Bindung (wie bei einem Validator ohne Formularelement), statt die Absendung an einem fehlenden Aufruf scheitern
     * zu lassen; das fehlende SDK meldet die Prüfung selbst (SubmissionGuard) und der Statusbericht.
     *
     * @param class-string $clientClass nur für Tests austauschbar
     */
    public static function formKeyForMarker(string $marker, string $clientClass = \SilentShield\Client::class): string
    {
        if (!class_exists($clientClass) || !method_exists($clientClass, 'formKeyForMarker')) {
            return '';
        }
        return (string) $clientClass::formKeyForMarker($marker);
    }

    /** Liest die Nonce aus dem Rumpf der Anfrage (nie aus der Adresse). */
    public static function nonceFrom(?ServerRequestInterface $request): string
    {
        $body = $request?->getParsedBody();
        $value = is_array($body) ? ($body[self::NONCE_FIELD] ?? '') : '';
        return is_string($value) ? $value : '';
    }

    private function currentRequest(): ?ServerRequestInterface
    {
        // TYPO3 13 reicht die Anfrage an den Validator weiter, TYPO3 12 nicht.
        if (method_exists($this, 'getRequest')) {
            $request = $this->getRequest();
            if ($request instanceof ServerRequestInterface) {
                return $request;
            }
        }
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        return $request instanceof ServerRequestInterface ? $request : null;
    }
}
