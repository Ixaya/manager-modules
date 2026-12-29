<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Read-only view of the rows other Atenda modules own, for the two jobs this
 * module runs on its own (reminders and agenda-change fan-out).
 *
 * Nothing here writes outside `atenda_*_email*`/`atenda_notification*`: the
 * columns are named explicitly so a schema change elsewhere fails loudly here
 * instead of silently mailing the wrong field.
 */
class Email_source extends MY_Model
{
	public function __construct()
	{
		$this->table_name = 'atenda_event';

		parent::__construct();
	}

	/** The person's address, or null when there is no such person. */
	public function person_email(int $person_id): ?string
	{
		$rows = $this->db->select('email')->from('atenda_person')->where('id', $person_id)->limit(1)->get()->result_array();

		return is_array($rows) && $rows !== [] ? (string) $rows[0]['email'] : null;
	}

	/**
	 * Confirmed people of events that start within the next $hours hours and
	 * have not been mailed a reminder yet — the caller asks the queue, which
	 * knows about idempotency.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	public function registrations_due_for_reminder(int $hours, string $now): ?array
	{
		$rows = $this->db
			->select('e.account_id, a.name AS account_name, e.id AS event_id, e.title AS event_title, e.starts_at, e.venue_name, e.timezone')
			->select('p.id AS person_id, p.email, p.first_name, p.last_name')
			->from('atenda_event e')
			->join('atenda_account a', 'a.id = e.account_id', 'inner')
			->join('atenda_registration r', 'r.event_id = e.id', 'inner')
			->join('atenda_person p', 'p.id = r.person_id', 'inner')
			->where('e.starts_at >', $now)
			->where('e.starts_at <=', date('Y-m-d H:i:s', strtotime($now . ' +' . $hours . ' hours')))
			->where('e.status', 'published')
			->where_in('r.status', ['pending', 'confirmed'])
			->order_by('e.starts_at', 'ASC')
			->get()
			->result_array();

		return is_array($rows) ? $rows : null;
	}

	/**
	 * Everyone registered to one event: the audience of an agenda change.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	public function registrations_for_event(int $event_id): ?array
	{
		$rows = $this->db
			->select('e.account_id, e.id AS event_id, e.title AS event_title, e.starts_at, e.venue_name')
			->select('p.id AS person_id, p.email, p.first_name, p.last_name')
			->from('atenda_event e')
			->join('atenda_registration r', 'r.event_id = e.id', 'inner')
			->join('atenda_person p', 'p.id = r.person_id', 'inner')
			->where('e.id', $event_id)
			->where_in('r.status', ['pending', 'confirmed'])
			->get()
			->result_array();

		return is_array($rows) ? $rows : null;
	}

	/**
	 * The issued ticket of one registration, when there is one.
	 *
	 * @return array{code: string, status: string}|null
	 */
	public function ticket_for_registration(int $registration_id): ?array
	{
		$rows = $this->db
			->select('code, status')
			->from('atenda_ticket')
			->where('registration_id', $registration_id)
			->limit(1)
			->get()
			->result_array();

		return is_array($rows) && $rows !== [] ? $rows[0] : null;
	}

	/**
	 * Issued tickets with the facts their email needs: the audience of the ticket
	 * delivery, which the queue's idempotency key makes safe to call repeatedly.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	public function issued_tickets(int $limit): ?array
	{
		$rows = $this->db
			->select('t.account_id, t.event_id, t.code, e.title AS event_title, e.starts_at, e.venue_name, e.timezone')
			->select('a.name AS account_name')
			->select('p.id AS person_id, p.email, p.first_name, p.last_name')
			->from('atenda_ticket t')
			->join('atenda_event e', 'e.id = t.event_id', 'inner')
			->join('atenda_account a', 'a.id = t.account_id', 'inner')
			->join('atenda_registration r', 'r.id = t.registration_id', 'inner')
			->join('atenda_person p', 'p.id = r.person_id', 'inner')
			->where('t.status', 'issued')
			->where_in('r.status', ['pending', 'confirmed', 'checked_in'])
			->order_by('t.id', 'ASC')
			->limit($limit)
			->get()
			->result_array();

		return is_array($rows) ? $rows : null;
	}
}
