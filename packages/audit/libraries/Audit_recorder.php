<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Audit_access.php';
require_once __DIR__ . '/Audit_chain.php';
require_once __DIR__ . '/Audit_config.php';

/**
 * Writes one event into the history.
 *
 * One INSERT per event, plus one SELECT for the previous seal when the chain is
 * on. A failure is logged and dropped so the caller's own operation still
 * finishes — `audit_strict` is how a project asks for the opposite.
 */
final class Audit_recorder
{
	/** Keys an event may carry; anything else is a programming error. */
	public const EVENT_KEYS = [
		'action',
		'entity_type',
		'entity_id',
		'result',
		'before',
		'after',
		'context',
		'user_id',
		'actor_label',
		'auth_method',
	];

	/** How the request was authenticated; `none` is an unidentified caller. */
	public const AUTH_METHODS = ['password', 'passkey', 'oidc', 'saml', 'api_key', 'system', 'none'];

	/** Outcomes an event may declare. */
	public const RESULTS = ['success', 'failure', 'denied'];

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();

		Audit_config::load();

		$this->CI->load->model('audit/audit_event');
	}

	/**
	 * Records one event and returns the id of the row it wrote.
	 *
	 * @param array<string, mixed> $event One or more EVENT_KEYS.
	 * @return int|string|null The new row's id, or null when it was not recorded.
	 * @throws InvalidArgumentException|\RuntimeException When the event is malformed or the write failed and audit_strict is on.
	 */
	public function record(array $event): int|string|null
	{
		try {
			$row = $this->normalise($event);

			if (Audit_config::get('audit_chain', true) === true) {
				$row['prev_hash'] = $this->CI->audit_event->last_hash();
				$row['hash'] = (new Audit_chain())->seal($row);
			}

			$id = $this->CI->audit_event->insert($row);

			if ($id === false) {
				throw new RuntimeException('the insert failed');
			}

			return $id;
		} catch (Throwable $exception) {
			$action = is_string($event['action'] ?? null) ? $event['action'] : '?';

			log_message('error', "audit: event '{$action}' was not recorded — " . $exception->getMessage());

			if (Audit_config::get('audit_strict', false) === true) {
				throw $exception;
			}

			return null;
		}
	}

	/**
	 * Validates the event and turns it into the row the model writes.
	 *
	 * @param array<string, mixed> $event
	 * @return array<string, mixed>
	 * @throws InvalidArgumentException
	 */
	protected function normalise(array $event): array
	{
		$unknown = array_diff(array_keys($event), self::EVENT_KEYS);
		if ($unknown !== []) {
			throw new InvalidArgumentException('audit: unknown event key(s) ' . implode(', ', $unknown) . ' — dropped instead of stored silently.');
		}

		$action = $event['action'] ?? null;
		if (!is_string($action) || preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', $action) !== 1 || strlen($action) > 100) {
			throw new InvalidArgumentException('audit: an event needs an action like "invoice.created" (lowercase, dot-separated, at most 100 characters).');
		}

		$result = $event['result'] ?? 'success';
		if (!is_string($result) || !in_array($result, self::RESULTS, true)) {
			throw new InvalidArgumentException("audit: result must be one of " . implode(', ', self::RESULTS) . '.');
		}

		$access = new Audit_access();
		$framework_user_id = $this->framework_user_id();
		$requester_id = $framework_user_id ?? $access->current_user_id();
		$user_id = $event['user_id'] ?? $requester_id;
		if ($user_id !== null && (!is_numeric($user_id) || (int) $user_id < 1)) {
			throw new InvalidArgumentException('audit: user_id must be a positive integer or null.');
		}

		return [
			'occurred_at' => mgr_get_now_date_time_sql_format(),
			'user_id' => $user_id === null ? null : (int) $user_id,
			'actor_label' => $this->label($event['actor_label'] ?? null, $access, $user_id === null ? null : (int) $user_id, $requester_id, $framework_user_id),
			'ip' => (string) $this->CI->input->ip_address(),
			'user_agent' => $this->user_agent(),
			'auth_method' => $this->auth_method($event['auth_method'] ?? null, $framework_user_id),
			'action' => $action,
			'entity_type' => $this->short_text($event['entity_type'] ?? null, 'entity_type', 100),
			'entity_id' => $this->short_text($event['entity_id'] ?? null, 'entity_id', 191, allow_int: true),
			'result' => $result,
			'data_before' => $this->encode($event['before'] ?? null, 'before'),
			'data_after' => $this->encode($event['after'] ?? null, 'after'),
			'context' => $this->encode($event['context'] ?? null, 'context'),
			'prev_hash' => null,
			'hash' => null,
		];
	}

	/**
	 * The identity snapshot — and only when it describes this row's own user.
	 *
	 * A key carries no session identity, and an entry about somebody else must
	 * not wear the requester's name; pass `actor_label` to keep one there.
	 */
	protected function label(mixed $given, Audit_access $access, ?int $user_id, ?int $requester_id, ?int $framework_user_id): ?string
	{
		if ($given !== null) {
			return $this->short_text($given, 'actor_label', 191);
		}

		if ($user_id === null || $user_id !== $requester_id || $framework_user_id !== null) {
			return null;
		}

		return $access->current_identity();
	}

	/**
	 * The actor the framework already resolved for this request.
	 *
	 * `MGR_Rest_Controller::$user_id` holds the key's user and is protected, so
	 * a library cannot read it as a property; it is read reflectively instead
	 * of asking every caller to repeat an identity the request already carries.
	 */
	protected function framework_user_id(): ?int
	{
		$reflection = new ReflectionObject($this->CI);

		if (!$reflection->hasProperty('user_id')) {
			return null;
		}

		$property = $reflection->getProperty('user_id');
		if ($property->isStatic()) {
			return null;
		}

		$user_id = $property->getValue($this->CI);

		return is_numeric($user_id) && (int) $user_id > 0 ? (int) $user_id : null;
	}

	/** How this request proved who it is; the caller may say when it knows better. */
	protected function auth_method(mixed $given, ?int $framework_user_id): string
	{
		if ($given !== null) {
			if (!is_string($given) || !in_array($given, self::AUTH_METHODS, true)) {
				throw new InvalidArgumentException('audit: auth_method must be one of ' . implode(', ', self::AUTH_METHODS) . '.');
			}

			return $given;
		}

		if ($framework_user_id !== null) {
			return 'api_key';
		}

		if ($this->CI->load->is_loaded('session') !== false) {
			$declared = $this->CI->session->userdata('sessions_auth_method');
			if (is_string($declared) && in_array($declared, self::AUTH_METHODS, true)) {
				return $declared;
			}
		}

		return 'none';
	}

	protected function user_agent(): ?string
	{
		$user_agent = (string) $this->CI->input->user_agent();

		return $user_agent === '' ? null : substr($user_agent, 0, 512);
	}

	/** @throws InvalidArgumentException When the value is not scalar. */
	protected function short_text(mixed $value, string $key, int $limit, bool $allow_int = false): ?string
	{
		if ($value === null) {
			return null;
		}

		if (!is_string($value) && !($allow_int && is_int($value))) {
			throw new InvalidArgumentException("audit: {$key} must be a string or null.");
		}

		$value = trim((string) $value);
		if ($value === '') {
			return null;
		}

		return strlen($value) > $limit ? substr($value, 0, $limit) : $value;
	}

	/** @throws InvalidArgumentException When the value is not an array or null. */
	protected function encode(mixed $value, string $key): ?string
	{
		if ($value === null) {
			return null;
		}

		if (!is_array($value)) {
			throw new InvalidArgumentException("audit: {$key} must be an array or null.");
		}

		$encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		if (!is_string($encoded)) {
			throw new InvalidArgumentException("audit: {$key} could not be encoded as JSON.");
		}

		return $encoded;
	}
}
