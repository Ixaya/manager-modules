<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Audit_access.php';
require_once __DIR__ . '/Audit_chain.php';
require_once __DIR__ . '/Audit_config.php';
require_once __DIR__ . '/Audit_denied_exception.php';
require_once __DIR__ . '/Audit_events.php';
require_once __DIR__ . '/Audit_export.php';

/**
 * The rules behind the audit screen: what a caller may read, how a filter set
 * becomes a page, what an export contains, and what the seal says.
 *
 * Every read and the purge take the actor's id and check it themselves, so a
 * second caller of this library — a CLI tool, a report, a future endpoint —
 * cannot skip the permission by reaching around the controller.
 */
final class Audit_lib
{
	/** The one format both the database and the filters speak. */
	public const DATE_FORMAT = 'Y-m-d H:i:s';

	/** Reasons verify() can report besides a clean run. */
	public const REASON_LINK = 'link';
	public const REASON_HASH = 'hash';
	public const REASON_UNSEALED = 'unsealed';

	/** @var CI_Controller */
	protected $CI;

	protected Audit_access $access;

	public function __construct()
	{
		$this->CI = &get_instance();

		Audit_config::load();
		$this->CI->load->model('audit/audit_event');
		$this->CI->load->library('audit/audit_events');

		$this->access = new Audit_access();
	}

	/** Who is asking and may they; the recorder and the controller share this. */
	public function access(): Audit_access
	{
		return $this->access;
	}

	/**
	 * One page of the history.
	 *
	 * @param array<string, mixed> $query Raw filter and pagination input.
	 * @return ?array{rows: array<int, array<string, mixed>>, total: int, page: int, limit: int, pages: int} Null when a query failed.
	 * @throws Audit_denied_exception When the actor may not read the trail.
	 * @throws InvalidArgumentException On a malformed filter or page.
	 */
	public function search(int $actor_id, array $query): ?array
	{
		$this->require_ability($actor_id, Audit_access::VIEW);

		$filters = $this->filters($query);
		$limit = $this->limit($query);
		$page = $this->page($query);
		$total = $this->CI->audit_event->count_search($filters);

		if ($total === null) {
			return null;
		}

		$rows = $this->CI->audit_event->search($filters, $limit, ($page - 1) * $limit);

		if ($rows === null) {
			return null;
		}

		return [
			'rows' => array_map($this->present(...), $rows),
			'total' => $total,
			'page' => $page,
			'limit' => $limit,
			'pages' => $limit > 0 ? (int) ceil($total / $limit) : 0,
		];
	}

	/**
	 * The same filtered history as a file body, oldest entry first.
	 *
	 * @param array<string, mixed> $query The same input search() takes.
	 * @return ?array{filename: string, content_type: string, body: string, total: int} Null when a query failed.
	 * @throws Audit_denied_exception When the actor may not read the trail.
	 * @throws InvalidArgumentException On a malformed filter or format.
	 */
	public function export(int $actor_id, array $query, string $format): ?array
	{
		$this->require_ability($actor_id, Audit_access::VIEW);

		if (!in_array($format, Audit_export::FORMATS, true)) {
			throw new InvalidArgumentException('audit: format must be one of ' . implode(', ', Audit_export::FORMATS) . '.');
		}

		$max_rows = max(1, (int) Audit_config::get('audit_export_max_rows', 10000));
		$rows = $this->CI->audit_event->export_rows($this->filters($query), $max_rows);

		if ($rows === null) {
			return null;
		}

		$presented = array_map($this->present(...), $rows);
		$exporter = new Audit_export();

		return [
			'filename' => $exporter->filename($format),
			'content_type' => $exporter->content_type($format),
			'body' => $format === 'csv' ? $exporter->csv($presented) : $exporter->json($presented),
			'total' => count($presented),
		];
	}

	/**
	 * Walks the seal, for a caller allowed to read the trail.
	 *
	 * @throws Audit_denied_exception When the actor may not read the trail.
	 */
	public function verify(int $actor_id): ?array
	{
		$this->require_ability($actor_id, Audit_access::VIEW);

		return $this->verify_chain();
	}

	/**
	 * Deletes entries recorded before $before, then records that it did.
	 *
	 * @return ?array{removed: int, before: string} Null when a query failed.
	 * @throws Audit_denied_exception When the actor may not purge.
	 * @throws InvalidArgumentException When the cutoff is not a date.
	 * @throws RuntimeException When this project has not enabled purging.
	 */
	public function purge(int $actor_id, string $before): ?array
	{
		$this->require_ability($actor_id, Audit_access::PURGE);

		return $this->purge_older_than($before);
	}

	/**
	 * Walks the seal. No permission check of its own: verify() and the CLI tool
	 * are its callers.
	 *
	 * @return ?array{ok: bool, sealed: bool, checked: int, first_id: ?int, last_id: ?int, broken_at: ?int, reason: ?string, anchor_prev_hash: ?string} Null when a query failed.
	 */
	public function verify_chain(): ?array
	{
		$sealed = Audit_config::get('audit_chain', true) === true;
		$chunk = max(1, (int) Audit_config::get('audit_verify_chunk', 500));
		$chain = new Audit_chain();

		$checked = 0;
		$after_id = 0;
		$previous_hash = null;
		$first_id = null;
		$last_id = null;
		$anchor_prev_hash = null;
		$broken_at = null;
		$reason = null;

		while (true) {
			$rows = $this->CI->audit_event->chunk_after($after_id, $chunk);

			if ($rows === null) {
				return null;
			}

			if ($rows === []) {
				break;
			}

			foreach ($rows as $row) {
				$id = (int) $row['id'];

				if ($sealed && $row['hash'] === null) {
					$broken_at = $id;
					$reason = self::REASON_UNSEALED;
					break 2;
				}

				// The first row checked is the anchor: its own prev_hash may name
				// a purged entry, and nothing on disk can prove otherwise.
				if ($first_id === null) {
					$first_id = $id;
					$anchor_prev_hash = $row['prev_hash'] === null ? null : (string) $row['prev_hash'];
				} elseif ($sealed && $row['prev_hash'] !== $previous_hash) {
					$broken_at = $id;
					$reason = self::REASON_LINK;
					break 2;
				}

				if ($sealed && !hash_equals((string) $row['hash'], $chain->seal($row))) {
					$broken_at = $id;
					$reason = self::REASON_HASH;
					break 2;
				}

				$previous_hash = $row['hash'] === null ? null : (string) $row['hash'];
				$last_id = $id;
				$after_id = $id;
				$checked++;
			}
		}

		return [
			'ok' => $broken_at === null,
			'sealed' => $sealed,
			'checked' => $checked,
			'first_id' => $first_id,
			'last_id' => $last_id,
			'broken_at' => $broken_at,
			'reason' => $reason,
			'anchor_prev_hash' => $anchor_prev_hash,
		];
	}

	/**
	 * Deletes entries recorded before $before, then records that it did. No
	 * permission check: purge() and the CLI tool are its callers.
	 *
	 * @return ?array{removed: int, before: string} Null when a query failed.
	 * @throws InvalidArgumentException When the cutoff is not a date.
	 * @throws RuntimeException When this project has not enabled purging.
	 */
	public function purge_older_than(string $before): ?array
	{
		if (Audit_config::get('audit_purge_enabled', false) !== true) {
			throw new RuntimeException('audit: purging is not enabled — set audit_purge_enabled in the audit config first.');
		}

		$cutoff = $this->normalise_date($before, allow_end_of_day: true);
		$chunk = max(1, (int) Audit_config::get('audit_purge_chunk', 1000));
		$removed = 0;

		while (true) {
			$deleted = $this->CI->audit_event->purge_before($cutoff, $chunk);

			if ($deleted === null) {
				return null;
			}

			if ($deleted === 0) {
				break;
			}

			$removed += $deleted;
		}

		$this->CI->audit_events->record([
			'action' => 'audit.purged',
			'entity_type' => 'audit_event',
			'result' => 'success',
			'context' => ['before' => $cutoff, 'removed' => $removed],
		]);

		return ['removed' => $removed, 'before' => $cutoff];
	}

	/**
	 * The filter set, validated. Only the keys named here are read, so a query
	 * parameter a caller invents cannot reach the SQL.
	 *
	 * @param array<string, mixed> $query
	 * @return array<string, mixed>
	 * @throws InvalidArgumentException On a filter that is not what it claims.
	 */
	public function filters(array $query): array
	{
		$filters = [];

		if ($this->filled($query, 'user_id')) {
			if (!is_numeric($query['user_id']) || (int) $query['user_id'] < 1) {
				throw new InvalidArgumentException('audit: user_id must be a positive integer.');
			}

			$filters['user_id'] = (int) $query['user_id'];
		}

		foreach (['action' => 100, 'entity_type' => 100, 'entity_id' => 191] as $key => $length_limit) {
			if (!$this->filled($query, $key)) {
				continue;
			}

			if (!is_string($query[$key]) || strlen($query[$key]) > $length_limit) {
				throw new InvalidArgumentException("audit: {$key} must be a string of at most {$length_limit} characters.");
			}

			$filters[$key] = $query[$key];
		}

		if ($this->filled($query, 'result')) {
			if (!is_string($query['result']) || !in_array($query['result'], Audit_recorder::RESULTS, true)) {
				throw new InvalidArgumentException('audit: result must be one of ' . implode(', ', Audit_recorder::RESULTS) . '.');
			}

			$filters['result'] = $query['result'];
		}

		if ($this->filled($query, 'from')) {
			$filters['from'] = $this->normalise_date($query['from'], allow_end_of_day: false);
		}

		if ($this->filled($query, 'to')) {
			$filters['to'] = $this->normalise_date($query['to'], allow_end_of_day: true);
		}

		return $filters;
	}

	/** A row as the API returns it: JSON documents decoded, ids as integers. */
	public function present(array $row): array
	{
		foreach (['data_before', 'data_after', 'context'] as $column) {
			$row[$column] = $this->decode($row[$column] ?? null);
		}

		$row['id'] = (int) $row['id'];
		$row['user_id'] = $row['user_id'] === null ? null : (int) $row['user_id'];

		return $row;
	}

	/** @throws Audit_denied_exception */
	protected function require_ability(int $actor_id, string $ability): void
	{
		if (!$this->access->can($actor_id, $ability)) {
			throw new Audit_denied_exception("audit: user {$actor_id} does not hold '{$ability}'.");
		}
	}

	/** Whether the key is present and not an empty string. */
	protected function filled(array $query, string $key): bool
	{
		return isset($query[$key]) && $query[$key] !== '';
	}

	/** @throws InvalidArgumentException */
	protected function limit(array $query): int
	{
		$max = max(1, (int) Audit_config::get('audit_max_limit', 200));
		$default = (int) Audit_config::get('audit_default_limit', 50);

		if (!$this->filled($query, 'limit')) {
			return max(1, min($max, $default));
		}

		if (!is_numeric($query['limit']) || (int) $query['limit'] < 1) {
			throw new InvalidArgumentException('audit: limit must be a positive integer.');
		}

		return max(1, min($max, (int) $query['limit']));
	}

	/** @throws InvalidArgumentException */
	protected function page(array $query): int
	{
		if (!$this->filled($query, 'page')) {
			return 1;
		}

		if (!is_numeric($query['page']) || (int) $query['page'] < 1) {
			throw new InvalidArgumentException('audit: page must be a positive integer.');
		}

		return (int) $query['page'];
	}

	/**
	 * A date or a date-time as the one format the column holds.
	 *
	 * @param mixed $value  A 'Y-m-d' or 'Y-m-d H:i:s' string.
	 * @param bool  $allow_end_of_day A bare date means the start of the day, or its last second as an upper bound.
	 * @throws InvalidArgumentException
	 */
	protected function normalise_date(mixed $value, bool $allow_end_of_day): string
	{
		if (!is_string($value)) {
			throw new InvalidArgumentException('audit: a date filter must be a string.');
		}

		$value = trim($value);
		$date = DateTimeImmutable::createFromFormat('!' . self::DATE_FORMAT, $value);

		if ($date instanceof DateTimeImmutable) {
			return $date->format(self::DATE_FORMAT);
		}

		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

		if (!$date instanceof DateTimeImmutable) {
			throw new InvalidArgumentException('audit: a date filter must be Y-m-d or Y-m-d H:i:s.');
		}

		return $allow_end_of_day ? $date->format('Y-m-d') . ' 23:59:59' : $date->format('Y-m-d') . ' 00:00:00';
	}

	/** The stored JSON back as a document; anything unreadable stays as it was stored. */
	protected function decode(mixed $value): mixed
	{
		if (!is_string($value) || $value === '') {
			return null;
		}

		$decoded = json_decode($value, true);

		return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
	}
}
