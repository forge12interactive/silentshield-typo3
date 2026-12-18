<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Form\Element;

use TYPO3\CMS\Form\Domain\Model\FormElements\GenericFormElement;

/**
 * Formularelement „SilentShield“.
 *
 * Hängt den Prüf-Validator beim Erzeugen selbst an. Anders als ein vorbelegter Validator im Form-Editor lässt er
 * sich so nicht versehentlich entfernen — ein Element, das sichtbar „SilentShield“ heißt und nichts prüft, wäre der
 * gefährlichste Zustand. Steht der Validator zusätzlich in der Formulardefinition, prüft SubmissionGuard die Nonce
 * trotzdem nur einmal.
 */
class SilentShieldElement extends GenericFormElement
{
    public const VALIDATOR_IDENTIFIER = 'SilentShield';

    public function initializeFormElement()
    {
        parent::initializeFormElement();
        // SIL-2786: Die Kennung des Formulars (zur Laufzeit, mit Inhaltselement-UID) bindet das Urteil an genau dieses
        // Formular; das Partial setzt denselben Namen als data-ss-form für das Widget.
        $this->createValidator(self::VALIDATOR_IDENTIFIER, [
            'formIdentifier' => $this->getRootForm()->getIdentifier(),
        ]);
    }
}
