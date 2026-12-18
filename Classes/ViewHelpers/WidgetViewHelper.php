<?php

declare(strict_types=1);

namespace Forge12\Silentshield\ViewHelpers;

use Forge12\Silentshield\Configuration\SettingsProvider;
use Forge12\Silentshield\Widget\WidgetAssets;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * `<ss:widget />` — bindet das Widget für die aktuelle Site ein. Gibt nichts aus; ist kein Site-Key eingerichtet,
 * wird auch nichts eingebunden (die Serverprüfung entscheidet dann nach dem Ausfallmodus).
 */
final class WidgetViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function __construct(
        private readonly WidgetAssets $widgetAssets,
        private readonly SettingsProvider $settingsProvider,
    ) {
    }

    public function render(): string
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $this->widgetAssets->include(
            $this->settingsProvider->forRequest($request instanceof ServerRequestInterface ? $request : null)
        );
        return '';
    }
}
