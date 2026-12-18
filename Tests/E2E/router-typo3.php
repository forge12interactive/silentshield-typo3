<?php

/**
 * Router für den eingebauten PHP-Server (nur E2E): vorhandene Dateien direkt ausliefern, alles andere an TYPO3.
 *
 *   php -S 0.0.0.0:8080 -t <projekt>/public Tests/E2E/router-typo3.php
 */

declare(strict_types=1);

$documentRoot = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/');
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if ($path !== '/' && !str_contains($path, '..') && is_file($documentRoot . $path)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $documentRoot . '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
require $documentRoot . '/index.php';
