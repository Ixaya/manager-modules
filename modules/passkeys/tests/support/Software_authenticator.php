<?php

use CBOR\Encoder;

/**
 * A software WebAuthn authenticator, for ceremonies that must run without a
 * browser: ES256, attestation "none", one credential, and a counter the test
 * moves by hand so a clone can be simulated deliberately.
 */
final class Software_authenticator
{
	public string $credential_id;

	public int $sign_count = 0;

	/** The user handle this authenticator stores with the credential. */
	public string $handle = '';

	/** @var array<string,mixed> */
	public array $details = [];

	private \OpenSSLAsymmetricKey $key;

	public function __construct(public string $rp_id, public string $origin)
	{
		$key = openssl_pkey_new([
			'private_key_type' => OPENSSL_KEYTYPE_EC,
			'curve_name'       => 'prime256v1',
		]);

		if ($key === false) {
			throw new RuntimeException('openssl_pkey_new failed');
		}

		$this->key     = $key;
		$this->details = openssl_pkey_get_details($key);
		$this->credential_id = random_bytes(32);
	}

	public static function b64u(string $raw): string
	{
		return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
	}

	public function user_handle(): string
	{
		return $this->handle;
	}

	public function cose_key(): string
	{
		// OpenSSL drops leading zero bytes from the coordinates; COSE wants a
		// fixed-width 32-byte P-256 point.
		$x = str_pad($this->details['ec']['x'], 32, "\0", STR_PAD_LEFT);
		$y = str_pad($this->details['ec']['y'], 32, "\0", STR_PAD_LEFT);

		return (new Encoder())->encode([
			1  => 2,
			3  => -7,
			-1 => 1,
			-2 => $x,
			-3 => $y,
		]);
	}

	public function client_data(string $type, string $challenge_b64u, ?string $origin = null): string
	{
		return (string) json_encode([
			'type'        => $type,
			'challenge'   => $challenge_b64u,
			'origin'      => $origin ?? $this->origin,
			'crossOrigin' => false,
		]);
	}

	public function authenticator_data(string $rp_id, int $flags, int $sign_count, bool $attested): string
	{
		$data = hash('sha256', $rp_id, true) . chr($flags) . pack('N', $sign_count);

		if ($attested) {
			$data .= str_repeat("\0", 16)
				. pack('n', strlen($this->credential_id))
				. $this->credential_id
				. $this->cose_key();
		}

		return $data;
	}

	/**
	 * @return array<string,mixed> The creation credential JSON a browser posts.
	 */
	public function attestation(string $challenge_b64u, int $flags = 0x45, ?string $origin = null, ?string $rp_id = null): array
	{
		$client_data = $this->client_data('webauthn.create', $challenge_b64u, $origin);
		$auth_data   = $this->authenticator_data($rp_id ?? $this->rp_id, $flags, $this->sign_count, true);

		$attestation = (new Encoder())->encode([
			'fmt'      => 'none',
			'attStmt'  => [],
			'authData' => $auth_data,
		]);

		return [
			'id'    => self::b64u($this->credential_id),
			'rawId' => self::b64u($this->credential_id),
			'type'  => 'public-key',
			'clientExtensionResults' => [],
			'response' => [
				'clientDataJSON'    => self::b64u($client_data),
				'attestationObject' => self::b64u($attestation),
				'transports'        => ['usb'],
			],
		];
	}

	/**
	 * @return array<string,mixed> The assertion credential JSON a browser posts.
	 */
	public function assertion(string $challenge_b64u, int $flags = 0x05, ?int $count = null, ?string $origin = null, ?string $rp_id = null): array
	{
		$client_data = $this->client_data('webauthn.get', $challenge_b64u, $origin);
		$count ??= $this->sign_count + 1;
		$auth_data = $this->authenticator_data($rp_id ?? $this->rp_id, $flags, $count, false);

		$signature = '';
		$ok = openssl_sign($auth_data . hash('sha256', $client_data, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

		if ($ok !== true) {
			throw new RuntimeException('openssl_sign failed');
		}

		$this->sign_count = $count;

		return [
			'id'    => self::b64u($this->credential_id),
			'rawId' => self::b64u($this->credential_id),
			'type'  => 'public-key',
			'clientExtensionResults' => [],
			'response' => [
				'clientDataJSON'    => self::b64u($client_data),
				'authenticatorData' => self::b64u($auth_data),
				'signature'         => self::b64u($signature),
				'userHandle'        => self::b64u($this->user_handle()),
			],
		];
	}
}
