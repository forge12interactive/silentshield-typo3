<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\EventListener;

use Forge12\Silentshield\Configuration\SettingsProvider;
use Forge12\Silentshield\EventListener\ContentSecurityPolicyListener;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\ConsumableNonce;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Event\PolicyMutatedEvent;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Policy;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Scope;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\SourceKeyword;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\SourceScheme;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * SIL-2791: Das echte Widget startet einen Worker aus einer blob:-URL. Ergänzte der Listener nur script-src und
 * connect-src, blockierte eine aktive TYPO3-CSP den Worker (worker-src fällt auf script-src zurück, dort steht kein
 * blob:) — das Widget initialisierte nicht, behavior_nonce blieb leer, der Schutz war wirkungslos.
 * Erwartet sind dieselben Direktiven wie cspDirectives() (frontend-nextjs/src/lib/embedSnippet.ts), erweitert, nie
 * ersetzt.
 */
final class ContentSecurityPolicyListenerTest extends UnitTestCase
{
    private const API = 'https://api.silentshield.io';
    // Mindestens 40 Zeichen, sonst würfelt ConsumableNonce einen eigenen Wert.
    private const NONCE = 'abcdefghijklmnopqrstuvwxyz0123456789ABCDEF';

    #[Test]
    public function typo3DefaultFrontendPolicyAllowsTheWorker(): void
    {
        // Nachbildung der Frontend-Vorgabe von TYPO3 (EXT:frontend, Configuration/ContentSecurityPolicies.php).
        $policy = (new Policy())
            ->extend(Directive::DefaultSrc, SourceKeyword::self)
            ->extend(Directive::ScriptSrc, SourceKeyword::nonceProxy)
            ->set(Directive::StyleSrcAttr, SourceKeyword::unsafeInline);

        $directives = $this->compiled($this->mutate($policy));

        self::assertSame("'self' 'nonce-" . self::NONCE . "' " . self::API, $directives['script-src']);
        self::assertSame("'self' " . self::API, $directives['connect-src']);
        // worker-src übernimmt, was der Rückfall auf script-src bisher erlaubte, und ergänzt blob:.
        self::assertSame("'self' 'nonce-" . self::NONCE . "' " . self::API . ' blob:', $directives['worker-src']);
        self::assertSame("'unsafe-inline'", $directives['style-src-attr']);
    }

    #[Test]
    public function existingWorkerSourcesOfTheSiteAreKept(): void
    {
        $policy = (new Policy())
            ->extend(Directive::DefaultSrc, SourceKeyword::self)
            ->set(Directive::WorkerSrc, new UriValue('https://cdn.example.com'));

        $directives = $this->compiled($this->mutate($policy));

        self::assertSame("https://cdn.example.com 'self' blob:", $directives['worker-src']);
    }

    #[Test]
    public function workerInheritsChildSrcBeforeScriptSrc(): void
    {
        $policy = (new Policy())
            ->extend(Directive::DefaultSrc, SourceKeyword::self)
            ->set(Directive::ChildSrc, new UriValue('https://frames.example.com'));

        $directives = $this->compiled($this->mutate($policy));

        self::assertSame("https://frames.example.com 'self' blob:", $directives['worker-src']);
    }

    #[Test]
    public function strictDynamicStaysInScriptSrcButNotInWorkerSrc(): void
    {
        $policy = (new Policy())
            ->extend(Directive::DefaultSrc, SourceKeyword::self)
            ->extend(Directive::ScriptSrc, SourceKeyword::nonceProxy, SourceKeyword::strictDynamic);

        $mutated = $this->mutate($policy);
        $directives = $this->compiled($mutated);

        self::assertTrue($mutated->containsDirective(Directive::ScriptSrc, SourceKeyword::strictDynamic));
        self::assertFalse($mutated->containsDirective(Directive::WorkerSrc, SourceKeyword::strictDynamic));
        self::assertTrue($mutated->containsDirective(Directive::WorkerSrc, SourceKeyword::self, SourceScheme::blob));
        self::assertStringNotContainsString('strict-dynamic', $directives['worker-src']);
    }

    #[Test]
    public function withoutSiteKeyThePolicyIsUntouched(): void
    {
        $policy = (new Policy())->extend(Directive::DefaultSrc, SourceKeyword::self);

        $mutated = $this->mutate($policy, []);

        self::assertSame(['default-src' => "'self'"], $this->compiled($mutated));
    }

    /** @param array<string, string> $configuration */
    private function mutate(Policy $policy, array $configuration = ['siteKey' => 'site-key']): Policy
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn($configuration);
        $event = new PolicyMutatedEvent(Scope::frontend(), null, $policy, $policy);

        (new ContentSecurityPolicyListener(new SettingsProvider($extensionConfiguration)))($event);

        return $event->getCurrentPolicy();
    }

    /**
     * Policy::compile() nimmt bis TYPO3 13 die Nonce, ab TYPO3 14 ein PolicyBag (internes Paket der Anfrage).
     */
    private function compileArgument(ConsumableNonce $nonce): object
    {
        $bagClass = 'TYPO3\CMS\Core\Security\ContentSecurityPolicy\Middleware\PolicyBag';
        $firstParameter = (new \ReflectionMethod(Policy::class, 'compile'))->getParameters()[0];
        if (!class_exists($bagClass) || (string) $firstParameter->getType() !== $bagClass) {
            return $nonce;
        }
        // ResourceHashCollection ist final readonly und braucht Dienste; die Hash-Sammlung bleibt hier leer.
        $resourceHashes = (new \ReflectionClass(\TYPO3\CMS\Core\Page\ResourceHashCollection::class))->newInstanceWithoutConstructor();
        return new $bagClass(
            Scope::frontend(),
            new \TYPO3\CMS\Core\Type\Map(),
            new \TYPO3\CMS\Core\Security\ContentSecurityPolicy\Configuration\Behavior(),
            $nonce,
            new \TYPO3\CMS\Core\Security\ContentSecurityPolicy\DirectiveHashCollection($resourceHashes),
        );
    }

    /** @return array<string, string> Direktive => Quellen, wie TYPO3 sie in die Kopfzeile schreibt */
    private function compiled(Policy $policy): array
    {
        $nonce = new ConsumableNonce(self::NONCE);
        // TYPO3 schreibt die Nonce nur, wenn die Seite sie benutzt hat (das Widget-Skript tut das).
        $nonce->consume();
        $directives = [];
        foreach (explode('; ', $policy->compile($this->compileArgument($nonce))) as $part) {
            [$name, $sources] = array_pad(explode(' ', $part, 2), 2, '');
            $directives[$name] = $sources;
        }
        return $directives;
    }
}
