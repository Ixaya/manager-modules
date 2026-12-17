<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/../helpers/passkeys_helper.php';

/**
 * Challenges, and the passkey half of a second factor.
 *
 * Both are claimed with a compare-and-set on consumed_at, so two requests
 * racing on the same value cannot both win, and both carry an expiry the claim
 * itself checks.
 */
class Passkey_challenge extends MY_Model
{
	protected string $table_name = 'passkey_challenge';

	public function __construct()
	{
		// These tables carry create_date only; the base model would stamp a
		// last_update column that does not exist.
		$this->use_last_update = false;

		parent::__construct();
	}

	/**
	 * Stores one issuance and returns its id.
	 *
	 * @param string              $challenge Raw challenge bytes the browser will sign over.
	 * @param array<string,mixed> $options   The serialized options document, so
	 *                                       verification compares against what was issued.
	 */
	public function remember(string $purpose, ?int $user_id, string $challenge, array $options, int $ttl): int|string
	{
		return $this->insert([
			'challenge_hash' => hash('sha256', $challenge),
			'purpose'        => $purpose,
			'user_id'        => $user_id,
			'options'        => (string) json_encode($options),
			'expires_at'     => date('Y-m-d H:i:s', time() + $ttl),
			'create_date'    => date('Y-m-d H:i:s'),
		]);
	}

	/**
	 * Claims an issuance exactly once, inside its window.
	 *
	 * @return array<string,mixed> The stored row, options included
	 * @throws RuntimeException When the value was already used, expired or belongs elsewhere.
	 */
	public function claim(int|string $id, string $purpose, ?int $user_id): array
	{
		$where = [
			'id'           => $id,
			'purpose'      => $purpose,
			'consumed_at'  => null,
			'expires_at >' => date('Y-m-d H:i:s'),
		];

		if ($user_id !== null) {
			$where['user_id'] = $user_id;
		}

		$claimed = $this->update_where(['consumed_at' => date('Y-m-d H:i:s')], $where)
			&& $this->affected_rows() === 1;

		if (!$claimed) {
			throw new RuntimeException('challenge_not_available');
		}

		$row = $this->get($id);

		if ($row === null) {
			throw new RuntimeException('challenge_not_available');
		}

		return $row;
	}

	/** Drops expired rows; called on every issuance so the table stays small. */
	public function prune(): void
	{
		$this->delete_where(['expires_at <' => date('Y-m-d H:i:s')]);
	}

	/**
	 * The second-factor ticket: what a verified passkey leaves behind so the
	 * password can complete the same sign-in a moment later.
	 */
	public function issue_ticket(int|string $user_id, int $ttl): string
	{
		$token = bin2hex(random_bytes(32));

		$this->insert([
			'challenge_hash' => hash('sha256', 'ticket' . $token),
			'purpose'        => 'second_factor',
			'user_id'        => $user_id,
			'options'        => '{}',
			'expires_at'     => date('Y-m-d H:i:s', time() + $ttl),
			'create_date'    => date('Y-m-d H:i:s'),
		]);

		$this->prune();

		return $token;
	}

	/**
	 * Consumes a ticket and returns the user it belongs to.
	 *
	 * @throws RuntimeException When the ticket is unknown, used or expired.
	 */
	public function claim_ticket(string $token): int
	{
		$hash  = hash('sha256', 'ticket' . $token);
		$where = [
			'challenge_hash' => $hash,
			'purpose'        => 'second_factor',
			'consumed_at'    => null,
			'expires_at >'   => date('Y-m-d H:i:s'),
		];

		$claimed = $this->update_where(['consumed_at' => date('Y-m-d H:i:s')], $where)
			&& $this->affected_rows() === 1;

		if (!$claimed) {
			throw new RuntimeException('ticket_not_available');
		}

		$row = $this->get_where(['challenge_hash' => $hash]);

		return (int) ($row['user_id'] ?? 0);
	}
}
