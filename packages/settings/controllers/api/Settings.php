<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The settings of the panel: list what the caller may see, read one key, ask
 * why it resolved that way, and write or delete one value.
 *
 * Every endpoint authenticates with an API key (the base class), so the actor
 * is always a person; server-side code uses the library, not this API. A
 * secret never leaves in clear — its response says `defined` and nothing else.
 *
 * @property Settings_lib $settings_lib
 */
class Settings extends APP_Rest_Controller
{
	/** Everything the caller may see: global rows, a module's, their own. */
	public function index_get(): void
	{
		$actor = $this->actor_id();
		$settings = $this->settings_lib();

		try {
			$values = $settings->list_values($actor, $this->module_param(), $this->scope_param());
		} catch (Settings_exception $exception) {
			$this->refuse($settings, $exception);

			return;
		}

		if ($values === null) {
			$this->response(['status' => 0, 'message' => $settings->line('settings_error_query_failed')], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);
		}

		$this->response([
			'status' => 1,
			'response' => ['values' => $values, 'total' => count($values)],
		], REST_Controller::HTTP_OK);
	}

	/** One key, resolved through the five layers. */
	public function show_get(): void
	{
		$actor = $this->actor_id();
		$settings = $this->settings_lib();
		$key = $this->key_param($settings);

		if (!$settings->can_read($actor)) {
			$this->response(['status' => 0, 'message' => $settings->line('settings_error_not_allowed')], REST_Controller::HTTP_FORBIDDEN);
		}

		try {
			$value = $settings->present($key, $actor, $this->module_param());
		} catch (Settings_exception $exception) {
			$this->refuse($settings, $exception);

			return;
		}

		if ($value === null) {
			$this->response(['status' => 0, 'message' => $settings->line('settings_error_not_found')], REST_Controller::HTTP_NOT_FOUND);
		}

		$this->response(['status' => 1, 'response' => $value], REST_Controller::HTTP_OK);
	}

	/** Why a key resolves the way it does: every layer, in order, and the winner. */
	public function explain_get(): void
	{
		$actor = $this->actor_id();
		$settings = $this->settings_lib();
		$key = $this->key_param($settings);

		if (!$settings->can_read($actor)) {
			$this->response(['status' => 0, 'message' => $settings->line('settings_error_not_allowed')], REST_Controller::HTTP_FORBIDDEN);
		}

		$trace = $settings->explain($key, $actor, $this->module_param());
		$trace['found'] = $trace['winner'] !== null;

		$this->response(['status' => 1, 'response' => $trace], REST_Controller::HTTP_OK);
	}

	/** Writes one value; the default scope is the caller's own. */
	public function set_post(): void
	{
		$actor = $this->actor_id();
		$settings = $this->settings_lib();
		$key = $this->key_param($settings);

		$value = $this->param('value');
		if ($value === null) {
			$this->response(['status' => 0, 'message' => $settings->line('settings_error_value_required')], REST_Controller::HTTP_BAD_REQUEST);
		}

		$type = $this->param('type');
		$type = is_string($type) && $type !== '' ? $type : Settings_schema::TYPE_STRING;

		$scope = $this->scope_param(default: Settings_schema::SCOPE_USER);

		try {
			$written = $settings->set(
				key: $key,
				value: $value,
				type: $type,
				scope: $scope,
				actor_id: $actor,
				module: $this->module_param(),
				auth_method: 'api_key',
			);
		} catch (Settings_exception $exception) {
			$this->refuse($settings, $exception);

			return;
		}

		if (!$written) {
			$this->response(['status' => 0, 'message' => $settings->line('settings_error_query_failed')], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);
		}

		$this->response(['status' => 1, 'message' => $settings->line('settings_msg_saved')], REST_Controller::HTTP_OK);
	}

	/** Removes one stored value; the default scope is the caller's own. */
	public function delete_post(): void
	{
		$actor = $this->actor_id();
		$settings = $this->settings_lib();
		$key = $this->key_param($settings);

		try {
			$deleted = $settings->forget(
				key: $key,
				scope: $this->scope_param(default: Settings_schema::SCOPE_USER),
				actor_id: $actor,
				module: $this->module_param(),
				auth_method: 'api_key',
			);
		} catch (Settings_exception $exception) {
			$this->refuse($settings, $exception);

			return;
		}

		$this->response([
			'status' => 1,
			'message' => $settings->line($deleted ? 'settings_msg_deleted' : 'settings_msg_nothing_deleted'),
			'response' => ['deleted' => $deleted],
		], REST_Controller::HTTP_OK);
	}

	/** The caller's id, or a 401 written out and the request ended. */
	private function actor_id(): int
	{
		$actor = (int) $this->user_id;
		if ($actor <= 0) {
			$this->response(['status' => 0, 'message' => 'Authentication is required.'], REST_Controller::HTTP_UNAUTHORIZED);
		}

		return $actor;
	}

	private function settings_lib(): Settings_lib
	{
		$this->load->library('settings/settings_lib');

		return $this->settings_lib;
	}

	/** The key a request names, or a 400 written out and the request ended. */
	private function key_param(Settings_lib $settings): string
	{
		$key = $this->param('key');
		if (!is_string($key) || $key === '') {
			$this->response(['status' => 0, 'message' => $settings->line('settings_error_key_required')], REST_Controller::HTTP_BAD_REQUEST);
		}

		return $key;
	}

	private function module_param(): ?string
	{
		$module = $this->param('module');

		return is_string($module) && $module !== '' ? $module : null;
	}

	private function scope_param(string $default = ''): ?string
	{
		$scope = $this->param('scope');

		return is_string($scope) && $scope !== '' ? $scope : ($default === '' ? null : $default);
	}

	/** A parameter from the body when it is there, from the query string otherwise. */
	private function param(string $name): mixed
	{
		$value = $this->post($name);

		return $value ?? $this->get($name);
	}

	/** Maps a refusal to its HTTP code, translates it, and ends the request. */
	private function refuse(Settings_lib $settings, Settings_exception $exception): void
	{
		$status = match ($exception->error_key()) {
			'settings_error_not_allowed' => REST_Controller::HTTP_FORBIDDEN,
			'settings_error_no_encryption_key',
			'settings_error_encrypt_failed',
			'settings_error_decrypt_failed',
			'settings_error_query_failed' => REST_Controller::HTTP_INTERNAL_SERVER_ERROR,
			default => REST_Controller::HTTP_BAD_REQUEST,
		};

		if ($status >= REST_Controller::HTTP_INTERNAL_SERVER_ERROR) {
			log_message('error', 'settings: ' . $exception->getMessage());
		} else {
			log_message('debug', 'settings: ' . $exception->getMessage());
		}

		$this->response(['status' => 0, 'message' => $settings->line($exception->error_key())], $status);
	}
}
