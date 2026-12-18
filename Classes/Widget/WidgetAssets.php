<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Widget;

use Forge12\Silentshield\Configuration\Settings;
use TYPO3\CMS\Core\Page\AssetCollector;

/**
 * Bindet das Widget (client.js) über den AssetCollector ein — als externes Skript, kein Inline-Code.
 *
 * - `useNonce`: TYPO3 setzt die CSP-Nonce der Seite, wenn die Content-Security-Policy aktiv ist.
 * - `crossorigin="anonymous"` und `referrerpolicy="origin"` wie in der SilentShield-Doku: ohne Origin kann der
 *   Dienst die Domainbindung des Site-Keys nicht prüfen und client.js antwortet 403.
 * - `defer`: blockiert den Seitenaufbau nicht.
 */
class WidgetAssets
{
    public const IDENTIFIER = 'silentshield-widget';

    public function __construct(private readonly AssetCollector $assetCollector)
    {
    }

    /**
     * Den Formularnamen (`data-ss-form`) liest das Widget direkt aus dem Partial im Formular (SIL-2905); ein eigenes
     * Skript davor gibt es nicht mehr.
     *
     * @return bool true, wenn das Widget eingebunden wurde.
     */
    public function include(Settings $settings): bool
    {
        if (!$settings->hasWidget()) {
            return false;
        }
        $this->assetCollector->addJavaScript(
            self::IDENTIFIER,
            $settings->widgetScriptUrl(),
            [
                'defer' => 'defer',
                'crossorigin' => 'anonymous',
                'referrerpolicy' => 'origin',
            ],
            ['useNonce' => true],
        );
        return true;
    }
}
