#!/usr/bin/env bash
# SIL-2957: erzeugt die Lockfiles der CI neu (je TYPO3-Hauptversion eines). Die CI installiert nur noch aus diesen
# Dateien (`composer install`) statt bei jedem Lauf frisch aufzulösen; eine neue Fassung einer Abhängigkeit kommt nur
# über einen bewussten Lauf dieses Skripts und einen Commit der Lockfiles.
# Aufruf im Verzeichnis integrations/typo3:  Build/ci/update-locks.sh
# composer.json bleibt unverändert (Sicherung und Rückspielen); ext-intl fehlt lokal oft und wird deshalb beim
# Auflösen übergangen — in der CI ist sie gesetzt.
set -euo pipefail

cd "$(dirname "$0")/../.."
backup="$(mktemp)"
cp composer.json "$backup"
restore() { cp "$backup" composer.json; rm -f "$backup" composer.lock; }
trap restore EXIT

for major in 12 13 14; do
    cp "$backup" composer.json
    rm -f composer.lock
    Build/ci/pin-typo3.sh "$major"
    composer update --no-install --no-interaction --no-progress --ignore-platform-req=ext-intl
    cp composer.lock "Build/ci/composer.typo3-$major.lock"
done
