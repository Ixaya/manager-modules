<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * What a verification found, as data.
 *
 * Kept free of CI so a CLI tool, an endpoint and a screen show the same verdict
 * and only the wording differs. `reason` is one of the constants below, which is
 * what the message table is keyed on.
 */
final class Timestamp_verify_result
{
	/** The token carries the imprint of the digest it was stored with. */
	public const OK = 'ok';

	/** The bytes are not a CMS SignedData carrying a TSTInfo. */
	public const MALFORMED = 'malformed';

	/** The token parsed, but its imprint is not the digest we hold. */
	public const IMPRINT_MISMATCH = 'imprint_mismatch';

	public function __construct(
		public readonly bool $verified,
		public readonly string $reason,
		public readonly string $detail = '',
		public readonly ?string $serial = null,
		public readonly ?string $gen_time = null,
		public readonly ?string $policy = null,
		public readonly ?string $digest_algorithm = null,
	) {
	}

	public static function ok(
		string $serial,
		string $gen_time,
		string $policy,
		string $digest_algorithm,
	): self {
		return new self(
			verified: true,
			reason: self::OK,
			serial: $serial,
			gen_time: $gen_time,
			policy: $policy,
			digest_algorithm: $digest_algorithm,
		);
	}

	public static function failed(string $reason, string $detail): self
	{
		return new self(verified: false, reason: $reason, detail: $detail);
	}

	/**
	 * @return array{verified: bool, reason: string, serial: ?string, gen_time: ?string, policy: ?string, digest_algorithm: ?string}
	 */
	public function to_array(): array
	{
		return [
			'verified' => $this->verified,
			'reason' => $this->reason,
			'serial' => $this->serial,
			'gen_time' => $this->gen_time,
			'policy' => $this->policy,
			'digest_algorithm' => $this->digest_algorithm,
		];
	}
}
