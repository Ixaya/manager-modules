<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The three permissions the module asks for, resolved in one place.
 *
 * Uploading, deleting and viewing are separate permissions on purpose: the
 * person who publishes a file is not the person allowed to remove it.
 *
 * A framework that ships the `MGR_Auth` seam answers the slug first, so a
 * project running the RBAC module gets its grants and per-user exceptions.
 * Version 2.5.2 has no such seam, so the declared group/level gate below is
 * what answers there — and it is the fallback the seam itself applies when no
 * catalogue defines the slug.
 */
final class Media_access
{
	public const VIEW = 'view';

	public const UPLOAD = 'upload';

	public const DELETE = 'delete';

	/** Permission slug each action asks for. */
	public const SLUGS = [
		self::VIEW => 'media.file.view',
		self::UPLOAD => 'media.file.upload',
		self::DELETE => 'media.file.delete',
	];

	/** The gate each action declares: group names and the level that also passes. */
	public const GATES = [
		self::VIEW => ['group' => 'members', 'level' => 1],
		self::UPLOAD => ['group' => 'members', 'level' => 5],
		self::DELETE => ['group' => 'admin', 'level' => 10],
	];

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
	}

	/**
	 * Whether one identified caller may perform one action.
	 *
	 * @throws InvalidArgumentException On an action the module does not declare.
	 */
	public function can(?int $actor_id, string $action): bool
	{
		$gate = self::GATES[$action] ?? null;
		if ($gate === null) {
			throw new InvalidArgumentException("media: no permission is declared for '{$action}'.");
		}

		if ($actor_id === null) {
			return false;
		}

		$seam = $this->seam_decision($actor_id, (string) self::SLUGS[$action], $gate);

		return $seam ?? $this->gate_allows($actor_id, $gate);
	}

	/** The slug this action asks for. @throws InvalidArgumentException */
	public function slug(string $action): string
	{
		$slug = self::SLUGS[$action] ?? null;
		if ($slug === null) {
			throw new InvalidArgumentException("media: no permission is declared for '{$action}'.");
		}

		return $slug;
	}

	/**
	 * The seam's answer, or null when this framework or project has none.
	 *
	 * @param array{group: string, level: int} $gate
	 */
	private function seam_decision(int $actor_id, string $slug, array $gate): ?bool
	{
		// A string, not a reference: the class does not exist on 2.5.2 and this file must still load there.
		if (!class_exists('MGR_Auth')) {
			return null;
		}

		$this->CI->load->library('auth');
		$auth = $this->CI->auth ?? null;

		if (!is_object($auth) || !method_exists($auth, 'can')) {
			return null;
		}

		return (bool) $auth->can($actor_id, $slug, $gate);
	}

	/** The gate this route declares: the caller's highest level, or one of its groups. @param array{group: string, level: int} $gate */
	private function gate_allows(int $actor_id, array $gate): bool
	{
		$this->CI->load->model('rest_user_group');
		$groups = $this->CI->rest_user_group;

		if (!is_object($groups)) {
			log_message('error', 'media: the group model could not be loaded, denying access.');

			return false;
		}

		if ($gate['level'] > 0 && (int) $groups->get_highest_level($actor_id) >= $gate['level']) {
			return true;
		}

		return $gate['group'] !== 'none' && (bool) $groups->validate_group($actor_id, $gate['group']);
	}
}
