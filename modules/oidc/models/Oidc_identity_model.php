<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The link between an external subject and a local user.
 *
 * `issuer` + `subject` is the identity: a subject is unique per issuer, and
 * the unique key on the pair is what makes the mapping stable when an email
 * changes at the provider.
 */
class Oidc_identity_model extends MY_Model
{
	protected string $table_name = 'oidc_identity';

	/** @return array<string,mixed>|null The link row, or null when this subject was never seen. */
	public function find_by_subject(string $issuer, string $subject): ?array
	{
		$row = $this->get_where(['issuer' => $issuer, 'subject' => $subject]);

		return is_array($row) ? $row : null;
	}

	/** @return array<string,mixed>|null The link row for a user, or null. */
	public function find_by_user(int $user_id): ?array
	{
		$row = $this->get_where(['user_id' => $user_id]);

		return is_array($row) ? $row : null;
	}

	/**
	 * Records the mapping, refreshing the email it was last seen with.
	 *
	 * @throws RuntimeException when the row cannot be written.
	 */
	public function link(string $issuer, string $subject, int $user_id, string $email): void
	{
		$existing = $this->find_by_subject($issuer, $subject);

		if ($existing !== null) {
			$this->update(['user_id' => $user_id, 'email' => $email], (int) $existing['id']);

			return;
		}

		$id = $this->insert([
			'issuer'      => $issuer,
			'subject'     => $subject,
			'user_id'     => $user_id,
			'email'       => $email,
			'create_date' => mgr_get_now_date_time_sql_format(),
		]);

		if ($id === false) {
			throw new RuntimeException("Oidc_identity_model: could not store the link for subject '{$subject}'");
		}
	}
}
