<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The module's vocabulary: the three scopes, the five value types, and the
 * markers the audit trail uses instead of a secret.
 */
final class Settings_schema
{
	public const SCOPE_GLOBAL = 'global';

	public const SCOPE_MODULE = 'module';

	public const SCOPE_USER = 'user';

	/** @var list<string> */
	public const SCOPES = [self::SCOPE_GLOBAL, self::SCOPE_MODULE, self::SCOPE_USER];

	public const TYPE_STRING = 'string';

	public const TYPE_INT = 'int';

	public const TYPE_BOOL = 'bool';

	public const TYPE_JSON = 'json';

	public const TYPE_SECRET = 'secret';

	/** @var list<string> */
	public const TYPES = [
		self::TYPE_STRING,
		self::TYPE_INT,
		self::TYPE_BOOL,
		self::TYPE_JSON,
		self::TYPE_SECRET,
	];

	/** Actor id of server-side code: a cron, a seed, an operator's CLI. */
	public const SYSTEM_ACTOR = 0;

	/** What a secret's old/new value becomes in the audit trail. */
	public const AUDIT_MASK = '********';

	/** scope_key of a global row: never NULL, so the unique index covers it. */
	public const GLOBAL_SCOPE_KEY = '';
}
