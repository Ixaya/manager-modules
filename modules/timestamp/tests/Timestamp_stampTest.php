<?php

use OpenClockIn\Timestamp\Oid;
use OpenClockIn\Timestamp\TimeStampRequest;
use OpenClockIn\Timestamp\TimeStampResponse;

/**
 * Stamping: what one seal records, and what survives being written down and read
 * back — the bytes, not the object.
 */
final class Timestamp_stampTest extends TimestampTestCase
{
	public function test_a_stamp_is_stored_and_verifies_after_being_read_back(): void
	{
		$lib = $this->timestamp_lib();
		$seal = $lib->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());

		$this->assertSame(1, $this->timestamp_count());
		$this->assertSame(Timestamp_tsa_fixture::digest(), $seal['digest']);
		$this->assertSame('sha256', $seal['digest_algorithm']);

		// Byte for byte: the token the TSA sent against the token re-read from the row.
		$sent = Timestamp_tsa_fixture::token();
		$stored = $this->timestamp_token($seal['id']);

		$this->assertTrue(
			hash_equals(hash('sha256', $sent), hash('sha256', $stored)),
			'the stored token is not the token the TSA sent',
		);
		$this->assertSame(hash('sha256', $sent), hash('sha256', $stored));
		$this->assertSame($seal['token_sha256'], hash('sha256', $stored));

		$verified = $lib->verify(self::$admin_id, $seal['id']);

		$this->assertIsArray($verified);
		$this->assertTrue($verified['verification']['verified']);
		$this->assertSame(Timestamp_verify_result::OK, $verified['verification']['reason']);
		$this->assertSame(strlen($sent), $verified['token_length']);
	}

	public function test_the_row_says_what_was_stamped_and_by_whom(): void
	{
		$seal = $this->timestamp_lib()->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());
		$row = $this->timestamp_row($seal['id']);

		$this->assertSame(Timestamp_tsa_fixture::digest(), $row['digest']);
		$this->assertSame('sha256', $row['digest_algorithm']);
		$this->assertSame(self::TSA_URL, $row['tsa_url']);
		$this->assertSame(self::$admin_id, (int) $row['actor_id']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $row['created_at']);

		// The policy stored is the one the TSA granted, not the one that was asked for.
		$this->assertSame('1.2.3.4.1', $row['policy']);
		$this->assertSame('1.2.3.4.1', $seal['policy']);
	}

	public function test_the_query_the_tsa_received_carries_the_digest(): void
	{
		$digest = Timestamp_tsa_fixture::digest();
		$this->timestamp_lib()->stamp(self::$admin_id, $digest);

		$query = (string) Timestamp_tsa_fixture::$last_query;

		$this->assertNotSame('', $query);
		$this->assertStringContainsString((string) hex2bin($digest), $query);
		// It is a DER SEQUENCE, which is what `openssl ts -reply` accepted when
		// the vector was made.
		$this->assertSame(0x30, ord($query[0]));
	}

	public function test_a_policy_that_is_configured_travels_in_the_query(): void
	{
		$this->timestamp_configure(['policy' => '1.2.3.4.1']);

		$this->timestamp_lib()->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());

		$this->assertStringContainsString(Oid::encode('1.2.3.4.1'), (string) Timestamp_tsa_fixture::$last_query);
	}

	public function test_stamp_and_listing_agree_on_the_same_seal(): void
	{
		$lib = $this->timestamp_lib();
		$seal = $lib->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());

		$page = $lib->seals(self::$admin_id, []);

		$this->assertIsArray($page);
		$this->assertSame(1, $page['total']);
		$this->assertSame($seal['id'], $page['rows'][0]['id']);
		$this->assertTrue($page['rows'][0]['verification']['verified']);
	}

	public function test_the_request_the_library_builds_is_an_rfc_3161_query(): void
	{
		$request = TimeStampRequest::forContent(
			Timestamp_tsa_fixture::CONTENT,
			policyOid: '1.2.3.4.1',
			certReq: true,
		);

		$response = TimeStampResponse::fromDer((string) file_get_contents(Timestamp_tsa_fixture::directory() . '/response.tsr'));

		$this->assertSame($request->hashedMessage(), $response->token()->messageImprint()->hashedMessage());
	}
}
