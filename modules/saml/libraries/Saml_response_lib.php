<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Saml_exception.php';

use OneLogin\Saml2\Response;
use OneLogin\Saml2\ValidationError;

/**
 * Validation of an incoming SAML Response.
 *
 * The XMLDSig verification, the Conditions window, the Audience and the
 * Destination comparison are the toolkit's (onelogin/php-saml over
 * robrichards/xmlseclibs): there is no hand-written signature check anywhere
 * in this module. What is ours is the policy — which element must be signed,
 * whether a Destination is required, which InResponseTo is acceptable — and the
 * translation of every rejection into a code the caller can act on.
 */
class Saml_response_lib
{
	/** Stands in for a request ID we never issued, so the toolkit's mismatch branch fires. */
	protected const UNKNOWN_REQUEST_ID = 'urn:ixaya:saml:request-id-not-issued-by-this-sp';

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
		$this->CI->load->library('saml/saml_settings_lib');
	}

	/**
	 * @param string       $encoded Response, base64 as the IdP posted it
	 * @param list<string> $pending_request_ids AuthnRequest IDs this session issued
	 *
	 * @return array{
	 *     assertion_id: string,
	 *     name_id: string,
	 *     name_id_format: string,
	 *     session_index: ?string,
	 *     attributes: array<string, list<string>>,
	 *     audiences: list<string>,
	 *     issuer: string,
	 *     expires_at: int,
	 *     encrypted: bool,
	 *     in_response_to: ?string
	 * }
	 *
	 * @throws Saml_exception on any rejection, with the reason code and the toolkit's detail
	 */
	public function validate(string $encoded, array $pending_request_ids = []): array
	{
		$encoded = trim($encoded);

		if ($encoded === '') {
			throw new Saml_exception('invalid_response', 'the request carried no SAMLResponse');
		}

		try {
			$response = new Response($this->CI->saml_settings_lib->toolkit(), $encoded);
		} catch (Throwable $exception) {
			throw $this->reject($exception);
		}

		$in_response_to = $this->in_response_to($response);
		$expected       = $this->expected_request_id($in_response_to, $pending_request_ids);

		try {
			if (!$response->isValid($expected)) {
				throw $this->reject($response->getErrorException());
			}
		} catch (Saml_exception $exception) {
			throw $exception;
		} catch (Throwable $exception) {
			throw $this->reject($exception);
		}

		$assertion_id = (string) $response->getAssertionId();

		if ($assertion_id === '') {
			throw new Saml_exception('invalid_response', 'the Assertion carries no ID, so it cannot be remembered for replay protection');
		}

		$issuers = $response->getIssuers();

		return [
			'assertion_id'    => $assertion_id,
			'name_id'         => (string) $response->getNameId(),
			'name_id_format'  => (string) $response->getNameIdFormat(),
			'session_index'   => $response->getSessionIndex(),
			'attributes'      => $response->getAttributes(),
			'audiences'       => array_values($response->getAudiences()),
			'issuer'          => (string) reset($issuers),
			'expires_at'      => $this->expires_at($response),
			'encrypted'       => $response->encrypted,
			'in_response_to'  => $in_response_to,
		];
	}

	/**
	 * The ID the toolkit must find in InResponseTo.
	 *
	 * A response with no InResponseTo is an IdP-initiated login: legitimate, and
	 * the toolkit is told to expect nothing. One that names a request this
	 * session never issued is refused, never ignored.
	 *
	 * @param list<string> $pending_request_ids
	 */
	protected function expected_request_id(?string $in_response_to, array $pending_request_ids): ?string
	{
		if ($in_response_to === null) {
			return null;
		}

		if (in_array($in_response_to, $pending_request_ids, true)) {
			return $in_response_to;
		}

		return self::UNKNOWN_REQUEST_ID;
	}

	protected function in_response_to(Response $response): ?string
	{
		$element = $response->getXMLDocument()->documentElement;

		if ($element === null || !$element->hasAttribute('InResponseTo')) {
			return null;
		}

		$value = trim($element->getAttribute('InResponseTo'));

		return $value === '' ? null : $value;
	}

	/** When the assertion stops being valid, for the replay store. */
	protected function expires_at(Response $response): int
	{
		$not_on_or_after = (int) $response->getAssertionNotOnOrAfter();

		if ($not_on_or_after > 0) {
			return $not_on_or_after;
		}

		$session_expiry = (int) $response->getSessionNotOnOrAfter();

		if ($session_expiry > 0) {
			return $session_expiry;
		}

		$grace = (int) $this->CI->saml_settings_lib->config('saml_replay_grace', 300);

		return time() + max(60, $grace);
	}

	/** Turns a toolkit error into a code the controller can translate. */
	protected function reject(?Throwable $error): Saml_exception
	{
		if ($error instanceof Saml_exception) {
			return $error;
		}

		$detail = $error === null ? 'the toolkit reported no cause' : $error->getMessage();

		return new Saml_exception($this->reason_for($error), $detail);
	}

	protected function reason_for(?Throwable $error): string
	{
		$code = $error instanceof ValidationError ? $error->getCode() : null;

		$reason = match ($code) {
			ValidationError::INVALID_SIGNATURE,
			ValidationError::NO_SIGNED_MESSAGE,
			ValidationError::NO_SIGNED_ASSERTION,
			ValidationError::NO_SIGNATURE_FOUND,
			ValidationError::WRONG_SIGNED_ELEMENT,
			ValidationError::UNEXPECTED_SIGNED_ELEMENTS,
			ValidationError::DUPLICATED_ID_IN_SIGNED_ELEMENTS,
			ValidationError::DUPLICATED_REFERENCE_IN_SIGNED_ELEMENTS,
			ValidationError::UNEXPECTED_REFERENCE,
			ValidationError::ID_NOT_FOUND_IN_SIGNED_ELEMENT,
			ValidationError::INVALID_SIGNED_ELEMENT,
			ValidationError::WRONG_NUMBER_OF_SIGNATURES,
			ValidationError::WRONG_NUMBER_OF_SIGNATURES_IN_RESPONSE,
			ValidationError::WRONG_NUMBER_OF_SIGNATURES_IN_ASSERTION => 'invalid_signature',
			ValidationError::WRONG_AUDIENCE                    => 'wrong_audience',
			ValidationError::ASSERTION_EXPIRED,
			ValidationError::RESPONSE_EXPIRED,
			ValidationError::SESSION_EXPIRED                  => 'assertion_expired',
			ValidationError::ASSERTION_TOO_EARLY               => 'assertion_not_yet_valid',
			ValidationError::WRONG_INRESPONSETO                => 'wrong_in_response_to',
			ValidationError::WRONG_DESTINATION,
			ValidationError::MISSING_DESTINATION,
			ValidationError::EMPTY_DESTINATION                 => 'wrong_destination',
			ValidationError::DECRYPTION_FAILED,
			ValidationError::ENCRYPTION_ALGORITHM_NOT_ALLOWED,
			ValidationError::NO_ENCRYPTED_ASSERTION            => 'decryption_failed',
			ValidationError::STATUS_CODE_IS_NOT_SUCCESS        => 'status_not_success',
			ValidationError::INVALID_XML_FORMAT                => 'invalid_response',
			default                                            => null,
		};

		if ($reason !== null) {
			return $reason;
		}

		// xmlseclibs throws a plain \Exception when a reference digest does not
		// match, and php-saml only wraps some of those paths, so the message is
		// the remaining signal. The detail line keeps it for the log.
		$message = $error === null ? '' : $error->getMessage();

		if (stripos($message, 'signature') !== false || stripos($message, 'reference validation') !== false) {
			return 'invalid_signature';
		}

		return 'invalid_response';
	}
}
