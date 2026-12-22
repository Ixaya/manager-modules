<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Passkeys_exception.php';
require_once __DIR__ . '/Passkeys_counter_checker.php';
require_once __DIR__ . '/../helpers/passkeys_helper.php';

use Cose\Algorithm\Manager as AlgorithmManager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\ECDSA\ES384;
use Cose\Algorithm\Signature\ECDSA\ES512;
use Cose\Algorithm\Signature\EdDSA\Ed25519;
use Cose\Algorithm\Signature\RSA\RS256;
use Cose\Algorithm\Signature\RSA\RS384;
use Cose\Algorithm\Signature\RSA\RS512;
use Symfony\Component\Uid\Uuid;
use Webauthn\AttestationStatement\AndroidKeyAttestationStatementSupport;
use Webauthn\AttestationStatement\AppleAttestationStatementSupport;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\FidoU2FAttestationStatementSupport;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AttestationStatement\PackedAttestationStatementSupport;
use Webauthn\AttestationStatement\TPMAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;
use Webauthn\TrustPath\EmptyTrustPath;

/**
 * The WebAuthn ceremonies: options out, verifier in, record out.
 *
 * Every check the specification asks for is a step of the library's ceremony
 * (challenge, origin, rpId hash, user presence, user verification, algorithm,
 * attestation, signature, counter); this class only decides which steps answer,
 * with which algorithms, and over which origin. No signature is verified here.
 */
class Passkeys_ceremony_lib
{
	/** How long an assertion or attestation may be in flight. */
	public const CHALLENGE_BYTES = 32;

	/** @var CI_Controller */
	protected $CI;

	protected ?AlgorithmManager $algorithms = null;

	protected ?AttestationStatementSupportManager $attestation = null;

	protected ?CeremonyStepManagerFactory $factory = null;

	protected ?WebauthnSerializerFactory $serializers = null;

	public function __construct()
	{
		$this->CI = &get_instance();
		$this->CI->load->library('passkeys/passkeys_settings_lib');
	}

	/** Every algorithm the configuration offers, plus the defaults when it offers nothing. */
	public function algorithm_manager(): AlgorithmManager
	{
		if ($this->algorithms instanceof AlgorithmManager) {
			return $this->algorithms;
		}

		$known = [
			-7   => static fn (): ES256 => ES256::create(),
			-35  => static fn (): ES384 => ES384::create(),
			-36  => static fn (): ES512 => ES512::create(),
			-257 => static fn (): RS256 => RS256::create(),
			-258 => static fn (): RS384 => RS384::create(),
			-259 => static fn (): RS512 => RS512::create(),
			-8   => static fn (): Ed25519 => Ed25519::create(),
		];

		$manager = AlgorithmManager::create();
		foreach ($this->CI->passkeys_settings_lib->algorithms() as $identifier) {
			if (isset($known[$identifier])) {
				$manager->add($known[$identifier]());
			}
		}

		return $this->algorithms = $manager;
	}

	/**
	 * Attestation formats this module accepts.
	 *
	 * Passkeys register with "none"; the signed formats are here so a security
	 * key or a managed platform provider is verified instead of refused.
	 */
	public function attestation_manager(): AttestationStatementSupportManager
	{
		if ($this->attestation instanceof AttestationStatementSupportManager) {
			return $this->attestation;
		}

		return $this->attestation = new AttestationStatementSupportManager([
			new NoneAttestationStatementSupport(),
			PackedAttestationStatementSupport::create($this->algorithm_manager()),
			new FidoU2FAttestationStatementSupport(),
			TPMAttestationStatementSupport::create(),
			new AndroidKeyAttestationStatementSupport(),
			new AppleAttestationStatementSupport(),
		]);
	}

	/** The ceremony factory: one allowed origin, the module's algorithms, the clone checker. */
	public function factory(): CeremonyStepManagerFactory
	{
		$settings = $this->CI->passkeys_settings_lib;

		$factory = new CeremonyStepManagerFactory();
		$factory->setAttestationStatementSupportManager($this->attestation_manager());
		$factory->setAlgorithmManager($this->algorithm_manager());
		$factory->setCounterChecker(new Passkeys_counter_checker((bool) $settings->config('passkeys_clone_alert', true)));
		$factory->setAllowedOrigins([$settings->origin()]);

		return $factory;
	}

	/** Forgets the resolved configuration: origin and algorithms are read again. */
	public function reset(): void
	{
		$this->algorithms = null;
		$this->attestation = null;
		$this->factory = null;
	}

	public function serializer(): \Symfony\Component\Serializer\SerializerInterface
	{
		return (new WebauthnSerializerFactory($this->attestation_manager()))->create();
	}

	/**
	 * The creation options for one user.
	 *
	 * @param list<string> $exclude_ids Credentials the user already holds, in base64url.
	 */
	public function creation_options(int|string $user_id, string $identity, string $display_name, array $exclude_ids, string $challenge): PublicKeyCredentialCreationOptions
	{
		$settings = $this->CI->passkeys_settings_lib;

		return PublicKeyCredentialCreationOptions::create(
			rp: PublicKeyCredentialRpEntity::create($settings->rp_name(), $settings->rp_id()),
			user: PublicKeyCredentialUserEntity::create($identity, passkeys_b64url_decode(passkeys_user_handle($user_id)), $display_name),
			challenge: $challenge,
			pubKeyCredParams: array_map(
				static fn (int $algorithm): PublicKeyCredentialParameters => PublicKeyCredentialParameters::create('public-key', $algorithm),
				$settings->algorithms()
			),
			authenticatorSelection: AuthenticatorSelectionCriteria::create(
				authenticatorAttachment: null,
				userVerification: $settings->user_verification(),
				residentKey: $settings->resident_key(),
			),
			attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
			excludeCredentials: array_map(
				static fn (string $id): PublicKeyCredentialDescriptor => PublicKeyCredentialDescriptor::create('public-key', passkeys_b64url_decode($id)),
				$exclude_ids
			),
			timeout: $settings->timeout(),
		);
	}

	/**
	 * The request options for a sign-in.
	 *
	 * An empty allow list is the discoverable case: the authenticator answers
	 * with the credential it holds for this Relying Party, username or not.
	 *
	 * @param list<string> $allow_ids Credentials offered, in base64url.
	 */
	public function request_options(string $challenge, array $allow_ids): PublicKeyCredentialRequestOptions
	{
		$settings = $this->CI->passkeys_settings_lib;

		return PublicKeyCredentialRequestOptions::create(
			challenge: $challenge,
			rpId: $settings->rp_id(),
			allowCredentials: array_map(
				static fn (string $id): PublicKeyCredentialDescriptor => PublicKeyCredentialDescriptor::create('public-key', passkeys_b64url_decode($id)),
				$allow_ids
			),
			userVerification: $settings->user_verification(),
			timeout: $settings->timeout(),
		);
	}

	/** Serializes an options object into the JSON the browser consumes. */
	public function options_json(object $options): string
	{
		return $this->serializer()->serialize($options, 'json');
	}

	/**
	 * Verifies a registration against the options this server issued.
	 *
	 * @param array<string,mixed> $credential The credential the browser posted.
	 *
	 * @return array<string,mixed> The row to store for the new credential.
	 * @throws Passkeys_exception On any refusal, with the reason the user reads.
	 */
	public function verify_registration(array $credential, string $options_json, int|string $user_id): array
	{
		$options = $this->denormalize_options($options_json, PublicKeyCredentialCreationOptions::class);

		try {
			$response = $this->denormalize_credential($credential)->response;
		} catch (Throwable $exception) {
			throw new Passkeys_exception('credential_malformed', $exception->getMessage());
		}

		if (!$response instanceof AuthenticatorAttestationResponse) {
			throw new Passkeys_exception('credential_malformed', 'the posted credential is not an attestation response');
		}

		try {
			$record = AuthenticatorAttestationResponseValidator::create($this->factory()->creationCeremony())
				->check($response, $options, $this->CI->passkeys_settings_lib->rp_id());
		} catch (Throwable $exception) {
			throw Passkeys_exception::from_verifier($exception);
		}

		$this->CI->load->model('passkeys/passkey_credential');

		$credential_id = passkeys_b64url_encode($record->publicKeyCredentialId);

		if ($this->CI->passkey_credential->find_by_credential($credential_id) !== null) {
			throw new Passkeys_exception('credential_already_registered', $credential_id);
		}

		return [
			'user_id'           => $user_id,
			'credential_id'     => $credential_id,
			'credential_id_hash' => passkeys_credential_hash($credential_id),
			'user_handle'       => passkeys_b64url_encode($record->userHandle),
			'public_key'        => base64_encode($record->credentialPublicKey),
			'sign_count'        => $record->counter,
			'aaguid'            => $record->aaguid->toRfc4122(),
			'attestation_type'  => $record->attestationType,
			'transports'        => implode(',', $record->transports),
			'backup_eligible'   => (int) (bool) $record->backupEligible,
			'backup_status'     => (int) (bool) $record->backupStatus,
			'uv_initialized'    => (int) (bool) $record->uvInitialized,
		];
	}

	/**
	 * Verifies an assertion and returns the record to persist.
	 *
	 * @param array<string,mixed> $credential The credential the browser posted.
	 * @param array<string,mixed> $stored     The row the credential id resolved to.
	 *
	 * @throws Passkeys_exception On any refusal, with the reason the user reads.
	 */
	public function verify_assertion(array $credential, string $options_json, array $stored): CredentialRecord
	{
		$options = $this->denormalize_options($options_json, PublicKeyCredentialRequestOptions::class);

		try {
			$response = $this->denormalize_credential($credential)->response;
		} catch (Throwable $exception) {
			throw new Passkeys_exception('credential_malformed', $exception->getMessage());
		}

		if (!$response instanceof AuthenticatorAssertionResponse) {
			throw new Passkeys_exception('credential_malformed', 'the posted credential is not an assertion response');
		}

		try {
			return AuthenticatorAssertionResponseValidator::create($this->factory()->requestCeremony())
				->check(
					$this->credential_record($stored),
					$response,
					$options,
					$this->CI->passkeys_settings_lib->rp_id(),
					(string) ($stored['user_handle'] ?? '') === ''
						? null
						: passkeys_b64url_decode((string) $stored['user_handle'])
				);
		} catch (Throwable $exception) {
			throw Passkeys_exception::from_verifier($exception);
		}
	}

	/** Rebuilds the record the verifier expects from the row this module stored. */
	public function credential_record(array $stored): CredentialRecord
	{
		return CredentialRecord::create(
			publicKeyCredentialId: passkeys_b64url_decode((string) $stored['credential_id']),
			type: 'public-key',
			transports: array_values(array_filter(explode(',', (string) ($stored['transports'] ?? '')))),
			attestationType: (string) ($stored['attestation_type'] ?? 'none'),
			trustPath: new EmptyTrustPath(),
			aaguid: Uuid::fromString((string) ($stored['aaguid'] ?? '00000000-0000-0000-0000-000000000000')),
			credentialPublicKey: (string) base64_decode((string) $stored['public_key'], true),
			userHandle: (string) passkeys_b64url_decode((string) $stored['user_handle']),
			counter: (int) $stored['sign_count'],
			backupEligible: (bool) $stored['backup_eligible'],
			backupStatus: (bool) $stored['backup_status'],
			uvInitialized: (bool) $stored['uv_initialized'],
		);
	}

	/**
	 * @template T of PublicKeyCredentialCreationOptions|PublicKeyCredentialRequestOptions
	 *
	 * @param class-string<T> $class
	 *
	 * @return T
	 */
	protected function denormalize_options(string $options_json, string $class): object
	{
		try {
			$options = $this->serializer()->deserialize($options_json, $class, 'json');
		} catch (Throwable $exception) {
			throw new Passkeys_exception('challenge_invalid', $exception->getMessage());
		}

		return $options;
	}

	/** @param array<string,mixed> $credential */
	protected function denormalize_credential(array $credential): PublicKeyCredential
	{
		$credential = $this->normalize_payload($credential);

		return $this->serializer()->deserialize((string) json_encode($credential), PublicKeyCredential::class, 'json');
	}

	/**
	 * Accepts the two shapes a client may post: the credential itself, or the
	 * whole PublicKeyCredential with its `response` object.
	 *
	 * @param array<string,mixed> $credential
	 *
	 * @return array<string,mixed>
	 */
	protected function normalize_payload(array $credential): array
	{
		$credential['type'] ??= 'public-key';
		$credential['clientExtensionResults'] ??= [];

		return $credential;
	}
}
