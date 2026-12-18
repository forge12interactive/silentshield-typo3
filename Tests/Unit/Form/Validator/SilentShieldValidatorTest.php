<?php

declare(strict_types=1);

namespace Forge12\Silentshield\Tests\Unit\Form\Validator;

use Forge12\Silentshield\Configuration\Settings;
use Forge12\Silentshield\Configuration\SettingsProvider;
use Forge12\Silentshield\Form\Validator\SilentShieldValidator;
use Forge12\Silentshield\Verification\SubmissionGuard;
use Forge12\Silentshield\Verification\VerifierInterface;
use Forge12\Silentshield\Verification\VerifyOutcome;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SilentShieldValidatorTest extends UnitTestCase
{
    private ?ValidatorTestVerifier $verifier = null;

    protected function setUp(): void
    {
        parent::setUp();
        putenv(SettingsProvider::SECRET_ENV);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    /** @param array<string, string> $configuration */
    private function validator(VerifyOutcome $outcome, array $configuration = []): SilentShieldValidator
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->with('silentshield')->willReturn($configuration + [
            'siteKey' => 'site-key',
            'serverSecret' => 'secret',
            'mode' => 'enforce',
            'failureMode' => 'open',
        ]);
        $this->verifier = new ValidatorTestVerifier($outcome);
        return new TranslationFreeValidator(new SubmissionGuard($this->verifier),new SettingsProvider($extensionConfiguration));
    }

    /** @param array<string, mixed> $body */
    private function submit(array $body): void
    {
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.test/contact', 'POST'))->withParsedBody($body);
    }

    #[Test]
    public function humanSubmissionHasNoErrors(): void
    {
        $this->submit(['behavior_nonce' => 'n-1', 'tx_form_formframework' => []]);

        $result = $this->validator(VerifyOutcome::human())->validate('');

        self::assertFalse($result->hasErrors());
        self::assertSame(['n-1'], $this->verifier?->nonces);
    }

    #[Test]
    public function botSubmissionIsRejected(): void
    {
        $this->submit(['behavior_nonce' => 'n-2']);

        $result = $this->validator(VerifyOutcome::failed('bot'))->validate('');

        self::assertTrue($result->hasErrors());
        self::assertSame(1764662403, $result->getFirstError()->getCode());
        self::assertSame('validator.rejected', $result->getFirstError()->getMessage());
    }

    /**
     * Das Formularelement ist ein leeres verstecktes Feld. Mit Extbases Vorgabe (`acceptsEmptyValues = true`) liefe
     * isValid() dafür nie — jede Absendung käme ungeprüft durch.
     */
    #[Test]
    public function emptyElementValueIsStillChecked(): void
    {
        $this->submit([]);

        $result = $this->validator(VerifyOutcome::failed('bot'))->validate('');

        self::assertTrue($result->hasErrors());
        self::assertSame(1764662401, $result->getFirstError()->getCode());
        self::assertSame([''], $this->verifier?->nonces, 'the service is asked even without nonce');
    }

    #[Test]
    public function missingNonceDuringOutagePassesWithFailOpen(): void
    {
        $this->submit([]);

        $result = $this->validator(VerifyOutcome::failed('transport'))->validate('');

        self::assertFalse($result->hasErrors());
    }

    #[Test]
    public function nonceIsReadFromTheBodyNotFromTheElementValue(): void
    {
        $this->submit(['behavior_nonce' => 'from-body']);

        $this->validator(VerifyOutcome::human())->validate('from-element');

        self::assertSame(['from-body'], $this->verifier?->nonces);
    }

    #[Test]
    public function nonArrayNonceIsTreatedAsMissing(): void
    {
        $this->submit(['behavior_nonce' => ['x']]);

        $result = $this->validator(VerifyOutcome::failed('bot'))->validate('');

        self::assertSame(1764662401, $result->getFirstError()->getCode());
    }

    #[Test]
    public function outageWithFailClosedShowsTheUnavailableMessage(): void
    {
        $this->submit(['behavior_nonce' => 'n-3']);

        $result = $this->validator(VerifyOutcome::failed('transport'), ['failureMode' => 'closed'])->validate('');

        self::assertSame(1764662402, $result->getFirstError()->getCode());
    }

    #[Test]
    public function botPassesInObserveMode(): void
    {
        $this->submit(['behavior_nonce' => 'n-4']);

        $result = $this->validator(VerifyOutcome::failed('bot'), ['mode' => 'observe'])->validate('');

        self::assertFalse($result->hasErrors());
    }

    /**
     * SIL-2786: Die Kennung, die das Formularelement als Option setzt, wird zum form_key — derselbe, den das Widget aus
     * `data-ss-form="typo3:contact-12"` bildet (Wert aus dem Widget-Code, siehe FormKeyTest).
     */
    #[Test]
    public function formIdentifierBindsTheVerdictToTheForm(): void
    {
        $this->submit(['behavior_nonce' => 'n-7']);
        $validator = $this->validator(VerifyOutcome::human());
        $validator->setOptions(['formIdentifier' => 'contact-12']);

        self::assertFalse($validator->validate('')->hasErrors());
        self::assertSame(['f14b3e320102c98'], $this->verifier?->formKeys);
    }

    #[Test]
    public function withoutFormIdentifierThereIsNoBinding(): void
    {
        $this->submit(['behavior_nonce' => 'n-8']);

        $this->validator(VerifyOutcome::human())->validate('');

        self::assertSame([''], $this->verifier?->formKeys);
    }

    #[Test]
    public function partialNamesTheFormWithTheValidatorsPrefix(): void
    {
        $partial = (string) file_get_contents(dirname(__DIR__, 4) . '/Resources/Private/Frontend/Partials/SilentShield.html');

        // SIL-2905: direkt als data-ss-form (das Widget liest es im Formular), nicht mehr über form-marker.js.
        self::assertStringContainsString(
            '<span hidden data-ss-form="' . SilentShieldValidator::FORM_MARKER_PREFIX . '{element.rootForm.identifier}"></span>',
            $partial,
        );
        self::assertStringNotContainsString('data-silentshield-form', $partial);
    }

    #[Test]
    public function secretFromEnvironmentIsUsedWhenNotConfigured(): void
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn(['serverSecret' => '']);
        putenv(SettingsProvider::SECRET_ENV . '=from-env');
        try {
            $settings = (new SettingsProvider($extensionConfiguration))->forRequest(null);
        } finally {
            putenv(SettingsProvider::SECRET_ENV);
        }

        self::assertSame('from-env', $settings->serverSecret);
    }
}

/** Antwortet fest und merkt sich die gefragten Nonces. */
final class ValidatorTestVerifier implements VerifierInterface
{
    /** @var list<string> */
    public array $nonces = [];
    /** @var list<string> */
    public array $formKeys = [];

    public function __construct(private readonly VerifyOutcome $outcome)
    {
    }

    public function verify(string $nonce, Settings $settings, string $formKey = ''): VerifyOutcome
    {
        $this->nonces[] = $nonce;
        $this->formKeys[] = $formKey;
        return $this->outcome;
    }
}

/** Ohne TYPO3-Sprachdienst: die Fehlermeldung ist der Sprachschlüssel. */
final class TranslationFreeValidator extends SilentShieldValidator
{
    protected function translateErrorMessage(string $translateKey, string $extensionName = '', array $arguments = []): string
    {
        return $translateKey;
    }
}
