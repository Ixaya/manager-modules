<?php

defined('BASEPATH') or exit('No direct script access allowed');

$__seam = MGRPATH . 'libraries/MGR_Auth_provider.php';

if (!interface_exists('MGR_Auth_provider', false)) {
	if (!is_file($__seam)) {
		// Fail here, with a sentence someone can act on. Letting require_once die
		// would surface as an anonymous "Failed to open stream" and exit 255, and
		// degrading into silence would be worse still: an authorization module
		// that loads and never decides is a hole nobody notices.
		throw new RuntimeException(
			"$__seam is missing. The rbac resolver needs the MGR_Auth seam, which ships "
			. 'in ixaya/manager 2.6.0 and later. Run: composer require "ixaya/manager:^2.6".'
		);
	}

	require_once $__seam;
}

unset($__seam);

/**
 * Resolves a permission slug from the rbac tables.
 *
 * A slug absent from the `permission` catalogue abstains, so the seam falls back
 * to the route's own group/level gate and nothing changes for whoever does not
 * use permissions. A catalogued slug is RBAC-managed: a per-user exception
 * decides first (deny over allow), then a grant on any of the user's groups.
 */
class Rbac_auth_provider implements MGR_Auth_provider
{
	/**
	 * Decides whether $user_id holds $slug, failing closed on any query error.
	 *
	 * @param array<string, mixed> $context Unused: this provider reads the rbac tables only.
	 */
	public function decide(int|string|null $user_id, string $slug, array $context = []): ?bool
	{
		try {
			return $this->resolve($user_id, $slug);
		} catch (\Throwable $exception) {
			log_message('error', "Rbac_auth_provider: could not resolve '{$slug}' — denied. " . $exception->getMessage());

			return false;
		}
	}

	protected function resolve(int|string|null $user_id, string $slug): ?bool
	{
		$permission_id = $this->permission_id($slug);

		if ($permission_id === null) {
			return null;
		}

		$effect = $this->user_effect($user_id, $permission_id);

		if ($effect !== null) {
			return $effect === 'allow';
		}

		return $this->role_grant_exists($permission_id, $this->user_group_names($user_id));
	}

	/** @return int|null The catalogued permission id, or null when the slug is not in the catalogue. */
	protected function permission_id(string $slug): ?int
	{
		$row = $this->db()->select('id')->from('permission')->where('slug', $slug)->limit(1)->get()->row();

		return isset($row->id) ? (int) $row->id : null;
	}

	/** @return string|null 'allow', 'deny', or null when the user has no exception for this permission. */
	protected function user_effect(int|string|null $user_id, int $permission_id): ?string
	{
		if ($user_id === null) {
			return null;
		}

		$row = $this->db()
			->select('effect')
			->from('user_permission')
			->where('user_id', (int) $user_id)
			->where('permission_id', $permission_id)
			->limit(1)
			->get()
			->row();

		if (!isset($row->effect)) {
			return null;
		}

		$effect = strtolower(trim((string) $row->effect));

		if ($effect !== 'allow' && $effect !== 'deny') {
			// The column is free text, so a value outside the two effects can only fail closed.
			log_message('error', 'Rbac_auth_provider: user_permission.effect ' . json_encode($row->effect) . ' is neither allow nor deny — treated as deny.');

			return 'deny';
		}

		return $effect;
	}

	/** @param array<int, string> $roles Group names to match any of. */
	protected function role_grant_exists(int $permission_id, array $roles): bool
	{
		if ($roles === []) {
			return false;
		}

		$row = $this->db()
			->select('id')
			->from('role_permission')
			->where('permission_id', $permission_id)
			->where_in('role', $roles)
			->limit(1)
			->get()
			->row();

		return isset($row->id);
	}

	/** @return array<int, string> */
	protected function user_group_names(int|string|null $user_id): array
	{
		if ($user_id === null) {
			return [];
		}

		$ci = &get_instance();

		if (!isset($ci->rest_user_group)) {
			$ci->load->model('rest_user_group');
		}

		return $ci->rest_user_group->get_user_group_names($user_id);
	}

	/** @return object The default DB connection. */
	protected function db(): object
	{
		$ci = &get_instance();

		return $ci->db;
	}
}
