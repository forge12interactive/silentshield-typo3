#!/usr/bin/env bash
# SIL-2957: legt composer.json auf eine TYPO3-Hauptversion und die PHP-Untergrenze fest, für die das Lockfile
# Build/ci/composer.typo3-<Hauptversion>.lock aufgelöst ist. Dieselbe Festlegung nutzen die CI (vor `composer install`)
# und update-locks.sh (vor `composer update`) — nur so stimmt der content-hash des Lockfiles mit composer.json überein,
# und `composer validate` meldet ein veraltetes Lockfile als Fehler.
# SIL-4420: Das PHP-SDK kommt in der veröffentlichten composer.json aus dem Paketverzeichnis (Packagist/GitHub). Im
# Monorepo löst die CI es aus sdks/php auf (dieselbe Fassung, die Build/build-zip.php ins ZIP legt); dieses Pfad-
# Repository wird hier gesetzt und gehört deshalb nicht in composer.json.
# Aufruf im Verzeichnis integrations/typo3:  Build/ci/pin-typo3.sh 12|13|14
set -euo pipefail

case "${1:-}" in
    12) typo3="^12.4"; php="8.1.0" ;;
    13) typo3="^13.4"; php="8.2.0" ;;
    14) typo3="^14.3"; php="8.2.0" ;;
    *) echo "usage: $0 12|13|14" >&2; exit 2 ;;
esac

composer config platform.php "$php"
composer config --json repositories.silentshield-sdk-local \
    '{"type":"path","url":"../../sdks/php","options":{"symlink":false,"versions":{"forge12interactive/silentshield-sdk":"1.6.0"}}}'
composer require --no-update --no-interaction \
    "typo3/cms-core:$typo3" "typo3/cms-extbase:$typo3" "typo3/cms-fluid:$typo3" "typo3/cms-form:$typo3"
composer require --dev --no-update --no-interaction "typo3/cms-reports:$typo3"
