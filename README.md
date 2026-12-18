# SilentShield für TYPO3 (`EXT:silentshield`)

Unsichtbarer Bot-Schutz für Formulare aus **EXT:form**: Das SilentShield-Widget misst im Browser das Verhalten
(kein Rätsel, kein Klick), die Erweiterung fragt beim Absenden auf Ihrem Server nach, ob ein Mensch abgesendet hat
(`POST /v1/verify`), und weist Bots mit einer Formular-Fehlermeldung ab.

- TYPO3 **12.4 LTS** und **13.4 LTS**, PHP 8.1+ (TYPO3 13: 8.2+)
- Serverprüfung über das PHP-SDK `forge12interactive/silentshield-sdk` (ab 1.6: rechnet auch den Formularschlüssel, SIL-2893)
- Extension-Key `silentshield`, Composer-Paket `forge12interactive/silentshield-typo3`

> Hinweis zu TYPO3 12.4: Die freie Pflege von 12.4 ist beendet; alle öffentlichen 12.4-Releases tragen
> Sicherheitshinweise (Composer blockiert sie ohne ELTS-Zugang). Die Erweiterung läuft dort (getestet mit 12.4.45),
> empfohlen ist 13.4.

## Installation

### Composer (empfohlen)

Das PHP-SDK wird (noch) nicht über Packagist verteilt, sondern aus seinem GitHub-Repository:

```bash
composer config repositories.silentshield-sdk vcs https://github.com/forge12interactive/silentshield-sdk-php
composer require forge12interactive/silentshield-typo3
vendor/bin/typo3 extension:setup
```

### Klassisch (ZIP/TER)

Ohne Composer braucht die Erweiterung das PHP-SDK in `Resources/Private/PHP/silentshield-sdk/`. Das Installations-ZIP
bringt es mit; gebaut wird es aus dem Repository:

```bash
php integrations/typo3/Build/build-zip.php          # → integrations/typo3/dist/silentshield_<version>.zip
```

Das Skript legt das SDK aus `sdks/php` bei (abhängigkeitsfrei; braucht nur die PHP-Erweiterungen curl, sodium, json)
und lässt Tests und Build-Werkzeug weg. Das ZIP im Extension Manager unter *Erweiterung hochladen* einspielen; die
Klassen des SDK lädt TYPO3 über `autoload` in `ext_emconf.php`.

**Fehlt das SDK** (etwa eine Kopie aus dem Repository ohne Bau-Skript) oder ist es nicht lauffähig (fehlende
PHP-Erweiterung curl), ist das ein Fehler der Installation, kein Ausfall: im Modus „Schützen“ (`enforce`) wird **jede Absendung
abgewiesen** („Der Spamschutz ist vorübergehend nicht erreichbar“), unabhängig von `failureMode`, und im
TYPO3-Protokoll steht ein Fehler („the PHP SDK (SilentShield\Client) is missing or broken“). Im Modus `observe` geht
die Absendung durch, der Fehler wird ebenso protokolliert.

## Einrichtung

1. **Schlüssel anlegen** im SilentShield-Dashboard: Sie erhalten einen **Site-Key** (öffentlich, steht im Quelltext
   der Seite) und ein **Server-Geheimnis** (bleibt auf Ihrem Server). Site-Keys sind an eine Domain gebunden.
2. **Einstellungen** unter *Admin Tools → Settings → Extension Configuration → silentshield*:

   | Einstellung | Bedeutung | Standard |
   |---|---|---|
   | `siteKey` | Site-Key, lädt das Widget (`client.js?k=…`) | leer |
   | `serverSecret` | Server-Geheimnis für `/v1/verify`. Leer: Umgebungsvariable `SILENTSHIELD_SERVER_SECRET` | leer |
   | `apiRegion` | `default` (api.silentshield.io) oder `eu` (api-eu.silentshield.io) | `default` |
   | `apiBaseUrl` | eigene API-Adresse statt der Region; nur `https`, `http` nur für localhost (Tests) | leer |
   | `mode` | `enforce` (Schützen) weist Bots ab, `observe` (Beobachten) protokolliert nur und lässt alles durch | `enforce` |
   | `failureMode` | Verhalten, wenn SilentShield nicht erreichbar ist: `open` durchlassen, `closed` abweisen | `open` |
   | `timeout` | Sekunden für die Serverprüfung (höchstens 30) | `5` |

   Empfehlung: Das Geheimnis **nicht** in die Konfiguration schreiben, sondern als Umgebungsvariable
   `SILENTSHIELD_SERVER_SECRET` setzen.
3. **Mehrere Sites:** Jeder Wert lässt sich je Site als Site-Setting `silentshield.<name>` überschreiben
   (z. B. `silentshield.siteKey`). In TYPO3 13 bringt das Site-Set **„SilentShield“** (`forge12/silentshield`) die
   Felder für den Settings-Editor mit — ohne das Geheimnis, denn der Editor zeigt Werte im Klartext. Ein Geheimnis je
   Site steht in der Site-Konfiguration am besten als Platzhalter: `silentshield.serverSecret: '%env(SS_SECRET_SHOP)%'`.
4. **Formular schützen:** Im Form-Editor das Element **„SilentShield (Bot-Schutz)“** (Gruppe „Benutzerdefiniert“) auf
   die Seite des Formulars ziehen, auf der abgesendet wird. Es ist unsichtbar. In einer Formulardefinition (YAML):

   ```yaml
   -
     type: SilentShield
     identifier: silentshield-1
     label: SilentShield
   ```

   Das Element bringt seine Prüfung selbst mit; sie lässt sich im Editor nicht versehentlich entfernen.

### Einrichtung prüfen (Statusbericht)

Ist EXT:reports installiert, steht unter **Berichte → Statusbericht** der Abschnitt „SilentShield“ (SIL-2792):

- **PHP-SDK** — vorhanden (mit Version) oder **Fehler**: dann wird im Modus „Schützen“ jede Absendung abgewiesen.
- **Einrichtung je Site** — Site-Key, Server-Geheimnis (auch aus `SILENTSHIELD_SERVER_SECRET`) und API-Adresse,
  mit den Site-Einstellungen über der globalen Konfiguration. Fehlt etwas, steht dort ein **Fehler** mit der Folge
  für die Formulare (etwa: ohne Geheimnis werden Absendungen nicht geprüft und folgen dem Ausfallverhalten).

## Was beim Absenden passiert

Das Widget setzt das versteckte Feld `behavior_nonce` in das Formular. Beim Absenden fragt die Erweiterung mit dem
Server-Geheimnis `/v1/verify`:

| Antwort | Schützen (`enforce`) | Beobachten (`observe`) |
|---|---|---|
| `human` | durchlassen | durchlassen |
| `bot` oder `suspicious` | abweisen („konnte nicht als menschlich bestätigt werden“) | durchlassen, Protokolleintrag |
| keine Nonce, Dienst antwortet (400 „missing nonce“) | abweisen („Spamschutz konnte nicht ausgeführt werden“) | durchlassen, Protokolleintrag |
| keine Nonce, Dienst nicht erreichbar | nach `failureMode` (siehe unten) | durchlassen, Protokolleintrag |
| Dienst nicht erreichbar (Ausfall, siehe unten) | nach `failureMode` | durchlassen, Protokolleintrag |
| Dienst antwortet 429 `rate_limited` (mit oder ohne Nonce) | **immer** abweisen | durchlassen, Protokolleintrag |
| PHP-SDK fehlt oder ist nicht lauffähig | **immer** abweisen, Fehler im Protokoll | durchlassen, Fehler im Protokoll |

Ein Urteil des Dienstes wird nie vom Ausfallmodus durchgewunken. Je Absendung wird eine Nonce nur einmal geprüft.

## Verhalten bei Ausfall

„Nicht erreichbar“ (Ausfall) heißt **nur**: Netzfehler, Zeitüberschreitung, Antwort 5xx, eine unlesbare Antwort, ein
abgelehnter Schlüssel (401/403 der Schlüsselprüfung), ein erschöpftes Monatskontingent (429 `quota_exceeded`) oder eine
fehlende Einrichtung (kein Geheimnis, ungültige API-Adresse). Keinen dieser Fälle kann ein Besucher herbeiführen.

**Ein 429 `rate_limited` ist kein Ausfall** und wird im Modus „Schützen“ (`enforce`) immer abgewiesen, auch bei `failureMode =
open`. Grund: Den Rate-Topf eines Schlüssels füllt jeder, der oft genug absendet — mit fail-open hätte ein Angreifer
erst den Topf gefüllt und danach jeden Bot durchgebracht. Ebenso wenig ein Ausfall sind ein fehlendes PHP-SDK (siehe
„Installation“) und jeder unbekannte Grund: auch sie werden abgewiesen.

- **`failureMode = open` (Standard):** Die Absendung geht durch, im TYPO3-Protokoll steht eine Warnung
  („SilentShield could not check a submission …“). Ihr Formular ist in dieser Zeit **nicht geschützt**.
- **`failureMode = closed`:** Die Absendung wird mit „Der Spamschutz ist vorübergehend nicht erreichbar“ abgewiesen.
  Ihr Formular nimmt in dieser Zeit **nichts** an.

**Auch eine fehlende Nonce wird beim Dienst nachgefragt.** Fällt die SilentShield-API aus (Wartung, Angriff), lädt
das Widget nicht, und es gibt das Formular nach kurzer Zeit ohne Nonce frei. Würde die Erweiterung „keine Nonce“
pauschal abweisen, wären bei einem Ausfall alle Formulare tot. Deshalb gilt: Antwortet der Dienst auf die leere
Nonce mit einem Urteil (400 „missing nonce“), wurde das Widget umgangen → abweisen. Antwortet er nicht, gilt
`failureMode`. Bei `failureMode = closed` wird eine Absendung ohne Nonce gleich abgewiesen (beide Fälle führten
ohnehin dorthin), ohne den Dienst zu fragen.

**Ein 401 ist kein Urteil über den Besucher**, sondern heißt „Schlüssel oder Geheimnis abgewiesen“. Er zählt deshalb
als Ausfall und folgt `failureMode` — sonst sperrte ein falsch eingetragenes Geheimnis alle Formulare. Bei `open`
steht die Warnung im TYPO3-Protokoll (Grund `auth`): prüfen Sie dann Geheimnis und Schlüsselstatus im Dashboard.

## Content-Security-Policy

Das Widget wird als externes Skript über den AssetCollector eingebunden (kein Inline-Code), mit
`crossorigin="anonymous"`, `referrerpolicy="origin"` und der CSP-Nonce der Seite. Ist die Frontend-CSP von TYPO3
aktiv (12: Feature `security.frontend.enforceContentSecurityPolicy`; 13: `csp.yaml` der Site), ergänzt die
Erweiterung für die eingestellte API-Herkunft `script-src` und `connect-src` — nur diese Herkunft, nur wenn ein
Site-Key eingerichtet ist. Dazu kommt `worker-src 'self' blob:` (SIL-2791).

Das Widget braucht diese Direktiven (dieselbe Liste wie die Seite
[CSP-Fehler](https://silentshield.io/docs/troubleshooting/csp-errors) und der Einbau-Assistent im Dashboard):

| Direktive | Wert | Wofür | Setzt die Erweiterung |
|---|---|---|---|
| `script-src` | API-Herkunft, z. B. `https://api.silentshield.io` | `client.js` und das nachgeladene Widget-Modul | ja |
| `connect-src` | API-Herkunft | Konfiguration, Regeln, Messdaten, Urteil | ja |
| `worker-src` | `'self' blob:` | Das Widget rechnet in einem Worker aus einer `blob:`-URL. Ohne ihn startet es nicht, das Feld `behavior_nonce` bleibt leer, und jede Absendung fällt im Modus „Schützen“ durch (bzw. geht bei fail-open ungeprüft durch). | ja |
| `style-src-attr` | `'unsafe-inline'` | Stilangaben an Elementen des Widgets | TYPO3 setzt das im Frontend bereits selbst |
| `style-src` | — | nicht nötig: Die Stile von sichtbarer Aufgabe, Erfolgs- und Sperranzeige und Ihr eigenes CSS kommen über Constructable Stylesheets (`adoptedStyleSheets`), die `style-src` nicht erfasst | nein, siehe unten |
| `img-src` | Herkunft Ihres Logos | nur, wenn Sie im Dashboard ein eigenes Logo (Adresse) für die Aufgabe hinterlegt haben | nein |

Die Erweiterung **erweitert** die vorhandene Policy der Site, sie ersetzt nichts: Fehlt dort eine Direktive, übernimmt
TYPO3 zuerst die Quellen des Vorgängers (bei `worker-src`: `child-src`, dann `script-src`, dann `default-src`) und
ergänzt dann. Die Nonce der Seite bleibt erhalten. `'strict-dynamic'` gilt nur für `script-src`; geriete es über diese
Vererbung nach `worker-src`, nimmt die Erweiterung es dort wieder heraus, damit kein Browser `'self'` und `blob:`
daneben ignoriert.

`style-src 'unsafe-inline'` setzt die Erweiterung bewusst **nicht**, weil das die Stilregeln der ganzen Seite
lockert — und es ist auch nicht nötig: weder im unsichtbaren Modus (Standard) noch in den sichtbaren Modi
(Kästchen, Turnstile-Stil). Das Widget legt seine Stile über `adoptedStyleSheets` an; die Stilangaben am Abzeichen
deckt `style-src-attr` ab, das TYPO3 selbst setzt. `style-src 'unsafe-inline'` kann in zwei Fällen nötig sein:
Ältere Browser ohne Unterstützung für Constructable Stylesheets können es benötigen, ebenso Ihr eigenes CSS, wenn es
`@import` enthält (solches CSS fügt das Widget immer als `style`-Element ein). Dann können Sie `style-src
'unsafe-inline'` in der `csp.yaml` Ihrer Site ergänzen; das bricht nichts:

```yaml
# config/sites/<site>/csp.yaml
inheritDefault: true
mutations:
  - mode: extend
    directive: 'style-src'
    sources:
      - "'unsafe-inline'"
```

Eine eigene, von Hand gepflegte CSP (Webserver, Proxy) muss alle Direktiven der Tabelle selbst erlauben — die
Erweiterung ändert nur die CSP, die TYPO3 erzeugt.

## Grenzen

- **powermail** ist noch nicht angebunden (zweiter Schritt). Geplant ist ein globaler powermail-Validator
  (`plugin.tx_powermail.settings.setup.validators`), nicht der Weg über `traw/powermailcaptcha` — das wäre eine
  zusätzliche Fremderweiterung als Pflichtabhängigkeit.
- Geprüft wird nur, wo das SilentShield-Element im Formular steht. Bei mehrseitigen Formularen gehört es auf die
  letzte Seite vor dem Absenden.
- **Formularbindung (`form_key`, SIL-2786):** Jedes Formular mit SilentShield-Element heißt für das Widget
  `typo3:<Formular-Kennung>` (zur Laufzeit, mit Inhaltselement-UID, etwa `typo3:contact-12`); das Element legt den
  Namen als `data-ss-form` ins Formular, das Widget liest ihn dort (SIL-2905, kein eigenes Skript), die Serverprüfung
  schickt denselben Schlüssel. Ein eigenes `data-ss-form` am `<form>`-Tag ginge im Browser vor und brächte die
  Bindung zum Scheitern — lassen Sie es dort weg. Ob der Dienst ihn auswertet, ist eine Rollout-Stufe Ihres Kontos. Wer das Formular einem anderen
  Inhaltselement zuordnet, bekommt einen neuen Schlüssel; die Formulare können im Dashboard unter neuem Schlüssel
  erscheinen — prüfen Sie dort ihre Einstellungen.
- Das ZIP wird lokal gebaut (`Build/build-zip.php`); im TER veröffentlicht ist die Erweiterung noch nicht.
- Die Tests dieser Erweiterung belegen Einbindung und Serverprüfung gegen eine API-Attrappe. Das echte Widget unter
  TYPO3-CSP prüft ein eigenes E2E im API-Repository (siehe „Entwicklung und Tests“) — bisher nur mit TYPO3 13.4 und
  im unsichtbaren Modus; die sichtbaren Modi (`style-src 'unsafe-inline'`) belegt noch kein Test.

## Entwicklung und Tests

```bash
composer install                                  # SDK kommt per Pfad-Repository aus ../../sdks/php
.Build/bin/phpunit -c Build/phpunit/UnitTests.xml
```

Die Unit-Tests prüfen die Regeln ohne Netz und die Naht zum SDK gegen eine echte HTTP-Attrappe
(`Tests/Fixtures/ApiStub/router.php`, eingebauter PHP-Server). `BuildZipTest` baut das ZIP, prüft den Inhalt und
lädt die Klassen in einem eigenen PHP-Prozess ohne Composer, nur über `ext_emconf.php`.

Die CI löst Abhängigkeiten nicht frisch auf, sondern installiert aus `Build/ci/composer.typo3-12.lock` bzw.
`composer.typo3-13.lock` (SIL-2957). Neue Fassungen: `Build/ci/update-locks.sh` ausführen und die Lockfiles committen.

E2E (Docker, TYPO3 per `composer create-project`, SQLite, Playwright): `Tests/E2E/setup-instance.sh` richtet eine
Instanz mit Testformular ein, `Tests/E2E/run-e2e.sh` fährt die Matrix Schützen/Beobachten × fail-open/fail-closed,
dazu den API-Ausfall (Attrappe aus). Ablauf im Kopf der Skripte.

E2E mit dem echten Widget unter TYPO3-CSP (SIL-2791): `api/playwright/tests/typo3-csp-real-widget.spec.ts` startet
eine TYPO3-13.4-Instanz mit dieser Erweiterung aus dem Checkout und aktiver Frontend-CSP (`csp.yaml active: true`,
Dienst `typo3_e2e` aus `api/playwright/typo3/docker-compose.typo3.yml`), lädt `client.js` von der echten E2E-API und
lässt die Erweiterung gegen dieselbe API prüfen. Er belegt: keine CSP-Verletzung, Mensch-Absendung angenommen, Bot
ohne oder mit erfundener `behavior_nonce` abgewiesen; zwei Gegenproben entfernen die CSP-Ergänzung des
`ContentSecurityPolicyListener` (ganz bzw. nur `worker-src`) und erwarten die Abweisung. Braucht Docker mit Netz
(der erste Start lädt TYPO3 per Composer, etwa 2–4 min). Aus `api/playwright`:

```bash
E2E_COMPOSE_PROJECT=silentshield-e2e-typo3 E2E_MYSQL_PORT=3379 E2E_REDIS_PORT=6479 E2E_REDIS_EVENTS_PORT=6480 \
E2E_MAILPIT_PORT=8079 E2E_API_PORT=8179 E2E_TYPO3_PORT=8279 \
npx playwright test typo3-csp
```

Die Ports sind frei wählbar (Vorgabe für TYPO3: 8097). `E2E_KEEP_CONTAINERS=1` lässt den TYPO3-Container nach dem
Lauf stehen; sonst entfernt der Lauf ihn samt Volume. Bricht die Vorprüfung wegen IO-Last ab, hilft `E2E_IO_PRESSURE_MAX=40`.

## Lizenz

GPL-2.0-or-later (Vorgabe des TYPO3 Extension Repository), Text in `LICENSE`. Das beigelegte PHP-SDK steht unter
MIT; das ZIP legt dessen Lizenztext unter `Resources/Private/PHP/silentshield-sdk/` bei.

## Veröffentlichung im TER (vorbereitet, SIL-2790)

Stand: nicht veröffentlicht. Vorbereitet ist das Paket; `Build/build-zip.php` bricht ab, wenn `LICENSE` fehlt oder
`composer.json` nicht den Extension-Key `silentshield` und die Lizenz `GPL-2.0-or-later` trägt, und `BuildZipTest`
prüft den Inhalt (Lizenztexte, SDK, Formular-Skript, keine Tests/Build-Dateien, Name `silentshield_<version>.zip` mit
der Version aus `ext_emconf.php`).

Offen und **nicht** Teil des Repos:

1. TER-Konto von Forge12 und Reservierung des Extension-Keys `silentshield` auf extensions.typo3.org.
2. Ein Durchlauf der klassischen Installation (ohne Composer) in einer echten TYPO3-Instanz 12.4 und 13.4 mit dem
   gebauten ZIP (Extension Manager → *Erweiterung hochladen*); die Unit-Tests belegen nur, dass die Klassen und das
   beigelegte SDK ohne Composer laden.
3. Hochladen: das ZIP über das TER-Formular oder `tailor ter:publish <version>` (Werkzeug `typo3/tailor`, braucht ein
   Token des Kontos) — erst nach Freigabe.
