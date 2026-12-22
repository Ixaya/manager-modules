<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Oidc_client.php';
require_once __DIR__ . '/Oidc_identity.php';

/**
 * The session-facing half of the sign-in: keeps the per-attempt context in the
 * session, resolves the identity, opens and closes the Ion Auth session, and
 * translates a rejection for the person looking at the page.
 *
 * The controllers are the thin HTTP shell around this; everything that can be
 * asserted is here.
 */
class Oidc_signin
{
	/** Session key holding the attempt in progress (state, nonce, verifier, return_to). */
	public const ATTEMPT_KEY = 'oidc_attempt';

	/** Session key holding the id_token, kept only as the provider's logout hint. */
	public const ID_TOKEN_KEY = 'oidc_id_token';

	/**
	 * Starts an attempt and returns the provider URL to send the browser to.
	 *
	 * @throws Oidc_exception when the module is not configured or the discovery fails.
	 */
	public function start(string $return_to = '/'): string
	{
		$client = new Oidc_client();

		if (!$client->is_configured()) {
			throw new Oidc_exception('not_configured', 'AUTH_OIDC_ISSUER and AUTH_OIDC_CLIENT_ID must be set');
		}

		$attempt = $client->begin_authorization($return_to);
		$session = get_instance()->session;

		$session->set_userdata(self::ATTEMPT_KEY, $attempt['context']);

		return $attempt['url'];
	}

	/**
	 * Completes the attempt: verifies the callback, maps the identity and opens the session.
	 *
	 * @param array<string,mixed> $params The callback's query parameters.
	 * @return string The local path to land on.
	 * @throws Oidc_exception when the attempt, the token or the identity is refused.
	 */
	public function complete(array $params): string
	{
		$session = get_instance()->session;
		$attempt = $session->userdata(self::ATTEMPT_KEY);

		// Single use: a replayed callback finds nothing to match its state against.
		$session->unset_userdata(self::ATTEMPT_KEY);

		if (!is_array($attempt)) {
			throw new Oidc_exception('state', 'no authorization attempt is in progress');
		}

		$result   = (new Oidc_client())->complete_authorization($params, $attempt);
		$resolved = (new Oidc_identity())->resolve($result['claims']);
		$ion_auth = $this->ion_auth();

		if (!$ion_auth->set_session($resolved['user'])) {
			throw new Oidc_exception('session', 'the session could not be started');
		}

		// Same as the password route: new session id after the privilege change (session fixation).
		$session->sess_regenerate(false);

		$ion_auth->update_last_login((int) $resolved['user']->id);
		$session->set_userdata(self::ID_TOKEN_KEY, (string) ($result['tokens']['id_token'] ?? ''));

		log_message('info', "oidc: user {$resolved['user']->id} signed in (linked=" . (int) $resolved['linked']
			. ', created=' . (int) $resolved['created'] . ', groups added=' . $resolved['groups_added'] . ')');

		return (string) ($attempt['return_to'] ?? '/');
	}

	/** Closes the local session and returns the provider's end-session URL, when it publishes one. */
	public function end(): ?string
	{
		$session      = get_instance()->session;
		$id_token     = (string) ($session->userdata(self::ID_TOKEN_KEY) ?? '');
		$session->unset_userdata(self::ID_TOKEN_KEY);

		$this->ion_auth()->logout();

		try {
			$client = new Oidc_client();
		} catch (Oidc_exception $exception) {
			log_message('error', 'oidc: ' . $exception->getMessage());

			return null;
		}

		return $client->is_configured() ? $client->logout_url($id_token !== '' ? $id_token : null) : null;
	}

	/**
	 * The translated message and HTTP status for a rejection: never a 500, and
	 * the diagnostic goes to the log.
	 *
	 * @return array{message:string,status:int}
	 */
	public function explain(Oidc_exception $exception): array
	{
		log_message('error', 'oidc: ' . $exception->error_key . ' — ' . $exception->getMessage());

		$status = match ($exception->error_key) {
			'not_configured' => 503,
			'discovery', 'http', 'token_endpoint', 'provider' => 502,
			'session' => 500,
			default => 401,
		};

		$line = get_instance()->lang->line('oidc_error_' . $exception->error_key);

		return [
			'message' => is_string($line) ? $line : $exception->getMessage(),
			'status'  => $status,
		];
	}

	protected function ion_auth(): object
	{
		$ci = get_instance();
		$ci->load->library('ion_auth');

		return $ci->ion_auth;
	}
}
