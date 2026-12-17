<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Saml_exception.php';

/**
 * Remembers accepted assertion IDs so the same Response cannot be replayed
 * while it is still inside its validity window.
 *
 * The store is a table with a unique hash and an expiry; it is pruned on every
 * write and capped, so it cannot grow without bound. The unique index — not the
 * read that precedes the insert — is what makes the check correct under two
 * concurrent posts of the same assertion.
 */
class Saml_replay_lib
{
	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
		$this->CI->load->library('saml/saml_settings_lib');
		$this->CI->load->model('saml/saml_assertion_replay');
	}

	/**
	 * Claims an assertion ID for this installation.
	 *
	 * @throws Saml_exception When it was already accepted (`replayed_assertion`)
	 */
	public function claim(string $assertion_id, int $expires_at): void
	{
		$assertion_id = trim($assertion_id);

		if ($assertion_id === '') {
			throw new Saml_exception('invalid_response', 'an empty assertion ID cannot be remembered');
		}

		$model   = $this->model();
		$hash    = $this->hash($assertion_id);
		$now     = time();
		$expires = max($now + 1, $expires_at);

		if ($model->get_by_hash($hash) !== null) {
			throw new Saml_exception('replayed_assertion', 'assertion ' . $assertion_id . ' was already accepted');
		}

		$model->delete_expired($now);

		try {
			$model->insert(['assertion_id_hash' => $hash, 'expires_at' => $expires]);
		} catch (Throwable $exception) {
			if ($this->is_claimed($assertion_id)) {
				throw new Saml_exception('replayed_assertion', 'assertion ' . $assertion_id . ' was accepted by a concurrent request');
			}

			throw $exception;
		}

		$max_rows = (int) $this->CI->saml_settings_lib->config('saml_replay_max_rows', 5000);

		if ($max_rows > 0) {
			$model->trim_to($max_rows);
		}
	}

	public function is_claimed(string $assertion_id): bool
	{
		return $this->model()->get_by_hash($this->hash($assertion_id)) !== null;
	}

	protected function model(): Saml_assertion_replay
	{
		return $this->CI->saml_assertion_replay;
	}

	protected function hash(string $assertion_id): string
	{
		return hash('sha256', $assertion_id);
	}
}
