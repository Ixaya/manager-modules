<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Turns a user agent into the short label a person recognizes.
 *
 * The list is deliberately small: a browser and a platform, or "Unknown
 * browser". Nothing is guessed from a substring that only one release of a
 * browser used, and the raw user agent is always kept beside the label.
 */
final class Sessions_device
{
	public const UNKNOWN = 'Unknown browser';

	/** Browser families, most specific first: Chrome's agent contains Safari's. */
	private const BROWSERS = [
		'Edg/' => 'Edge',
		'EdgA/' => 'Edge',
		'EdgiOS/' => 'Edge',
		'OPR/' => 'Opera',
		'Opera' => 'Opera',
		'SamsungBrowser/' => 'Samsung Internet',
		'Chrome/' => 'Chrome',
		'CriOS/' => 'Chrome',
		'Firefox/' => 'Firefox',
		'FxiOS/' => 'Firefox',
		'Safari/' => 'Safari',
	];

	/** Platform names, most specific first: iPhone and iPad agents also say Mac OS X. */
	private const SYSTEMS = [
		'iPhone' => 'iPhone',
		'iPad' => 'iPad',
		'Android' => 'Android',
		'Windows' => 'Windows',
		'CrOS' => 'ChromeOS',
		'Macintosh' => 'macOS',
		'Linux' => 'Linux',
	];

	/**
	 * The readable label for a user agent: "Chrome on macOS", "Unknown browser".
	 */
	public function label(string $user_agent): string
	{
		$browser = $this->browser($user_agent);

		if ($browser === null) {
			return self::UNKNOWN;
		}

		$system = $this->system($user_agent);

		return $system === null ? $browser : $browser . ' on ' . $system;
	}

	/** Whether the agent was recognized at all, so a caller can show the raw string. */
	public function is_known(string $user_agent): bool
	{
		return $this->browser($user_agent) !== null;
	}

	private function browser(string $user_agent): ?string
	{
		foreach (self::BROWSERS as $needle => $browser) {
			if (stripos($user_agent, $needle) !== false) {
				return $browser;
			}
		}

		return null;
	}

	private function system(string $user_agent): ?string
	{
		foreach (self::SYSTEMS as $needle => $system) {
			if (stripos($user_agent, $needle) !== false) {
				return $system;
			}
		}

		return null;
	}
}
