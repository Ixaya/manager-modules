<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The two screens the panel needs, and the JSON they talk to.
 *
 * The pages are deliberately plain: the logic is the module's, and a project
 * with its own design system restyles these views without touching an endpoint.
 *
 * @property Passkeys_api_lib $passkeys_api_lib
 */
class Panel extends APP_Site_Controller
{
	protected bool $session_enabled = true;

	protected bool $language_enabled = true;

	protected array|string|null $language_file = 'passkeys';

	public function __construct()
	{
		parent::__construct();

		$this->load->helper('url');
		$this->load->library(['passkeys/passkeys_api_lib', 'ion_auth']);
	}

	/** Signing in with a key (or with the password, for whoever has none). */
	public function login(): void
	{
		$this->load->view('passkeys/login', [
			'options_url' => site_url('passkeys/panel/login_options'),
		]);
	}

	/** Managing one's own keys: needs a signed-in user. */
	public function register(): void
	{
		if ($this->ion_auth->get_user_id() === null) {
			redirect(site_url('passkeys/panel/login'));

			return;
		}

		$this->load->view('passkeys/register', [
			'label' => $this->lang->line('passkeys_register_title'),
		]);
	}

	public function login_options(): void
	{
		$this->json($this->passkeys_api_lib->login_options($this->payload()));
	}

	public function login_submit(): void
	{
		$this->json($this->passkeys_api_lib->login($this->payload(), true));
	}

	public function password_submit(): void
	{
		$this->json($this->passkeys_api_lib->password($this->payload(), true));
	}

	public function register_options(): void
	{
		$user = $this->current_user();

		$this->json($user === null
			? ['code' => 401, 'body' => ['status' => 0, 'message' => $this->lang->line('passkeys_error_login_required')]]
			: $this->passkeys_api_lib->options($user));
	}

	public function register_submit(): void
	{
		$user = $this->current_user();

		$this->json($user === null
			? ['code' => 401, 'body' => ['status' => 0, 'message' => $this->lang->line('passkeys_error_login_required')]]
			: $this->passkeys_api_lib->register($user, $this->payload()));
	}

	public function credentials(): void
	{
		$user = $this->current_user();

		$this->json($user === null
			? ['code' => 401, 'body' => ['status' => 0, 'message' => $this->lang->line('passkeys_error_login_required')]]
			: $this->passkeys_api_lib->credentials($user));
	}

	public function rename_submit(): void
	{
		$user = $this->current_user();

		$this->json($user === null
			? ['code' => 401, 'body' => ['status' => 0, 'message' => $this->lang->line('passkeys_error_login_required')]]
			: $this->passkeys_api_lib->rename($user, $this->payload()));
	}

	public function delete_submit(): void
	{
		$user = $this->current_user();

		$this->json($user === null
			? ['code' => 401, 'body' => ['status' => 0, 'message' => $this->lang->line('passkeys_error_login_required')]]
			: $this->passkeys_api_lib->forget($user, $this->payload()));
	}

	/** @param array{code: int, body: array<string,mixed>} $result */
	protected function json(array $result): void
	{
		$this->output
			->set_status_header($result['code'])
			->set_content_type('application/json', 'UTF-8')
			->set_header('Cache-Control: no-store')
			->set_output((string) json_encode($result['body']));
	}

	protected function current_user(): ?object
	{
		$id = $this->ion_auth->get_user_id();

		if ($id === null || (int) $id <= 0) {
			return null;
		}

		$user = $this->ion_auth->user((int) $id)->row();

		return is_object($user) ? $user : null;
	}

	/** @return array<string,mixed> */
	protected function payload(): array
	{
		$body = $this->input->raw_input_stream;
		$json = is_string($body) && trim($body) !== '' ? json_decode($body, true) : null;

		if (is_array($json)) {
			return $json;
		}

		$post = $this->input->post();

		return is_array($post) ? $post : [];
	}
}
