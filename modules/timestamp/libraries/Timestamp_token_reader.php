<?php

defined('BASEPATH') or exit('No direct script access allowed');

use OpenClockIn\Timestamp\DerWriter;
use OpenClockIn\Timestamp\TimeStampResponse;
use OpenClockIn\Timestamp\TimestampException;
use OpenClockIn\Timestamp\TstInfo;

/**
 * Reads the TSTInfo out of a stored token.
 *
 * `ixaya/rfc3161` parses whole TimeStampResp messages, not bare tokens, so the
 * token is handed back to it inside the smallest granted envelope. The token's
 * own bytes are copied into it, never decoded and re-encoded: what was stored
 * is what gets parsed.
 */
final class Timestamp_token_reader
{
	/**
	 * @throws TimestampException When the token is not a CMS SignedData carrying a TSTInfo.
	 */
	public function tst_info(string $token): TstInfo
	{
		// PKIStatusInfo with status 0 (granted) and the token verbatim.
		$envelope = DerWriter::sequence(DerWriter::sequence(DerWriter::integer(0)) . $token);
		$info = TimeStampResponse::fromDer($envelope)->token();

		if ($info === null) {
			throw new TimestampException('the token carries no TSTInfo');
		}

		return $info;
	}
}
