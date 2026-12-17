<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * A refusal the caller can translate and the log can keep: the error key names
 * the language line, the detail is for the log only — never for a response body.
 */
final class Settings_exception extends RuntimeException
{
	public function __construct(private readonly string $error_key, string $detail = '')
	{
		parent::__construct($detail === '' ? $error_key : "{$error_key}: {$detail}");
	}

	/** The language key describing the refusal. */
	public function error_key(): string
	{
		return $this->error_key;
	}
}
