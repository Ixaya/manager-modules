<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The module's REST surface, for clients that authenticate with an API key.
 *
 * Registering and managing keys needs a signed-in user; the three sign-in
 * routes are open, because that is what they are for.
 *
 * @property Passkeys_api_lib $passkeys_api_lib
 */
class Api extends APP_Rest_Controller
{
	public function __construct()
	{
		$this->methods['*']['log_protect'] = ['password', 'credential'];
		$this->methods['login_options_post']['auth_override'] = 'none';
		$this->methods['login_post']['auth_override'] = 'none';
		$this->methods['password_post']['auth_override'] = 'none';

		parent::__construct();

		$this->load->library(['passkeys/passkeys_api_lib', 'ion_auth']);
	}

	public function register_options_post(): void
	{
		$this->send($this->passkeys_api_lib->options($this->current_user()));
	}

	public function register_post(): void
	{
		$this->send($this->passkeys_api_lib->register($this->current_user(), $this->payload()));
	}

	public function credentials_get(): void
	{
		$this->send($this->passkeys_api_lib->credentials($this->current_user()));
	}

	public function rename_post(): void
	{
		$this->send($this->passkeys_api_lib->rename($this->current_user(), $this->payload()));
	}

	public function delete_post(): void
	{
		$this->send($this->passkeys_api_lib->forget($this->current_user(), $this->payload()));
	}

	public function login_options_post(): void
	{
		$this->send($this->passkeys_api_lib->login_options($this->payload()));
	}

	public function login_post(): void
	{
		$this->send($this->passkeys_api_lib->login($this->payload(), false));
	}

	public function password_post(): void
	{
		$this->send($this->passkeys_api_lib->password($this->payload(), false));
	}

	/** @param array{code: int, body: array<string,mixed>} $result */
	protected function send(array $result): void
	{
		$this->response($result['body'], $result['code']);
	}

	protected function current_user(): object
	{
		$user = $this->ion_auth->user((int) $this->user_id)->row();

		if (!is_object($user)) {
			$this->response(['status' => 0, 'message' => 'No signed-in user for this key.'], 401);
		}

		return $user;
	}

	/** @return array<string,mixed> */
	protected function payload(): array
	{
		$payload = $this->post();

		return is_array($payload) ? $payload : [];
	}
}
