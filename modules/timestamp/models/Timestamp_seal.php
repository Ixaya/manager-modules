<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The seals: append only, with the token stored as it came from the TSA.
 *
 * The write paths that would change or remove a stored seal throw, so a caller
 * that reaches for this model the way it reaches for any other one is told no
 * instead of quietly rewriting evidence. A raw statement through the connection
 * is outside this model's reach: that is what verifying the token is for.
 */
final class Timestamp_seal extends MY_Model
{
	/** Every column a reader may see, in the order a screen shows them. */
	public const FIELDS = 'id, digest, digest_algorithm, token, token_sha256, tsa_url, policy, created_at, actor_id';

	public const WRITE_REFUSED = 'Timestamp_seal: the seals are append-only — a stored seal cannot be modified or deleted.';

	public function __construct()
	{
		// No last_update column: the base model would stamp one that does not exist.
		$this->use_last_update = false;

		parent::__construct();
	}

	/** @throws RuntimeException Always: a seal is never updated. */
	public function update(array $data, int|string|array $id): bool
	{
		throw new RuntimeException(self::WRITE_REFUSED);
	}

	/** @throws RuntimeException Always: a seal is never updated. */
	public function update_where(array $data, array $where): bool
	{
		throw new RuntimeException(self::WRITE_REFUSED);
	}

	/** @throws RuntimeException Always: a seal is never deleted. */
	public function delete(int|string $id): bool
	{
		throw new RuntimeException(self::WRITE_REFUSED);
	}

	/** @throws RuntimeException Always: a seal is never deleted. */
	public function delete_where(array $where): bool
	{
		throw new RuntimeException(self::WRITE_REFUSED);
	}

	/** One seal with its token, or null when the id is not one of ours. */
	public function find(int $id): ?array
	{
		$row = $this->get($id, self::FIELDS);

		return is_array($row) ? $row : null;
	}

	/**
	 * One page of seals, newest first, token included so the page can be verified.
	 *
	 * @return ?array Rows, or null when the query failed.
	 */
	public function search(int $limit, int $offset): ?array
	{
		return $this->get_all(
			fields: self::FIELDS,
			limit: [$limit, $offset],
			order_by: 'created_at DESC, id DESC',
		);
	}

	/** How many seals are stored. @return ?int Null when the query failed. */
	public function count_seals(): ?int
	{
		return $this->count_all();
	}

	/**
	 * Stores one seal and answers its id, or false when the row was not written.
	 *
	 * The same INSERT asks for the id back instead of trusting `pg_last_oid`,
	 * which is deprecated and returns nothing on a table without OIDs.
	 *
	 * @param array{digest: string, digest_algorithm: string, token: string, token_sha256: string, tsa_url: string, policy: ?string, created_at: string, actor_id: ?int} $seal
	 */
	public function append(array $seal): int|false
	{
		[$token_expression, $token_argument] = $this->binary_binding($seal['token']);

		$arguments = [
			$seal['digest'],
			$seal['digest_algorithm'],
			$token_argument,
			$seal['token_sha256'],
			$seal['tsa_url'],
			$seal['policy'],
			$seal['created_at'],
			$seal['actor_id'],
		];

		$sql = 'INSERT INTO ' . $this->table_name
			. ' (digest, digest_algorithm, token, token_sha256, tsa_url, policy, created_at, actor_id) VALUES (?, ?, '
			. $token_expression . ', ?, ?, ?, ?, ?)'
			. ($this->my_db_driver === MgrDriver::Postgres ? ' RETURNING id' : '');

		$written = $this->query($sql, $arguments);

		if ($written === false) {
			log_message('error', 'timestamp: a seal could not be written — the insert failed.');

			return false;
		}

		$id = $this->my_db_driver === MgrDriver::Postgres
			? (is_array($written) ? ($written[0]['id'] ?? false) : false)
			: $this->insert_id();

		return is_numeric($id) && (int) $id > 0 ? (int) $id : false;
	}

	/**
	 * The expression and the value an INSERT or UPDATE binds for the binary column.
	 *
	 * PostgreSQL rejects raw bytes in a text query and takes a binary column as
	 * hex, so the bytes reach `decode()` already spelled out and nothing ever
	 * escapes them; the other engines bind the bytes as they are.
	 *
	 * @return array{0: string, 1: string}
	 */
	public function binary_binding(string $token): array
	{
		return $this->my_db_driver === MgrDriver::Postgres
			? ["decode(?, 'hex')", bin2hex($token)]
			: ['?', $token];
	}

	/**
	 * The token's bytes, as they were received.
	 *
	 * PostgreSQL's text output for BYTEA is `\x` followed by hex, while PDO hands
	 * back the raw bytes; both are answered as bytes, so no caller has to know
	 * which driver answered it.
	 *
	 * @param array<string, mixed> $row A row from find() or search().
	 */
	public function token_bytes(array $row): string
	{
		$stored = $row['token'] ?? '';

		if (!is_string($stored)) {
			return '';
		}

		if ($this->my_db_driver !== MgrDriver::Postgres) {
			return $stored;
		}

		if (preg_match('/^\\\\x([0-9a-fA-F]*)$/', $stored, $matches) !== 1 || strlen($matches[1]) % 2 !== 0) {
			return $stored;
		}

		$bytes = hex2bin($matches[1]);

		return $bytes === false ? $stored : $bytes;
	}
}
