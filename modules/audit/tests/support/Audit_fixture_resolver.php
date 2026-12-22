<?php

/**
 * Stand-in for the resolution a project installs when it has an RBAC module:
 * the ability is answered by that callable instead of by audit_abilities.
 */
final class Audit_fixture_resolver
{
	/** Answer the next decision returns; null makes it throw. */
	public static ?bool $answer = null;

	/** What the last call was asked for. */
	public static ?string $asked = null;

	public static function can(string $ability, int $user_id): bool
	{
		self::$asked = $ability . ':' . $user_id;

		if (self::$answer === null) {
			throw new RuntimeException('the resolver is unreachable');
		}

		return self::$answer;
	}
}
