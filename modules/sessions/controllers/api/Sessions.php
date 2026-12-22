<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Where am I signed in, and how do I close one of those.
 *
 * These endpoints answer for the browser's own session, not for an API key: the
 * subject is "this session", which only the session cookie can identify.
 *
 * @property Sessions_lib $sessions_lib
 */
class Sessions extends APP_Rest_Controller
{
	public function __construct()
	{
		// Session-backed, not key-backed; the session id is the whole point.
		$this->methods['*']['auth_override'] = 'none';

		parent::__construct();

		// These endpoints answer for the browser session, so it has to exist here
		// even when the project does not autoload it.
		$this->load->library('session');
	}

	/** Open sessions of the signed-in user, the current one marked. */
	public function index_get(): void
	{
		$user_id = $this->require_user();

		$sessions = $this->sessions_lib()->list_active($user_id, $this->sessions_lib()->current_session_id());
		if ($sessions === null) {
			$this->response(['status' => 0, 'message' => 'Failed to load sessions.'], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);
		}

		$this->response([
			'status' => 1,
			'response' => ['sessions' => $sessions, 'total' => count($sessions)],
		], REST_Controller::HTTP_OK);
	}

	/** The signed-in user's latest sign-ins. */
	public function history_get(): void
	{
		$user_id = $this->require_user();

		$limit = $this->get('limit');
		$limit = is_numeric($limit) ? (int) $limit : null;

		$logins = $this->sessions_lib()->history($user_id, $limit);
		if ($logins === null) {
			$this->response(['status' => 0, 'message' => 'Failed to load the login history.'], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);
		}

		$this->response([
			'status' => 1,
			'response' => ['logins' => $logins, 'total' => count($logins)],
		], REST_Controller::HTTP_OK);
	}

	/** Closes one of the signed-in user's other sessions. */
	public function revoke_post(): void
	{
		$user_id = $this->require_user();

		$id = $this->post('id');
		if (!is_numeric($id) || (int) $id <= 0) {
			$this->response(['status' => 0, 'message' => 'The session ID is required.'], REST_Controller::HTTP_BAD_REQUEST);
		}

		$sessions_lib = $this->sessions_lib();
		$current_session_id = $sessions_lib->current_session_id();

		if (!$sessions_lib->revoke($user_id, (int) $id, $current_session_id)) {
			$this->response([
				'status' => 0,
				'message' => 'The session was not closed: it is this session, it is not yours, or it is already closed.',
			], REST_Controller::HTTP_BAD_REQUEST);
		}

		$this->response(['status' => 1, 'message' => 'Session closed successfully.'], REST_Controller::HTTP_OK);
	}

	/** Closes every session of the signed-in user except this one. */
	public function revoke_others_post(): void
	{
		$user_id = $this->require_user();

		$sessions_lib = $this->sessions_lib();
		$closed = $sessions_lib->revoke_others($user_id, $sessions_lib->current_session_id());
		if ($closed === null) {
			$this->response(['status' => 0, 'message' => 'Failed to close the other sessions.'], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);
		}

		$this->response([
			'status' => 1,
			'message' => $closed === 0 ? 'There were no other sessions to close.' : 'Other sessions closed successfully.',
			'response' => ['closed' => $closed],
		], REST_Controller::HTTP_OK);
	}

	/** Another user's open sessions, for the level named in sessions_admin_level. */
	public function user_get(): void
	{
		$actor_id = $this->require_user();

		$target_id = $this->get('id');
		if (!is_numeric($target_id) || (int) $target_id <= 0) {
			$this->response(['status' => 0, 'message' => 'The user ID is required.'], REST_Controller::HTTP_BAD_REQUEST);
		}
		$target_id = (int) $target_id;

		$sessions_lib = $this->sessions_lib();
		if ($target_id !== $actor_id && !$sessions_lib->can_see_others($actor_id)) {
			$this->response([
				'status' => 0,
				'message' => 'You are not allowed to read another user\'s sessions.',
			], REST_Controller::HTTP_FORBIDDEN);
		}

		// None of these rows is "this session": they belong to somebody else.
		$current_session_id = $target_id === $actor_id ? $sessions_lib->current_session_id() : null;

		$sessions = $sessions_lib->list_active($target_id, $current_session_id);
		if ($sessions === null) {
			$this->response(['status' => 0, 'message' => 'Failed to load sessions.'], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);
		}

		$this->response([
			'status' => 1,
			'response' => ['sessions' => $sessions, 'total' => count($sessions)],
		], REST_Controller::HTTP_OK);
	}

	private function sessions_lib(): Sessions_lib
	{
		$this->load->library('sessions/sessions_lib');

		return $this->sessions_lib;
	}

	/** The signed-in user, or a 401 written out and the request ended. */
	private function require_user(): int
	{
		$user_id = $this->sessions_lib()->current_user_id();
		if ($user_id === null) {
			$this->response(['status' => 0, 'message' => 'Authentication is required.'], REST_Controller::HTTP_UNAUTHORIZED);
		}

		return $user_id;
	}
}
