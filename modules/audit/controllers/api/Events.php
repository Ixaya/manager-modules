<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The audit trail over HTTP: read it, export it, verify its seal, purge it.
 *
 * A browser session or an API key both identify the caller, and the module's
 * own permission decides what that caller may do — being an administrator is
 * not a grant. There is no action that updates or deletes one entry; the only
 * deletion is the purge below, which is recorded as it happens.
 *
 * @property Audit_lib $audit_lib
 */
class Events extends APP_Rest_Controller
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

	/** One page of the trail, newest first, with the four filters. */
	public function index_get(): void
	{
		$actor_id = $this->actor_id();
		$page = null;

		try {
			$page = $this->audit_lib()->search($actor_id, $this->list_query());
		} catch (Audit_denied_exception $exception) {
			$this->forbidden($exception);

			return;
		} catch (InvalidArgumentException $exception) {
			$this->bad_request($exception);

			return;
		}

		if ($page === null) {
			$this->server_error('Failed to load the audit trail.');

			return;
		}

		$this->response(['status' => 1, 'response' => $page], REST_Controller::HTTP_OK);
	}

	/** The same filtered rows as a JSON or CSV file. */
	public function export_get(): void
	{
		$actor_id = $this->actor_id();
		$format = $this->get('format');
		$format = is_string($format) && $format !== '' ? $format : 'json';
		$export = null;

		try {
			$export = $this->audit_lib()->export($actor_id, $this->list_query(), $format);
		} catch (Audit_denied_exception $exception) {
			$this->forbidden($exception);

			return;
		} catch (InvalidArgumentException $exception) {
			$this->bad_request($exception);

			return;
		}

		if ($export === null) {
			$this->server_error('Failed to build the export.');

			return;
		}

		$this->output
			->set_content_type($export['content_type'], 'utf-8')
			->set_header('Content-Disposition: attachment; filename="' . $export['filename'] . '"')
			->set_output($export['body']);
	}

	/** Recomputes the chain and answers whether the history still holds. */
	public function verify_get(): void
	{
		$actor_id = $this->actor_id();
		$result = null;

		try {
			$result = $this->audit_lib()->verify($actor_id);
		} catch (Audit_denied_exception $exception) {
			$this->forbidden($exception);

			return;
		}

		if ($result === null) {
			$this->server_error('Failed to read the audit trail.');

			return;
		}

		$this->response(['status' => 1, 'response' => $result], REST_Controller::HTTP_OK);
	}

	/** Deletes entries older than `before`, and records that it did. */
	public function purge_post(): void
	{
		$actor_id = $this->actor_id();
		$before = $this->post('before');
		$before = is_string($before) ? trim($before) : '';
		$result = null;

		if ($before === '') {
			$this->response(['status' => 0, 'message' => 'The `before` date is required.'], REST_Controller::HTTP_BAD_REQUEST);

			return;
		}

		try {
			$result = $this->audit_lib()->purge($actor_id, $before);
		} catch (Audit_denied_exception $exception) {
			$this->forbidden($exception);

			return;
		} catch (InvalidArgumentException $exception) {
			$this->bad_request($exception);

			return;
		} catch (RuntimeException $exception) {
			$this->response(['status' => 0, 'message' => $exception->getMessage()], REST_Controller::HTTP_FORBIDDEN);

			return;
		}

		if ($result === null) {
			$this->server_error('Failed to purge the audit trail.');

			return;
		}

		$this->response(['status' => 1, 'message' => 'Audit entries purged.', 'response' => $result], REST_Controller::HTTP_OK);
	}

	/** The query parameters a filter or a page may read. */
	protected function list_query(): array
	{
		$query = [];

		foreach (['user_id', 'action', 'entity_type', 'entity_id', 'result', 'from', 'to', 'page', 'limit'] as $key) {
			$value = $this->get($key);

			if ($value === null || $value === '') {
				continue;
			}

			$query[$key] = $value;
		}

		return $query;
	}

	/** The caller, or a 401 written out and the request ended. */
	protected function actor_id(): int
	{
		$key_user_id = is_numeric($this->user_id) ? (int) $this->user_id : null;
		$actor_id = $this->audit_lib()->access()->current_user_id($key_user_id);

		if ($actor_id === null) {
			$this->response(['status' => 0, 'message' => 'Authentication is required.'], REST_Controller::HTTP_UNAUTHORIZED);
		}

		return (int) $actor_id;
	}

	protected function forbidden(Audit_denied_exception $exception): void
	{
		log_message('error', 'audit: refused a request — ' . $exception->getMessage());

		$this->response(['status' => 0, 'message' => 'You are not allowed to use the audit trail.'], REST_Controller::HTTP_FORBIDDEN);
	}

	protected function bad_request(InvalidArgumentException $exception): void
	{
		log_message('error', 'audit: refused invalid input — ' . $exception->getMessage());

		$this->response(['status' => 0, 'message' => $exception->getMessage()], REST_Controller::HTTP_BAD_REQUEST);
	}

	protected function server_error(string $message): void
	{
		$this->response(['status' => 0, 'message' => $message], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);
	}

	protected function audit_lib(): Audit_lib
	{
		$this->load->library('audit/audit_lib');

		return $this->audit_lib;
	}
}
