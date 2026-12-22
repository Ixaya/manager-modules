<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Oidc_client.php';

/**
 * The protocol half of the module: discovery, the PKCE authorization request,
 * the code exchange, and every way an id_token must be refused.
 *
 * The tokens are minted here with a real RSA key pair and a real signature, so
 * "invalid signature" means a cryptographically wrong signature, not a string
 * the test decided to call wrong.
 */
class Oidc_clientTest extends CITestCase
{
	private const ISSUER   = 'https://idp.example.test/realms/ixaya';
	private const CLIENT   = 'manager';
	private const NOW      = 1790000000;
	private const KID      = 'test-key';
	private const NONCE    = 'nonce-1';

	/** @var \OpenSSLAsymmetricKey */
	private static $signing_key;

	/** @var array<string,mixed> */
	private static array $jwk;

	/** Form body the fake token endpoint last received. */
	private string $last_form = '';

	/** id_token the fake token endpoint answers with, when the nonce is only known after the attempt starts. */
	private string $token_for_exchange = '';

	public static function setUpBeforeClass(): void
	{
		self::$signing_key = self::generate_key();
		self::$jwk         = self::public_jwk(self::$signing_key);
	}

	public function test_a_valid_id_token_is_accepted(): void
	{
		$claims = $this->client()->validate_id_token($this->id_token(), self::NONCE);

		$this->assertSame('user-1', $claims['sub']);
		$this->assertSame(self::ISSUER, $claims['iss']);
	}

	public function test_a_signature_from_another_key_is_rejected(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('the id_token signature does not verify against the issuer keys');

		$foreign_key = self::generate_key();

		$this->client()->validate_id_token($this->id_token(signing_key: $foreign_key), self::NONCE);
	}

	public function test_a_foreign_audience_is_rejected(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('does not include this client');

		$this->client()->validate_id_token($this->id_token(['aud' => 'another-application']), self::NONCE);
	}

	public function test_an_expired_token_is_rejected(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('the id_token expired at');

		$this->client()->validate_id_token($this->id_token(['exp' => self::NOW - 3600]), self::NONCE);
	}

	public function test_a_token_issued_in_the_future_is_rejected(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('issued in the future');

		$this->client()->validate_id_token($this->id_token(['iat' => self::NOW + 3600]), self::NONCE);
	}

	public function test_a_different_nonce_is_rejected(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('nonce does not match the one this attempt sent');

		$this->client()->validate_id_token($this->id_token(['nonce' => 'nonce-from-another-browser']), self::NONCE);
	}

	public function test_a_foreign_issuer_is_rejected(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('not by the configured issuer');

		$this->client()->validate_id_token($this->id_token(['iss' => 'https://attacker.example.test']), self::NONCE);
	}

	public function test_an_unsigned_token_is_rejected_by_algorithm(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage("signed with 'none'");

		$this->client()->validate_id_token($this->id_token(['alg' => 'none']), self::NONCE);
	}

	public function test_each_rejection_carries_its_own_error_key(): void
	{
		$cases = [
			'signature' => $this->id_token(signing_key: self::generate_key()),
			'audience'  => $this->id_token(['aud' => 'another-application']),
			'expired'   => $this->id_token(['exp' => self::NOW - 3600]),
			'nonce'     => $this->id_token(['nonce' => 'nonce-from-another-browser']),
		];

		foreach ($cases as $expected_key => $token) {
			try {
				$this->client()->validate_id_token($token, self::NONCE);
				$this->fail("the {$expected_key} case was accepted");
			} catch (Oidc_exception $exception) {
				$this->assertSame($expected_key, $exception->error_key, 'wrong error key for ' . $expected_key);
			}
		}
	}

	public function test_the_authorization_url_carries_pkce_state_and_nonce(): void
	{
		$attempt = $this->client()->begin_authorization('/admin/sysusers');
		$query   = $this->query($attempt['url']);

		$this->assertStringStartsWith(self::ISSUER . '/protocol/openid-connect/auth?', $attempt['url']);
		$this->assertSame('code', $query['response_type']);
		$this->assertSame(self::CLIENT, $query['client_id']);
		$this->assertSame('S256', $query['code_challenge_method']);
		$this->assertSame($attempt['context']['state'], $query['state']);
		$this->assertSame($attempt['context']['nonce'], $query['nonce']);
		$this->assertSame('/admin/sysusers', $attempt['context']['return_to']);

		$verifier = $attempt['context']['verifier'];
		$this->assertGreaterThanOrEqual(43, strlen($verifier), 'PKCE requires 43 to 128 characters');
		$this->assertSame(
			rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
			$query['code_challenge'],
			'the challenge must be the S256 digest of the verifier'
		);

		$second = $this->client()->begin_authorization('/');
		$this->assertNotSame($verifier, $second['context']['verifier'], 'every attempt needs its own verifier');
	}

	public function test_a_return_to_that_is_not_local_is_dropped(): void
	{
		$attempt = $this->client()->begin_authorization('https://attacker.example.test/steal');

		$this->assertSame('/', $attempt['context']['return_to'], 'an absolute return_to is an open redirect');
	}

	public function test_the_callback_exchanges_the_code_and_returns_verified_claims(): void
	{
		$client  = $this->client();
		$attempt = $client->begin_authorization('/');

		// The provider echoes back the nonce this browser sent, which is only known now.
		$this->token_for_exchange = $this->id_token(['nonce' => $attempt['context']['nonce']]);

		$result = $client->complete_authorization(
			['code' => 'auth-code-1', 'state' => $attempt['context']['state']],
			$attempt['context']
		);

		$this->assertSame('user-1', $result['claims']['sub']);
		$this->assertStringContainsString('grant_type=authorization_code', $this->last_form);
		$this->assertStringContainsString('code_verifier=' . $attempt['context']['verifier'], $this->last_form);
	}

	public function test_a_state_that_does_not_match_the_attempt_is_rejected(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('state parameter does not match');

		$client  = $this->client();
		$attempt = $client->begin_authorization('/');

		$client->complete_authorization(['code' => 'auth-code-1', 'state' => 'state-from-another-browser'], $attempt['context']);
	}

	public function test_a_provider_error_is_reported_as_such(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('the identity provider returned access_denied');

		$client  = $this->client();
		$attempt = $client->begin_authorization('/');

		$client->complete_authorization(
			['error' => 'access_denied', 'state' => $attempt['context']['state']],
			$attempt['context']
		);
	}

	public function test_discovery_must_declare_the_configured_issuer(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('declares issuer');

		$this->client(routes: $this->routes(discovery_issuer: 'https://attacker.example.test'))->discovery();
	}

	public function test_discovery_refuses_a_plain_http_endpoint(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('is not an https URL');

		$this->client(routes: $this->routes(token_endpoint: 'http://idp.example.test/token'))->discovery();
	}

	public function test_the_identity_is_completed_from_userinfo_when_the_token_has_no_email(): void
	{
		$client  = $this->client(routes: $this->routes(userinfo: [
			'sub'            => 'user-1',
			'email'          => 'ada@example.test',
			'email_verified' => true,
		]));
		$attempt = $client->begin_authorization('/');

		// An id_token without the email claim, as several providers send it.
		$this->token_for_exchange = $this->id_token(['nonce' => $attempt['context']['nonce'], 'email' => null]);

		$result = $client->complete_authorization(
			['code' => 'auth-code-1', 'state' => $attempt['context']['state']],
			$attempt['context']
		);

		$this->assertSame('ada@example.test', $result['claims']['email']);
		$this->assertSame('user-1', $result['claims']['sub'], 'the verified claim still wins');
		$this->assertTrue($result['claims']['email_verified']);
	}

	public function test_userinfo_answering_for_another_subject_is_rejected(): void
	{
		$this->expectException(Oidc_exception::class);
		$this->expectExceptionMessage('answered for a different subject');

		$client  = $this->client(routes: $this->routes(userinfo: ['sub' => 'somebody-else', 'email' => 'other@example.test']));
		$attempt = $client->begin_authorization('/');
		$this->token_for_exchange = $this->id_token(['nonce' => $attempt['context']['nonce'], 'email' => null]);

		$client->complete_authorization(
			['code' => 'auth-code-1', 'state' => $attempt['context']['state']],
			$attempt['context']
		);
	}

	public function test_the_logout_url_uses_the_end_session_endpoint_when_published(): void
	{
		$url = $this->client(routes: $this->routes(with_end_session: true))->logout_url('id-token-1');
		$query = $this->query((string) $url);

		$this->assertStringStartsWith(self::ISSUER . '/protocol/openid-connect/logout?', (string) $url);
		$this->assertSame('id-token-1', $query['id_token_hint']);
		$this->assertNull(
			$this->client(routes: $this->routes())->logout_url('id-token-1'),
			'no end-session endpoint means no provider logout'
		);
	}

	/**
	 * A client wired to a fake provider: the discovery document, the JWKS and
	 * the token endpoint all answer from $routes.
	 *
	 * @param array<string,mixed> $routes
	 */
	private function client(array $routes = [], array $settings = []): Oidc_client
	{
		$document = $routes['document'] ?? $this->discovery_document();

		return new Oidc_client(
			transport: function (string $method, string $url, array $headers, ?string $body) use ($document, $routes): array {
				if (str_contains($url, '/.well-known/openid-configuration')) {
					return ['status' => 200, 'body' => json_encode($document)];
				}

				if ($url === $document['jwks_uri'] || str_contains($url, '/certs')) {
					return ['status' => 200, 'body' => json_encode(['keys' => [self::$jwk]])];
				}

				if ($url === $document['token_endpoint'] || str_contains($url, '/token')) {
					$this->last_form = (string) $body;

					return ['status' => 200, 'body' => json_encode([
						'access_token' => 'access-token-1',
						'id_token'     => $this->token_for_exchange !== '' ? $this->token_for_exchange : ($routes['id_token'] ?? ''),
						'token_type'   => 'Bearer',
					])];
				}

				if (($document['userinfo_endpoint'] ?? null) === $url) {
					return ['status' => 200, 'body' => json_encode($routes['userinfo'] ?? [])];
				}

				return ['status' => 404, 'body' => ''];
			},
			clock: static fn (): int => self::NOW,
			settings: $settings + [
				'oidc_issuer'        => self::ISSUER,
				'oidc_client_id'     => self::CLIENT,
				'oidc_redirect_uri'  => 'https://manager.example.test/oidc/callback',
				'oidc_clock_leeway'  => 0,
				'oidc_post_logout_redirect' => 'https://manager.example.test/',
			],
		);
	}

	/** @return array<string,mixed> */
	private function discovery_document(): array
	{
		return [
			'issuer'                 => self::ISSUER,
			'authorization_endpoint' => self::ISSUER . '/protocol/openid-connect/auth',
			'token_endpoint'         => self::ISSUER . '/protocol/openid-connect/token',
			'jwks_uri'               => self::ISSUER . '/protocol/openid-connect/certs',
			'userinfo_endpoint'      => self::ISSUER . '/protocol/openid-connect/userinfo',
			'end_session_endpoint'   => self::ISSUER . '/protocol/openid-connect/logout',
		];
	}

	/**
	 * @param array<string,mixed> $userinfo What the userinfo endpoint answers.
	 * @return array<string,mixed> Route stubs for client(): 'document', 'id_token', 'userinfo'.
	 */
	private function routes(
		?string $token = null,
		?string $discovery_issuer = null,
		?string $token_endpoint = null,
		bool $with_end_session = false,
		array $userinfo = [],
		string $jwks_uri = self::ISSUER . '/protocol/openid-connect/certs'
	): array {
		$document = $this->discovery_document();

		$document['issuer']   = $discovery_issuer ?? $document['issuer'];
		$document['jwks_uri'] = $jwks_uri;

		if ($token_endpoint !== null) {
			$document['token_endpoint'] = $token_endpoint;
		}

		if (!$with_end_session) {
			unset($document['end_session_endpoint']);
		}

		return ['document' => $document, 'id_token' => $token, 'userinfo' => $userinfo];
	}

	/** A signed id_token: header, claims and a real RS256 signature. */
	private function id_token(array $overrides = [], ?\OpenSSLAsymmetricKey $signing_key = null, string $kid = self::KID): string
	{
		$header = $overrides['alg'] ?? null;
		$algorithm = is_string($header) ? $header : 'RS256';
		unset($overrides['alg']);

		$claims = array_merge([
			'iss'   => self::ISSUER,
			'aud'   => self::CLIENT,
			'sub'   => 'user-1',
			'email' => 'ada@example.test',
			'exp'   => self::NOW + 300,
			'iat'   => self::NOW - 10,
			'nonce' => self::NONCE,
		], $overrides);

		$input = self::base64url(json_encode(['alg' => $algorithm, 'typ' => 'JWT', 'kid' => $kid]))
			. '.' . self::base64url(json_encode($claims));

		if ($algorithm === 'none') {
			return $input . '.';
		}

		openssl_sign($input, $signature, $signing_key ?? self::$signing_key, OPENSSL_ALGO_SHA256);

		return $input . '.' . self::base64url((string) $signature);
	}

	/** @return array<string,string> The query string of $url, decoded. */
	private function query(string $url): array
	{
		$query = [];

		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

		return $query;
	}

	/** @return \OpenSSLAsymmetricKey */
	private static function generate_key(): \OpenSSLAsymmetricKey
	{
		$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

		if ($key === false) {
			self::fail('could not generate a test key pair: ' . openssl_error_string());
		}

		return $key;
	}

	/** @return array<string,mixed> The public half, in JWK form, as a provider publishes it. */
	private static function public_jwk(\OpenSSLAsymmetricKey $key): array
	{
		$details = openssl_pkey_get_details($key);

		return [
			'kty' => 'RSA',
			'kid' => self::KID,
			'use' => 'sig',
			'alg' => 'RS256',
			'n'   => self::base64url($details['rsa']['n']),
			'e'   => self::base64url($details['rsa']['e']),
		];
	}

	private static function base64url(string $value): string
	{
		return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
	}
}
