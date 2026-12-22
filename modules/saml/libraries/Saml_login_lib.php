<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Saml_exception.php';

use OneLogin\Saml2\Auth;

/**
 * The SP-initiated half: an AuthnRequest, the request IDs waiting for an
 * answer, and the only paths a RelayState may name.
 *
 * RelayState is a redirect target the IdP echoes back. It arrives from a
 * request, so it is checked against a local-path rule (or an explicit host
 * allow-list) before anything follows it — otherwise the login endpoint is an
 * open redirect on a trusted domain.
 */
class Saml_login_lib
{
	/** Session key with the AuthnRequest IDs still awaiting a Response. */
	public const SESSION_PENDING = 'saml_pending_requests';

	/** How long an AuthnRequest ID is accepted, in seconds. */
	protected const PENDING_TTL = 900;

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
		$this->CI->load->library('saml/saml_settings_lib');
	}

	/**
	 * Where to send the browser to start a login, and the request it carries.
	 *
	 * @return array{url: string, request_id: string, relay_state: string}
	 * @throws Saml_exception when the IdP metadata or the configuration is incomplete
	 */
	public function login_url(string $relay_state = ''): array
	{
		$relay       = $this->relay_state($relay_state);
		$auth        = new Auth($this->settings()->settings_array());
		$url         = $auth->login($relay, [], false, false, true);
		$request_id  = (string) $auth->getLastRequestID();

		$this->remember($request_id);

		return ['url' => (string) $url, 'request_id' => $request_id, 'relay_state' => $relay];
	}

	/** @return list<string> request IDs this session is waiting for */
	public function pending_request_ids(): array
	{
		$pending = $this->session_get();

		return array_keys($pending);
	}

	/** Drops a request ID once its Response was accepted: a request is answered once. */
	public function consume_request_id(string $request_id): void
	{
		if ($request_id === '') {
			return;
		}

		$pending = $this->session_get();

		if (!isset($pending[$request_id])) {
			return;
		}

		unset($pending[$request_id]);

		$this->session_set($pending);
	}

	/**
	 * The RelayState to return to: a local path, an allow-listed absolute URL,
	 * or the configured default. Never the raw input.
	 */
	public function relay_state(string $raw): string
	{
		$fallback = (string) $this->settings()->config('saml_default_relay_state', '/');
		$raw      = trim($raw);

		if ($raw === '') {
			return $fallback;
		}

		if ($this->is_local_path($raw) || $this->is_allowed_url($raw)) {
			return $raw;
		}

		return $fallback;
	}

	protected function settings(): Saml_settings_lib
	{
		return $this->CI->saml_settings_lib;
	}

	/** Records the ID for PENDING_TTL, dropping the ones that already expired. */
	protected function remember(string $request_id): void
	{
		if ($request_id === '') {
			return;
		}

		$pending              = $this->session_get();
		$pending[$request_id] = time() + self::PENDING_TTL;

		$this->session_set($pending);
	}

	/** @return array<string, int> */
	protected function session_get(): array
	{
		if (!isset($this->CI->session)) {
			return [];
		}

		$pending = $this->CI->session->userdata(self::SESSION_PENDING);
		if (!is_array($pending)) {
			return [];
		}

		$now = time();

		return array_filter($pending, static fn ($expires) => is_int($expires) && $expires > $now);
	}

	/** @param array<string, int> $pending */
	protected function session_set(array $pending): void
	{
		if (!isset($this->CI->session)) {
			return;
		}

		$this->CI->session->set_userdata(self::SESSION_PENDING, $pending);
	}

	protected function is_local_path(string $url): bool
	{
		return str_starts_with($url, '/')
			&& !str_starts_with($url, '//')
			&& strpos($url, '\\') === false
			&& preg_match('/[\r\n\t]/', $url) === 0;
	}

	protected function is_allowed_url(string $url): bool
	{
		if (filter_var($url, FILTER_VALIDATE_URL) === false) {
			return false;
		}

		$scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
		$host   = (string) parse_url($url, PHP_URL_HOST);

		if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
			return false;
		}

		$allowed = (array) $this->settings()->config('saml_relay_state_hosts', []);

		return in_array(strtolower($host), array_map(static fn ($item) => strtolower((string) $item), $allowed), true);
	}
}
