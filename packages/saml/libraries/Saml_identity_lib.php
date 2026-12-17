<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Saml_exception.php';

/**
 * Assertion attributes → the shared identity contract → the local account.
 *
 * The contract is deliberately the same one the OIDC module produces — an
 * external id, an e-mail, a display name and group names — because both land
 * in the same RBAC resolver: `can()` reads the framework's own groups, and
 * nothing here invents a parallel permission system.
 *
 * NOTE: the owner's identity contract is defined once, in the OIDC card
 * (t_faa9977e), and this module adopts it; the four keys below are the minimal
 * shape this card implements, pending that alignment.
 */
class Saml_identity_lib
{
	/** The keys every provider-specific mapping must produce. */
	public const CONTRACT_KEYS = ['external_id', 'email', 'name', 'groups'];

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
		$this->CI->load->library('saml/saml_settings_lib');
		$this->CI->load->library('ion_auth');
	}

	/**
	 * @param array<string, list<string>> $attributes Assertion attributes as the toolkit returns them
	 *
	 * @return array{external_id: string, email: string, name: string, groups: list<string>}
	 * @throws Saml_exception When no usable e-mail can be resolved (`identity_mapping_failed`)
	 */
	public function identity(string $name_id, string $name_id_format, array $attributes): array
	{
		$name_id = trim($name_id);

		$email = $this->first_value($attributes, (array) $this->config('saml_attr_email', []));

		if ($email === null && $this->nameid_is_email($name_id, $name_id_format)) {
			$email = $name_id;
		}

		if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new Saml_exception(
				'identity_mapping_failed',
				'the assertion carries no usable e-mail in ' . implode(', ', (array) $this->config('saml_attr_email', []))
			);
		}

		$name = $this->first_value($attributes, (array) $this->config('saml_attr_name', []));

		return [
			'external_id' => $name_id !== '' ? $name_id : $email,
			'email'       => strtolower($email),
			'name'        => $name !== null && trim($name) !== '' ? trim($name) : $email,
			'groups'      => $this->groups($attributes),
		];
	}

	/**
	 * Resolves an assertion onto a local user, the same contract the OIDC module
	 * returns: the user, whether it was linked by e-mail, whether it was created,
	 * and how many memberships the provider's groups added.
	 *
	 * @param array{external_id: string, email: string, name: string, groups: list<string>} $identity
	 *
	 * @return array{user: object, linked: bool, created: bool, groups_added: int}
	 * @throws Saml_exception When the account does not exist and creating it is off (`provisioning_disabled`)
	 * @throws Saml_exception When the account cannot be created or read (`identity_mapping_failed`)
	 * @throws Saml_exception When the account exists but is not active (`user_inactive`)
	 */
	public function resolve(array $identity, bool $provision = true): array
	{
		$user   = $this->CI->ion_auth_model->where('email', $identity['email'])->users()->row();
		$linked = isset($user->id);
		$created = false;

		if (!$linked) {
			if (!$this->provisioning_enabled() || !$provision) {
				throw new Saml_exception(
					'provisioning_disabled',
					'no local account for ' . $identity['email'] . ' and saml_provision_users is off'
				);
			}

			$user    = $this->provision($identity);
			$created = true;
		}

		if ((int) $user->active !== 1) {
			throw new Saml_exception('user_inactive', 'the local account for ' . $identity['email'] . ' is not active');
		}

		return [
			'user'         => $user,
			'linked'       => $linked,
			'created'      => $created,
			'groups_added' => $this->sync_groups((int) $user->id, $identity['groups']),
		];
	}

	/** Opens the framework session for an account, the same way a password login does. */
	public function start_session(object $user): bool
	{
		return (bool) $this->CI->ion_auth_model->set_session($user);
	}

	/**
	 * The group names the assertion carries, after the denylist and the
	 * IdP-to-local renaming.
	 *
	 * @param array<string, list<string>> $attributes
	 * @return list<string>
	 */
	protected function groups(array $attributes): array
	{
		$names   = (array) $this->config('saml_attr_groups', []);
		$values  = [];
		$denied  = array_map('strtolower', array_map('strval', (array) $this->config('saml_group_denylist', [])));
		$mapping = (array) $this->config('saml_group_map', []);

		foreach ($attributes as $attribute => $entries) {
			if (!$this->matches((string) $attribute, $names)) {
				continue;
			}

			foreach ($entries as $entry) {
				$value = trim((string) $entry);

				if ($value === '' || in_array(strtolower($value), $denied, true)) {
					continue;
				}

				$mapped = $mapping[$value] ?? $value;

				if (is_string($mapped) && trim($mapped) !== '') {
					$values[] = trim($mapped);
				}
			}
		}

		return array_values(array_unique($values));
	}

	/** @param array<string, list<string>> $attributes */
	protected function first_value(array $attributes, array $names): ?string
	{
		foreach ($attributes as $attribute => $entries) {
			if (!$this->matches((string) $attribute, $names)) {
				continue;
			}

			foreach ($entries as $entry) {
				$value = trim((string) $entry);

				if ($value !== '') {
					return $value;
				}
			}
		}

		return null;
	}

	/** @param array<int, mixed> $names */
	protected function matches(string $attribute, array $names): bool
	{
		foreach ($names as $name) {
			if (strcasecmp($attribute, trim((string) $name)) === 0) {
				return true;
			}
		}

		return false;
	}

	protected function nameid_is_email(string $name_id, string $name_id_format): bool
	{
		if (!(bool) $this->config('saml_nameid_as_email', true) || $name_id === '') {
			return false;
		}

		$is_email_format = $name_id_format === 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress'
			|| ($name_id_format === '' && strpos($name_id, '@') !== false);

		return $is_email_format && filter_var($name_id, FILTER_VALIDATE_EMAIL) !== false;
	}

	protected function provisioning_enabled(): bool
	{
		return (bool) $this->config('saml_provision_users', false);
	}

	/**
	 * @param array{external_id: string, email: string, name: string, groups: list<string>} $identity
	 * @throws Saml_exception (`identity_mapping_failed`) when the row cannot be created
	 */
	protected function provision(array $identity): object
	{
		$group_ids = [];

		$default_group = $this->config('saml_default_group');
		if (is_string($default_group) && trim($default_group) !== '') {
			$group = $this->CI->ion_auth_model->where('name', trim($default_group))->groups()->row();

			if (isset($group->id)) {
				$group_ids[] = (int) $group->id;
			}
		}

		// The account authenticates through the IdP only: the local password is
		// random and never disclosed.
		$password = bin2hex(random_bytes(32));

		$id = $this->CI->ion_auth_model->register(
			$identity['email'],
			$password,
			$identity['email'],
			['first_name' => $identity['name']],
			$group_ids
		);

		if (!is_int($id) && !is_string($id) || (int) $id <= 0) {
			throw new Saml_exception('identity_mapping_failed', 'the local account for ' . $identity['email'] . ' could not be created');
		}

		// An installation with e-mail activation on would leave the account
		// inactive; the IdP already proved the address.
		$this->CI->ion_auth_model->activate((int) $id);

		$user = $this->CI->ion_auth_model->where('id', (int) $id)->users()->row();

		if (!isset($user->id)) {
			throw new Saml_exception('identity_mapping_failed', 'the local account ' . (int) $id . ' could not be read back');
		}

		return $user;
	}

	/**
	 * Applies group names as Ion Auth memberships, the same step the OIDC module
	 * performs with its claim. A group the project does not define is not an
	 * error: it is logged and skipped.
	 *
	 * @param list<string> $groups Local group names, already mapped
	 * @return int How many memberships were added
	 */
	public function sync_groups(int $user_id, array $groups): int
	{
		$added = 0;

		foreach ($groups as $group) {
			$added += $this->CI->ion_auth->add_to_group_by_name($group, $user_id) > 0 ? 1 : 0;
		}

		return $added;
	}

	protected function config(string $key, mixed $default = null): mixed
	{
		return $this->CI->saml_settings_lib->config($key, $default);
	}
}
