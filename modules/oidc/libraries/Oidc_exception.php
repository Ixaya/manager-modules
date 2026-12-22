<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * A rejected OpenID Connect step.
 *
 * Carries `error_key`, the stable identifier the caller translates
 * (`oidc_error_<key>` in the module's language files); the message is the
 * English diagnostic that reaches the log.
 */
class Oidc_exception extends RuntimeException
{
	public function __construct(public readonly string $error_key, string $diagnostic, ?Throwable $previous = null)
	{
		parent::__construct($diagnostic, 0, $previous);
	}
}
