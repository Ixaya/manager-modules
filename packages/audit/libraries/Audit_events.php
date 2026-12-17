<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Audit_recorder.php';

/**
 * The event contract: one call, no knowledge of how the trail is stored.
 *
 *	Audit_events::record([
 *		'action'      => 'invoice.created',
 *		'entity_type' => 'invoice',
 *		'entity_id'   => $id,
 *		'after'       => $row,
 *	]);
 *
 * The keys, the allowed results and the methods are the constants below; the
 * recorder behind this facade can be replaced without touching a caller.
 */
final class Audit_events
{
	/** Keys an event may carry. */
	public const KEYS = Audit_recorder::EVENT_KEYS;

	/** Allowed `result` values. */
	public const RESULTS = Audit_recorder::RESULTS;

	/** Allowed `auth_method` values. */
	public const AUTH_METHODS = Audit_recorder::AUTH_METHODS;

	/**
	 * Records one event with the request's own context.
	 *
	 * @param array<string, mixed> $event One or more KEYS.
	 * @return int|string|null The new row's id, or null when it was not recorded.
	 * @throws InvalidArgumentException|\RuntimeException Only when audit_strict is on.
	 */
	public static function record(array $event): int|string|null
	{
		return self::recorder()->record($event);
	}

	/** The recorder for this request, for a caller recording several events. */
	public static function recorder(): Audit_recorder
	{
		$ci = &get_instance();
		$ci->load->library('audit/audit_recorder');

		/** @var Audit_recorder */
		return $ci->audit_recorder;
	}
}
