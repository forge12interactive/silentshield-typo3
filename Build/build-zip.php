<?php

/**
 * Baut das Installationspaket für die klassische Installation (Extension Manager „Erweiterung hochladen“ bzw. TER):
 * dist/silentshield_<version>.zip — die Dateien der Erweiterung liegen an der Wurzel des ZIP, wie TYPO3 es erwartet.
 *
 * 🔴 SIL-2747: Ohne Composer kommt das PHP-SDK nicht als Abhängigkeit mit. Fehlte es, wies die Erweiterung jede
 * Absendung ab (vorher: ließ sie ungeprüft durch). Dieses Skript legt das SDK deshalb bei:
 * sdks/php/src/*.php → Resources/Private/PHP/silentshield-sdk/src/ (abhängigkeitsfrei, nur ext-curl/ext-sodium/
 * ext-json). Geladen wird es über `autoload` in ext_emconf.php, hilfsweise über ext_localconf.php.
 * Quelle ist das SDK im selben Repo, nicht Packagist — so prüfen die Tests genau die Fassung, die ausgeliefert wird.
 *
 * Aufruf:  php integrations/typo3/Build/build-zip.php [--sdk=<SDK-Verzeichnis>] [--out=<Zielverzeichnis>]
 *          Standard: --sdk=../../sdks/php (relativ zur Erweiterung), --out=dist/
 * Ausgabe: Pfad des ZIP auf stdout; Exit-Code ≠ 0 bei jedem Fehler.
 */

declare(strict_types=1);

$extDir = dirname(__DIR__);
$options = getopt('', ['sdk:', 'out:']);
$sdkDir = rtrim((string) ($options['sdk'] ?? $extDir . '/../../sdks/php'), '/\\');
$outDir = rtrim((string) ($options['out'] ?? $extDir . '/dist'), '/\\');

$fail = static function (string $message): never {
    fwrite(STDERR, $message . "\n");
    exit(1);
};

if (!class_exists(ZipArchive::class)) {
    $fail('ext-zip is missing');
}
if (!is_file($sdkDir . '/src/Client.php')) {
    $fail("PHP SDK not found: {$sdkDir}/src/Client.php");
}

// SIL-2790 (TER): Lizenztext (GPL-2.0-or-later) gehört in die Erweiterung und ins ZIP; der Extension-Key steht in
// composer.json und muss der reservierte TER-Schlüssel sein.
if (!is_file($extDir . '/LICENSE') || !str_contains((string) file_get_contents($extDir . '/LICENSE'), 'GNU GENERAL PUBLIC LICENSE')) {
    $fail('LICENSE (GNU GPL text) is missing in the extension');
}
$composer = json_decode((string) file_get_contents($extDir . '/composer.json'), true);
if (!is_array($composer) || ($composer['extra']['typo3/cms']['extension-key'] ?? '') !== 'silentshield'
    || ($composer['license'] ?? '') !== 'GPL-2.0-or-later') {
    $fail('composer.json: extension-key must be "silentshield" and license "GPL-2.0-or-later"');
}

// Version der Erweiterung aus ext_emconf.php (ohne sie auszuführen).
$emconf = (string) file_get_contents($extDir . '/ext_emconf.php');
if (!preg_match("/'version'\s*=>\s*'(\d+\.\d+\.\d+)'/", $emconf, $m)) {
    $fail('no valid version in ext_emconf.php');
}
$version = $m[1];

// Das SDK muss ohne fremde Dateien laufen und die Fassung haben, die composer.json verlangt (^1.6; seit SIL-3103
// trägt das SDK im Repo 1.6.0). Zusätzlich zählt die Fähigkeit selbst: Client::formKeyForMarker (SIL-2893; ohne sie
// hätte das Paket keine Formularbindung).
$sdkVersion = '';
$sdkHasFormKey = false;
$sdkFiles = array_map('basename', glob($sdkDir . '/src/*.php') ?: []);
foreach (glob($sdkDir . '/src/*.php') ?: [] as $file) {
    $code = (string) file_get_contents($file);
    // Erlaubt ist nur das Nachladen einer mitgelieferten Nachbardatei (Enforcer.php → Client.php).
    preg_match_all('/^\s*(?:require|include)(?:_once)?\b(.*)$/m', $code, $loads);
    foreach ($loads[1] as $target) {
        if (preg_match("#^\s*__DIR__\s*\.\s*'/([A-Za-z0-9_]+\.php)'\s*;#", $target, $tm) !== 1 || !in_array($tm[1], $sdkFiles, true)) {
            $fail(basename($file) . ' loads a file that is not bundled — adjust the bundling');
        }
    }
    if (preg_match("/public const VERSION\s*=\s*'([^']+)'/", $code, $vm) === 1) {
        $sdkVersion = $vm[1];
    }
    if (preg_match('/public static function formKeyForMarker\s*\(/', $code) === 1) {
        $sdkHasFormKey = true;
    }
}
if ($sdkVersion === '' || version_compare($sdkVersion, '1.6.0', '<') || version_compare($sdkVersion, '2.0.0', '>=')) {
    $fail("SDK version {$sdkVersion} does not match ^1.6");
}
if (!$sdkHasFormKey) {
    $fail("SDK {$sdkVersion} has no Client::formKeyForMarker — use SDK 1.6 or newer");
}

// Was in das Paket gehört. Tests, Build-Werkzeug, .Build/ und dist/ bleiben draußen.
$entries = ['Classes', 'Configuration', 'Documentation', 'Resources', 'composer.json', 'ext_emconf.php', 'ext_localconf.php',
    'ext_conf_template.txt', 'README.md', 'CHANGELOG.md', 'LICENSE'];
$bundledPrefix = 'Resources/Private/PHP/silentshield-sdk/';

if (!is_dir($outDir) && !mkdir($outDir, 0777, true) && !is_dir($outDir)) {
    $fail("cannot create {$outDir}");
}
$zipPath = $outDir . "/silentshield_{$version}.zip";
if (is_file($zipPath)) {
    unlink($zipPath);
}
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
    $fail("cannot write {$zipPath}");
}

$addFile = static function (string $source, string $target) use ($zip, $fail): void {
    if (!$zip->addFile($source, $target)) {
        $fail("cannot add {$target}");
    }
};

foreach ($entries as $entry) {
    $path = $extDir . '/' . $entry;
    if (is_file($path)) {
        $addFile($path, $entry);
        continue;
    }
    if (!is_dir($path)) {
        continue;
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $relative = $entry . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($path) + 1));
        // Ein von Hand abgelegtes SDK im Arbeitsverzeichnis zählt nicht — beigelegt wird die geprüfte Fassung.
        if (str_starts_with($relative, $bundledPrefix)) {
            continue;
        }
        $addFile($file->getPathname(), $relative);
    }
}

foreach (glob($sdkDir . '/src/*.php') ?: [] as $file) {
    $addFile($file, $bundledPrefix . 'src/' . basename($file));
}
$addFile($sdkDir . '/composer.json', $bundledPrefix . 'composer.json');
foreach (['LICENSE', 'README.md'] as $doc) {
    if (is_file($sdkDir . '/' . $doc)) {
        $addFile($sdkDir . '/' . $doc, $bundledPrefix . $doc);
    }
}
// SIL-2790: Das SDK steht unter MIT (sdks/php/composer.json) und hat im Repo keine eigene LICENSE-Datei. Der
// Lizenztext muss mit dem beigelegten Code ausgeliefert werden — derselbe Text wie im Joomla-Paket.
if (!is_file($sdkDir . '/LICENSE')) {
    $sdkComposer = json_decode((string) file_get_contents($sdkDir . '/composer.json'), true);
    if (!is_array($sdkComposer) || ($sdkComposer['license'] ?? '') !== 'MIT') {
        $fail('SDK licence is not MIT — adjust the bundled licence text');
    }
    if (!$zip->addFromString($bundledPrefix . 'LICENSE-MIT.txt', <<<'MIT_TEXT'
MIT License

Copyright (c) forge12 interactive

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.

MIT_TEXT)) {
        $fail('cannot add the SDK licence');
    }
}

if (!$zip->close()) {
    $fail("cannot finish {$zipPath}");
}
echo $zipPath, "\n";
