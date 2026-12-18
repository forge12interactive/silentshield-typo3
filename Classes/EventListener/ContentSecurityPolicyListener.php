<?php

declare(strict_types=1);

namespace Forge12\Silentshield\EventListener;

use Forge12\Silentshield\Configuration\SettingsProvider;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Event\PolicyMutatedEvent;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\SourceKeyword;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\SourceScheme;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;

/**
 * Erlaubt in der Frontend-CSP von TYPO3, was das Widget braucht — dieselben Direktiven wie `cspDirectives()` in
 * `frontend-nextjs/src/lib/embedSnippet.ts` (Doku: /docs/troubleshooting/csp-errors):
 *  - `script-src`: client.js und das nachgeladene Widget-Modul (/assets/lib/…) von der eingestellten API,
 *  - `connect-src`: Konfiguration, Regeln und Telemetrie des Widgets an die eingestellte API,
 *  - `worker-src 'self' blob:`: das Widget rechnet in einem Worker aus einer blob:-URL (SIL-2791). Ohne ihn
 *    initialisiert es nicht, `behavior_nonce` bleibt leer, und die Serverprüfung hat keine Verhaltensdaten.
 *
 * Alle drei werden erweitert, nie ersetzt: Fehlt eine Direktive in der Policy der Site, übernimmt TYPO3 (`extend`)
 * zuerst die Quellen des nächsten Vorfahren (bei `worker-src`: child-src, script-src, default-src) — was der Kunde
 * dort erlaubt hat, bleibt erlaubt. `'strict-dynamic'` gilt laut TYPO3 nur für script-src; kommt es über diese
 * Vererbung nach worker-src, nimmt der Listener es dort wieder heraus, damit kein Browser `'self'` und `blob:`
 * daneben ignoriert. Die Nonce (`nonce-proxy`) bleibt stehen, sie schadet für Worker nicht.
 *
 * `style-src` ändert der Listener nicht, und es ist nicht nötig (SIL-3626): TYPO3 setzt im Frontend bereits
 * `style-src-attr 'unsafe-inline'` für die Stilangaben am Abzeichen; die Stylesheets von sichtbarer Aufgabe,
 * Erfolgs- und Sperranzeige und das Kunden-CSS legt das Widget über `adoptedStyleSheets` an, die `style-src` nicht
 * erfasst. Nur Browser ohne Constructable Stylesheets fallen auf ein style-Element mit der Seiten-Nonce zurück;
 * wer dort volle Gestaltung will, ergänzt `style-src 'unsafe-inline'` selbst (README, Abschnitt Content-Security-Policy).
 *
 * Nur wenn ein Site-Key eingerichtet ist, und nur die Herkunft (Schema, Host, Port) der Einstellung — kein Platzhalter.
 * Wirkt nur, wenn die CSP der Site aktiv ist; sonst ändert TYPO3 die Antwort nicht.
 */
final class ContentSecurityPolicyListener
{
    public function __construct(private readonly SettingsProvider $settingsProvider)
    {
    }

    public function __invoke(PolicyMutatedEvent $event): void
    {
        if (!$event->scope->type->isFrontend()) {
            return;
        }
        $request = $event->request ?? ($GLOBALS['TYPO3_REQUEST'] ?? null);
        $settings = $this->settingsProvider->forRequest($request instanceof ServerRequestInterface ? $request : null);
        if (!$settings->hasWidget()) {
            return;
        }
        $origin = $settings->apiOrigin();
        if ($origin === '') {
            return;
        }
        $source = UriValue::fromUri(new Uri($origin));
        $policy = $event->getCurrentPolicy()
            ->extend(Directive::ScriptSrc, $source)
            ->extend(Directive::ConnectSrc, $source)
            ->extend(Directive::WorkerSrc, SourceKeyword::self, SourceScheme::blob)
            ->reduce(Directive::WorkerSrc, SourceKeyword::strictDynamic);
        $event->setCurrentPolicy($policy);
    }
}
