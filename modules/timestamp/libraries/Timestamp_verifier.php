<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Timestamp_token_reader.php';
require_once __DIR__ . '/Timestamp_verify_result.php';

use OpenClockIn\Timestamp\TimestampException;

/**
 * Whether a token belongs to a digest, and what the token says.
 *
 * The token's own `messageImprint` is compared with the digest this module
 * keeps, which is what makes a seal re-read from the database mean something:
 * a byte changed inside the stamped data or inside the TSTInfo breaks the
 * comparison. The signature the TSA put over the token needs the TSA's
 * certificates to check, which is not this module's business.
 */
final class Timestamp_verifier
{
	public function __construct(
		protected readonly Timestamp_token_reader $reader = new Timestamp_token_reader(),
	) {
	}

	/** @param string $digest_hex The digest the seal was stored with, hexadecimal. */
	public function verify(string $token, string $digest_hex, string $algorithm_name): Timestamp_verify_result
	{
		try {
			$info = $this->reader->tst_info($token);
		} catch (TimestampException $exception) {
			return Timestamp_verify_result::failed(Timestamp_verify_result::MALFORMED, $exception->getMessage());
		}

		$imprint = $info->messageImprint();
		$algorithm = $imprint->algorithm();
		$expected = strtolower($algorithm_name);

		if ($algorithm === null || $algorithm->value !== $expected) {
			return Timestamp_verify_result::failed(
				Timestamp_verify_result::IMPRINT_MISMATCH,
				"the token was stamped over '{$algorithm?->value}' and the seal says '{$expected}'",
			);
		}

		$carried = strtolower($imprint->hashedMessageHex());

		if (!hash_equals($carried, strtolower($digest_hex))) {
			return Timestamp_verify_result::failed(
				Timestamp_verify_result::IMPRINT_MISMATCH,
				"the token carries '{$carried}' and the seal says '" . strtolower($digest_hex) . "'",
			);
		}

		return Timestamp_verify_result::ok(
			serial: $info->serialNumber(),
			gen_time: $info->genTime()->format('Y-m-d H:i:s P'),
			policy: $info->policy(),
			digest_algorithm: $algorithm->value,
		);
	}
}
