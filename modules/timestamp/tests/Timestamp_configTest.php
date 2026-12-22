<?php

/**
 * The check an operator gets before a client does: a TSA that cannot work is
 * named, and all of its problems are named at once.
 */
final class Timestamp_configTest extends TimestampTestCase
{
	public function test_the_shipped_settings_are_usable_once_a_url_and_a_grant_exist(): void
	{
		$settings = Timestamp_config::settings();

		$this->assertSame(self::TSA_URL, $settings['tsa_url']);
		$this->assertSame('sha256', $settings['digest_algorithm']);
		$this->assertSame(10, $settings['timeout']);
		$this->assertSame([], Timestamp_config::problems());
		$this->assertSame('sha256', Timestamp_config::validated()['digest_algorithm']);
	}

	public function test_an_empty_url_is_a_problem(): void
	{
		$this->timestamp_configure(['url' => '']);

		$problems = Timestamp_config::problems();

		$this->assertCount(1, $problems);
		$this->assertStringContainsString('timestamp_tsa_url is empty', $problems[0]);
	}

	public function test_a_url_that_is_not_a_url_is_a_problem(): void
	{
		$this->timestamp_configure(['url' => 'tsa.example.test']);

		$this->assertStringContainsString('is not a URL', implode(' ', Timestamp_config::problems()));
	}

	public function test_plain_http_to_another_host_is_a_problem_and_loopback_is_not(): void
	{
		$this->timestamp_configure(['url' => 'http://tsa.example.test/']);
		$this->assertStringContainsString('must be https', implode(' ', Timestamp_config::problems()));

		$this->timestamp_configure(['url' => 'http://127.0.0.1:8080/tsa']);
		$this->assertSame([], Timestamp_config::problems());
	}

	public function test_a_policy_that_is_not_an_oid_is_a_problem(): void
	{
		$this->timestamp_configure(['policy' => 'not-an-oid']);

		$problems = Timestamp_config::problems();

		$this->assertCount(1, $problems);
		$this->assertStringContainsString('timestamp_policy is not a policy OID', $problems[0]);
	}

	public function test_an_unknown_digest_algorithm_is_a_problem_and_names_the_ones_that_work(): void
	{
		$this->timestamp_configure(['algorithm' => 'md5']);

		$problems = Timestamp_config::problems();

		$this->assertCount(1, $problems);
		$this->assertStringContainsString("'md5'", $problems[0]);
		$this->assertStringContainsString('sha256', $problems[0]);
		$this->assertStringContainsString('sha512', $problems[0]);
	}

	public function test_a_timeout_outside_the_bounds_is_a_problem(): void
	{
		$this->timestamp_configure(['timeout' => 0]);
		$this->assertStringContainsString('timestamp_timeout must be between', implode(' ', Timestamp_config::problems()));

		$this->timestamp_configure(['timeout' => 600]);
		$this->assertStringContainsString('timestamp_timeout must be between', implode(' ', Timestamp_config::problems()));

		$this->timestamp_configure(['timeout' => Timestamp_config::MAX_TIMEOUT]);
		$this->assertSame([], Timestamp_config::problems());
	}

	public function test_every_problem_is_reported_at_once(): void
	{
		$this->timestamp_configure(['url' => '', 'policy' => 'nope', 'algorithm' => 'md5', 'timeout' => -1]);

		$this->assertCount(4, Timestamp_config::problems());
	}

	public function test_validated_throws_with_all_of_them(): void
	{
		$this->timestamp_configure(['url' => '', 'algorithm' => 'md5']);

		try {
			Timestamp_config::validated();
			$this->fail('validated() must refuse an unusable configuration');
		} catch (Timestamp_configuration_exception $exception) {
			$this->assertStringContainsString('timestamp_tsa_url is empty', $exception->getMessage());
			$this->assertStringContainsString("'md5'", $exception->getMessage());
		}
	}
}
