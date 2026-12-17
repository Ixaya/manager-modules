<?php

use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

/**
 * Builds SAML Responses for the suite with a throwaway key pair and a real
 * XMLDSig signature.
 *
 * The point is that the negative cases exercise the toolkit's validator — the
 * same code path an IdP's Response takes — instead of a mock of it. A tampered
 * document is a genuinely re-serialised one whose signature no longer matches,
 * not a stubbed exception.
 */
class Saml_response_factory
{
	public const SP_ENTITY_ID = 'https://sp.example.test/auth/saml/metadata';
	public const ACS_URL = 'https://sp.example.test/auth/saml/acs';
	public const IDP_ENTITY_ID = 'https://idp.example.test/metadata';
	public const REQUEST_ID = '_request_known';
	public const EMAIL = 'ana@example.test';

	protected string $private_key = '';

	protected string $certificate = '';

	/**
	 * @param string|null $private_key PEM to sign with; a throwaway one is generated when omitted
	 * @param string|null $certificate PEM that matches the key
	 */
	public function __construct(?string $private_key = null, ?string $certificate = null)
	{
		if (is_string($private_key) && $private_key !== '' && is_string($certificate) && $certificate !== '') {
			$this->private_key = $private_key;
			$this->certificate = $certificate;

			return;
		}

		$this->generate_key_pair();
	}

	/** The private key in PEM, for the cases that need this SP to decrypt. */
	public function private_key_pem(): string
	{
		return $this->private_key;
	}

	/** The certificate in PEM, as the IdP would hold it. */
	public function certificate_pem(): string
	{
		return $this->certificate;
	}

	/** The certificate without headers, as the toolkit's settings carry it. */
	public function certificate_body(): string
	{
		return (string) preg_replace('/-----[^-]+-----|\s+/', '', $this->certificate);
	}

	/**
	 * A Response, base64-encoded like the IdP posts it.
	 *
	 * @param array<string, mixed> $options Overrides for the defaults below
	 */
	public function response(array $options = []): string
	{
		$options += [
			'assertion_id'    => '_assertion_' . bin2hex(random_bytes(6)),
			'response_id'     => '_response_' . bin2hex(random_bytes(6)),
			'subject'         => self::EMAIL,
			'email'           => self::EMAIL,
			'groups'          => ['admins'],
			'issuer'          => self::IDP_ENTITY_ID,
			'audience'        => self::SP_ENTITY_ID,
			'destination'     => self::ACS_URL,
			'in_response_to'  => self::REQUEST_ID,
			'not_before'      => time() - 120,
			'not_on_or_after' => time() + 120,
			'sign'            => 'assertion',
			'tamper'          => false,
			'status'          => 'urn:oasis:names:tc:SAML:2.0:status:Success',
		];

		$document = new DOMDocument();
		$document->loadXML($this->document($options));

		if ($options['sign'] !== 'none') {
			$this->sign($document, (string) $options['sign']);
		}

		$xml = $document->saveXML();

		if ($xml === false) {
			throw new RuntimeException('the fixture Response could not be serialised');
		}

		if ($options['tamper'] === true) {
			$xml = str_replace(self::EMAIL, 'mallory@example.test', $xml);
		}

		return base64_encode($xml);
	}

	/** @param array<string, mixed> $options */
	protected function document(array $options): string
	{
		$in_response_to = is_string($options['in_response_to']) && $options['in_response_to'] !== ''
			? ' InResponseTo="' . $options['in_response_to'] . '"'
			: '';

		$subject_confirmation = is_string($options['in_response_to']) && $options['in_response_to'] !== ''
			? ' InResponseTo="' . $options['in_response_to'] . '"'
			: '';

		$groups = '';

		foreach ((array) $options['groups'] as $group) {
			$groups .= '<saml:AttributeValue>' . htmlspecialchars((string) $group, ENT_XML1) . '</saml:AttributeValue>';
		}

		return '<?xml version="1.0" encoding="UTF-8"?>'
			. '<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"'
			. ' ID="' . $options['response_id'] . '" Version="2.0"'
			. ' IssueInstant="' . gmdate('Y-m-d\TH:i:s\Z') . '"'
			. ' Destination="' . htmlspecialchars((string) $options['destination'], ENT_XML1) . '"'
			. $in_response_to . '>'
			. '<saml:Issuer>' . htmlspecialchars((string) $options['issuer'], ENT_XML1) . '</saml:Issuer>'
			. '<samlp:Status><samlp:StatusCode Value="' . $options['status'] . '"/></samlp:Status>'
			. '<saml:Assertion ID="' . $options['assertion_id'] . '" Version="2.0" IssueInstant="' . gmdate('Y-m-d\TH:i:s\Z') . '">'
			. '<saml:Issuer>' . htmlspecialchars((string) $options['issuer'], ENT_XML1) . '</saml:Issuer>'
			. '<saml:Subject>'
			. '<saml:NameID Format="urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress">'
			. htmlspecialchars((string) $options['subject'], ENT_XML1) . '</saml:NameID>'
			. '<saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer">'
			. '<saml:SubjectConfirmationData NotOnOrAfter="' . gmdate('Y-m-d\TH:i:s\Z', (int) $options['not_on_or_after']) . '"'
			. ' Recipient="' . htmlspecialchars((string) $options['destination'], ENT_XML1) . '"'
			. $subject_confirmation . '/>'
			. '</saml:SubjectConfirmation>'
			. '</saml:Subject>'
			. '<saml:Conditions NotBefore="' . gmdate('Y-m-d\TH:i:s\Z', (int) $options['not_before']) . '"'
			. ' NotOnOrAfter="' . gmdate('Y-m-d\TH:i:s\Z', (int) $options['not_on_or_after']) . '">'
			. '<saml:AudienceRestriction><saml:Audience>'
			. htmlspecialchars((string) $options['audience'], ENT_XML1)
			. '</saml:Audience></saml:AudienceRestriction>'
			. '</saml:Conditions>'
			. '<saml:AuthnStatement AuthnInstant="' . gmdate('Y-m-d\TH:i:s\Z') . '" SessionIndex="_session_' . bin2hex(random_bytes(4)) . '">'
			. '<saml:AuthnContext><saml:AuthnContextClassRef>'
			. 'urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport'
			. '</saml:AuthnContextClassRef></saml:AuthnContext>'
			. '</saml:AuthnStatement>'
			. '<saml:AttributeStatement>'
			. '<saml:Attribute Name="mail"><saml:AttributeValue>'
			. htmlspecialchars((string) $options['email'], ENT_XML1) . '</saml:AttributeValue></saml:Attribute>'
			. '<saml:Attribute Name="displayName"><saml:AttributeValue>Ana Example</saml:AttributeValue></saml:Attribute>'
			. '<saml:Attribute Name="groups">' . $groups . '</saml:Attribute>'
			. '</saml:AttributeStatement>'
			. '</saml:Assertion>'
			. '</samlp:Response>';
	}

	/** Signs the Assertion (default), the whole Response, or both. */
	protected function sign(DOMDocument $document, string $target): void
	{
		// Assertion first: the Response signature has to cover the document the
		// IdP really sends, assertion signature included.
		if ($target === 'both') {
			$this->sign($document, 'assertion');
			$this->sign($document, 'response');

			return;
		}

		$namespace = $target === 'response'
			? 'urn:oasis:names:tc:SAML:2.0:protocol'
			: 'urn:oasis:names:tc:SAML:2.0:assertion';
		$tag   = $target === 'response' ? 'Response' : 'Assertion';
		$node  = $document->getElementsByTagNameNS($namespace, $tag)->item(0);

		if (!$node instanceof DOMElement) {
			throw new RuntimeException("the fixture Response has no {$tag} element to sign");
		}

		$signature = new XMLSecurityDSig('');
		$signature->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
		$signature->addReference(
			$node,
			XMLSecurityDSig::SHA256,
			[XMLSecurityDSig::ENVELOPED, XMLSecurityDSig::EXC_C14N],
			['force_uri' => false, 'id_name' => 'ID', 'overwrite' => false]
		);

		$key = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
		$key->loadKey($this->private_key, false);

		$signature->sign($key);
		$signature->add509Cert($this->certificate, true, false);

		// The schema puts Issuer first and the enveloped Signature right after it.
		$issuer = $node->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'Issuer')->item(0);
		$before = $issuer instanceof DOMElement ? $issuer->nextSibling : $node->firstChild;

		$signature->insertSignature($node, $before);
	}

	protected function generate_key_pair(): void
	{
		$resource = openssl_pkey_new([
			'private_key_bits' => 2048,
			'private_key_type' => OPENSSL_KEYTYPE_RSA,
		]);

		if ($resource === false) {
			throw new RuntimeException('the fixture key pair could not be generated');
		}

		$csr = openssl_csr_new(['commonName' => 'idp.example.test'], $resource, ['digest_alg' => 'sha256']);
		$cert = $csr === false ? false : openssl_csr_sign($csr, null, $resource, 2, ['digest_alg' => 'sha256']);

		if ($cert === false || !openssl_x509_export($cert, $certificate)) {
			throw new RuntimeException('the fixture certificate could not be generated');
		}

		if (!openssl_pkey_export($resource, $private_key)) {
			throw new RuntimeException('the fixture private key could not be exported');
		}

		$this->private_key = $private_key;
		$this->certificate = $certificate;
	}
}
