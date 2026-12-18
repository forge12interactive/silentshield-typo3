<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\Verification;

use Forge12\Silentshield\Configuration\Settings;
use Forge12\Silentshield\Verification\SdkVerifier;
use Forge12\Silentshield\Verification\SubmissionGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Die unterste Naht: das echte PHP-SDK spricht per HTTP mit der API-Attrappe (Tests/Fixtures/ApiStub/router.php,
 * gestartet mit dem eingebauten PHP-Server). Kein Mock — so fällt auf, wenn das SDK eine Antwort anders einordnet,
 * als SubmissionGuard es annimmt.
 */
final class SdkVerifierTest extends UnitTestCase
{
    /** @var resource|null */
    private static $server = null;
    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        self::$port = (int) substr((string) $name, strrpos((string) $name, ':') + 1);

        $router = dirname(__DIR__, 2) . '/Fixtures/ApiStub/router.php';
        $command = [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, $router];
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        self::$server = proc_open($command, [1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes);
        self::assertIsResource(self::$server);

        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $probe = @fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.2);
            if ($probe !== false) {
                fclose($probe);
                return;
            }
            usleep(100_000);
        }
        self::fail('API stub did not start on port ' . self::$port);
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        self::$server = null;
        parent::tearDownAfterClass();
    }

    /** @param array<string, string> $overrides */
    private static function settings(array $overrides = []): Settings
    {
        return Settings::fromArray($overrides + [
            'siteKey' => 'site-key',
            'serverSecret' => 'test-secret',
            'apiBaseUrl' => 'http://127.0.0.1:' . self::$port,
            'timeout' => '3',
        ]);
    }

    /** @return array<string, array{string, bool, string}> */
    public static function answers(): array
    {
        return [
            'human' => ['human-1', true, ''],
            'suspicious counts as not human' => ['suspicious-1', false, 'bot'],
            'bot (403 with verdict)' => ['bot-1', false, 'bot'],
            'unknown nonce (400 with verdict)' => ['forged-1', false, 'bot'],
            '5xx is an outage, not a verdict' => ['outage-1', false, 'http'],
            '429 rate limited' => ['ratelimit-1', false, 'rate_limited'],
            '429 quota exceeded' => ['quota-1', false, 'quota_exceeded'],
        ];
    }

    #[Test]
    #[DataProvider('answers')]
    public function classifiesTheServiceAnswer(string $nonce, bool $human, string $failure): void
    {
        $outcome = (new SdkVerifier())->verify($nonce, self::settings());

        self::assertSame($human, $outcome->human);
        self::assertSame($failure, $outcome->failure);
    }

    #[Test]
    public function refusedSecretIsAnAuthFailure(): void
    {
        $outcome = (new SdkVerifier())->verify('human-1', self::settings(['serverSecret' => 'wrong']));

        self::assertFalse($outcome->human);
        self::assertSame('auth', $outcome->failure);
    }

    #[Test]
    public function unreachableServiceIsATransportFailure(): void
    {
        // Port 9 (discard) auf Loopback: niemand hört zu.
        $outcome = (new SdkVerifier())->verify('human-1', self::settings(['apiBaseUrl' => 'http://127.0.0.1:9']));

        self::assertFalse($outcome->human);
        self::assertSame('transport', $outcome->failure);
    }

    #[Test]
    public function missingSecretIsAConfigurationFailureWithoutRequest(): void
    {
        $outcome = (new SdkVerifier())->verify('human-1', self::settings(['serverSecret' => '']));

        self::assertSame('configuration', $outcome->failure);
    }

    /** @return array<string, array{array<string, string>, string, bool}> */
    public static function guardEndToEnd(): array
    {
        return [
            'human passes' => [[], 'human-2', true],
            'bot rejected when enforcing' => [[], 'bot-2', false],
            'suspicious rejected when enforcing' => [[], 'suspicious-2', false],
            'bot passes when observing' => [['mode' => 'observe'], 'bot-3', true],
            'outage passes with fail-open (default)' => [[], 'outage-2', true],
            'outage rejected with fail-closed' => [['failureMode' => 'closed'], 'outage-3', false],
            'unreachable passes with fail-open' => [['apiBaseUrl' => 'http://127.0.0.1:9'], 'human-3', true],
            'unreachable rejected with fail-closed' => [['apiBaseUrl' => 'http://127.0.0.1:9', 'failureMode' => 'closed'], 'human-4', false],
            // Leere Nonce: der Dienst antwortet 400 mit Urteil → abweisen …
            'missing nonce, service answers: rejected' => [[], '', false],
            // … ist er nicht erreichbar (Widget konnte nicht laden), gilt der Ausfallmodus.
            'missing nonce, service unreachable, fail-open: passes' => [['apiBaseUrl' => 'http://127.0.0.1:9'], '', true],
            'missing nonce, service unreachable, fail-closed: rejected' => [['apiBaseUrl' => 'http://127.0.0.1:9', 'failureMode' => 'closed'], '', false],
            // 401 heißt „Geheimnis abgewiesen“, nicht „Nonce ungültig“: wie Ausfall behandeln.
            'missing nonce, 401 wrong secret, fail-open: passes' => [['serverSecret' => 'wrong'], '', true],
            'valid nonce, 401 wrong secret, fail-open: passes' => [['serverSecret' => 'wrong'], 'human-5', true],
            'valid nonce, 401 wrong secret, fail-closed: rejected' => [['serverSecret' => 'wrong', 'failureMode' => 'closed'], 'human-6', false],
            // 🔴 SIL-2747: 429 ist kein Ausfall — auch bei fail-open abgewiesen.
            'forged nonce, 429 rate limited, fail-open: rejected' => [[], 'ratelimit-2', false],
            'quota exceeded, fail-open: passes' => [[], 'quota-2', true],
            'quota exceeded, fail-closed: rejected' => [['failureMode' => 'closed'], 'quota-3', false],
        ];
    }

    /**
     * 🔴 SIL-2747: der Rate-Topf des Schlüssels ist voll (Angreifer hat ihn mit Absendungen gefüllt), der Dienst
     * antwortet JEDEM Aufruf 429. Ohne wie mit (erfundener) Nonce: abgewiesen, auch bei fail-open.
     *
     * @return array<string, array{string}>
     */
    public static function noncesWhileRateLimited(): array
    {
        return ['without nonce' => [''], 'with forged nonce' => ['forged-9'], 'with valid nonce' => ['human-9']];
    }

    #[Test]
    #[DataProvider('noncesWhileRateLimited')]
    public function fullRateLimitIsRejectedEvenWithFailOpen(string $nonce): void
    {
        self::stub('POST', '/stub/rate-limit');
        try {
            $decision = (new SubmissionGuard(new SdkVerifier()))->check($nonce, self::settings(['failureMode' => 'open']));
        } finally {
            self::stub('DELETE', '/stub/rate-limit');
        }

        self::assertFalse($decision->allowed);
        self::assertSame('rate_limited', $decision->failure);
    }

    /** @return array<string, array{string, string}> */
    public static function unusableSdks(): array
    {
        return [
            'SDK class missing (ZIP without bundled SDK)' => ['SilentShield\\DoesNotExist', 'human-7'],
            'SDK class missing, no nonce' => ['SilentShield\\DoesNotExist', ''],
            'SDK throws an Error (e.g. ext-curl missing)' => [BrokenSdkClient::class, 'human-8'],
        ];
    }

    /**
     * 🔴 SIL-2747: fehlt das SDK, ist das ein Fehler der Installation, kein Ausfall: abgewiesen, auch bei fail-open.
     */
    #[Test]
    #[DataProvider('unusableSdks')]
    public function unusableSdkIsRejectedNotLetThrough(string $clientClass, string $nonce): void
    {
        $verifier = new SdkVerifier($clientClass);
        self::assertSame('sdk_unavailable', $verifier->verify($nonce ?: 'x', self::settings())->failure);

        $decision = (new SubmissionGuard($verifier))->check($nonce, self::settings(['failureMode' => 'open']));
        self::assertFalse($decision->allowed);
        self::assertSame('sdk_unavailable', $decision->failure);
    }

    /** SIL-2786: das form_key kommt über das echte SDK im Rumpf von /v1/verify an; ohne Schlüssel fehlt das Feld. */
    #[Test]
    public function formKeyReachesTheService(): void
    {
        $lastFormKey = static fn (): string => (string) file_get_contents('http://127.0.0.1:' . self::$port . '/stub/form-key');

        (new SdkVerifier())->verify('human-1', self::settings(), 'f14b3e320102c98');
        self::assertSame('f14b3e320102c98', $lastFormKey());

        (new SdkVerifier())->verify('human-1', self::settings());
        self::assertSame('<none>', $lastFormKey());
    }

    private static function stub(string $method, string $path): void
    {
        $context = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true]]);
        self::assertNotFalse(file_get_contents('http://127.0.0.1:' . self::$port . $path, false, $context));
    }

    /** @param array<string, string> $overrides */
    #[Test]
    #[DataProvider('guardEndToEnd')]
    public function guardWithRealSdk(array $overrides, string $nonce, bool $allowed): void
    {
        $decision = (new SubmissionGuard(new SdkVerifier()))->check($nonce, self::settings($overrides));

        self::assertSame($allowed, $decision->allowed);
    }
}

/** Ein SDK, das auf dieser Installation nicht lauffähig ist (etwa ext-curl fehlt): wirft einen \Error. */
final class BrokenSdkClient
{
    /** @param array<string, mixed> $options */
    public function __construct(string $secret, array $options)
    {
        throw new \Error('Call to undefined function curl_init()');
    }
}
