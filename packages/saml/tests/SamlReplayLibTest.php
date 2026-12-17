<?php

/**
 * The replay store: an assertion ID is accepted once, the expired rows go, and
 * the table cannot grow past its cap.
 */
class SamlReplayLibTest extends SamlTestCase
{
	public function test_an_assertion_id_is_accepted_once(): void
	{
		$replay = get_instance()->saml_replay_lib;

		$replay->claim('_assertion_once', time() + 120);

		$this->assertTrue($replay->is_claimed('_assertion_once'));
		$this->assertSame(1, $this->replay_rows());
	}

	public function test_the_same_assertion_is_refused_the_second_time(): void
	{
		$replay = get_instance()->saml_replay_lib;
		$replay->claim('_assertion_replayed', time() + 120);

		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('replayed_assertion');

		$replay->claim('_assertion_replayed', time() + 120);
	}

	public function test_the_whole_response_is_refused_when_its_assertion_was_already_used(): void
	{
		$encoded = $this->factory->response();
		$first   = get_instance()->saml_response_lib->validate($encoded, [Saml_response_factory::REQUEST_ID]);
		get_instance()->saml_replay_lib->claim($first['assertion_id'], $first['expires_at']);

		// Same Response posted again: the validation still passes (the signature
		// and the window are intact), and the replay store is what stops it.
		$second = get_instance()->saml_response_lib->validate($encoded, [Saml_response_factory::REQUEST_ID]);

		$this->expectException(Saml_exception::class);
		$this->expectExceptionMessage('replayed_assertion');

		get_instance()->saml_replay_lib->claim($second['assertion_id'], $second['expires_at']);
	}

	public function test_expired_rows_are_dropped_on_the_next_claim(): void
	{
		$ci = get_instance();

		$ci->saml_assertion_replay->insert([
			'assertion_id_hash' => hash('sha256', '_assertion_expired'),
			'expires_at'        => time() - 60,
		]);

		$this->assertSame(1, $this->replay_rows());

		$ci->saml_replay_lib->claim('_assertion_fresh', time() + 120);

		$this->assertSame(1, $this->replay_rows(), 'the expired row is gone and only the fresh one remains');
		$this->assertFalse($ci->saml_replay_lib->is_claimed('_assertion_expired'));
	}

	public function test_the_store_is_capped_at_the_configured_number_of_rows(): void
	{
		$this->configure(['saml_replay_max_rows' => 3]);

		$replay = get_instance()->saml_replay_lib;

		for ($index = 0; $index < 6; $index++) {
			$replay->claim('_assertion_capped_' . $index, time() + 120);
		}

		$this->assertSame(3, $this->replay_rows());
		$this->assertTrue($replay->is_claimed('_assertion_capped_5'), 'the newest claim survives the trim');
		$this->assertFalse($replay->is_claimed('_assertion_capped_0'), 'the oldest claim was dropped to stay under the cap');
	}
}
