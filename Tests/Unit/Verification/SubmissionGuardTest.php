<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\Verification;

use Forge12\Silentshield\Configuration\Settings;
use Forge12\Silentshield\Verification\Decision;
use Forge12\Silentshield\Verification\SubmissionGuard;
use Forge12\Silentshield\Verification\VerifierInterface;
use Forge12\Silentshield\Verification\VerifyOutcome;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Die Prüfregel ohne Netz. Die Naht zum Dienst (SDK gegen einen echten HTTP-Server) prüft SdkVerifierTest.
 */
final class SubmissionGuardTest extends UnitTestCase
{
    /** @param array<string, string> $overrides */
    private static function settings(array $overrides = []): Settings
    {
        return Settings::fromArray($overrides + [
            'siteKey' => 'site-key',
            'serverSecret' => 'secret',
            'mode' => 'enforce',
            'failureMode' => 'open',
        ]);
    }

    /**
     * @return array<string, array{VerifyOutcome, array<string, string>, bool, string}>
     */
    public static function decisions(): array
    {
        $bot = VerifyOutcome::failed('bot');
        $outage = VerifyOutcome::failed('http');
        $transport = VerifyOutcome::failed('transport');
        $auth = VerifyOutcome::failed('auth');
        $rateLimited = VerifyOutcome::failed('rate_limited');
        $sdkMissing = VerifyOutcome::failed('sdk_unavailable');
        return [
            'human passes' => [VerifyOutcome::human(), [], true, Decision::REASON_HUMAN],
            'bot rejected when enforcing' => [$bot, [], false, Decision::REASON_BOT],
            'bot passes when observing' => [$bot, ['mode' => 'observe'], true, Decision::REASON_BOT],
            'bot rejected even with fail-open' => [$bot, ['failureMode' => 'open'], false, Decision::REASON_BOT],
            'outage passes with fail-open' => [$outage, ['failureMode' => 'open'], true, Decision::REASON_UNAVAILABLE],
            'outage rejected with fail-closed' => [$outage, ['failureMode' => 'closed'], false, Decision::REASON_UNAVAILABLE],
            'transport error rejected with fail-closed' => [$transport, ['failureMode' => 'closed'], false, Decision::REASON_UNAVAILABLE],
            'refused key passes with fail-open' => [$auth, [], true, Decision::REASON_UNAVAILABLE],
            'outage passes when observing, even fail-closed' => [$outage, ['mode' => 'observe', 'failureMode' => 'closed'], true, Decision::REASON_UNAVAILABLE],
            'unknown failure mode falls back to fail-open' => [$outage, ['failureMode' => 'whatever'], true, Decision::REASON_UNAVAILABLE],
            'unknown mode falls back to enforce' => [$bot, ['mode' => 'off'], false, Decision::REASON_BOT],
            // 🔴 SIL-2747: nur ein echter Ausfall folgt dem Ausfallmodus.
            'quota exceeded passes with fail-open' => [VerifyOutcome::failed('quota_exceeded'), [], true, Decision::REASON_UNAVAILABLE],
            'malformed answer passes with fail-open' => [VerifyOutcome::failed('malformed'), [], true, Decision::REASON_UNAVAILABLE],
            'not set up passes with fail-open' => [VerifyOutcome::failed('configuration'), [], true, Decision::REASON_UNAVAILABLE],
            '429 rate limited is no outage: rejected even with fail-open' => [$rateLimited, ['failureMode' => 'open'], false, Decision::REASON_UNAVAILABLE],
            '429 rate limited rejected with fail-closed' => [$rateLimited, ['failureMode' => 'closed'], false, Decision::REASON_UNAVAILABLE],
            '429 rate limited passes only when observing' => [$rateLimited, ['mode' => 'observe'], true, Decision::REASON_UNAVAILABLE],
            'missing SDK rejected even with fail-open' => [$sdkMissing, ['failureMode' => 'open'], false, Decision::REASON_UNAVAILABLE],
            'missing SDK passes when observing' => [$sdkMissing, ['mode' => 'observe'], true, Decision::REASON_UNAVAILABLE],
            'unknown failure rejected even with fail-open' => [VerifyOutcome::failed('something-new'), [], false, Decision::REASON_UNAVAILABLE],
        ];
    }

    /** @param array<string, string> $overrides */
    #[Test]
    #[DataProvider('decisions')]
    public function decidesByVerdictModeAndFailureMode(VerifyOutcome $outcome, array $overrides, bool $allowed, string $reason): void
    {
        $verifier = new RecordingVerifier($outcome);
        $decision = (new SubmissionGuard($verifier))->check('nonce-1', self::settings($overrides));

        self::assertSame($allowed, $decision->allowed);
        self::assertSame($reason, $decision->reason);
        self::assertSame(['nonce-1'], $verifier->nonces);
    }

    /** @return array<string, array{string}> */
    public static function missingNonces(): array
    {
        return [
            'empty' => [''],
            'whitespace' => ["  \n"],
            'too long' => [str_repeat('a', SubmissionGuard::MAX_NONCE_LENGTH + 1)],
        ];
    }

    /**
     * Der Dienst antwortet auf die leere Nonce mit einem Urteil („missing nonce“): das Widget wurde umgangen.
     */
    #[Test]
    #[DataProvider('missingNonces')]
    public function missingNonceIsRejectedWhenTheServiceAnswers(string $nonce): void
    {
        $verifier = new RecordingVerifier(VerifyOutcome::failed('bot'));
        $decision = (new SubmissionGuard($verifier))->check($nonce, self::settings(['failureMode' => 'open']));

        self::assertFalse($decision->allowed);
        self::assertSame(Decision::REASON_NO_NONCE, $decision->reason);
        self::assertSame([''], $verifier->nonces, 'the service is asked with an empty nonce');
    }

    /**
     * 🔴 API-Ausfall: das Widget lädt nicht, sein Failopen gibt das Formular ohne Nonce frei. Mit fail-open muss die
     * Absendung durchgehen — sonst wären bei jedem Ausfall alle Formulare des Kunden tot.
     *
     * @return array<string, array{string, bool}>
     */
    public static function missingNonceDuringOutage(): array
    {
        return [
            'transport, fail-open' => ['transport', 'open', true],
            '5xx, fail-open' => ['http', 'open', true],
            '401 refused secret, fail-open' => ['auth', 'open', true],
            'malformed answer, fail-open' => ['malformed', 'open', true],
        ];
    }

    #[Test]
    public function missingNonceWithFailClosedIsRejectedWithoutAskingTheService(): void
    {
        $verifier = new RecordingVerifier(VerifyOutcome::human());
        $decision = (new SubmissionGuard($verifier))->check('', self::settings(['failureMode' => 'closed']));

        self::assertFalse($decision->allowed);
        self::assertSame(Decision::REASON_NO_NONCE, $decision->reason);
        self::assertSame([], $verifier->nonces);
    }

    #[Test]
    #[DataProvider('missingNonceDuringOutage')]
    public function missingNonceDuringOutageFollowsTheFailureMode(string $failure, string $failureMode, bool $allowed): void
    {
        $verifier = new RecordingVerifier(VerifyOutcome::failed($failure));
        $decision = (new SubmissionGuard($verifier))->check('', self::settings(['failureMode' => $failureMode]));

        self::assertSame($allowed, $decision->allowed);
        self::assertSame(Decision::REASON_UNAVAILABLE, $decision->reason);
        self::assertSame([''], $verifier->nonces);
    }

    /**
     * 🔴 SIL-2747: ein Angreifer füllt mit vielen Absendungen ohne Nonce den Rate-Topf des Schlüssels; der Dienst
     * antwortet 429. Das ist kein Ausfall — die Absendung wird auch bei fail-open abgewiesen.
     */
    #[Test]
    public function missingNonceWithRateLimitIsRejectedEvenWithFailOpen(): void
    {
        $verifier = new RecordingVerifier(VerifyOutcome::failed('rate_limited'));
        $decision = (new SubmissionGuard($verifier))->check('', self::settings(['failureMode' => 'open']));

        self::assertFalse($decision->allowed);
        self::assertSame('rate_limited', $decision->failure);
        self::assertSame([''], $verifier->nonces);
    }

    #[Test]
    public function missingSdkIsLoggedAsError(): void
    {
        $logger = new RecordingLogger();
        $decision = (new SubmissionGuard(new RecordingVerifier(VerifyOutcome::failed('sdk_unavailable')), $logger))
            ->check('nonce-1', self::settings());

        self::assertFalse($decision->allowed);
        self::assertSame(['error'], array_column($logger->records, 0));
        self::assertStringContainsString('PHP SDK', $logger->records[0][1]);
    }

    #[Test]
    public function missingNoncePassesWhenObserving(): void
    {
        $verifier = new RecordingVerifier(VerifyOutcome::failed('bot'));
        $decision = (new SubmissionGuard($verifier))->check('', self::settings(['mode' => 'observe']));

        self::assertTrue($decision->allowed);
        self::assertTrue($decision->observedOnly);
        self::assertSame([''], $verifier->nonces);
    }

    #[Test]
    public function sameNonceIsSentToTheServiceOnlyOncePerRequest(): void
    {
        $verifier = new RecordingVerifier(VerifyOutcome::human());
        $guard = new SubmissionGuard($verifier);

        self::assertTrue($guard->check('nonce-1', self::settings())->allowed);
        self::assertTrue($guard->check(' nonce-1 ', self::settings())->allowed);

        self::assertSame(['nonce-1'], $verifier->nonces);
    }

    #[Test]
    public function cachedDecisionIsNotReusedForOtherSettings(): void
    {
        $verifier = new RecordingVerifier(VerifyOutcome::failed('bot'));
        $guard = new SubmissionGuard($verifier);

        self::assertTrue($guard->check('nonce-1', self::settings(['mode' => 'observe']))->allowed);
        self::assertFalse($guard->check('nonce-1', self::settings(['mode' => 'enforce']))->allowed);
    }
}

/** Antwortet fest und merkt sich, welche Nonces gefragt wurden. */
final class RecordingVerifier implements VerifierInterface
{
    /** @var list<string> */
    public array $nonces = [];

    public function __construct(private readonly VerifyOutcome $outcome)
    {
    }

    public function verify(string $nonce, Settings $settings, string $formKey = ''): VerifyOutcome
    {
        $this->nonces[] = $nonce;
        return $this->outcome;
    }
}

/** Merkt sich Stufe und Text jedes Protokolleintrags. */
final class RecordingLogger extends \Psr\Log\AbstractLogger
{
    /** @var list<array{string, string}> */
    public array $records = [];

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = [(string) $level, (string) $message];
    }
}
