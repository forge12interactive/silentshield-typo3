# Changelog — SilentShield für TYPO3

## 0.2.0

- TYPO3 14 LTS (14.3) is supported in addition to 12.4 and 13.4 (`composer.json` and `ext_emconf.php`).
  On TYPO3 14.2+ the form configuration is registered through EXT:form's directory discovery
  (`Configuration/Form/SilentShield/config.yaml`); the TypoScript registration (`yamlConfigurations`), deprecated
  in 14.2, is only used on 12.4 and 13.4.
- Documentation for docs.typo3.org (`Documentation/`): installation, configuration, form element.
- The published `composer.json` no longer contains the development path repository for the PHP SDK, and links the
  GitHub repository and issue tracker (`support`).

## 0.1.0 (unveröffentlicht)

- EXT:form: Formularelement „SilentShield“ mit eigenem Validator (prüft `behavior_nonce` beim Absenden über
  `/v1/verify` mit dem PHP-SDK), YAML-Konfiguration für den Form-Editor.
- Einstellungen: Site-Key, Server-Geheimnis (auch per `SILENTSHIELD_SERVER_SECRET`), API-Endpunkt (Standard/EU/eigene
  Adresse), Modus Schützen/Beobachten (`enforce`/`observe`), Verhalten bei API-Ausfall (Standard fail-open); je Site überschreibbar,
  Site-Set für TYPO3 13.
- Auch eine fehlende Nonce wird beim Dienst nachgefragt: antwortet er, wird abgewiesen; ist er nicht erreichbar,
  gilt das Ausfallverhalten — damit ein API-Ausfall die Formulare nicht stilllegt.
- Nur ein echter Ausfall (Netz, Zeitüberschreitung, 5xx, unlesbare Antwort, 401, Kontingent erschöpft) folgt dem
  Ausfallverhalten. 429 `rate_limited`, ein fehlendes PHP-SDK und unbekannte Gründe werden im Modus „Schützen“
  immer abgewiesen — sonst ließe sich der Schutz durch Fluten des Rate-Topfs abschalten (SIL-2747).
- Installations-ZIP mit beigelegtem PHP-SDK: `Build/build-zip.php` (klassische Installation ohne Composer).
- Widget über den AssetCollector mit CSP-Nonce; die Frontend-CSP erlaubt die eingestellte API-Herkunft.
- Frontend-CSP erlaubt zusätzlich `worker-src 'self' blob:` (SIL-2791): ohne sie startete der Worker des echten
  Widgets nicht, `behavior_nonce` blieb leer. Vorhandene Quellen bleiben erhalten, `'strict-dynamic'` wird nicht nach
  `worker-src` vererbt. README nennt alle Direktiven, die das Widget braucht.
- TER vorbereitet (SIL-2790): `LICENSE` (GPL-2.0-or-later) in Erweiterung und ZIP, Lizenztext des beigelegten SDK
  (MIT) im ZIP, Bau bricht ohne Lizenz oder mit falschem Extension-Key ab. Nicht veröffentlicht.
- Statusbericht im Modul „Berichte“ (SIL-2792, wenn EXT:reports installiert ist): PHP-SDK vorhanden, Site-Key,
  Server-Geheimnis und API-Adresse je Site — vorher stand ein fehlendes SDK nur im Protokoll, ein fehlendes
  Geheimnis nirgends.
- Formularbindung (`form_key`, SIL-2786): das Urteil gilt für das Formular, das der Server prüft — Name
  `typo3:<Formular-Kennung>`, im Browser als `data-ss-form` im Formular (Partial), vom Widget dort gelesen; das
  frühere `Resources/Public/JavaScript/form-marker.js` entfällt (SIL-2905).
  Den Schlüssel rechnet das PHP-SDK (`Client::formKeyForMarker`, ab SDK 1.6, `composer.json` verlangt `^1.6`;
  SIL-2893) — die Erweiterung trägt keine eigene Kopie mehr.
- Fehlermeldungen in Deutsch und Englisch (XLIFF).
- Tests: PHPUnit (Regeln, SDK gegen HTTP-Attrappe), E2E mit TYPO3 12.4 und 13.4 in Docker.
