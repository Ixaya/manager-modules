<?php

/**
 * Permissions: both abilities are their own grant, an administrator has neither
 * for free, and a resolver a project installs answers instead of the built-in
 * rule.
 */
final class Timestamp_accessTest extends TimestampTestCase
{
	public function test_the_shipped_configuration_grants_nothing_to_anybody(): void
	{
		$this->timestamp_revoke_all();
		$lib = $this->timestamp_lib();

		foreach ([self::$member_id, self::$admin_id] as $user_id) {
			$this->assertFalse($lib->access()->can($user_id, Timestamp_access::STAMP));
			$this->assertFalse($lib->access()->can($user_id, Timestamp_access::VERIFY));
		}

		$this->expectException(Timestamp_denied_exception::class);

		$lib->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());
	}

	public function test_a_member_without_the_grant_neither_stamps_nor_lists(): void
	{
		$lib = $this->timestamp_lib();

		try {
			$lib->stamp(self::$member_id, Timestamp_tsa_fixture::digest());
			$this->fail('a member must not stamp');
		} catch (Timestamp_denied_exception $exception) {
			$this->assertStringContainsString('timestamp.stamp', $exception->getMessage());
		}

		$this->expectException(Timestamp_denied_exception::class);

		$lib->seals(self::$member_id, []);
	}

	public function test_the_admin_level_grant_is_enough_for_both_abilities(): void
	{
		$lib = $this->timestamp_lib();

		$seal = $lib->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());

		$this->assertGreaterThan(0, $seal['id']);
		$this->assertIsArray($lib->seals(self::$admin_id, []));
	}

	public function test_a_group_name_grants_the_ability_to_its_members(): void
	{
		$this->timestamp_configure([
			'abilities' => [
				Timestamp_access::STAMP => ['groups' => [self::member_group_name()], 'level' => null],
				Timestamp_access::VERIFY => ['groups' => [self::member_group_name()], 'level' => null],
			],
		]);

		$lib = $this->timestamp_lib();

		$this->assertGreaterThan(0, $lib->stamp(self::$member_id, Timestamp_tsa_fixture::digest())['id']);
		$this->assertIsArray($lib->seals(self::$member_id, []));
	}

	public function test_the_resolver_answers_instead_of_the_built_in_rule(): void
	{
		$this->timestamp_configure([
			'resolver' => static fn (string $ability, int $user_id): bool => $ability === Timestamp_access::VERIFY,
		]);

		$access = $this->timestamp_lib()->access();

		$this->assertTrue($access->can(self::$member_id, Timestamp_access::VERIFY));
		$this->assertFalse($access->can(self::$member_id, Timestamp_access::STAMP));
	}

	public function test_a_resolver_that_throws_denies(): void
	{
		$this->timestamp_configure([
			'resolver' => static function (string $ability, int $user_id): bool {
				throw new RuntimeException('the resolver is unreachable');
			},
		]);

		$this->assertFalse($this->timestamp_lib()->access()->can(self::$admin_id, Timestamp_access::STAMP));
	}

	public function test_a_user_that_is_not_a_user_holds_nothing(): void
	{
		$access = $this->timestamp_lib()->access();

		$this->assertFalse($access->can(0, Timestamp_access::STAMP));
		$this->assertFalse($access->can(-3, Timestamp_access::VERIFY));
	}

	/** The name of the group the scaffold gives its members. */
	private static function member_group_name(): string
	{
		$row = get_instance()->db->select('name')->where('id', (int) GROUP_MEMBER_ID)->get('group')->row_array();

		return is_array($row) ? (string) $row['name'] : 'members';
	}
}
