<?php

defined('BASEPATH') or exit('No direct script access allowed');

use OneLogin\Saml2\Utils;

/**
 * The metadata side: what this SP publishes to the IdP, and what it accepts
 * from the IdP.
 *
 * The SP document is the toolkit's builder fed with our settings, and it is
 * checked against the SAML 2.0 metadata schema the toolkit ships — the same
 * document published at the route, not a copy written by hand.
 */
class Saml_metadata_lib
{
	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
		$this->CI->load->library('saml/saml_settings_lib');
	}

	/** The EntityDescriptor an IdP administrator imports. */
	public function sp_metadata(): string
	{
		return $this->CI->saml_settings_lib->toolkit()->getSPMetadata();
	}

	/**
	 * Schema-validates the SP metadata this installation publishes.
	 *
	 * @return array{valid: bool, errors: list<string>}
	 */
	public function validate_sp_metadata(): array
	{
		return $this->validate_metadata($this->sp_metadata());
	}

	/**
	 * Schema-validates any SAML metadata document against `saml-schema-metadata-2.0.xsd`.
	 *
	 * @return array{valid: bool, errors: list<string>}
	 */
	public function validate_metadata(string $xml): array
	{
		$result = Utils::validateXML(
			$xml,
			'saml-schema-metadata-2.0.xsd',
			false,
			$this->CI->saml_settings_lib->toolkit()->getSchemasPath()
		);

		if ($result instanceof DOMDocument) {
			return ['valid' => true, 'errors' => []];
		}

		$errors = array_map(static fn ($error) => (string) $error, (array) $result);

		return ['valid' => false, 'errors' => $errors];
	}

	/** The IdP document the settings resolved, as it arrived, or null when it was configured as an array. */
	public function idp_metadata_xml(): ?string
	{
		return $this->CI->saml_settings_lib->idp_metadata_xml();
	}
}
