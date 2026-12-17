<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The three endpoints of a SAML Service Provider.
 *
 * `login` sends the browser to the IdP (SP-initiated), `acs` receives the
 * Response the IdP posts back (SP- and IdP-initiated), and `metadata` publishes
 * the EntityDescriptor an IdP administrator imports. Every rejection leaves with
 * its own message and a status that says whose fault it is: the browser for a
 * refused assertion, our configuration for an unusable one.
 *
 * @property Saml_login_lib $saml_login_lib
 * @property Saml_response_lib $saml_response_lib
 * @property Saml_replay_lib $saml_replay_lib
 * @property Saml_metadata_lib $saml_metadata_lib
 * @property Saml_identity_lib $saml_identity_lib
 */
class Auth extends APP_Site_Controller
{
	protected bool $session_enabled = true;

	protected bool $language_enabled = true;

	protected array|string|null $language_file = 'saml';

	public function __construct()
	{
		parent::__construct();

		$this->load->helper('url');
		$this->load->library([
			'saml/saml_login_lib',
			'saml/saml_response_lib',
			'saml/saml_replay_lib',
			'saml/saml_metadata_lib',
			'saml/saml_identity_lib',
		]);
	}

	/** Starts an SP-initiated login. */
	public function login(): void
	{
		try {
			$login = $this->saml_login_lib->login_url($this->relay_state_input());
		} catch (Saml_exception $exception) {
			$this->fail($exception);

			return;
		}

		redirect($login['url']);
	}

	/** The Assertion Consumer Service: the IdP posts the Response here. */
	public function acs(): void
	{
		$relay_state = $this->relay_state_input();

		try {
			$assertion = $this->saml_response_lib->validate(
				(string) $this->input->post('SAMLResponse'),
				$this->saml_login_lib->pending_request_ids()
			);

			$this->saml_replay_lib->claim($assertion['assertion_id'], $assertion['expires_at']);
			$this->saml_login_lib->consume_request_id((string) $assertion['in_response_to']);

			$identity = $this->saml_identity_lib->identity(
				$assertion['name_id'],
				$assertion['name_id_format'],
				$assertion['attributes']
			);

			$resolved = $this->saml_identity_lib->resolve($identity);

			if (!$this->saml_identity_lib->start_session($resolved['user'])) {
				throw new Saml_exception('session_failed', 'the framework refused to open a session for user ' . (int) $resolved['user']->id);
			}
		} catch (Saml_exception $exception) {
			$this->fail($exception);

			return;
		}

		log_message('info', 'saml: login user_id=' . (int) $resolved['user']->id
			. ' issuer=' . $assertion['issuer']
			. ' created=' . (int) $resolved['created']
			. ' groups added=' . (int) $resolved['groups_added']);

		redirect($this->saml_login_lib->relay_state($relay_state));
	}

	/** The SP metadata the IdP imports. */
	public function metadata(): void
	{
		try {
			$xml = $this->saml_metadata_lib->sp_metadata();
		} catch (Saml_exception $exception) {
			$this->fail($exception);

			return;
		}

		$this->output
			->set_content_type('application/samlmetadata+xml', 'UTF-8')
			->set_header('Cache-Control: no-store')
			->set_output($xml);
	}

	/** RelayState arrives in the POST body from the IdP, or as `next` on our own link. */
	protected function relay_state_input(): string
	{
		$from_post = $this->input->post('RelayState');

		if (is_string($from_post) && trim($from_post) !== '') {
			return trim($from_post);
		}

		$from_query = $this->input->get('next');

		return is_string($from_query) ? trim($from_query) : '';
	}

	/** Logs the toolkit's diagnosis and answers with the translated code. */
	protected function fail(Saml_exception $exception): void
	{
		log_message('error', 'saml: ' . $exception->getMessage());

		$message = $this->lang->line('saml_error_' . $exception->reason());

		$this->output
			->set_status_header($this->status_for($exception->reason()))
			->set_content_type('text/plain', 'UTF-8')
			->set_output(is_string($message) ? $message : $exception->getMessage());
	}

	/** Our misconfiguration is not the browser's fault, and it is not a 401 either. */
	protected function status_for(string $reason): int
	{
		return in_array($reason, ['configuration_incomplete', 'idp_metadata_unavailable', 'decryption_failed'], true)
			? 503
			: 400;
	}
}
