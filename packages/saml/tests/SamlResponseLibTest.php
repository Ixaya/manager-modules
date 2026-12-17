<?php

/**
 * Validation of an incoming Response: the accepted case, and every rejection
 * the ticket names, each with its own code.
 */
class SamlResponseLibTest extends SamlTestCase
{
	public function test_a_signed_assertion_for_this_sp_is_accepted(): void
	{
		$result = $this->validate($this->factory->response());

		$this->assertSame(Saml_response_factory::EMAIL, $result['name_id']);
		$this->assertSame(Saml_response_factory::IDP_ENTITY_ID, $result['issuer']);
		$this->assertSame([Saml_response_factory::SP_ENTITY_ID], $result['audiences']);
		$this->assertSame(['admins'], $result['attributes']['groups']);
		$this->assertNotSame('', $result['assertion_id']);
		$this->assertSame(Saml_response_factory::REQUEST_ID, $result['in_response_to']);
		$this->assertGreaterThan(time(), $result['expires_at'], 'the replay window comes from the assertion expiry');
		$this->assertFalse($result['encrypted']);
	}

	public function test_a_response_signed_instead_of_the_assertion_is_refused_when_the_assertion_must_be_signed(): void
	{
		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('invalid_signature');

		$this->validate($this->factory->response(['sign' => 'response']));
	}

	public function test_a_signed_response_is_accepted_when_the_response_is_what_must_be_signed(): void
	{
		$this->configure(['saml_signature_target' => 'response']);

		$result = $this->validate($this->factory->response(['sign' => 'response']));

		$this->assertSame(Saml_response_factory::EMAIL, $result['name_id']);
		$this->assertNotSame('', $result['assertion_id']);
	}

	public function test_an_assertion_signed_instead_of_the_response_is_refused_when_the_response_must_be_signed(): void
	{
		$this->configure(['saml_signature_target' => 'response']);

		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('invalid_signature');

		$this->validate($this->factory->response(['sign' => 'assertion']));
	}

	public function test_a_document_signed_in_both_places_is_accepted_when_both_are_required(): void
	{
		$this->configure(['saml_signature_target' => 'both']);

		$result = $this->validate($this->factory->response(['sign' => 'both']));

		$this->assertSame(Saml_response_factory::EMAIL, $result['name_id']);
		$this->assertSame(['admins'], $result['attributes']['groups']);
	}

	public function test_a_response_with_only_the_assertion_signed_is_refused_when_both_are_required(): void
	{
		$this->configure(['saml_signature_target' => 'both']);

		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('invalid_signature');

		$this->validate($this->factory->response(['sign' => 'assertion']));
	}

	public function test_a_response_with_only_the_response_signed_is_refused_when_both_are_required(): void
	{
		$this->configure(['saml_signature_target' => 'both']);

		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('invalid_signature');

		$this->validate($this->factory->response(['sign' => 'response']));
	}

	public function test_a_tampered_assertion_is_refused_with_invalid_signature(): void
	{
		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('invalid_signature');

		$this->validate($this->factory->response(['tamper' => true]));
	}

	public function test_an_unsigned_assertion_is_refused_with_invalid_signature(): void
	{
		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('invalid_signature');

		$this->validate($this->factory->response(['sign' => 'none']));
	}

	public function test_an_assertion_signed_by_another_key_is_refused_with_invalid_signature(): void
	{
		// A second key pair: a well-formed, correctly-shaped signature that this
		// installation's IdP certificate does not cover.
		$foreign = new Saml_response_factory();

		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('invalid_signature');

		$this->validate($foreign->response());
	}

	public function test_an_assertion_for_another_audience_is_refused_with_wrong_audience(): void
	{
		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('wrong_audience');

		$this->validate($this->factory->response(['audience' => 'https://another-sp.example.test/metadata']));
	}

	public function test_an_expired_assertion_is_refused_with_assertion_expired(): void
	{
		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('assertion_expired');

		$this->validate($this->factory->response([
			'not_before'      => time() - 3600,
			'not_on_or_after' => time() - 300,
		]));
	}

	public function test_a_response_quoting_a_request_this_session_never_made_is_refused_with_wrong_in_response_to(): void
	{
		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('wrong_in_response_to');

		$this->validate($this->factory->response(['in_response_to' => '_request_from_somewhere_else']));
	}

	public function test_a_response_for_another_destination_is_refused_with_wrong_destination(): void
	{
		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('wrong_destination');

		$this->validate($this->factory->response(['destination' => 'https://sp.example.test/auth/saml/elsewhere']));
	}

	public function test_an_idp_initiated_response_carrying_no_in_response_to_is_accepted(): void
	{
		$result = $this->validate($this->factory->response(['in_response_to' => null]));

		$this->assertNull($result['in_response_to']);
		$this->assertSame(Saml_response_factory::EMAIL, $result['name_id']);
	}

	public function test_a_failed_status_from_the_idp_is_refused_with_status_not_success(): void
	{
		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('status_not_success');

		$this->validate($this->factory->response([
			'status' => 'urn:oasis:names:tc:SAML:2.0:status:Requester',
		]));
	}

	public function test_an_unencrypted_assertion_is_refused_when_encryption_is_required(): void
	{
		$this->configure([
			'saml_sp_x509cert'               => $this->factory->certificate_pem(),
			'saml_sp_private_key'            => $this->factory->private_key_pem(),
			'saml_want_assertions_encrypted' => true,
		]);

		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('decryption_failed');

		$this->validate($this->factory->response());
	}

	/** @return array<string, mixed> */
	private function validate(string $encoded): array
	{
		return get_instance()->saml_response_lib->validate($encoded, [Saml_response_factory::REQUEST_ID]);
	}
}
