<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/../helpers/passkeys_helper.php';

/**
 * The registered passkeys: one row per credential, several per user.
 *
 * Writes go through the base model so its handle and last_update stamping
 * apply; the counter update is a compare-and-set on the row the assertion named.
 */
class Passkey_credential extends MY_Model
{
	protected string $table_name = 'passkey_credential';

	/** @return list<array<string,mixed>> */
	public function for_user(int|string $user_id): array
	{
		return $this->get_all(
			'id, name, create_date, last_used_at, transports, cloned_at',
			['user_id' => $user_id],
			null,
			'id ASC'
		) ?? [];
	}

	public function count_for_user(int|string $user_id): int
	{
		return (int) ($this->count_all(['user_id' => $user_id]) ?? 0);
	}

	/** @return array<string,mixed>|null */
	public function find_by_credential(string $credential_id): ?array
	{
		return $this->get_where(['credential_id_hash' => passkeys_credential_hash($credential_id)]);
	}

	/** @return list<string> The credential ids offered to the authenticator, in base64url. */
	public function ids_for_user(int|string $user_id): array
	{
		$rows = $this->get_all('credential_id', ['user_id' => $user_id], null, 'id ASC') ?? [];

		return array_values(array_map(static fn (array $row): string => (string) $row['credential_id'], $rows));
	}

	/** @param array<string,mixed> $data */
	public function remember(array $data): int|string|bool
	{
		$data['create_date'] ??= date('Y-m-d H:i:s');

		return $this->insert($data);
	}

	public function mark_used(int|string $id, int $sign_count): bool
	{
		return $this->update(
			['sign_count' => $sign_count, 'last_used_at' => date('Y-m-d H:i:s')],
			$id
		);
	}

	/**
	 * Flags the credential a counter regression pointed at, so the panel shows
	 * it and an operator can act on it. The login itself is already refused.
	 */
	public function mark_clone(string $credential_id): bool
	{
		$row = $this->get_where(
			['credential_id_hash' => passkeys_credential_hash($credential_id)],
			'cloned_at'
		);

		if ($row === null) {
			return false;
		}

		if ($row['cloned_at'] !== null) {
			return true;
		}

		return $this->update_where(
			['cloned_at' => date('Y-m-d H:i:s')],
			['credential_id_hash' => passkeys_credential_hash($credential_id)]
		);
	}

	public function rename(int|string $id, int|string $user_id, string $name): bool
	{
		// update_where answers true when nothing matched, so the row count decides.
		return $this->update_where(
			['name' => $name],
			['id' => $id, 'user_id' => $user_id]
		) && $this->affected_rows() > 0;
	}

	public function forget(int|string $id, int|string $user_id): bool
	{
		return $this->delete_where(['id' => $id, 'user_id' => $user_id]) && $this->affected_rows() > 0;
	}
}
