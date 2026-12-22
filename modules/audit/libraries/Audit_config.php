<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The module's settings: the shipped defaults, with the project's own file laid
 * on top.
 *
 * The framework's module-scoped config lookup returns the module's file and
 * stops there, so `application/config/audit.php` would never be read on its
 * own. This class reads both, in that order, which is what makes "the project
 * decides" true for a module config.
 */
final class Audit_config
{
	/** Resolved once per request: config files do not change mid-request. */
	protected static bool $loaded = false;

	/** Resolves the defaults and the project's override. */
	public static function load(): void
	{
		if (self::$loaded) {
			return;
		}

		self::$loaded = true;

		$ci = &get_instance();
		$ci->load->config('audit', false, true);

		$project_file = APPPATH . 'config/audit.php';
		if (!is_file($project_file)) {
			return;
		}

		$config = self::read_config_file($project_file);

		if (!is_array($config)) {
			log_message('error', 'audit: application/config/audit.php did not return a config array — the module defaults stay in place.');

			return;
		}

		foreach ($config as $key => $value) {
			$ci->config->set_item($key, $value);
		}
	}

	/**
	 * A project config file as the array it builds, or whatever it returned.
	 *
	 * Mixed because the file is included into a scope PHPStan cannot follow:
	 * the shape is checked by the caller, after the include has run.
	 */
	protected static function read_config_file(string $path): mixed
	{
		$config = [];
		include $path;

		return $config;
	}

	/** One setting, or $default when neither file set it. */
	public static function get(string $key, mixed $default): mixed
	{
		self::load();

		$value = config_item($key);

		return $value === null ? $default : $value;
	}
}
