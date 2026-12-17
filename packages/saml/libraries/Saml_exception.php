<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * A SAML rejection carrying a code the controller translates.
 *
 * The code is a stable slug (`invalid_signature`, `wrong_audience`, ...) so a
 * message can be changed or translated without changing behaviour, and the
 * detail keeps the toolkit's own diagnosis for the log.
 */
class Saml_exception extends RuntimeException
{
	public function __construct(protected readonly string $reason, string $detail = '')
	{
		parent::__construct($detail === '' ? $reason : $reason . ': ' . $detail);
	}

	/** The stable code. */
	public function reason(): string
	{
		return $this->reason;
	}
}
