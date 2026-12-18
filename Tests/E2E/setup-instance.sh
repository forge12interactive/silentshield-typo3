#!/bin/sh
# Richtet in einer TYPO3-Composer-Installation (im Container) die Erweiterung samt Testseite ein.
#
#   setup-instance.sh <Projektverzeichnis> <Paketverzeichnis> <HTTP-Port>
#
# <Paketverzeichnis> enthält typo3/ (diese Erweiterung) und sdk/ (sdks/php). Die API-Attrappe läuft im selben
# Container auf 127.0.0.1:8099 (das SDK erlaubt http nur für Loopback); der Browser erreicht sie über die
# Portweiterleitung unter derselben Adresse.
set -eu
PROJECT=$1
PKG=$2
PORT=$3

cd "$PROJECT"
# SIL-3103: Die Fassung des SDK kommt aus dem SDK selbst (Client::VERSION). Fest eingetragen stand hier 1.5.0, während
# die Erweiterung seit SIL-2893 ^1.6 verlangt — Composer hätte das SDK nie aufgelöst.
SDK_VERSION=$(sed -n "s/.*public const VERSION = '\([0-9][0-9.]*\)';.*/\1/p" "$PKG/sdk/src/Client.php")
[ -n "$SDK_VERSION" ] || { echo "no Client::VERSION in $PKG/sdk/src/Client.php" >&2; exit 1; }
composer config repositories.silentshield-typo3 path "$PKG/typo3"
composer config repositories.silentshield-sdk "{\"type\":\"path\",\"url\":\"$PKG/sdk\",\"options\":{\"symlink\":false,\"versions\":{\"forge12interactive/silentshield-sdk\":\"$SDK_VERSION\"}}}"
composer require -q --no-interaction 'forge12interactive/silentshield-typo3:@dev'

rm -rf var config/system/settings.php config/sites
vendor/bin/typo3 setup --no-interaction --force --driver=sqlite \
  --admin-username=e2e-admin --admin-user-password='E2e-Only-Passw0rd!' --admin-email=e2e@example.test \
  --project-name=silentshield-e2e --create-site="http://127.0.0.1:$PORT/" --server-type=other
vendor/bin/typo3 extension:setup

# Einstellungen der Erweiterung und CSP-Schalter (TYPO3 12) über additional.php — der Core hat kein
# configuration:set-Kommando. E2E_FAILURE_MODE/E2E_MODE steuern Ausfall- und Prüfmodus je Lauf.
cat > config/system/additional.php <<'PHP'
<?php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['silentshield'] = [
    'siteKey' => 'e2e-site-key',
    'serverSecret' => 'test-secret',
    'apiRegion' => 'default',
    'apiBaseUrl' => getenv('E2E_API_BASE') ?: 'http://127.0.0.1:8099',
    'mode' => getenv('E2E_MODE') ?: 'enforce',
    'failureMode' => getenv('E2E_FAILURE_MODE') ?: 'open',
    'timeout' => '3',
];
$GLOBALS['TYPO3_CONF_VARS']['SYS']['features']['security.frontend.enforceContentSecurityPolicy'] = true;
$GLOBALS['TYPO3_CONF_VARS']['SYS']['trustedHostsPattern'] = '.*';
PHP

# Testseite: TypoScript-Datensatz auf der Startseite, rendert das Formular aus den Fixtures.
php "$PKG/typo3/Tests/E2E/seed.php" "$PROJECT" "$PKG/typo3/Tests/E2E/Fixtures/e2e.typoscript"

# CSP im Frontend scharf schalten (TYPO3 12: Feature-Schalter in additional.php; 13: je Site in csp.yaml).
for site in config/sites/*/; do
  printf 'active: true\n' > "$site/csp.yaml"
done

vendor/bin/typo3 cache:flush
echo "setup done: $PROJECT"
