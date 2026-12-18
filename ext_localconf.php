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

    // Formular-Konfiguration für Frontend und Form-Editor. TYPO3 12/13: Registrierung per TypoScript. Ab TYPO3 14.2
    // findet EXT:form die Konfiguration selbst (Configuration/Form/SilentShield/config.yaml); die TypoScript-
    // Registrierung ist dort veraltet und fällt in 15.0 weg, deshalb entfällt sie ab Hauptversion 14.
    if ((new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion() < 14) {
        $yaml = 'EXT:silentshield/Configuration/Yaml/FormSetup.yaml';
        \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTypoScriptSetup(
            'plugin.tx_form.settings.yamlConfigurations.1764662400 = ' . $yaml . "\n"
            . 'module.tx_form.settings.yamlConfigurations.1764662400 = ' . $yaml
        );
    }
})();
