<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Settings_access.php';
require_once __DIR__ . '/Settings_crypto.php';
require_once __DIR__ . '/Settings_exception.php';
require_once __DIR__ . '/Settings_schema.php';

/**
 * Typed settings resolved from five layers, in this order: user, module,
 * global, file, environment. The first layer that defines a key wins, and
 * `explain()` shows why.
 *
 * The three database layers are written from here, audited together with the
 * change they describe; the file and environment layers are read-only, which
 * is what lets a project keep its deploy-time defaults where they are.
 */
final class Settings_lib
{
	/** Precedence, highest first — a change here changes every caller's view of a key. */
	public const LAYERS = ['user', 'module', 'global', 'file', 'environment'];

	private readonly CI_Controller $CI;

	private readonly Settings_access $access;

	private ?Settings_crypto $crypto = null;

	private ?bool $audit_module = null;

	private bool $language_loaded = false;

	public function __construct()
	{
		$this->CI = get_instance();

		$this->load_config();
		$this->CI->load->model('settings/setting_audit');
		$this->CI->load->model('settings/setting_value');

		$this->access = new Settings_access($this->CI);
	}

	/**
	 * The module's defaults, then the project's own application/config/settings.php
	 * on top. Read through the config API with the module named, so the result
	 * does not depend on which module happens to be dispatching the request.
	 */
	private function load_config(): void
	{
		$defaults = $this->CI->config->read('settings', 'settings', true) ?? [];
		$project = $this->CI->config->read('settings', '', true) ?? [];

		foreach ([...$defaults, ...$project] as $name => $value) {
			$this->CI->config->set_item($name, $value);
		}
	}

	/** The value the layers agree on, as its declared type, or $default. */
	public function get(string $key, mixed $default = null, ?int $user_id = null, ?string $module = null): mixed
	{
		$resolved = $this->resolve($key, $user_id, $module);

		return $resolved === null ? $default : $resolved['value'];
	}

	/** The value as an integer, or $default when no layer defines it or it does not fit. */
	public function int(string $key, int $default = 0, ?int $user_id = null, ?string $module = null): int
	{
		$value = $this->get($key, null, $user_id, $module);

		if ($value === null) {
			return $default;
		}

		if (is_bool($value)) {
			return $value ? 1 : 0;
		}

		if (is_numeric($value)) {
			return (int) $value;
		}

		log_message('error', "settings: '{$key}' does not hold an integer; using the default.");

		return $default;
	}

	/** The value as a boolean, or $default when no layer defines it or it does not fit. */
	public function bool(string $key, bool $default = false, ?int $user_id = null, ?string $module = null): bool
	{
		$value = $this->get($key, null, $user_id, $module);

		if ($value === null) {
			return $default;
		}

		if (is_bool($value)) {
			return $value;
		}

		$normalized = is_string($value) ? strtolower(trim($value)) : $value;

		$verdict = match (true) {
			$normalized === true, $normalized === 1, $normalized === '1', $normalized === 'true', $normalized === 'yes', $normalized === 'on' => true,
			$normalized === false, $normalized === 0, $normalized === '0', $normalized === 'false', $normalized === 'no', $normalized === 'off' => false,
			default => null,
		};

		if ($verdict === null) {
			log_message('error', "settings: '{$key}' does not hold a boolean; using the default.");
		}

		return $verdict ?? $default;
	}

	/**
	 * The value as an array, or $default.
	 *
	 * @param array<string, mixed>|null $default
	 * @return array<string, mixed>|null
	 */
	public function json(string $key, ?array $default = null, ?int $user_id = null, ?string $module = null): ?array
	{
		$value = $this->get($key, null, $user_id, $module);

		if (is_array($value)) {
			return $value;
		}

		if (is_string($value) && $value !== '') {
			$decoded = json_decode($value, true);
			if (is_array($decoded)) {
				return $decoded;
			}
		}

		if ($value !== null) {
			log_message('error', "settings: '{$key}' does not hold a JSON object; using the default.");
		}

		return $default;
	}

	/** The value in clear, for server-side use only: never for a response body. */
	public function secret(string $key, ?string $default = null, ?int $user_id = null, ?string $module = null): ?string
	{
		$value = $this->get($key, null, $user_id, $module);

		if (is_string($value)) {
			return $value;
		}

		if ($value !== null) {
			log_message('error', "settings: '{$key}' does not hold a string secret; using the default.");
		}

		return $default;
	}

	public function is_defined(string $key, ?int $user_id = null, ?string $module = null): bool
	{
		return $this->resolve($key, $user_id, $module) !== null;
	}

	/**
	 * Every layer for one key, in resolution order, with the winner named and a
	 * secret reduced to "defined" — safe to hand to a caller.
	 *
	 * @return array{key: string, winner: ?string, layers: list<array{layer: string, source: string, defined: bool, type: ?string, value: mixed}>}
	 */
	public function explain(string $key, ?int $user_id = null, ?string $module = null): array
	{
		$layers = [];
		$winner = null;

		foreach ($this->candidates($key, $user_id, $module) as $layer => $candidate) {
			if ($winner === null && $candidate['defined']) {
				$winner = $layer;
			}

			$layers[] = [
				'layer' => $layer,
				'source' => $candidate['source'],
				'defined' => $candidate['defined'],
				'type' => $candidate['type'],
				'value' => $this->must_mask($key, $candidate['type']) ? null : $candidate['value'],
			];
		}

		return ['key' => $key, 'winner' => $winner, 'layers' => $layers];
	}

	/**
	 * One key as a response body: a secret is reported as defined and its value
	 * is never included.
	 *
	 * @return array{key: string, type: string, defined: bool, source: string, value: mixed}|null
	 */
	public function present(string $key, ?int $user_id = null, ?string $module = null): ?array
	{
		$resolved = $this->resolve($key, $user_id, $module);

		if ($resolved === null) {
			return null;
		}

		return [
			'key' => $key,
			'type' => $resolved['type'],
			'defined' => true,
			'source' => $resolved['source'],
			'value' => $this->must_mask($key, $resolved['type']) ? null : $resolved['value'],
		];
	}

	/**
	 * The stored rows the actor may see: global, the module's, and their own.
	 *
	 * @param string|null $scope One of Settings_schema::SCOPES; null lists all three.
	 * @return list<array{key: string, scope: string, module: ?string, type: string, defined: bool, value: mixed, updated_at: string}>|null
	 * @throws Settings_exception When the actor may not read.
	 */
	public function list_values(int $actor_id, ?string $module = null, ?string $scope = null): ?array
	{
		if (!$this->access->can_read($actor_id)) {
			throw new Settings_exception('settings_error_not_allowed');
		}

		$scopes = $scope === null ? Settings_schema::SCOPES : [$this->assert_scope($scope)];
		$rows = [];

		foreach ($scopes as $current) {
			$owner = match ($current) {
				Settings_schema::SCOPE_GLOBAL => Settings_schema::GLOBAL_SCOPE_KEY,
				Settings_schema::SCOPE_MODULE => $module,
				Settings_schema::SCOPE_USER => $actor_id > 0 ? (string) $actor_id : null,
				default => throw new Settings_exception('settings_error_unknown_scope', "'{$current}'"),
			};

			if ($owner === null) {
				continue;
			}

			$found = $this->CI->setting_value->get_by_scope($current, $owner);
			if ($found === null) {
				log_message('error', "settings: could not list scope '{$current}'.");

				return null;
			}

			foreach ($found as $row) {
				$rows[] = $this->present_row($row);
			}
		}

		return $rows;
	}

	/**
	 * Writes one value into the database and appends its audit row, in one
	 * transaction: a change nobody can trace is not written at all.
	 *
	 * @param string $scope One of Settings_schema::SCOPES.
	 * @param int    $actor_id The person changing it; 0 is server-side code.
	 * @throws Settings_exception On an invalid key, type, scope or value, or a refused scope.
	 */
	public function set(
		string $key,
		mixed $value,
		string $type = Settings_schema::TYPE_STRING,
		string $scope = Settings_schema::SCOPE_USER,
		int $actor_id = Settings_schema::SYSTEM_ACTOR,
		?string $module = null,
		?string $auth_method = null,
	): bool {
		$this->assert_key($key);
		$this->assert_type($type);
		$owner = $this->owner_for($scope, $actor_id, $module);

		if (!$this->access->can_write_scope($actor_id, $scope)) {
			log_message('info', "settings: actor {$actor_id} may not write scope '{$scope}' ('{$key}').");

			throw new Settings_exception('settings_error_not_allowed');
		}

		$stored = $this->encode($type, $value);
		$existing = $this->CI->setting_value->get_one($scope, $owner, $key);

		if (is_array($existing) && (string) $existing['type'] !== $type) {
			throw new Settings_exception('settings_error_type_mismatch', "stored as '{$existing['type']}', written as '{$type}'");
		}

		$now = mgr_get_now_date_time_sql_format();

		$this->CI->db->trans_start();

		$written = is_array($existing)
			? $this->CI->setting_value->update_value((int) $existing['id'], $type, $stored, $now)
			: $this->CI->setting_value->insert_value($scope, $owner, $key, $type, $stored, $now);

		if ($written === false) {
			$this->CI->db->trans_rollback();
			log_message('error', "settings: could not write '{$key}' in scope '{$scope}'.");

			return false;
		}

		$audited = $this->record_audit(
			$key,
			$scope,
			$owner,
			$actor_id,
			$this->audit_value($key, is_array($existing) ? $existing : null),
			$this->audit_value($key, ['type' => $type, 'value' => $stored]),
			auth_method: $auth_method,
		);

		if (!$audited) {
			$this->CI->db->trans_rollback();
			log_message('error', "settings: could not append the audit row for '{$key}'; the write was rolled back.");

			return false;
		}

		$this->CI->db->trans_complete();

		return (bool) $this->CI->db->trans_status();
	}

	/**
	 * Removes one stored value and records the removal. False when there was
	 * nothing stored, so a caller can tell "deleted" from "was not there".
	 *
	 * @throws Settings_exception On an invalid key or scope, or a refused scope.
	 */
	public function forget(
		string $key,
		string $scope = Settings_schema::SCOPE_USER,
		int $actor_id = Settings_schema::SYSTEM_ACTOR,
		?string $module = null,
		?string $auth_method = null,
	): bool {
		$this->assert_key($key);
		$owner = $this->owner_for($scope, $actor_id, $module);

		if (!$this->access->can_write_scope($actor_id, $scope)) {
			log_message('info', "settings: actor {$actor_id} may not delete scope '{$scope}' ('{$key}').");

			throw new Settings_exception('settings_error_not_allowed');
		}

		$existing = $this->CI->setting_value->get_one($scope, $owner, $key);
		if (!is_array($existing)) {
			return false;
		}

		$this->CI->db->trans_start();

		if (!$this->CI->setting_value->delete_value($scope, $owner, $key)) {
			$this->CI->db->trans_rollback();
			log_message('error', "settings: could not delete '{$key}' in scope '{$scope}'.");

			return false;
		}

		if (!$this->record_audit($key, $scope, $owner, $actor_id, $this->audit_value($key, $existing), null, deleted: true, auth_method: $auth_method)) {
			$this->CI->db->trans_rollback();
			log_message('error', "settings: could not append the audit row for the deletion of '{$key}'.");

			return false;
		}

		$this->CI->db->trans_complete();

		return (bool) $this->CI->db->trans_status();
	}

	public function can_read(int $actor_id): bool
	{
		return $this->access->can_read($actor_id);
	}

	public function can_write(int $actor_id, string $scope): bool
	{
		return $this->access->can_write_scope($actor_id, $scope);
	}

	/** The module's own message in the current language. */
	public function line(string $message_key): string
	{
		$this->load_language();

		$line = $this->CI->lang->line($message_key);

		return is_string($line) && $line !== '' ? $line : $message_key;
	}

	/** @return array{type: string, value: mixed, source: string}|null */
	private function resolve(string $key, ?int $user_id, ?string $module): ?array
	{
		foreach ($this->candidates($key, $user_id, $module) as $candidate) {
			if ($candidate['defined']) {
				return ['type' => (string) $candidate['type'], 'value' => $candidate['value'], 'source' => $candidate['source']];
			}
		}

		return null;
	}

	/**
	 * One candidate per layer, always in the same order.
	 *
	 * @return array<string, array{defined: bool, type: ?string, value: mixed, source: string}>
	 */
	private function candidates(string $key, ?int $user_id, ?string $module): array
	{
		return [
			'user' => $this->row_candidate(Settings_schema::SCOPE_USER, $user_id === null ? null : (string) $user_id, $key),
			'module' => $this->row_candidate(Settings_schema::SCOPE_MODULE, $module, $key),
			'global' => $this->row_candidate(Settings_schema::SCOPE_GLOBAL, Settings_schema::GLOBAL_SCOPE_KEY, $key),
			'file' => $this->file_candidate($key),
			'environment' => $this->environment_candidate($key),
		];
	}

	/** @return array{defined: bool, type: ?string, value: mixed, source: string} */
	private function row_candidate(string $scope, ?string $owner, string $key): array
	{
		$absent = ['defined' => false, 'type' => null, 'value' => null, 'source' => 'database'];

		if ($owner === null) {
			return $absent;
		}

		$row = $this->CI->setting_value->get_one($scope, $owner, $key);
		if (!is_array($row)) {
			return $absent;
		}

		$type = (string) $row['type'];

		return [
			'defined' => true,
			'type' => $type,
			'value' => $this->decode($type, $row['value'] === null ? null : (string) $row['value']),
			'source' => 'database',
		];
	}

	/** @return array{defined: bool, type: ?string, value: mixed, source: string} */
	private function file_candidate(string $key): array
	{
		$absent = ['defined' => false, 'type' => null, 'value' => null, 'source' => 'file'];

		$item = (string) config_item('settings_file_values_item');
		$values = $item === '' ? null : config_item($item);

		if (!is_array($values) || !array_key_exists($key, $values)) {
			return $absent;
		}

		$value = $values[$key];

		return [
			'defined' => true,
			'type' => $this->native_type($value),
			'value' => $value,
			'source' => 'file',
		];
	}

	/** @return array{defined: bool, type: ?string, value: mixed, source: string} */
	private function environment_candidate(string $key): array
	{
		$absent = ['defined' => false, 'type' => null, 'value' => null, 'source' => 'environment'];

		$value = mgr_env($this->environment_name($key));

		// An empty environment variable resolves to null through mgr_env(): a blank
		// line in .env means "not set", so only the file and database layers can hold ''.
		if (!is_scalar($value)) {
			return $absent;
		}

		return [
			'defined' => true,
			'type' => Settings_schema::TYPE_STRING,
			'value' => (string) $value,
			'source' => 'environment',
		];
	}

	private function environment_name(string $key): string
	{
		$prefix = (string) config_item('settings_env_prefix');

		return $prefix . strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '_', $key));
	}

	/** The PHP type of a file-layer value, mapped onto the module's five types. */
	private function native_type(mixed $value): string
	{
		return match (true) {
			is_array($value) => Settings_schema::TYPE_JSON,
			is_bool($value) => Settings_schema::TYPE_BOOL,
			is_int($value) => Settings_schema::TYPE_INT,
			default => Settings_schema::TYPE_STRING,
		};
	}

	/** @throws Settings_exception On an invalid key: empty, too long, or with a forbidden character. */
	private function assert_key(string $key): void
	{
		$max_length = (int) config_item('settings_key_max_length');

		if ($key === '' || strlen($key) > $max_length || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $key) !== 1) {
			throw new Settings_exception('settings_error_invalid_key', "'{$key}' (max {$max_length} chars)");
		}
	}

	/** @throws Settings_exception On a type outside Settings_schema::TYPES. */
	private function assert_type(string $type): void
	{
		if (!in_array($type, Settings_schema::TYPES, true)) {
			throw new Settings_exception('settings_error_unknown_type', "'{$type}'");
		}
	}

	/** @throws Settings_exception On a scope outside Settings_schema::SCOPES. */
	private function assert_scope(string $scope): string
	{
		if (!in_array($scope, Settings_schema::SCOPES, true)) {
			throw new Settings_exception('settings_error_unknown_scope', "'{$scope}'");
		}

		return $scope;
	}

	/**
	 * The scope_key a row gets: '' global, the module name, or the actor's own
	 * id — a person never writes another person's row.
	 *
	 * @throws Settings_exception When the scope needs an owner it was not given.
	 */
	private function owner_for(string $scope, int $actor_id, ?string $module): string
	{
		return match ($this->assert_scope($scope)) {
			Settings_schema::SCOPE_GLOBAL => Settings_schema::GLOBAL_SCOPE_KEY,
			Settings_schema::SCOPE_MODULE => $module === null || $module === ''
				? throw new Settings_exception('settings_error_module_required')
				: $module,
			Settings_schema::SCOPE_USER => $actor_id <= 0
				? throw new Settings_exception('settings_error_actor_required')
				: (string) $actor_id,
			default => throw new Settings_exception('settings_error_unknown_scope', "'{$scope}'"),
		};
	}

	/** @throws Settings_exception On a value that does not fit its declared type. */
	private function encode(string $type, mixed $value): string
	{
		return match ($type) {
			Settings_schema::TYPE_STRING => $this->as_string($value),
			Settings_schema::TYPE_INT => (string) $this->as_int($value),
			Settings_schema::TYPE_BOOL => $this->as_bool($value) ? '1' : '0',
			Settings_schema::TYPE_JSON => $this->as_json($value),
			Settings_schema::TYPE_SECRET => $this->crypto()->encrypt($this->as_string($value)),
			default => throw new Settings_exception('settings_error_unknown_type', "'{$type}'"),
		};
	}

	private function decode(string $type, ?string $stored): mixed
	{
		return match ($type) {
			Settings_schema::TYPE_STRING => (string) $stored,
			Settings_schema::TYPE_INT => (int) $stored,
			Settings_schema::TYPE_BOOL => $stored === '1',
			Settings_schema::TYPE_JSON => $this->decode_json((string) $stored),
			Settings_schema::TYPE_SECRET => $this->crypto()->decrypt((string) $stored),
			default => throw new Settings_exception('settings_error_unknown_type', "'{$type}'"),
		};
	}

	private function as_string(mixed $value): string
	{
		if (is_scalar($value)) {
			return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
		}

		throw new Settings_exception('settings_error_bad_value', 'the string type takes a scalar');
	}

	private function as_int(mixed $value): int
	{
		if (is_int($value)) {
			return $value;
		}

		if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
			return (int) $value;
		}

		throw new Settings_exception('settings_error_bad_value', 'the int type takes an integer or a numeric string');
	}

	private function as_bool(mixed $value): bool
	{
		if (is_bool($value)) {
			return $value;
		}

		$normalized = is_string($value) ? strtolower(trim($value)) : $value;

		$verdict = match (true) {
			$normalized === 1, $normalized === '1', $normalized === 'true', $normalized === 'yes', $normalized === 'on' => true,
			$normalized === 0, $normalized === '0', $normalized === 'false', $normalized === 'no', $normalized === 'off' => false,
			default => null,
		};

		if ($verdict === null) {
			throw new Settings_exception('settings_error_bad_value', 'the bool type takes true/false, 1/0, yes/no or on/off');
		}

		return $verdict;
	}

	private function as_json(mixed $value): string
	{
		if (is_array($value) || is_object($value)) {
			return (string) json_encode($value);
		}

		if (is_string($value)) {
			try {
				$decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
			} catch (JsonException $exception) {
				throw new Settings_exception('settings_error_bad_value', 'the json type takes valid JSON: ' . $exception->getMessage());
			}

			return (string) json_encode($decoded);
		}

		throw new Settings_exception('settings_error_bad_value', 'the json type takes an array, an object or a JSON string');
	}

	private function decode_json(string $stored): mixed
	{
		try {
			return json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $exception) {
			log_message('error', "settings: a stored json value is not valid JSON: {$exception->getMessage()}");

			throw new Settings_exception('settings_error_bad_value', 'the stored json value is corrupt');
		}
	}

	private function crypto(): Settings_crypto
	{
		return $this->crypto ??= new Settings_crypto();
	}

	/** Whether this key's value must never be serialized into a response body. */
	private function must_mask(string $key, ?string $type): bool
	{
		if ($type === Settings_schema::TYPE_SECRET) {
			return true;
		}

		// Read on every call, not cached: a project may set the item at boot or in a
		// bootstrap, and a stale list would leak a key that was added later.
		$patterns = array_filter(array_map('strval', (array) config_item('settings_secret_keys')));

		foreach ($patterns as $pattern) {
			if ($pattern === $key) {
				return true;
			}

			if (str_ends_with($pattern, '*') && str_starts_with($key, rtrim($pattern, '*'))) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The value that may reach the trail: the same predicate that masks a response
	 * body, so a key the project declared secret is never written in clear either.
	 *
	 * @param array<string, mixed>|null $row
	 */
	private function audit_value(string $key, ?array $row): ?string
	{
		if ($row === null) {
			return null;
		}

		$type = isset($row['type']) ? (string) $row['type'] : null;

		if ($this->must_mask($key, $type)) {
			return Settings_schema::AUDIT_MASK;
		}

		return $row['value'] === null ? null : (string) $row['value'];
	}

	/**
	 * Appends the change to the trail: ixaya/manager-module-audit's row when the
	 * project installed it, this module's own table otherwise. Both values arrive
	 * already masked, so a secret never reaches either trail.
	 */
	private function record_audit(
		string $key,
		string $scope,
		string $owner,
		int $actor_id,
		?string $old_value,
		?string $new_value,
		bool $deleted = false,
		?string $auth_method = null,
	): bool {
		$target = (string) config_item('settings_audit_target');

		if ($target !== 'own' && $this->audit_module_available()) {
			$event = [
				'action' => $deleted ? 'settings.deleted' : 'settings.changed',
				'entity_type' => 'setting',
				'entity_id' => "{$scope}/{$key}",
				'result' => 'success',
				'user_id' => $actor_id > 0 ? $actor_id : null,
				'before' => ['value' => $old_value],
				'after' => ['value' => $new_value],
				'context' => ['scope' => $scope, 'scope_key' => $owner],
			];

			if ($actor_id <= 0) {
				$event['auth_method'] = 'system';
			} elseif ($auth_method !== null) {
				$event['auth_method'] = $auth_method;
			}

			// The class belongs to an optional package: resolved by name so this file
			// still parses and analyses in a project that does not have it.
			$recorder = 'Audit_events';

			return call_user_func([$recorder, 'record'], $event) !== null;
		}

		if ($target === 'module') {
			log_message('error', 'settings: settings_audit_target is "module" but ixaya/manager-module-audit is not installed; the change is not recorded.');

			return false;
		}

		return $this->CI->setting_audit->record($key, $scope, $owner, $actor_id, $old_value, $new_value);
	}

	/** Whether ixaya/manager-module-audit is installed and loadable in this project. */
	private function audit_module_available(): bool
	{
		if ($this->audit_module !== null) {
			return $this->audit_module;
		}

		[$path] = Modules::find('Audit_events', 'audit', 'libraries/');

		if ($path === false) {
			return $this->audit_module = false;
		}

		$this->CI->load->library('audit/audit_events');

		return $this->audit_module = class_exists('Audit_events', false);
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array{key: string, scope: string, module: ?string, type: string, defined: bool, value: mixed, updated_at: string}
	 */
	private function present_row(array $row): array
	{
		$type = (string) $row['type'];

		return [
			'key' => (string) $row['key'],
			'scope' => (string) $row['scope'],
			'module' => (string) $row['scope'] === Settings_schema::SCOPE_MODULE ? (string) $row['scope_key'] : null,
			'type' => $type,
			'defined' => true,
			'value' => $this->must_mask((string) $row['key'], $type) ? null : $this->decode($type, $row['value'] === null ? null : (string) $row['value']),
			'updated_at' => (string) $row['updated_at'],
		];
	}

	private function load_language(): void
	{
		if ($this->language_loaded) {
			return;
		}

		$idiom = (string) config_item('settings_language');
		if ($idiom === '') {
			$idiom = (string) $this->CI->config->item('language');
		}

		if (!in_array($idiom, ['english', 'spanish'], true)) {
			$idiom = 'english';
		}

		$this->CI->lang->load('settings', $idiom, false, true, dirname(__DIR__) . '/');
		$this->language_loaded = true;
	}
}
