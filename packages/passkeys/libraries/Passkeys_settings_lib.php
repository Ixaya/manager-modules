<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Passkeys_exception.php';

/**
 * Policy and Relying Party settings, resolved once per request.
 *
 * The Relying Party is the domain the credential is bound to: a key registered
 * for one host cannot verify on another, and this class is where that fact is
 * read from configuration instead of guessed per call.
 */
class Passkeys_settings_lib
{
	/** @var CI_Controller */
	protected $CI;

	/** @var array<string,mixed>|null */
	protected ?array $file = null;

	public function __construct()
	{
		$this->CI = &get_instance();
	}

	/** Forgets the resolved file, so a test or a long-lived process re-reads it. */
	public function reset(): void
	{
		$this->file = null;
	}

	/** One module setting: whatever the project set wins, then the module's own file. */
	public function config(string $key, mixed $default = null): mixed
	{
		$value = $this->CI->config->item($key);

		if ($value === null) {
			if ($this->file === null) {
				$file       = $this->CI->config->read('passkeys', 'passkeys');
				$this->file = is_array($file) ? $file : [];
			}

			$value = $this->file[$key] ?? null;
		}

		return $value ?? $default;
	}

	/** `second_factor` (default) or `primary`. */
	public function mode(): string
	{
		$mode = (string) $this->config('passkeys_mode', 'second_factor');

		return in_array($mode, ['second_factor', 'primary'], true) ? $mode : 'second_factor';
	}

	/** `required` (default) or `preferred`. */
	public function user_verification(): string
	{
		$value = strtolower((string) $this->config('passkeys_user_verification', 'required'));

		return in_array($value, ['required', 'preferred'], true) ? $value : 'required';
	}

	public function user_verification_required(): bool
	{
		return $this->user_verification() === 'required';
	}

	/** `required` (default), `preferred` or `discouraged`. */
	public function resident_key(): string
	{
		$value = strtolower((string) $this->config('passkeys_resident_key', 'required'));

		return in_array($value, ['required', 'preferred', 'discouraged'], true) ? $value : 'required';
	}

	public function challenge_ttl(): int
	{
		return max(30, (int) $this->config('passkeys_challenge_ttl', 120));
	}

	public function timeout(): int
	{
		return max(10000, (int) $this->config('passkeys_timeout', 120000));
	}

	public function rp_name(): string
	{
		$name = trim((string) $this->config('passkeys_rp_name', 'Manager'));

		return $name === '' ? 'Manager' : $name;
	}

	/** @return list<int> COSE algorithms offered to the authenticator. */
	public function algorithms(): array
	{
		$configured = $this->config('passkeys_algorithms', [-7, -257, -8]);

		$algorithms = [];
		foreach ((array) $configured as $algorithm) {
			if (is_numeric($algorithm)) {
				$algorithms[] = (int) $algorithm;
			}
		}

		return $algorithms === [] ? [-7, -257, -8] : array_values(array_unique($algorithms));
	}

	/**
	 * The Relying Party id: a host, never a URL.
	 *
	 * @throws Passkeys_exception When neither the override nor CF_HOST is usable.
	 */
	public function rp_id(): string
	{
		$override = trim((string) $this->config('passkeys_rp_id', ''));
		if ($override !== '') {
			return strtolower($override);
		}

		$host = parse_url($this->host_url(), PHP_URL_HOST);
		if (!is_string($host) || $host === '') {
			throw new Passkeys_exception('configuration_incomplete', 'no PASSKEYS_RP_ID and no usable CF_HOST');
		}

		return strtolower($host);
	}

	/**
	 * The origin the browser reports: scheme, host and port, no path.
	 *
	 * @throws Passkeys_exception When neither the override nor CF_HOST is usable.
	 */
	public function origin(): string
	{
		$override = trim((string) $this->config('passkeys_origin', ''));
		if ($override !== '') {
			return rtrim(strtolower($override), '/');
		}

		$parts = parse_url($this->host_url());
		if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
			throw new Passkeys_exception('configuration_incomplete', 'no PASSKEYS_ORIGIN and no usable CF_HOST');
		}

		$origin = $parts['scheme'] . '://' . $parts['host'];
		if (!empty($parts['port'])) {
			$origin .= ':' . $parts['port'];
		}

		return $origin;
	}

	protected function host_url(): string
	{
		$candidates = [
			(string) $this->config('passkeys_host', ''),
			(string) mgr_env('CF_HOST', ''),
			(string) $this->CI->config->item('base_url'),
		];

		foreach ($candidates as $candidate) {
			if (trim($candidate) !== '') {
				return trim($candidate);
			}
		}

		return '';
	}

	/**
	 * Whether this sign-in still needs the password.
	 *
	 * A user without a passkey never does: the second factor only exists for
	 * whoever registered one, so nobody is locked out by turning this on.
	 */
	public function requires_password(bool $user_has_credentials): bool
	{
		return $this->mode() === 'second_factor' && $user_has_credentials;
	}
}
