<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Oidc_exception.php';

/**
 * Maps verified OpenID Connect claims onto a local user.
 *
 * The mapping is `issuer` + `sub`; on first sight the email claim links the
 * subject to an existing user, and the provider's group claim is applied
 * through Ion Auth, so `MGR_Auth::can()` keeps resolving permissions from the
 * same `group`/`user_group` rows as any password login. No parallel permission
 * system is created here.
 */
class Oidc_identity
{
	/** @var array<string,mixed>|null */
	protected ?array $settings = null;

	/** @var array<string,mixed> Settings given at construction, on top of the configured ones. */
	protected array $overrides = [];

	/** @param array<string,mixed> $settings Settings that win over the configured ones (claims, group map, provisioning). */
	public function __construct(array $settings = [])
	{
		$this->overrides = $settings;
	}

	/**
	 * Resolves claims to a user, linking and provisioning as configured.
	 *
	 * @param array<string,mixed> $claims Verified id_token claims.
	 * @return array{user:object,linked:bool,created:bool,groups_added:int}
	 * @throws Oidc_exception
	 */
	public function resolve(array $claims): array
	{
		$settings = $this->settings();
		$issuer   = $this->claim($claims, 'iss');
		$subject  = $this->claim($claims, 'sub');
		$email    = $this->claim($claims, (string) $settings['oidc_email_claim']);

		if ($issuer === '' || $subject === '') {
			throw new Oidc_exception('malformed', 'the id_token carries no issuer or subject to map');
		}

		$ion_auth  = $this->ion_auth();
		$model     = $this->identity_model();
		$identity  = $model->find_by_subject($issuer, $subject);
		$linked    = false;
		$created   = false;
		$user      = null;

		if ($identity !== null) {
			$user = $ion_auth->user((int) $identity['user_id'])->row();
		}

		if (!isset($user->id)) {
			if ($email === '') {
				throw new Oidc_exception('email_missing', 'the provider sent no ' . $settings['oidc_email_claim'] . ' claim to match a local user');
			}

			if ($this->email_verified($claims) === false) {
				throw new Oidc_exception('email_unverified', "the provider marks '{$email}' as unverified: refusing to link or provision it");
			}

			$user = $ion_auth->where('email', $email)->users()->row();

			if (isset($user->id)) {
				$linked = true;
			} elseif ($settings['oidc_auto_provision'] === true) {
				$user    = $this->provision($email);
				$created = true;
			} else {
				throw new Oidc_exception('user_not_provisioned', "no local user matches '{$email}' and provisioning is off");
			}

			$model->link($issuer, $subject, (int) $user->id, $email);
		}

		if ((int) $user->active !== 1) {
			throw new Oidc_exception('user_inactive', "the local user for '{$email}' is not active");
		}

		return [
			'user'         => $user,
			'linked'       => $linked,
			'created'      => $created,
			'groups_added' => $this->sync_groups((int) $user->id, $claims),
		];
	}

	/**
	 * Applies the provider's group claim as Ion Auth memberships.
	 *
	 * @param array<string,mixed> $claims
	 * @return int How many memberships were added.
	 */
	public function sync_groups(int $user_id, array $claims): int
	{
		$settings = $this->settings();
		$claim    = $claims[(string) $settings['oidc_groups_claim']] ?? null;
		$values   = is_array($claim) ? $claim : (is_string($claim) && $claim !== '' ? [$claim] : []);
		$map      = is_array($settings['oidc_group_map']) ? $settings['oidc_group_map'] : [];
		$ion_auth = $this->ion_auth();
		$added    = 0;

		foreach ($values as $value) {
			if (!is_string($value) || $value === '') {
				continue;
			}

			$name = isset($map[$value]) && is_string($map[$value]) ? $map[$value] : $value;

			// A group the project does not define is not an error: providers carry
			// groups of their own realm, and only the mapped ones mean something here.
			$group = $ion_auth->where('name', $name)->groups()->row();

			if (!isset($group->id)) {
				log_message('debug', "Oidc_identity: provider group '{$value}' maps to no local group '{$name}'");
				continue;
			}

			$added += $ion_auth->add_to_group_by_name($name, $user_id);
		}

		return $added;
	}

	/** @return object The user row just created. */
	protected function provision(string $email): object
	{
		$ion_auth  = $this->ion_auth();
		$password  = bin2hex(random_bytes(16));
		$user_id   = $ion_auth->register($email, $password, $email);

		if (!is_numeric($user_id)) {
			throw new Oidc_exception('user_not_provisioned', "could not create a local user for '{$email}'");
		}

		// resolve() refuses an explicit `email_verified: false`; manual activation would block a valid sign-in.
		$ion_auth->activate((int) $user_id);

		$user = $ion_auth->user((int) $user_id)->row();

		if (!isset($user->id)) {
			throw new Oidc_exception('user_not_provisioned', "could not read back the local user created for '{$email}'");
		}

		$settings = $this->settings();

		foreach ((array) $settings['oidc_default_groups'] as $group_name) {
			if (is_string($group_name) && $group_name !== '') {
				$ion_auth->add_to_group_by_name($group_name, (int) $user->id);
			}
		}

		log_message('info', "Oidc_identity: provisioned local user {$user->id} from '{$email}'");

		return $user;
	}

	/** The Ion Auth library, loaded here so the module works from a controller, a CLI command or a test. */
	protected function ion_auth(): object
	{
		$ci = get_instance();
		$ci->load->library('ion_auth');

		return $ci->ion_auth;
	}

	/** The link model, loaded here for the same reason. */
	protected function identity_model(): Oidc_identity_model
	{
		$ci = get_instance();
		$ci->load->model('oidc/oidc_identity_model');

		return $ci->oidc_identity_model;
	}

	/** @return array<string,mixed> */
	protected function settings(): array
	{
		if ($this->settings !== null) {
			return $this->settings;
		}

		$settings = $this->load_config();

		$this->settings = [
			'oidc_email_claim'      => (string) ($settings['oidc_email_claim'] ?? 'email'),
			'oidc_groups_claim'     => (string) ($settings['oidc_groups_claim'] ?? 'groups'),
			'oidc_group_map'        => is_array($settings['oidc_group_map'] ?? null) ? $settings['oidc_group_map'] : [],
			'oidc_auto_provision'   => ($settings['oidc_auto_provision'] ?? false) === true,
			'oidc_default_groups'   => (array) ($settings['oidc_default_groups'] ?? ['members']),
		];

		foreach ($this->overrides as $key => $value) {
			$this->settings[$key] = $value;
		}

		return $this->settings;
	}

	/**
	 * The configured values: the project's own `config/oidc.php` when it has one,
	 * otherwise the module's.
	 *
	 * @return array<string,mixed>
	 */
	protected function load_config(): array
	{
		$file = get_instance()->config->path('oidc');

		if ($file === null) {
			$file = dirname(__DIR__) . '/config/oidc.php';
		}

		/** @var array<string,mixed> $config */
		$config = [];

		include $file;

		return $config;
	}

	/** @param array<string,mixed> $claims */
	protected function claim(array $claims, string $name): string
	{
		$value = $claims[$name] ?? null;

		return is_string($value) || is_int($value) ? (string) $value : '';
	}

	/**
	 * The provider's `email_verified` claim: true, false, or null when it says
	 * nothing — an absent claim is trusted, as documented in the README.
	 *
	 * @param array<string,mixed> $claims
	 */
	protected function email_verified(array $claims): ?bool
	{
		$value = $claims['email_verified'] ?? null;

		if (is_bool($value)) {
			return $value;
		}

		if ($value === 1 || $value === '1' || $value === 'true') {
			return true;
		}

		if ($value === 0 || $value === '0' || $value === 'false') {
			return false;
		}

		return null;
	}
}
