<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Oidc_exception.php';

/**
 * OpenID Connect authorization-code client with PKCE.
 *
 * Stateless on purpose: begin_authorization() returns the per-attempt context
 * (state, nonce, code verifier) that the caller keeps — a session in the
 * shipped controller — and hands back to complete_authorization().
 *
 * The id_token is never trusted unverified: the signature is checked against
 * the issuer's JWKS and iss/aud/exp/iat/nonce are enforced, each rejection
 * carrying its own Oidc_exception error key.
 */
class Oidc_client
{
	/** @var array<string,int> JWS algorithms this client verifies, with their openssl digest. */
	protected const ALGORITHMS = [
		'RS256' => OPENSSL_ALGO_SHA256,
		'RS384' => OPENSSL_ALGO_SHA384,
		'RS512' => OPENSSL_ALGO_SHA512,
	];

	/** @var array<string,mixed>|null Resolved configuration; null until first use. */
	protected ?array $settings = null;

	/** @var callable|null fn(string $method, string $url, array $headers, ?string $body): array{status:int,body:string} */
	protected $transport;

	/** @var callable fn(): int */
	protected $clock;

	/** @var array<string,mixed>|null */
	protected ?array $discovery_document = null;

	/** @var array<string,mixed>|null */
	protected ?array $jwks_document = null;

	/** @var array<string,mixed> Settings given at construction, on top of the configured ones. */
	protected array $overrides = [];

	/**
	 * @param callable|null       $transport HTTP transport; the default one uses curl.
	 * @param callable|null       $clock     Returns the current unix time; tests pin it.
	 * @param array<string,mixed> $settings  Settings that win over the configured ones (issuer, client_id, redirect_uri, …).
	 */
	public function __construct(?callable $transport = null, ?callable $clock = null, array $settings = [])
	{
		$this->transport = $transport;
		$this->clock     = $clock ?? static fn (): int => time();
		$this->overrides = $settings;
	}

	/**
	 * Whether the issuer and the client are configured at all, so a caller can
	 * answer "not set up yet" instead of a rejection meant for an attack.
	 */
	public function is_configured(): bool
	{
		$settings = $this->settings();

		return $settings['oidc_issuer'] !== '' && $settings['oidc_client_id'] !== '';
	}

	/**
	 * Builds the authorization request, storing nothing: the returned context
	 * must be kept by the caller and given back to complete_authorization().
	 *
	 * @return array{url:string,context:array{state:string,nonce:string,verifier:string,return_to:string}}
	 */
	public function begin_authorization(string $return_to = '/'): array
	{
		$settings  = $this->settings();
		$discovery = $this->discovery();

		$state    = $this->random_token();
		$nonce    = $this->random_token();
		$verifier = $this->random_token();
		$challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

		$query = [
			'response_type'         => 'code',
			'client_id'             => $settings['oidc_client_id'],
			'redirect_uri'          => $settings['oidc_redirect_uri'],
			'scope'                 => $settings['oidc_scopes'],
			'state'                 => $state,
			'nonce'                 => $nonce,
			'code_challenge'        => $challenge,
			'code_challenge_method' => 'S256',
		];

		$separator = str_contains($discovery['authorization_endpoint'], '?') ? '&' : '?';

		return [
			'url'     => $discovery['authorization_endpoint'] . $separator . http_build_query($query, '', '&', PHP_QUERY_RFC3986),
			'context' => [
				'state'     => $state,
				'nonce'     => $nonce,
				'verifier'  => $verifier,
				'return_to' => $this->local_return_to($return_to),
			],
		];
	}

	/**
	 * Validates the callback, exchanges the code and returns the verified claims.
	 *
	 * @param array<string,mixed>                                                $params  The callback's query parameters.
	 * @param array{state?:string,nonce?:string,verifier?:string,return_to?:string} $context What begin_authorization() returned.
	 * @return array{claims:array<string,mixed>,tokens:array<string,mixed>}
	 * @throws Oidc_exception on a provider error, a state mismatch, a failed exchange or an invalid id_token.
	 */
	public function complete_authorization(array $params, array $context): array
	{
		if (isset($params['error'])) {
			throw new Oidc_exception(
				'provider',
				'the identity provider returned ' . $this->scalar($params['error'])
					. (isset($params['error_description']) ? ': ' . $this->scalar($params['error_description']) : '')
			);
		}

		$expected = $context['state'] ?? '';
		$given    = $this->scalar($params['state'] ?? '');

		if ($expected === '' || $given === '' || !hash_equals($expected, $given)) {
			throw new Oidc_exception('state', 'the state parameter does not match the authorization attempt in progress');
		}

		$code = $this->scalar($params['code'] ?? '');

		if ($code === '') {
			throw new Oidc_exception('malformed', 'the callback carries no authorization code');
		}

		$tokens = $this->exchange_code($code, $context['verifier'] ?? '');
		$claims = $this->validate_id_token($this->scalar($tokens['id_token'] ?? ''), $context['nonce'] ?? '');

		return ['claims' => $this->with_userinfo($claims, $tokens), 'tokens' => $tokens];
	}

	/**
	 * Completes the identity with the userinfo endpoint when the id_token does not
	 * carry the email: several providers keep identity claims there and send only
	 * `sub` in the token. Claims from the verified id_token always win.
	 *
	 * @param array<string,mixed> $claims
	 * @param array<string,mixed> $tokens
	 * @return array<string,mixed>
	 */
	protected function with_userinfo(array $claims, array $tokens): array
	{
		$access_token = $this->scalar($tokens['access_token'] ?? '');
		$discovery    = $this->discovery();
		$endpoint     = $discovery['userinfo_endpoint'] ?? null;

		if ($access_token === '' || $this->scalar($claims['email'] ?? '') !== '' || !is_string($endpoint) || $endpoint === '') {
			return $claims;
		}

		$body = $this->request(
			'GET',
			$endpoint,
			['Authorization: Bearer ' . $access_token, 'Accept: application/json']
		);
		$info = json_decode($body, true);

		if (!is_array($info)) {
			throw new Oidc_exception('userinfo', 'the userinfo endpoint answered something that is not JSON');
		}

		// The subject must be the one the verified token carries: a different one is another identity.
		if ($this->scalar($info['sub'] ?? '') !== $this->scalar($claims['sub'] ?? '')) {
			throw new Oidc_exception('userinfo', 'the userinfo endpoint answered for a different subject');
		}

		// A key the token carries empty must not shadow the value userinfo brings.
		$verified = array_filter($claims, static fn ($value): bool => $value !== null);

		return [...$info, ...$verified];
	}

	/**
	 * Verifies an id_token and returns its claims.
	 *
	 * @param string $id_token       The compact JWS from the token endpoint.
	 * @param string $expected_nonce The nonce this attempt sent; empty skips only the nonce check.
	 * @return array<string,mixed>
	 * @throws Oidc_exception with error_key: malformed|algorithm|signature|issuer|audience|expired|issued_in_future|nonce
	 */
	public function validate_id_token(string $id_token, string $expected_nonce = ''): array
	{
		$parts = explode('.', $id_token);

		if (count($parts) !== 3) {
			throw new Oidc_exception('malformed', 'the id_token is not a compact JWS');
		}

		[$encoded_header, $encoded_payload, $encoded_signature] = $parts;

		$header  = $this->decode_json($encoded_header, 'header');
		$claims  = $this->decode_json($encoded_payload, 'payload');
		$algorithm = is_string($header['alg'] ?? null) ? $header['alg'] : '';

		if (!isset(self::ALGORITHMS[$algorithm])) {
			throw new Oidc_exception('algorithm', "the id_token is signed with '{$algorithm}', which this client does not verify");
		}

		$key = $this->signing_key(is_string($header['kid'] ?? null) ? $header['kid'] : '');
		$verified = openssl_verify($encoded_header . '.' . $encoded_payload, $this->base64url_decode($encoded_signature), $key, self::ALGORITHMS[$algorithm]);

		if ($verified !== 1) {
			throw new Oidc_exception('signature', 'the id_token signature does not verify against the issuer keys');
		}

		$settings = $this->settings();

		if ($this->scalar($claims['iss'] ?? '') !== $settings['oidc_issuer']) {
			throw new Oidc_exception('issuer', 'the id_token was issued by ' . json_encode($claims['iss'] ?? null) . ', not by the configured issuer');
		}

		$this->assert_audience($claims, $settings['oidc_client_id']);
		$this->assert_times($claims, $settings['oidc_clock_leeway']);

		if ($expected_nonce !== '') {
			$nonce = $this->scalar($claims['nonce'] ?? '');

			if ($nonce === '' || !hash_equals($expected_nonce, $nonce)) {
				throw new Oidc_exception('nonce', 'the id_token nonce does not match the one this attempt sent');
			}
		}

		if ($this->scalar($claims['sub'] ?? '') === '') {
			throw new Oidc_exception('malformed', 'the id_token carries no subject');
		}

		return $claims;
	}

	/**
	 * The provider's end-session URL, or null when it publishes none.
	 */
	public function logout_url(?string $id_token_hint = null): ?string
	{
		$discovery = $this->discovery();
		$endpoint  = $discovery['end_session_endpoint'] ?? null;

		if (!is_string($endpoint) || $endpoint === '') {
			return null;
		}

		$query = [];

		if (is_string($id_token_hint) && $id_token_hint !== '') {
			$query['id_token_hint'] = $id_token_hint;
		}

		$settings = $this->settings();

		if ($settings['oidc_post_logout_redirect'] !== '') {
			$query['post_logout_redirect_uri'] = $settings['oidc_post_logout_redirect'];
		}

		if ($query === []) {
			return $endpoint;
		}

		$separator = str_contains($endpoint, '?') ? '&' : '?';

		return $endpoint . $separator . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
	}

	/**
	 * The issuer's discovery document, read once per instance.
	 *
	 * @return array{authorization_endpoint:string,token_endpoint:string,jwks_uri:string,issuer:string,userinfo_endpoint?:string,end_session_endpoint?:string}
	 * @throws Oidc_exception
	 */
	public function discovery(): array
	{
		if ($this->discovery_document !== null) {
			return $this->discovery_document;
		}

		$settings = $this->settings();
		$issuer   = rtrim($settings['oidc_issuer'], '/');

		if ($issuer === '') {
			throw new Oidc_exception('not_configured', 'AUTH_OIDC_ISSUER is empty');
		}

		$response = $this->request('GET', $issuer . '/.well-known/openid-configuration');
		$document = json_decode($response, true);

		if (!is_array($document)) {
			throw new Oidc_exception('discovery', 'the discovery document at ' . $issuer . ' is not JSON');
		}

		if ($this->scalar($document['issuer'] ?? '') !== $settings['oidc_issuer']) {
			throw new Oidc_exception('discovery', 'the discovery document declares issuer ' . json_encode($document['issuer'] ?? null) . ', not the configured one');
		}

		foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $required) {
			$value = $document[$required] ?? null;

			if (!is_string($value) || $value === '') {
				throw new Oidc_exception('discovery', "the discovery document carries no {$required}");
			}

			if (!$this->is_secure_url($value)) {
				throw new Oidc_exception('discovery', "{$required} is not an https URL: {$value}");
			}
		}

		$this->discovery_document = $document;

		return $document;
	}

	/** @return array<string,mixed> */
	protected function settings(): array
	{
		if ($this->settings !== null) {
			return $this->settings;
		}

		$settings = $this->load_config();

		$settings['oidc_issuer']        = rtrim((string) ($settings['oidc_issuer'] ?? ''), '/');
		$settings['oidc_client_id']     = trim((string) ($settings['oidc_client_id'] ?? ''));
		$settings['oidc_client_secret'] = (string) ($settings['oidc_client_secret'] ?? '');
		$settings['oidc_scopes']        = trim((string) ($settings['oidc_scopes'] ?? 'openid profile email'));
		$settings['oidc_clock_leeway']  = (int) ($settings['oidc_clock_leeway'] ?? 60);
		$settings['oidc_http_timeout']  = (int) ($settings['oidc_http_timeout'] ?? 10);
		$settings['oidc_post_logout_redirect'] = (string) ($settings['oidc_post_logout_redirect'] ?? '');
		$settings['oidc_redirect_uri']  = (string) ($settings['oidc_redirect_uri'] ?? '');

		if ($settings['oidc_redirect_uri'] === '' && $settings['oidc_client_id'] !== '') {
			$settings['oidc_redirect_uri'] = function_exists('secure_url') ? secure_url('oidc/callback') : '/oidc/callback';
		}

		foreach ($this->overrides as $key => $value) {
			$settings[$key] = is_string($value) ? trim($value) : $value;
		}

		$this->settings = $settings;

		return $settings;
	}

	/**
	 * The configured values: the project's own `config/oidc.php` when it has one,
	 * otherwise the module's.
	 *
	 * @return array<string,mixed>
	 */
	protected function load_config(): array
	{
		$file = get_instance()->config->path('oidc');

		if ($file === null) {
			$file = dirname(__DIR__) . '/config/oidc.php';
		}

		/** @var array<string,mixed> $config */
		$config = [];

		include $file;

		return $config;
	}

	/**
	 * @param array<string,mixed> $claims
	 * @throws Oidc_exception
	 */
	protected function assert_audience(array $claims, string $client_id): void
	{
		$audience = $claims['aud'] ?? null;
		$list     = is_array($audience) ? array_map(fn ($value): string => $this->scalar($value), $audience) : [$this->scalar($audience)];

		if (!in_array($client_id, $list, true)) {
			throw new Oidc_exception('audience', 'the id_token audience ' . json_encode($audience) . ' does not include this client');
		}

		if (count($list) > 1 && $this->scalar($claims['azp'] ?? '') !== $client_id) {
			throw new Oidc_exception('audience', 'the id_token has several audiences and its azp is not this client');
		}
	}

	/**
	 * @param array<string,mixed> $claims
	 * @throws Oidc_exception
	 */
	protected function assert_times(array $claims, int $leeway): void
	{
		$now = (int) ($this->clock)();
		$exp = $claims['exp'] ?? null;
		$iat = $claims['iat'] ?? null;

		if (!is_numeric($exp)) {
			throw new Oidc_exception('malformed', 'the id_token carries no expiry');
		}

		if ($now > (int) $exp + $leeway) {
			throw new Oidc_exception('expired', 'the id_token expired at ' . gmdate('c', (int) $exp));
		}

		if (!is_numeric($iat)) {
			throw new Oidc_exception('malformed', 'the id_token carries no issued-at time');
		}

		if ((int) $iat - $leeway > $now) {
			throw new Oidc_exception('issued_in_future', 'the id_token was issued in the future: ' . gmdate('c', (int) $iat));
		}
	}

	/**
	 * @return array<string,mixed>
	 * @throws Oidc_exception
	 */
	protected function exchange_code(string $code, string $verifier): array
	{
		$settings = $this->settings();
		$discovery = $this->discovery();

		if ($verifier === '') {
			throw new Oidc_exception('state', 'the authorization attempt carries no PKCE verifier');
		}

		$form = [
			'grant_type'    => 'authorization_code',
			'code'          => $code,
			'redirect_uri'  => $settings['oidc_redirect_uri'],
			'client_id'     => $settings['oidc_client_id'],
			'code_verifier' => $verifier,
		];

		if ($settings['oidc_client_secret'] !== '') {
			$form['client_secret'] = $settings['oidc_client_secret'];
		}

		$body = $this->request(
			'POST',
			$discovery['token_endpoint'],
			[
				'Content-Type: application/x-www-form-urlencoded',
				'Accept: application/json',
			],
			http_build_query($form, '', '&', PHP_QUERY_RFC3986)
		);

		$tokens = json_decode($body, true);

		if (!is_array($tokens)) {
			throw new Oidc_exception('token_endpoint', 'the token endpoint answered something that is not JSON');
		}

		if (isset($tokens['error'])) {
			throw new Oidc_exception('token_endpoint', 'the token endpoint refused the code: ' . $this->scalar($tokens['error']));
		}

		if ($this->scalar($tokens['id_token'] ?? '') === '') {
			throw new Oidc_exception('token_endpoint', 'the token endpoint answered without an id_token');
		}

		return $tokens;
	}

	/**
	 * PEM public key for a JWKS entry, by key id.
	 *
	 * @throws Oidc_exception
	 */
	protected function signing_key(string $kid): string
	{
		$document = $this->jwks();
		$keys     = is_array($document['keys'] ?? null) ? $document['keys'] : [];

		foreach ($keys as $jwk) {
			if (!is_array($jwk) || ($jwk['kty'] ?? null) !== 'RSA') {
				continue;
			}

			if ($kid !== '' && ($jwk['kid'] ?? null) !== $kid) {
				continue;
			}

			if (($jwk['use'] ?? 'sig') !== 'sig') {
				continue;
			}

			return $this->jwk_to_pem($jwk);
		}

		throw new Oidc_exception('signature', 'the issuer publishes no RSA signing key for kid ' . json_encode($kid));
	}

	/** @return array<string,mixed> */
	protected function jwks(): array
	{
		if ($this->jwks_document !== null) {
			return $this->jwks_document;
		}

		$discovery = $this->discovery();
		$document  = json_decode($this->request('GET', $discovery['jwks_uri']), true);

		if (!is_array($document) || !is_array($document['keys'] ?? null)) {
			throw new Oidc_exception('discovery', 'the JWKS document is not a key set');
		}

		$this->jwks_document = $document;

		return $document;
	}

	/**
	 * @param array<string,mixed> $jwk An RSA JWK (n, e in base64url).
	 * @throws Oidc_exception
	 */
	protected function jwk_to_pem(array $jwk): string
	{
		$modulus  = is_string($jwk['n'] ?? null) ? $this->base64url_decode($jwk['n']) : '';
		$exponent = is_string($jwk['e'] ?? null) ? $this->base64url_decode($jwk['e']) : '';

		if ($modulus === '' || $exponent === '') {
			throw new Oidc_exception('discovery', 'an RSA key in the JWKS carries no modulus or exponent');
		}

		$rsa   = $this->der(0x30, $this->der_integer($modulus) . $this->der_integer($exponent));
		$algo  = $this->der(0x30, $this->der(0x06, "\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01") . "\x05\x00");
		$spki  = $this->der(0x30, $algo . $this->der(0x03, "\x00" . $rsa));

		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . '-----END PUBLIC KEY-----';
	}

	protected function der(int $tag, string $content): string
	{
		$length = strlen($content);

		if ($length < 0x80) {
			return chr($tag) . chr($length) . $content;
		}

		$encoded = ltrim(pack('N', $length), "\0");

		return chr($tag) . chr(0x80 | strlen($encoded)) . $encoded . $content;
	}

	protected function der_integer(string $bytes): string
	{
		$bytes = ltrim($bytes, "\0");

		if ($bytes === '') {
			$bytes = "\0";
		}

		if ((ord($bytes[0]) & 0x80) !== 0) {
			$bytes = "\0" . $bytes;
		}

		return $this->der(0x02, $bytes);
	}

	/**
	 * @param array<int,string> $headers
	 * @throws Oidc_exception
	 */
	protected function request(string $method, string $url, array $headers = ['Accept: application/json'], ?string $body = null): string
	{
		if (!$this->is_secure_url($url)) {
			throw new Oidc_exception('discovery', "refusing to call a non-https endpoint: {$url}");
		}

		if ($this->transport !== null) {
			$response = ($this->transport)($method, $url, $headers, $body);
		} else {
			$response = $this->curl($method, $url, $headers, $body);
		}

		$status = (int) ($response['status'] ?? 0);
		$text   = (string) ($response['body'] ?? '');

		if ($status < 200 || $status > 299) {
			throw new Oidc_exception('http', "{$method} {$url} answered {$status}");
		}

		return $text;
	}

	/**
	 * @param array<int,string> $headers
	 * @return array{status:int,body:string}
	 * @throws Oidc_exception
	 */
	protected function curl(string $method, string $url, array $headers, ?string $body): array
	{
		$settings = $this->settings();
		$handle   = curl_init($url);

		if ($handle === false) {
			throw new Oidc_exception('http', 'could not start a request to ' . $url);
		}

		curl_setopt_array($handle, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_TIMEOUT        => max(1, $settings['oidc_http_timeout']),
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_CUSTOMREQUEST  => $method,
		]);

		if ($body !== null) {
			curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
		}

		$text   = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
		$error  = curl_error($handle);
		curl_close($handle);

		if ($text === false) {
			throw new Oidc_exception('http', "{$method} {$url} failed: {$error}");
		}

		return ['status' => $status, 'body' => (string) $text];
	}

	/** https only, except for a loopback issuer used while developing against a local IdP. */
	protected function is_secure_url(string $url): bool
	{
		$parts = parse_url($url);

		if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
			return false;
		}

		if (strtolower((string) $parts['scheme']) === 'https') {
			return true;
		}

		return in_array(strtolower((string) $parts['host']), ['localhost', '127.0.0.1', '[::1]'], true);
	}

	/** Only a local path is a valid place to come back to: an absolute URL is an open redirect. */
	protected function local_return_to(string $return_to): string
	{
		if ($return_to === '' || $return_to[0] !== '/' || str_starts_with($return_to, '//')) {
			return '/';
		}

		return $return_to;
	}

	/** @return array<string,mixed> */
	protected function decode_json(string $encoded, string $part): array
	{
		$decoded = json_decode($this->base64url_decode($encoded), true);

		if (!is_array($decoded)) {
			throw new Oidc_exception('malformed', "the id_token {$part} is not a JSON object");
		}

		return $decoded;
	}

	protected function base64url_decode(string $value): string
	{
		$decoded = base64_decode(strtr($value, '-_', '+/'), true);

		return $decoded === false ? '' : $decoded;
	}

	protected function random_token(): string
	{
		return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
	}

	/** Reads a claim that must be a JSON scalar; anything else is unusable here. */
	protected function scalar(mixed $value): string
	{
		return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
	}
}
