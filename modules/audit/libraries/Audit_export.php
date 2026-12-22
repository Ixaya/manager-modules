<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The same filtered history, as a file the auditor can keep.
 *
 * Both formats carry the rows the query carries — same filters, same columns,
 * same order — so a table exported today and queried tomorrow cannot differ in
 * what it says. JSON keeps the nested before/after documents nested; CSV writes
 * them as their own JSON text, which is what a spreadsheet can carry.
 */
final class Audit_export
{
	public const FORMATS = ['json', 'csv'];

	/** The columns each row exports, in order. */
	public const COLUMNS = ['id', 'occurred_at', 'user_id', 'actor_label', 'ip', 'user_agent', 'auth_method', 'action', 'entity_type', 'entity_id', 'result', 'data_before', 'data_after', 'context', 'prev_hash', 'hash'];

	/** @param array<int, array<string, mixed>> $rows Presented rows, in the order the screen shows them. */
	public function json(array $rows): string
	{
		$document = [
			'exported_at' => mgr_get_now_date_time_sql_format(),
			'total' => count($rows),
			'events' => array_values($rows),
		];

		$encoded = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

		return is_string($encoded) ? $encoded : '{}';
	}

	/** @param array<int, array<string, mixed>> $rows Presented rows, oldest first. */
	public function csv(array $rows): string
	{
		$handle = fopen('php://temp', 'r+');

		if ($handle === false) {
			return '';
		}

		fputcsv($handle, self::COLUMNS, escape: '\\');

		foreach ($rows as $row) {
			fputcsv($handle, array_map(fn (string $column): string => $this->cell($row[$column] ?? null), self::COLUMNS), escape: '\\');
		}

		rewind($handle);
		$csv = stream_get_contents($handle);
		fclose($handle);

		return is_string($csv) ? $csv : '';
	}

	/** The content type a browser is offered. */
	public function content_type(string $format): string
	{
		return $format === 'csv' ? 'text/csv' : 'application/json';
	}

	/** A name that says which filter window it holds. */
	public function filename(string $format): string
	{
		return 'audit-' . date('Ymd-His') . '.' . $format;
	}

	/** One cell as text; nested documents keep their JSON. */
	protected function cell(mixed $value): string
	{
		if ($value === null) {
			return '';
		}

		if (is_array($value)) {
			$encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

			return is_string($encoded) ? $encoded : '';
		}

		return (string) $value;
	}
}
