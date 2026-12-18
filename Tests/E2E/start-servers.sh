#!/bin/sh
# Startet im Container (neu): API-Attrappe auf :8099 und TYPO3 auf :8080 mit E2E_MODE/E2E_FAILURE_MODE.
#
#   start-servers.sh <Projektverzeichnis> <Paketverzeichnis> <mode> <failureMode> [up|down]
#
# "down" lässt die Attrappe aus (API-Ausfall: nichts hört auf :8099).
set -eu
PROJECT=$1
PKG=$2
MODE=$3
FAILURE=$4
STUB=${5:-up}

pkill -f 'php -S 0.0.0.0:8080' 2>/dev/null || true
pkill -f 'php -S 0.0.0.0:8099' 2>/dev/null || true
sleep 1
if [ "$STUB" = "up" ]; then
  nohup php -S 0.0.0.0:8099 "$PKG/typo3/Tests/Fixtures/ApiStub/router.php" < /dev/null > /tmp/stub.log 2>&1 &
fi
cd "$PROJECT"
vendor/bin/typo3 cache:flush > /dev/null
E2E_MODE=$MODE E2E_FAILURE_MODE=$FAILURE PHP_CLI_SERVER_WORKERS=4 \
  nohup php -S 0.0.0.0:8080 -t public "$PKG/typo3/Tests/E2E/router-typo3.php" < /dev/null > /tmp/t3.log 2>&1 &
sleep 2
echo "servers up: mode=$MODE failure=$FAILURE stub=$STUB"
