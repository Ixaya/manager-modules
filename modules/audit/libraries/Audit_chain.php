<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The seal on one entry: the hash of the entry before it plus that entry's own
 * columns, hashed in a fixed order.
 *
 * The payload is the stored text of each column, never a re-encoded copy, so
 * the value written is the value verified — an engine that reformats what it
 * stored would otherwise break every chain it holds.
 */
final class Audit_chain
{
	/** Columns the seal covers, in the order they are serialised. */
	public const SEALED_FIELDS = [
		'prev_hash',
		'occurred_at',
		'user_id',
		'actor_label',
		'ip',
		'user_agent',
		'auth_method',
		'action',
		'entity_type',
		'entity_id',
		'result',
		'data_before',
		'data_after',
		'context',
	];

	/** Algorithm written into the column names; SHA-256 is 64 hex characters. */
	public const ALGORITHM = 'sha256';

	/** The deterministic byte string one entry seals. */
	public function payload(array $row): string
	{
		$parts = [];

		foreach (self::SEALED_FIELDS as $field) {
			$value = array_key_exists($field, $row) ? $row[$field] : null;

			// Length-prefixed so a value containing the separator cannot
			// imitate the next field, and null stays distinct from ''.
			$parts[] = $value === null
				? $field . '=null'
				: $field . '=' . strlen((string) $value) . ':' . (string) $value;
		}

		return implode("\n", $parts);
	}

	/** The seal for a row whose prev_hash is already in place. */
	public function seal(array $row): string
	{
		return hash(self::ALGORITHM, $this->payload($row));
	}
}
