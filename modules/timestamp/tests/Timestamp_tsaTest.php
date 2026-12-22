<?php

/**
 * A TSA that is down, refuses, or answers something that does not seal the
 * digest: each one is an error the operator can read, and none of them leaves a
 * row behind.
 */
final class Timestamp_tsaTest extends TimestampTestCase
{
	public function test_a_tsa_that_does_not_answer_is_an_error_and_stores_nothing(): void
	{
		$this->timestamp_configure(['transport' => Timestamp_tsa_fixture::unreachable()]);

		try {
			$this->timestamp_lib()->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());
			$this->fail('stamping must not succeed when the TSA is down');
		} catch (Timestamp_tsa_exception $exception) {
			$this->assertStringContainsString('did not answer', $exception->getMessage());
			$this->assertStringContainsString('127.0.0.1/tsa', $exception->getMessage());
		}

		$this->assertSame(0, $this->timestamp_count());
	}

	public function test_a_refusal_is_reported_with_its_status_and_stores_nothing(): void
	{
		$this->timestamp_configure(['transport' => Timestamp_tsa_fixture::refusing()]);

		try {
			$this->timestamp_lib()->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());
			$this->fail('stamping must not succeed on a refusal');
		} catch (Timestamp_tsa_exception $exception) {
			$this->assertStringContainsString('refused the request', $exception->getMessage());
			$this->assertStringContainsString('Rejection', $exception->getMessage());
		}

		$this->assertSame(0, $this->timestamp_count());
	}

	public function test_a_reply_that_is_not_a_timestamp_response_stores_nothing(): void
	{
		$this->timestamp_configure([
			'transport' => static fn (string $url, string $query, array $headers, int $timeout): string => 'not DER at all',
		]);

		$this->expectException(Timestamp_tsa_exception::class);

		try {
			$this->timestamp_lib()->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());
		} finally {
			$this->assertSame(0, $this->timestamp_count());
		}
	}

	public function test_a_token_that_seals_another_digest_is_not_stored(): void
	{
		// The vector seals CONTENT; asking for a different digest must not pass.
		$other = hash('sha256', 'a different document');

		try {
			$this->timestamp_lib()->stamp(self::$admin_id, $other);
			$this->fail('a token that does not seal the digest must not be stored');
		} catch (Timestamp_tsa_exception $exception) {
			$this->assertStringContainsString('imprint is not the digest', $exception->getMessage());
		}

		$this->assertSame(0, $this->timestamp_count());
	}

	public function test_a_configuration_without_a_tsa_stamps_nothing(): void
	{
		$this->timestamp_configure(['url' => '']);

		try {
			$this->timestamp_lib()->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());
			$this->fail('stamping must not succeed without a TSA');
		} catch (Timestamp_configuration_exception $exception) {
			$this->assertStringContainsString('timestamp_tsa_url is empty', $exception->getMessage());
		}

		$this->assertSame(0, $this->timestamp_count());
	}

	public function test_a_digest_of_the_wrong_length_is_refused_before_anything_leaves(): void
	{
		try {
			$this->timestamp_lib()->stamp(self::$admin_id, 'deadbeef');
			$this->fail('a short digest must be refused');
		} catch (InvalidArgumentException $exception) {
			$this->assertStringContainsString('64 hexadecimal characters', $exception->getMessage());
		}

		$this->assertSame(0, $this->timestamp_count());
	}
}
