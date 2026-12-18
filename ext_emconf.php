<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'SilentShield',
    'description' => 'Invisible bot protection for EXT:form forms: the SilentShield widget measures behaviour in the browser, the extension checks the verdict server-side on submit.',
    'category' => 'fe',
    'author' => 'Forge12 Interactive',
    'author_email' => 'info@forge12.com',
    'author_company' => 'Forge12 Interactive',
    'state' => 'beta',
    'version' => '0.1.0',
    'constraints' => [
        'depends' => [
            'typo3' => '12.4.0-13.4.99',
            'form' => '12.4.0-13.4.99',
        ],
        'conflicts' => [],
        // SIL-2792: Statusbericht im Modul „Berichte“ (Classes/Report/StatusReport.php); ohne EXT:reports entfällt er.
        'suggests' => [
            'reports' => '12.4.0-13.4.99',
        ],
    ],
    'autoload' => [
        'psr-4' => [
            'Forge12\\Silentshield\\' => 'Classes/',
            // Klassische Installation (ZIP/TER): das beigelegte PHP-SDK (Build/build-zip.php). Composer liest das nicht.
            'SilentShield\\' => 'Resources/Private/PHP/silentshield-sdk/src/',
        ],
    ],
];
