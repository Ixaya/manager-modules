<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Timestamp_configuration_exception.php';

use OpenClockIn\Timestamp\DigestAlgorithm;
use OpenClockIn\Timestamp\Oid;
use OpenClockIn\Timestamp\TimestampException;

/**
 * The module's settings: the shipped defaults, with the project's own file laid
 * on top, plus the check that says out loud when they cannot stamp.
 *
 * The framework's module-scoped config lookup returns the module's file and
 * stops there, so `application/config/timestamp.php` would never be read on its
 * own. This class reads both, in that order.
 */
final class Timestamp_config
{
	/** Bounds on the request timeout, in seconds. */
	public const MIN_TIMEOUT = 1;
	public const MAX_TIMEOUT = 120;

	/** @var array<string, mixed> */
	public const DEFAULTS = [
		'timestamp_tsa_url' => '',
		'timestamp_tsa_username' => '',
		'timestamp_tsa_password' => '',
		'timestamp_policy' => '',
		'timestamp_digest_algorithm' => 'sha256',
		'timestamp_timeout' => 10,
	];

	/** Resolved once per request: config files do not change mid-request. */
	protected static bool $loaded = false;

	/** Resolves the module defaults and the project's override. */
	public static function load(): void
	{
		if (self::$loaded) {
			return;
		}

		self::$loaded = true;

		$ci = &get_instance();
		$ci->load->config('timestamp', false, true);

		$project_file = APPPATH . 'config/timestamp.php';
		if (!is_file($project_file)) {
			return;
		}

		$config = self::read_config_file($project_file);

		if (!is_array($config)) {
			log_message('error', 'timestamp: application/config/timestamp.php did not return a config array — the module defaults stay in place.');

			return;
		}

		foreach ($config as $key => $value) {
			$ci->config->set_item($key, $value);
		}
	}

	/**
	 * A project config file as the array it builds.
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

	/**
	 * The settings as they will be used, trimmed and normalised.
	 *
	 * @return array{tsa_url: string, username: ?string, password: ?string, policy: ?string, digest_algorithm: string, timeout: int}
	 */
	public static function settings(): array
	{
		return [
			'tsa_url' => trim((string) self::get('timestamp_tsa_url', self::DEFAULTS['timestamp_tsa_url'])),
			'username' => self::optional('timestamp_tsa_username'),
			'password' => self::optional('timestamp_tsa_password'),
			'policy' => self::optional('timestamp_policy'),
			'digest_algorithm' => strtolower(trim((string) self::get('timestamp_digest_algorithm', self::DEFAULTS['timestamp_digest_algorithm']))),
			'timeout' => (int) self::get('timestamp_timeout', self::DEFAULTS['timestamp_timeout']),
		];
	}

	/**
	 * Every reason this configuration cannot stamp, in one list; empty when it can.
	 *
	 * @param array{tsa_url: string, username: ?string, password: ?string, policy: ?string, digest_algorithm: string, timeout: int}|null $settings Defaults to the configured ones.
	 * @return list<string>
	 */
	public static function problems(?array $settings = null): array
	{
		$settings ??= self::settings();
		$problems = [];

		$url = $settings['tsa_url'];
		if ($url === '') {
			$problems[] = 'timestamp_tsa_url is empty: there is no TSA to ask for a seal.';
		} elseif (filter_var($url, FILTER_VALIDATE_URL) === false) {
			$problems[] = "timestamp_tsa_url is not a URL: '{$url}'.";
		} elseif (!self::is_secure_url($url)) {
			$problems[] = "timestamp_tsa_url must be https (or loopback for a local TSA): '{$url}' would carry the request in clear.";
		}

		if ($settings['policy'] !== null) {
			try {
				Oid::encode($settings['policy']);
			} catch (TimestampException $exception) {
				$problems[] = "timestamp_policy is not a policy OID: '{$settings['policy']}' ({$exception->getMessage()}).";
			}
		}

		try {
			DigestAlgorithm::fromName($settings['digest_algorithm']);
		} catch (TimestampException) {
			$problems[] = "timestamp_digest_algorithm is not one of "
				. implode(', ', array_column(DigestAlgorithm::cases(), 'value'))
				. ": '{$settings['digest_algorithm']}'.";
		}

		if ($settings['timeout'] < self::MIN_TIMEOUT || $settings['timeout'] > self::MAX_TIMEOUT) {
			$problems[] = 'timestamp_timeout must be between ' . self::MIN_TIMEOUT . ' and ' . self::MAX_TIMEOUT
				. " seconds, got {$settings['timeout']}.";
		}

		return $problems;
	}

	/**
	 * The settings, or an exception naming every problem at once.
	 *
	 * @return array{tsa_url: string, username: ?string, password: ?string, policy: ?string, digest_algorithm: string, timeout: int}
	 * @throws Timestamp_configuration_exception
	 */
	public static function validated(): array
	{
		$settings = self::settings();
		$problems = self::problems($settings);

		if ($problems !== []) {
			throw new Timestamp_configuration_exception('timestamp: the TSA configuration is not usable — ' . implode(' ', $problems));
		}

		return $settings;
	}

	/** https everywhere, except a TSA running on this same machine. */
	protected static function is_secure_url(string $url): bool
	{
		$scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
		$host = strtolower((string) parse_url($url, PHP_URL_HOST));

		if ($scheme === 'https') {
			return true;
		}

		return $scheme === 'http' && in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
	}

	/** A setting that is absent and a setting that is empty mean the same thing. */
	protected static function optional(string $key): ?string
	{
		$value = trim((string) self::get($key, ''));

		return $value === '' ? null : $value;
	}
}
