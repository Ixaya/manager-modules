<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Saml_exception.php';

use OneLogin\Saml2\Constants;
use OneLogin\Saml2\IdPMetadataParser;
use OneLogin\Saml2\Settings;
use OneLogin\Saml2\Utils;

/**
 * Settings for the SAML toolkit, built from the module configuration.
 *
 * Strict mode is not negotiable and neither is the signature requirement: the
 * operator chooses *what* must be signed (assertion, response or both), never
 * whether anything has to be.
 */
class Saml_settings_lib
{
	/** @var CI_Controller */
	protected $CI;

	/** @var array<string, mixed>|null */
	protected ?array $config = null;

	/** @var array<string, mixed>|null */
	protected ?array $idp_data = null;

	/** The IdP document as it arrived, when it came from a URL or a file. */
	protected ?string $idp_xml = null;

	protected ?Settings $toolkit = null;

	public function __construct()
	{
		$this->CI = &get_instance();
	}

	/**
	 * Forgets everything resolved so far. A long-lived process (or a test that
	 * changes the configuration between cases) must not answer with settings
	 * read from the previous request.
	 */
	public function reset(): void
	{
		$this->config    = null;
		$this->idp_data  = null;
		$this->idp_xml   = null;
		$this->toolkit   = null;
	}

	/** One module setting: whatever booted the config wins, then the module file. */
	public function config(string $key, mixed $default = null): mixed
	{
		$value = $this->CI->config->item($key);

		if ($value === null) {
			if ($this->config === null) {
				$file         = $this->CI->config->read('saml', 'saml');
				$this->config = is_array($file) ? $file : [];
			}

			$value = $this->config[$key] ?? null;
		}

		return $value ?? $default;
	}

	public function entity_id(): string
	{
		$configured = $this->config('saml_sp_entity_id');

		return is_string($configured) && trim($configured) !== ''
			? trim($configured)
			: $this->route_url('saml/auth/metadata');
	}

	public function acs_url(): string
	{
		$configured = $this->config('saml_sp_acs_url');

		return is_string($configured) && trim($configured) !== ''
			? trim($configured)
			: $this->route_url('saml/auth/acs');
	}

	public function metadata_url(): string
	{
		return $this->route_url('saml/auth/metadata');
	}

	/** The SP certificate without headers, as the toolkit expects it. */
	public function sp_certificate(): ?string
	{
		$cert = $this->material($this->config('saml_sp_x509cert'));

		return $cert === null ? null : Utils::formatCert($cert, false);
	}

	/** The SP private key in PEM, as the toolkit expects it. */
	public function sp_private_key(): ?string
	{
		$key = $this->material($this->config('saml_sp_private_key'));

		return $key === null ? null : Utils::formatPrivateKey($key, true);
	}

	/**
	 * The IdP half of the settings, resolved from its metadata.
	 *
	 * @return array<string, mixed>
	 * @throws Saml_exception when no source is configured, the source is unreadable or it is not IdP metadata
	 */
	public function idp_data(): array
	{
		if ($this->idp_data !== null) {
			return $this->idp_data;
		}

		$inline = $this->config('saml_idp_metadata');
		$url    = $this->config('saml_idp_metadata_url');
		$file   = $this->config('saml_idp_metadata_file');

		try {
			if (is_array($inline) && isset($inline['idp']['entityId'])) {
				$parsed = $inline;
			} elseif (is_string($url) && trim($url) !== '') {
				$xml    = $this->fetch_metadata(trim($url));
				$parsed = $this->parse_metadata($xml);
				$this->idp_xml = $xml;
			} elseif (is_string($file) && trim($file) !== '') {
				$xml = is_readable(trim($file)) ? file_get_contents(trim($file)) : false;
				if ($xml === false || $xml === '') {
					throw new Saml_exception('idp_metadata_unavailable', 'metadata file is not readable: ' . trim($file));
				}
				$parsed = $this->parse_metadata($xml);
				$this->idp_xml = $xml;
			} else {
				throw new Saml_exception(
					'configuration_incomplete',
					'no IdP metadata configured (saml_idp_metadata, saml_idp_metadata_url or saml_idp_metadata_file)'
				);
			}
		} catch (Saml_exception $exception) {
			throw $exception;
		} catch (Throwable $exception) {
			throw new Saml_exception('idp_metadata_unavailable', $exception->getMessage());
		}

		if (!isset($parsed['idp']['entityId'], $parsed['idp']['singleSignOnService']['url'])) {
			throw new Saml_exception('idp_metadata_unavailable', 'the metadata carries no IDPSSODescriptor with a SingleSignOnService');
		}

		$this->idp_data = $parsed;

		return $this->idp_data;
	}

	public function toolkit(): Settings
	{
		if ($this->toolkit === null) {
			$this->toolkit = new Settings($this->settings_array());
		}

		return $this->toolkit;
	}

	/** The IdP document this installation resolved, when it came from a URL or a file. */
	public function idp_metadata_xml(): ?string
	{
		return $this->idp_xml;
	}

	/**
	 * The array the toolkit consumes. Public so a test can prove the mapping
	 * without booting a request.
	 *
	 * @return array<string, mixed>
	 * @throws Saml_exception on a configuration the toolkit would only reject later
	 */
	public function settings_array(): array
	{
		$idp      = $this->idp_data();
		$entity   = $this->absolute($this->entity_id(), 'saml_sp_entity_id');
		$acs      = $this->absolute($this->acs_url(), 'saml_sp_acs_url');
		$cert     = $this->sp_certificate();
		$key      = $this->sp_private_key();
		$target   = $this->signature_target();
		$encrypted = (bool) $this->config('saml_want_assertions_encrypted', false);
		$sign      = (bool) $this->config('saml_sign_authn_requests', false);

		if ($sign && $key === null) {
			throw new Saml_exception('configuration_incomplete', 'saml_sign_authn_requests is on but no saml_sp_private_key is configured');
		}

		if ($encrypted && ($key === null || $cert === null)) {
			throw new Saml_exception(
				'configuration_incomplete',
				'saml_want_assertions_encrypted needs both saml_sp_x509cert and saml_sp_private_key'
			);
		}

		$sp = [
			'entityId'                 => $entity,
			'assertionConsumerService' => [
				'url'     => $acs,
				'binding' => Constants::BINDING_HTTP_POST,
			],
		];

		if ($cert !== null) {
			$sp['x509cert'] = $cert;
		}

		if ($key !== null) {
			$sp['privateKey'] = $key;
		}

		$sls = $this->config('saml_sp_sls_url');
		if (is_string($sls) && trim($sls) !== '') {
			$sp['singleLogoutService'] = [
				'url'     => $this->absolute(trim($sls), 'saml_sp_sls_url'),
				'binding' => Constants::BINDING_HTTP_REDIRECT,
			];
		}

		return [
			'strict'   => true,
			'debug'    => false,
			'baseurl'  => rtrim($this->origin(), '/') . '/',
			'sp'       => $sp,
			'idp'      => $idp['idp'],
			'security' => [
				'authnRequestsSigned'                      => $sign,
				'wantAssertionsSigned'                     => $target === 'assertion' || $target === 'both',
				'wantMessagesSigned'                       => $target === 'response' || $target === 'both',
				'wantAssertionsEncrypted'                  => $encrypted,
				'wantNameId'                               => true,
				'wantXMLValidation'                        => true,
				'requestedAuthnContext'                    => false,
				'requireDestination'                       => (bool) $this->config('saml_require_destination', true),
				'relaxDestinationValidation'               => (bool) $this->config('saml_relax_destination_validation', false),
				'rejectUnsolicitedResponsesWithInResponseTo' => true,
				'allowRepeatAttributeName'                 => false,
				'signMetadata'                             => false,
			],
		];
	}

	/** A cache file usable for the IdP metadata, or null when none is configured/writable. */
	public function metadata_cache_file(): ?string
	{
		$configured = $this->config('saml_idp_metadata_cache_file');
		$file       = is_string($configured) && trim($configured) !== ''
			? trim($configured)
			: rtrim(defined('APPPATH') ? APPPATH : '.', '/') . '/cache/saml_idp_metadata.xml';

		$directory = dirname($file);

		if (!is_dir($directory) || !is_writable($directory)) {
			return null;
		}

		return $file;
	}

	protected function signature_target(): string
	{
		$target = (string) $this->config('saml_signature_target', 'assertion');

		if (!in_array($target, ['assertion', 'response', 'both'], true)) {
			throw new Saml_exception(
				'configuration_incomplete',
				"saml_signature_target must be assertion, response or both; got '" . $target . "'"
			);
		}

		return $target;
	}

	/** Inline PEM or a path to a readable file. */
	protected function material(mixed $value): ?string
	{
		if (!is_string($value) || trim($value) === '') {
			return null;
		}

		$value = trim($value);

		if (strpos($value, "\n") === false && strpos($value, '-----') !== 0 && is_readable($value)) {
			$contents = file_get_contents($value);

			if (is_string($contents) && trim($contents) !== '') {
				return trim($contents);
			}
		}

		return $value;
	}

	protected function origin(): string
	{
		$base = $this->config('saml_sp_base_url');

		return is_string($base) && trim($base) !== ''
			? rtrim(trim($base), '/')
			: rtrim((string) $this->CI->config->base_url(), '/');
	}

	protected function route_url(string $route): string
	{
		return $this->origin() . '/' . ltrim($route, '/');
	}

	/** @throws Saml_exception when the URL is not absolute — the IdP compares these strings literally. */
	protected function absolute(string $url, string $setting): string
	{
		if (filter_var($url, FILTER_VALIDATE_URL) === false || !preg_match('#^https?://#i', $url)) {
			throw new Saml_exception(
				'configuration_incomplete',
				"{$setting} must be an absolute http(s) URL (got '" . $url . '"); set saml_sp_base_url or the setting itself'
			);
		}

		return $url;
	}

	/**
	 * IdP metadata over HTTP, cached for saml_idp_metadata_cache_ttl seconds.
	 *
	 * @throws Saml_exception when the document cannot be fetched
	 */
	protected function fetch_metadata(string $url): string
	{
		$cache_file = $this->metadata_cache_file();
		$ttl        = max(0, (int) $this->config('saml_idp_metadata_cache_ttl', 3600));

		if ($cache_file !== null && $ttl > 0 && is_readable($cache_file)) {
			$age = time() - (int) filemtime($cache_file);

			if ($age >= 0 && $age < $ttl) {
				$xml = file_get_contents($cache_file);

				if (is_string($xml) && trim($xml) !== '') {
					return $xml;
				}
			}
		}

		$xml = $this->http_get($url);

		if ($cache_file !== null) {
			file_put_contents($cache_file, $xml);
		}

		return $xml;
	}

	/** @throws Saml_exception on a transport error, a non-2xx answer or an empty body */
	protected function http_get(string $url): string
	{
		if (!function_exists('curl_init')) {
			$xml = @file_get_contents($url);

			if ($xml === false || trim($xml) === '') {
				throw new Saml_exception('idp_metadata_unavailable', 'could not fetch ' . $url);
			}

			return $xml;
		}

		$handle = curl_init($url);

		if ($handle === false) {
			throw new Saml_exception('idp_metadata_unavailable', 'could not open ' . $url);
		}

		curl_setopt_array($handle, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS      => 3,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT        => 15,
			CURLOPT_USERAGENT      => 'ixaya-manager-module-saml',
		]);

		$xml    = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$error  = curl_error($handle);
		curl_close($handle);

		if (!is_string($xml) || $xml === '' || $status < 200 || $status >= 300) {
			throw new Saml_exception(
				'idp_metadata_unavailable',
				'could not fetch ' . $url . ' (HTTP ' . $status . ($error !== '' ? ', ' . $error : '') . ')'
			);
		}

		return $xml;
	}

	/**
	 * @return array<string, mixed>
	 * @throws Saml_exception when the document is not parseable IdP metadata
	 */
	protected function parse_metadata(string $xml): array
	{
		$entity_id = $this->config('saml_idp_entity_id');

		$parsed = IdPMetadataParser::parseXML(
			$xml,
			is_string($entity_id) && trim($entity_id) !== '' ? trim($entity_id) : null
		);

		if (!isset($parsed['idp'])) {
			throw new Saml_exception('idp_metadata_unavailable', 'the document carries no IDPSSODescriptor');
		}

		return $parsed;
	}
}
