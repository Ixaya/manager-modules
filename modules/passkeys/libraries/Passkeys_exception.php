<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * A passkey rejection carrying a stable reason.
 *
 * The reason is what the controller translates and what the log keeps; the
 * detail carries the verifier's own diagnosis, which never reaches the browser.
 */
class Passkeys_exception extends RuntimeException
{
	public function __construct(protected readonly string $reason, string $detail = '')
	{
		parent::__construct($detail === '' ? $reason : $reason . ': ' . $detail);
	}

	/** The stable code, a key suffix for `passkeys_error_<reason>`. */
	public function reason(): string
	{
		return $this->reason;
	}

	/** Maps a verifier exception onto the reason a user reads. */
	public static function from_verifier(Throwable $exception): self
	{
		$message = $exception->getMessage();

		$reason = match (true) {
			str_contains($message, 'origin')      => 'origin_mismatch',
			str_contains($message, 'rpId')        => 'relying_party_mismatch',
			str_contains($message, 'counter')     => 'cloned_credential',
			str_contains($message, 'challenge')   => 'challenge_invalid',
			str_contains($message, 'User authentication required') => 'user_verification_required',
			str_contains($message, 'user handle') => 'credential_of_another_user',
			str_contains($message, 'algorithm')   => 'algorithm_unsupported',
			str_contains($message, 'attestation') => 'attestation_invalid',
			default                               => 'credential_invalid',
		};

		return new self($reason, $message);
	}
}
