<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Settings_schema.php';

/**
 * Who may read a setting and who may write one, per scope.
 *
 * Two rules, in this order: the project's own RBAC when it names a permission
 * and installs a checker (`settings_permission_checker`), and a group level
 * otherwise. Writing a user's own values needs no permission beyond being
 * signed in; writing module and global values needs the admin level (or the
 * configured permission). Actor 0 is server-side code, not a person.
 */
final class Settings_access
{
	private readonly CI_Controller $CI;

	public function __construct(?CI_Controller $CI = null)
	{
		$this->CI = $CI ?? get_instance();
	}

	/** The highest Ion Auth group level the user holds; 0 when they hold none. */
	public function level(int $user_id): int
	{
		if ($user_id <= 0) {
			return 0;
		}

		$this->CI->load->model('ion_auth_model');

		$level = 0;
		foreach ($this->CI->ion_auth_model->get_users_groups($user_id)->result() as $group) {
			$level = max($level, (int) $group->level);
		}

		return $level;
	}

	public function can_read(int $actor_id): bool
	{
		$verdict = $this->permission($actor_id, 'read');
		if ($verdict !== null) {
			return $verdict;
		}

		return $actor_id === Settings_schema::SYSTEM_ACTOR
			|| $this->level($actor_id) >= (int) config_item('settings_read_level');
	}

	public function can_write_scope(int $actor_id, string $scope): bool
	{
		if ($actor_id === Settings_schema::SYSTEM_ACTOR) {
			return true;
		}

		$action = match ($scope) {
			Settings_schema::SCOPE_USER => 'write_own',
			Settings_schema::SCOPE_MODULE => 'write_module',
			Settings_schema::SCOPE_GLOBAL => 'write_global',
			default => null,
		};

		if ($action === null) {
			return false;
		}

		$verdict = $this->permission($actor_id, $action);
		if ($verdict !== null) {
			return $verdict;
		}

		if ($action === 'write_own') {
			return $actor_id > 0;
		}

		return $this->level($actor_id) >= (int) config_item('settings_admin_level');
	}

	/**
	 * The project's verdict for one action, or null when it delegates to the level:
	 * null means it named no permission, or named one and installed no checker.
	 */
	private function permission(int $actor_id, ?string $action): ?bool
	{
		if ($action === null || $actor_id <= 0) {
			return null;
		}

		$names = (array) config_item('settings_permissions');
		$permission = (string) ($names[$action] ?? '');
		if ($permission === '') {
			return null;
		}

		$checker = config_item('settings_permission_checker');
		if (!is_callable($checker)) {
			log_message('debug', "settings: permission '{$permission}' is named for '{$action}' but no settings_permission_checker is installed; falling back to the group level.");

			return null;
		}

		return (bool) $checker($actor_id, $permission);
	}
}
