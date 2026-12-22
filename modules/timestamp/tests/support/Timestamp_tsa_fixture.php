<?php

use OpenClockIn\Timestamp\DerWriter;
use OpenClockIn\Timestamp\TimeStampResponse;

/**
 * The TSA the suite talks to: a real RFC 3161 reply made by `openssl ts`, and
 * two ways of not answering at all.
 *
 * The stored reply is what a throwaway TSA signed over `CONTENT`, so a digest
 * built from that same content verifies against it. Nothing here needs a
 * network or a certificate: the vector is the witness.
 */
final class Timestamp_tsa_fixture
{
	/** The content the stored reply was signed over. */
	public const CONTENT = 'Ixaya timestamp module test vector';

	/** The last query the fake TSA was handed, as DER. */
	public static ?string $last_query = null;

	public static function directory(): string
	{
		return __DIR__ . '/../fixtures';
	}

	/** The digest of CONTENT in the configured algorithm's terms. */
	public static function digest(): string
	{
		return hash('sha256', self::CONTENT);
	}

	/** The token the stored reply carries, exactly as the TSA wrote it. */
	public static function token(): string
	{
		$reply = (string) file_get_contents(self::directory() . '/response.tsr');

		return (string) TimeStampResponse::fromDer($reply)->tokenDer();
	}

	/** @return callable(string, string, list<string>, int): string */
	public static function granting(): callable
	{
		$reply = (string) file_get_contents(self::directory() . '/response.tsr');

		return static function (string $url, string $query, array $headers, int $timeout) use ($reply): string {
			self::$last_query = $query;

			return $reply;
		};
	}

	/** A PKIStatusInfo saying "rejection" (status 2), with no token. */
	/** @return callable(string, string, list<string>, int): string */
	public static function refusing(): callable
	{
		$reply = DerWriter::sequence(DerWriter::sequence(DerWriter::integer(2)));

		return static function (string $url, string $query, array $headers, int $timeout) use ($reply): string {
			return $reply;
		};
	}

	/** @return callable(string, string, list<string>, int): string */
	public static function unreachable(): callable
	{
		return static function (string $url, string $query, array $headers, int $timeout): string {
			throw new Timestamp_tsa_exception('timestamp: the TSA at 127.0.0.1/tsa did not answer — Connection refused');
		};
	}
}
