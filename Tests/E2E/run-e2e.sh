#!/bin/sh
# Fährt die Playwright-Matrix gegen den E2E-Container (Name in $CONTAINER, Projekt in $PROJECT):
#   durchsetzen + fail-open, durchsetzen + fail-closed, beobachten — jeweils mit laufender Attrappe —,
#   dazu API-Ausfall (Attrappe aus) mit fail-open und fail-closed.
# Voraussetzung: Container läuft, setup-instance.sh ist gelaufen, Tests/E2E/node_modules zeigt auf ein
# node_modules mit @playwright/test.
set -eu
CONTAINER=${CONTAINER:-ss-typo3-e2e}
PROJECT=${PROJECT:-/var/www/t3}
PKG=${PKG:-/var/www/packages}
HERE=$(cd "$(dirname "$0")" && pwd)

status=0
for combo in "enforce open up" "enforce closed up" "observe open up" "enforce open down" "enforce closed down"; do
  set -- $combo
  MSYS_NO_PATHCONV=1 docker exec "$CONTAINER" sh "$PKG/typo3/Tests/E2E/start-servers.sh" "$PROJECT" "$PKG" "$1" "$2" "$3"
  down=0
  [ "$3" = "down" ] && down=1
  (cd "$HERE" && E2E_MODE=$1 E2E_FAILURE_MODE=$2 E2E_STUB_DOWN=$down node node_modules/@playwright/test/cli.js test -c playwright.config.mjs) || status=1
done
exit $status
