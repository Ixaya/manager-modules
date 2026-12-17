<?php

/**
 * The document an IdP administrator imports: it must be the one we would act
 * on (same EntityID, same ACS, same certificate) and it must be schema-valid.
 */
class SamlMetadataLibTest extends SamlTestCase
{
	public function test_the_published_metadata_is_schema_valid(): void
	{
		$metadata   = $this->metadata();
		$validation = get_instance()->saml_metadata_lib->validate_metadata($metadata);

		$this->assertTrue($validation['valid'], 'metadata rejected: ' . implode('; ', $validation['errors']));

		$target = dirname(__DIR__, 2) . '/tests/reports/saml-sp-metadata.xml';
		if (is_dir(dirname($target))) {
			file_put_contents($target, $metadata);
		}
	}

	public function test_the_metadata_declares_the_entity_id_and_the_assertion_consumer_service(): void
	{
		$metadata = $this->metadata();

		$this->assertStringContainsString('entityID="' . Saml_response_factory::SP_ENTITY_ID . '"', $metadata);
		$this->assertStringContainsString('Location="' . Saml_response_factory::ACS_URL . '"', $metadata);
		$this->assertStringContainsString('urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST', $metadata);
		$this->assertStringContainsString('protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"', $metadata);
		$this->assertStringContainsString('WantAssertionsSigned="true"', $metadata);
	}

	public function test_the_metadata_publishes_the_encryption_key_only_when_assertions_must_be_encrypted(): void
	{
		$without = $this->metadata();

		$this->assertStringNotContainsString('use="encryption"', $without);

		$this->configure([
			'saml_sp_x509cert'               => $this->factory->certificate_pem(),
			'saml_sp_private_key'            => $this->factory->private_key_pem(),
			'saml_want_assertions_encrypted' => true,
		]);

		$with = $this->metadata();

		$this->assertStringContainsString('use="encryption"', $with);
		$this->assertStringContainsString('use="signing"', $with);
	}

	public function test_a_foreign_metadata_document_is_reported_as_invalid(): void
	{
		$validation = get_instance()->saml_metadata_lib->validate_metadata('<foo></foo>');

		$this->assertFalse($validation['valid']);
		$this->assertNotSame([], $validation['errors']);
	}

	private function metadata(): string
	{
		return get_instance()->saml_metadata_lib->sp_metadata();
	}
}
