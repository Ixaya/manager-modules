<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Audit_config.php';

/**
 * Who is asking, and may they.
 *
 * Two independent layers answer "may they": an optional resolver a project
 * installs (the RBAC module's `can()`), and this module's own group/level
 * rule, which grants nothing until the project names a group or a level. The
 * default is deny — reading the audit trail is its own permission, not a
 * privilege that being an administrator implies.
 */
final class Audit_access
{
	public const VIEW  = 'audit.view';
	public const PURGE = 'audit.purge';

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();

		Audit_config::load();
	}

	/** Whether $user_id holds $ability. Fails closed on every unknown. */
	public function can(int $user_id, string $ability): bool
	{
		if ($user_id < 1) {
			return false;
		}

		$resolver = Audit_config::get('audit_ability_resolver', null);
		if (is_callable($resolver)) {
			try {
				return (bool) call_user_func($resolver, $ability, $user_id);
			} catch (Throwable $exception) {
				log_message('error', "audit: the ability resolver failed on '{$ability}' — denied. " . $exception->getMessage());

				return false;
			}
		}

		return $this->built_in_rule($user_id, $ability);
	}

	/**
	 * The caller of this request: the key's user when the REST controller was
	 * given one, otherwise the browser session's.
	 *
	 * The controller passes its own `$user_id` because that property is
	 * protected — a library cannot read it, and guessing at it would answer
	 * "anonymous" for every key-authenticated request.
	 */
	public function current_user_id(?int $key_user_id = null): ?int
	{
		if ($key_user_id !== null && $key_user_id > 0) {
			return $key_user_id;
		}

		if ($this->CI->load->is_loaded('session') === false) {
			return null;
		}

		$from_session = $this->CI->session->userdata('user_id');

		return is_numeric($from_session) && (int) $from_session > 0 ? (int) $from_session : null;
	}

	/** The identity this request was signed in with, or null when it carries none. */
	public function current_identity(): ?string
	{
		if ($this->CI->load->is_loaded('session') === false) {
			return null;
		}

		foreach (['identity', 'email'] as $key) {
			$value = $this->CI->session->userdata($key);
			if (is_string($value) && $value !== '') {
				return $value;
			}
		}

		return null;
	}

	/**
	 * Whether $ability is granted by this module's own rule: a listed group
	 * name, a group level, or both. Neither configured is a denial.
	 */
	protected function built_in_rule(int $user_id, string $ability): bool
	{
		$abilities = Audit_config::get('audit_abilities', []);
		$rule = is_array($abilities) && isset($abilities[$ability]) && is_array($abilities[$ability])
			? $abilities[$ability]
			: [];

		$groups = array_filter((array) ($rule['groups'] ?? []), is_string(...));
		$level = isset($rule['level']) && is_numeric($rule['level']) ? (int) $rule['level'] : 0;

		if ($groups === [] && $level < 1) {
			log_message('debug', "audit: no grant configured for '{$ability}' — denied for user {$user_id}.");

			return false;
		}

		$this->CI->load->model('rest_user_group');

		if ($level > 0 && (int) $this->CI->rest_user_group->get_highest_level($user_id) >= $level) {
			return true;
		}

		return $groups !== [] && (bool) $this->CI->rest_user_group->validate_group($user_id, array_values($groups));
	}
}
