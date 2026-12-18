<?php

declare(strict_types=1);

defined('TYPO3') or die();

(static function (): void {
    // Klassische Installation (ZIP/TER, ohne Composer): das PHP-SDK liegt dann der Erweiterung bei. In einer
    // Composer-Installation kommt es als Abhängigkeit und diese Zeilen tun nichts.
    if (!class_exists(\SilentShield\Client::class)) {
        $bundled = __DIR__ . '/Resources/Private/PHP/silentshield-sdk/src/Client.php';
        if (is_file($bundled)) {
            require_once $bundled;
        }
    }

    // Formular-Konfiguration für Frontend und Form-Editor (TYPO3 12 und 13).
    $yaml = 'EXT:silentshield/Configuration/Yaml/FormSetup.yaml';
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTypoScriptSetup(
        'plugin.tx_form.settings.yamlConfigurations.1764662400 = ' . $yaml . "\n"
        . 'module.tx_form.settings.yamlConfigurations.1764662400 = ' . $yaml
    );
})();
