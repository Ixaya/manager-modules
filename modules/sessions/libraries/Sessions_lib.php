<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Sessions_device.php';

/**
 * The rules behind the sessions screen: one row per successful sign-in, the
 * list of sessions a user has open, and closing one without closing the rest.
 *
 * Revocation deletes the framework's own session row: marking the module's row
 * alone would leave the device signed in.
 */
class Sessions_lib
{
	/** Methods a sign-in may declare; anything else is a programming error. */
	public const AUTH_METHODS = [
		'password',
		'passkey',
		'oidc',
		'saml',
	];

	/** Session key holding the last moment this session stamped its row. */
	public const TOUCHED_KEY = 'sessions_touched_at';

	/** Session key holding the method the sign-in declared, so the hook does not guess. */
	public const METHOD_KEY = 'sessions_auth_method';

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();

		// No section: keys carry the sessions_ prefix, and a project's own config wins.
		$this->CI->load->config('sessions', false, true);
		$this->CI->load->model('sessions/user_session');
	}

	/** The signed-in user's id, or null when this request carries no session. */
	public function current_user_id(): ?int
	{
		if ($this->CI->load->is_loaded('session') === false) {
			return null;
		}

		$user_id = (int) $this->CI->session->userdata('user_id');

		return $user_id > 0 ? $user_id : null;
	}

	/** The id of the session doing this request, or null when there is none. */
	public function current_session_id(): ?string
	{
		if ($this->CI->load->is_loaded('session') === false) {
			return null;
		}

		// `userdata('session_id')` is not a stored key: the id is PHP's own.
		$session_id = session_id();

		return is_string($session_id) && $session_id !== '' ? $session_id : null;
	}

	/**
	 * Records a successful sign-in and returns the new row's id.
	 *
	 * Call it from the route that just authenticated the user; a row created by
	 * the touch hook instead says the configured default method.
	 *
	 * @param string      $auth_method One of AUTH_METHODS.
	 * @param string|null $session_id  Defaults to the session doing this request.
	 * @throws InvalidArgumentException When the method is not one of AUTH_METHODS.
	 */
	public function record_login(int $user_id, string $auth_method = 'password', ?string $session_id = null): ?int
	{
		$this->assert_auth_method($auth_method);

		$session_id = $session_id ?? $this->current_session_id();
		if ($session_id === null) {
			log_message('error', "sessions: no session id to record a sign-in for user {$user_id}.");

			return null;
		}

		$existing = $this->CI->user_session->get_by_session_id($session_id);
		if (is_array($existing)) {
			if ((int) $existing['user_id'] !== $user_id) {
				log_message('error', "sessions: session {$session_id} already belongs to another user; sign-in of user {$user_id} not recorded.");

				return null;
			}

			return (int) $existing['id'];
		}

		$now = mgr_get_now_date_time_sql_format();
		$user_agent = (string) $this->CI->input->user_agent();

		$id = $this->CI->user_session->insert([
			'user_id' => $user_id,
			'session_id' => $session_id,
			'ip' => (string) $this->CI->input->ip_address(),
			'user_agent' => $user_agent,
			'device_label' => (new Sessions_device())->label($user_agent),
			'auth_method' => $auth_method,
			'created_at' => $now,
			'last_seen_at' => $now,
		]);

		if ($id === false) {
			// The unique index on session_id is what a concurrent request hits.
			$existing = $this->CI->user_session->get_by_session_id($session_id);
			if (is_array($existing)) {
				return (int) $existing['id'];
			}

			log_message('error', "sessions: could not record the sign-in of user {$user_id}.");

			return null;
		}

		$this->remember_method($auth_method);

		return (int) $id;
	}

	/**
	 * Keeps the current session's row fresh, at most once per touch interval.
	 *
	 * Cheap by construction: the session itself remembers when it last ran, so
	 * the common request does no query at all.
	 */
	public function touch(): void
	{
		$user_id = $this->current_user_id();
		$session_id = $this->current_session_id();
		if ($user_id === null || $session_id === null) {
			return;
		}

		$interval = max(0, (int) $this->setting('sessions_touch_interval', 60));
		$touched_at = (int) $this->CI->session->userdata(self::TOUCHED_KEY);
		if ($touched_at > 0 && (time() - $touched_at) < $interval) {
			return;
		}

		$this->CI->session->set_userdata(self::TOUCHED_KEY, time());

		$row = $this->CI->user_session->get_by_session_id($session_id);
		if (!is_array($row)) {
			$this->record_login($user_id, $this->remembered_method(), $session_id);

			return;
		}

		if (!$this->CI->user_session->touch_by_session_id($session_id)) {
			log_message('error', "sessions: could not stamp last_seen_at for session {$session_id}.");
		}
	}

	/**
	 * The user's open sessions, most recent activity first, with the current one marked.
	 *
	 * @param string|null $current_session_id Which row is "this session"; omitted, none is.
	 * @return ?array Rows without the session id, or null when the query failed.
	 */
	public function list_active(int $user_id, ?string $current_session_id = null): ?array
	{
		$rows = $this->CI->user_session->get_active_by_user($user_id, $this->expired_before());

		if ($rows === null) {
			return null;
		}

		$sessions = [];
		foreach ($rows as $row) {
			$sessions[] = $this->present($row, $current_session_id);
		}

		return $sessions;
	}

	/**
	 * The user's latest sign-ins, successful and closed alike.
	 *
	 * @return ?array Rows without the session id, or null when the query failed.
	 */
	public function history(int $user_id, ?int $limit = null): ?array
	{
		$limit = $limit ?? (int) $this->setting('sessions_history_limit', 20);
		$limit = max(1, min(100, $limit));

		$rows = $this->CI->user_session->get_history_by_user($user_id, $limit);

		if ($rows === null) {
			return null;
		}

		return array_map(fn (array $row): array => $this->present_login($row), $rows);
	}

	/** Whether this user's sessions are the ones being asked for by somebody else. */
	public function can_see_others(int $user_id): bool
	{
		$required = $this->setting('sessions_admin_level', LEVEL_ADMIN);

		return $this->user_level($user_id) >= (int) $required;
	}

	/** The highest group level the user holds; 0 when they hold none. */
	public function user_level(int $user_id): int
	{
		$this->CI->load->model('ion_auth_model');

		$level = 0;
		foreach ($this->CI->ion_auth_model->get_users_groups($user_id)->result() as $group) {
			$level = max($level, (int) $group->level);
		}

		return $level;
	}

	/**
	 * Closes one session: marks the row and deletes the session that backs it.
	 *
	 * @param string|null $current_session_id Refuses the session doing the request.
	 */
	public function revoke(int $user_id, int $id, ?string $current_session_id = null): bool
	{
		$row = $this->CI->user_session->get_for_user($id, $user_id);
		if (!is_array($row)) {
			return false;
		}

		if ($current_session_id !== null && (string) $row['session_id'] === $current_session_id) {
			log_message('info', "sessions: refused to revoke the session doing the request (user {$user_id}).");

			return false;
		}

		return $this->CI->user_session->revoke($id, (string) $row['session_id']);
	}

	/**
	 * Closes every open session of the user except the current one.
	 *
	 * @return ?int Sessions closed, or null when they could not be closed.
	 */
	public function revoke_others(int $user_id, ?string $current_session_id): ?int
	{
		if ($current_session_id === null) {
			log_message('error', "sessions: refusing to close every session of user {$user_id} without knowing the current one.");

			return null;
		}

		$rows = $this->CI->user_session->get_active_by_user($user_id, $this->expired_before());
		if ($rows === null) {
			return null;
		}

		$ids = [];
		$session_ids = [];
		foreach ($rows as $row) {
			if ((string) $row['session_id'] === $current_session_id) {
				continue;
			}
			$ids[] = (int) $row['id'];
			$session_ids[] = (string) $row['session_id'];
		}

		if ($ids === []) {
			return 0;
		}

		return $this->CI->user_session->revoke_many($ids, $session_ids) ? count($ids) : null;
	}

	/**
	 * Drops rows that can no longer answer anything: closed ones past the
	 * history window, and open ones idle for longer than the session expires.
	 *
	 * @return ?array{revoked: int, expired: int} Rows removed per rule, or null on a failed query.
	 */
	public function purge(): ?array
	{
		$retention_days = max(0, (int) $this->setting('sessions_history_retention_days', 90));
		$revoked = $this->CI->user_session->purge_revoked(
			date('Y-m-d H:i:s', time() - $retention_days * 86400)
		);

		if ($revoked === null) {
			return null;
		}

		$expired = $this->CI->user_session->purge_expired($this->expired_before());
		if ($expired === null) {
			return null;
		}

		log_message('info', "sessions: purged {$revoked} revoked and {$expired} expired row(s).");

		return ['revoked' => $revoked, 'expired' => $expired];
	}

	/** @throws InvalidArgumentException When the method is not one of AUTH_METHODS. */
	private function assert_auth_method(string $auth_method): void
	{
		if (!in_array($auth_method, self::AUTH_METHODS, true)) {
			throw new InvalidArgumentException(
				"Sessions_lib: unknown auth method '{$auth_method}' — one of " . implode(', ', self::AUTH_METHODS) . ' is required.'
			);
		}
	}

	private function remember_method(string $auth_method): void
	{
		if ($this->CI->load->is_loaded('session') !== false) {
			$this->CI->session->set_userdata(self::METHOD_KEY, $auth_method);
		}
	}

	private function remembered_method(): string
	{
		$method = $this->CI->load->is_loaded('session') !== false
			? $this->CI->session->userdata(self::METHOD_KEY)
			: null;

		if (is_string($method) && in_array($method, self::AUTH_METHODS, true)) {
			return $method;
		}

		return (string) $this->setting('sessions_default_auth_method', 'password');
	}

	/** A row as the API returns it: no session id, and "current" spelled out. */
	private function present(array $row, ?string $current_session_id = null): array
	{
		$current = $current_session_id !== null
			&& isset($row['session_id'])
			&& (string) $row['session_id'] === $current_session_id;

		$row = $this->without_session_id($row);
		$row['current'] = $current;

		return $row;
	}

	/** A history row: a past sign-in is never "this session", so it carries no flag. */
	private function present_login(array $row): array
	{
		return $this->without_session_id($row);
	}

	private function without_session_id(array $row): array
	{
		unset($row['session_id']);

		$row['id'] = (int) $row['id'];

		return $row;
	}

	private function expired_before(): string
	{
		return date('Y-m-d H:i:s', time() - max(1, (int) $this->setting('sessions_expiration', 7200)));
	}

	private function setting(string $key, mixed $default): mixed
	{
		$value = config_item($key);

		return $value === null ? $default : $value;
	}
}
