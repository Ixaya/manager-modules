<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The seals over HTTP: read them, and stamp a digest.
 *
 * A browser session or an API key both identify the caller, and the module's own
 * permission decides what that caller may do — being an administrator is not a
 * grant. There is no route that updates or deletes a seal, and no route that
 * accepts a token: a token is produced by the TSA and only ever read back.
 *
 * @property Timestamp_lib $timestamp_lib
 */
class Seals extends APP_Rest_Controller
{
	public function __construct()
	{
		// A browser session and an API key are both callers, so the REST layer
		// must not demand a key: 'allow' still resolves one when it is sent,
		// which is what puts the key's user in $this->user_id.
		$this->methods['*']['auth_override'] = 'allow';

		parent::__construct();

		$this->load->library('session');
	}

	/** One page of seals, newest first, with the verdict each token gets now. */
	public function index_get(): void
	{
		$actor_id = $this->actor_id();
		$page = null;

		try {
			$page = $this->timestamp_lib()->seals($actor_id, $this->list_query());
		} catch (Timestamp_denied_exception $exception) {
			$this->forbidden($exception);

			return;
		} catch (InvalidArgumentException $exception) {
			$this->bad_request($exception);

			return;
		}

		if ($page === null) {
			$this->server_error('Failed to load the seals.');

			return;
		}

		$this->response(['status' => 1, 'response' => $page], REST_Controller::HTTP_OK);
	}

	/** One seal, re-read from storage and verified. */
	public function view_get(): void
	{
		$actor_id = $this->actor_id();
		$id = $this->get('id');
		$seal = null;

		if (!is_numeric($id) || (int) $id < 1) {
			$this->response(['status' => 0, 'message' => 'The `id` of a seal is required.'], REST_Controller::HTTP_BAD_REQUEST);

			return;
		}

		try {
			$seal = $this->timestamp_lib()->verify($actor_id, (int) $id);
		} catch (Timestamp_denied_exception $exception) {
			$this->forbidden($exception);

			return;
		}

		if ($seal === null) {
			$this->response(['status' => 0, 'message' => 'There is no such seal.'], REST_Controller::HTTP_NOT_FOUND);

			return;
		}

		$this->response(['status' => 1, 'response' => $seal], REST_Controller::HTTP_OK);
	}

	/** Stamps the `digest` of a document and answers the seal that was stored. */
	public function stamp_post(): void
	{
		$actor_id = $this->actor_id();
		$digest = $this->post('digest');
		$seal = null;

		if (!is_string($digest) || trim($digest) === '') {
			$this->response(['status' => 0, 'message' => 'The `digest` of the document is required.'], REST_Controller::HTTP_BAD_REQUEST);

			return;
		}

		try {
			$seal = $this->timestamp_lib()->stamp($actor_id, $digest);
		} catch (Timestamp_denied_exception $exception) {
			$this->forbidden($exception);

			return;
		} catch (InvalidArgumentException $exception) {
			$this->bad_request($exception);

			return;
		} catch (Timestamp_configuration_exception $exception) {
			log_message('error', 'timestamp: refused a stamp request — ' . $exception->getMessage());

			$this->server_error('This installation has no usable TSA configuration.');

			return;
		} catch (Timestamp_tsa_exception $exception) {
			log_message('error', 'timestamp: the TSA did not grant a seal — ' . $exception->getMessage());

			$this->response(['status' => 0, 'message' => $exception->getMessage()], REST_Controller::HTTP_BAD_GATEWAY);

			return;
		} catch (Timestamp_exception $exception) {
			log_message('error', 'timestamp: a seal could not be stored — ' . $exception->getMessage());

			$this->server_error('The token was granted but the seal could not be stored.');

			return;
		}

		$this->response(['status' => 1, 'message' => 'The digest was stamped.', 'response' => $seal], REST_Controller::HTTP_CREATED);
	}

	/** The query parameters a page may read. */
	protected function list_query(): array
	{
		$query = [];

		foreach (['page', 'limit'] as $key) {
			$value = $this->get($key);

			if ($value === null || $value === '') {
				continue;
			}

			$query[$key] = $value;
		}

		return $query;
	}

	/** The caller, or a 401 written out. */
	protected function actor_id(): int
	{
		$key_user_id = is_numeric($this->user_id) ? (int) $this->user_id : null;
		$actor_id = $this->timestamp_lib()->access()->current_user_id($key_user_id);

		if ($actor_id === null) {
			$this->response(['status' => 0, 'message' => 'Authentication is required.'], REST_Controller::HTTP_UNAUTHORIZED);
		}

		return (int) $actor_id;
	}

	protected function forbidden(Timestamp_denied_exception $exception): void
	{
		log_message('error', 'timestamp: refused a request — ' . $exception->getMessage());

		$this->response(['status' => 0, 'message' => 'You are not allowed to use the timestamp seals.'], REST_Controller::HTTP_FORBIDDEN);
	}

	protected function bad_request(InvalidArgumentException $exception): void
	{
		log_message('error', 'timestamp: refused invalid input — ' . $exception->getMessage());

		$this->response(['status' => 0, 'message' => $exception->getMessage()], REST_Controller::HTTP_BAD_REQUEST);
	}

	protected function server_error(string $message): void
	{
		$this->response(['status' => 0, 'message' => $message], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);
	}

	protected function timestamp_lib(): Timestamp_lib
	{
		$this->load->library('timestamp/timestamp_lib');

		return $this->timestamp_lib;
	}
}
