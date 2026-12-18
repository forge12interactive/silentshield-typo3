<?php

/**
 * Legt für den E2E-Lauf einen TypoScript-Datensatz (sys_template) auf der Startseite an und lässt
 * Formulardefinitionen aus den Fixtures zu. Nur für die Testinstanz (SQLite).
 *
 *   php seed.php <Projektverzeichnis> <TypoScript-Datei>
 */

declare(strict_types=1);

[$self, $project, $typoScriptFile] = $argv + [null, null, null];
if (!is_string($project) || !is_string($typoScriptFile)) {
    fwrite(STDERR, "usage: php seed.php <project> <typoscript>\n");
    exit(2);
}

$databases = glob($project . '/var/sqlite/*.sqlite') ?: [];
if ($databases === []) {
    fwrite(STDERR, "no SQLite database below $project/var/sqlite\n");
    exit(1);
}
$pdo = new PDO('sqlite:' . $databases[0]);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$rootPage = (int) $pdo->query('SELECT uid FROM pages WHERE pid = 0 AND deleted = 0 ORDER BY uid LIMIT 1')->fetchColumn();
if ($rootPage === 0) {
    fwrite(STDERR, "no root page\n");
    exit(1);
}

$setup = (string) file_get_contents($typoScriptFile)
    . "\nplugin.tx_form.settings.yamlConfigurations.1764662499 = EXT:silentshield/Tests/E2E/Fixtures/E2eFormSetup.yaml\n";

$pdo->exec('DELETE FROM sys_template');
// EXT:form bringt seine Grundkonfiguration als statisches Template mit; ohne es fehlt z. B. der Typ "Page".
$insert = $pdo->prepare('INSERT INTO sys_template (pid, title, root, clear, config, include_static_file, tstamp, crdate) VALUES (?, ?, 1, 3, ?, ?, ?, ?)');
$insert->execute([$rootPage, 'SilentShield E2E', $setup, 'EXT:form/Configuration/TypoScript/', time(), time()]);
echo "sys_template on page $rootPage\n";
