<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The four emails of v1, as subject, HTML and plain text.
 *
 * Deliberately plain: one heading, the facts the attendee needs, the ticket
 * code, and a footer that says why this email arrived. No images beyond the
 * ticket's QR, which is what the door scans.
 */
class Email_composer
{
	public const KINDS = [
		'registration_confirmation',
		'ticket_delivery',
		'agenda_change',
		'event_reminder',
	];

	/** Emails an attendee cannot opt out of: they carry the boleto itself. */
	public const ESSENTIAL = [
		'ticket_delivery',
		'registration_confirmation',
	];

	private const SUBJECTS = [
		'registration_confirmation' => 'Tu registro quedó confirmado',
		'ticket_delivery'           => 'Tu boleto',
		'agenda_change'             => 'Cambio en la agenda',
		'event_reminder'            => 'Tu evento está por comenzar',
	];

	/**
	 * The message for one kind, ready to queue.
	 *
	 * @param array<string, mixed> $payload event_title, event_starts_at, event_venue,
	 *                                      ticket_code, ticket_url, session_title,
	 *                                      previous_starts_at, brand_name, unsubscribe_url
	 * @return array{subject: string, html: string, text: string, qr_payload: ?string}
	 * @throws InvalidArgumentException on an unknown kind
	 */
	public function compose(string $kind, array $payload): array
	{
		if (!in_array($kind, self::KINDS, true)) {
			throw new InvalidArgumentException("Email_composer: unknown kind '{$kind}'.");
		}

		$facts = $this->facts($payload);
		$subject = self::SUBJECTS[$kind];
		$lead = match ($kind) {
			'registration_confirmation' => 'Tu lugar está reservado.',
			'ticket_delivery'           => 'Este es tu boleto. Preséntalo en la entrada.',
			'agenda_change'             => 'El horario de una sesión de tu agenda cambió.',
			'event_reminder'            => 'Falta poco para tu evento.',
		};

		$qr_payload = null;
		if ($kind === 'ticket_delivery') {
			$qr_payload = (string) ($payload['ticket_url'] ?? $payload['ticket_code'] ?? '');
			if ($qr_payload === '') {
				throw new InvalidArgumentException('Email_composer: ticket_delivery needs a ticket_code or ticket_url.');
			}
		}

		return [
			'subject'    => $subject,
			'html'       => $this->html($kind, $lead, $facts, $payload, $qr_payload),
			'text'       => $this->text($kind, $lead, $facts, $payload),
			'qr_payload' => $qr_payload,
		];
	}

	/**
	 * The lines that differ per kind, in the order they are shown.
	 *
	 * @param array<string, mixed> $payload
	 * @return list<array{0: string, 1: string}>
	 */
	private function facts(array $payload): array
	{
		$facts = [];
		$add = static function (string $label, ?string $value) use (&$facts): void {
			if ($value !== null && trim($value) !== '') {
				$facts[] = [$label, trim($value)];
			}
		};

		$add('Evento', isset($payload['event_title']) ? (string) $payload['event_title'] : null);
		$add('Cuándo', $this->moment($payload['event_starts_at'] ?? null));
		$add('Dónde', isset($payload['event_venue']) ? (string) $payload['event_venue'] : null);
		$add('Sesión', isset($payload['session_title']) ? (string) $payload['session_title'] : null);
		$add('Horario anterior', $this->moment($payload['previous_starts_at'] ?? null));
		$add('Código de boleto', isset($payload['ticket_code']) ? (string) $payload['ticket_code'] : null);

		return $facts;
	}

	/**
	 * A stored timestamp as a person reads it: "29/12/2026 14:44 (America/Mexico_City)".
	 * Anything unparseable is shown as it came, never dropped.
	 */
	private function moment(mixed $value): ?string
	{
		if ($value === null || trim((string) $value) === '') {
			return null;
		}

		try {
			$moment = new DateTimeImmutable((string) $value);
		} catch (Exception) {
			return (string) $value;
		}

		return $moment->format('d/m/Y H:i') . ' (' . $moment->getTimezone()->getName() . ')';
	}

	/**
	 * @param list<array{0: string, 1: string}> $facts
	 * @param array<string, mixed>              $payload
	 */
	private function html(string $kind, string $lead, array $facts, array $payload, ?string $qr_payload): string
	{
		$escape = static fn (?string $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

		$rows = '';
		foreach ($facts as [$label, $value]) {
			$rows .= '<tr><td style="padding:4px 12px 4px 0;color:#555;">' . $escape($label) . '</td>'
				. '<td style="padding:4px 0;"><strong>' . $escape($value) . '</strong></td></tr>';
		}

		$qr = '';
		if ($qr_payload !== null) {
			$qr = '<p style="margin:24px 0 4px;"><img src="cid:ticket-qr.png" alt="Código QR del boleto" width="180" height="180"></p>'
				. '<p style="margin:0;color:#555;font-size:13px;">Muestra este código en la entrada.</p>';
		}

		$link = '';
		if (!empty($payload['ticket_url'])) {
			$link = '<p><a href="' . $escape((string) $payload['ticket_url']) . '">Ver mi boleto</a></p>';
		}

		$footer = $this->footer($kind, $payload);

		return '<!doctype html><html lang="es"><head><meta charset="utf-8">'
			. '<title>' . $escape(self::SUBJECTS[$kind]) . '</title></head>'
			. '<body style="margin:0;padding:24px;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#111;">'
			. '<div style="max-width:560px;margin:0 auto;">'
			. '<h1 style="font-size:20px;margin:0 0 8px;">' . $escape(self::SUBJECTS[$kind]) . '</h1>'
			. '<p style="margin:0 0 16px;">' . $escape($lead) . '</p>'
			. '<table style="border-collapse:collapse;font-size:14px;">' . $rows . '</table>'
			. $qr . $link . $footer
			. '</div></body></html>';
	}

	/**
	 * @param list<array{0: string, 1: string}> $facts
	 * @param array<string, mixed>              $payload
	 */
	private function text(string $kind, string $lead, array $facts, array $payload): string
	{
		$lines = [self::SUBJECTS[$kind], '', $lead, ''];
		foreach ($facts as [$label, $value]) {
			$lines[] = $label . ': ' . $value;
		}
		if (!empty($payload['ticket_url'])) {
			$lines[] = '';
			$lines[] = 'Boleto: ' . (string) $payload['ticket_url'];
		}
		if ($kind === 'ticket_delivery') {
			$lines[] = '';
			$lines[] = 'Adjuntamos el código QR que se escanea en la entrada.';
		}
		$lines[] = '';
		$lines[] = $this->footer_text($kind, $payload);

		return implode("\n", $lines);
	}

	/** @param array<string, mixed> $payload */
	private function footer(string $kind, array $payload): string
	{
		$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
		$brand = $escape((string) ($payload['brand_name'] ?? 'Atenda'));
		$text = '<p style="margin:24px 0 0;padding-top:12px;border-top:1px solid #ddd;color:#777;font-size:12px;">Enviado por ' . $brand . '.';

		if (in_array($kind, self::ESSENTIAL, true)) {
			$text .= ' Este correo corresponde a tu registro y a tu boleto: es informativo y no puede darse de baja.';
		} elseif (!empty($payload['unsubscribe_url'])) {
			$text .= ' <a href="' . $escape((string) $payload['unsubscribe_url']) . '">No recibir más avisos de este evento</a>.';
		}

		return $text . '</p>';
	}

	/** @param array<string, mixed> $payload */
	private function footer_text(string $kind, array $payload): string
	{
		$text = 'Enviado por ' . (string) ($payload['brand_name'] ?? 'Atenda') . '.';
		if (in_array($kind, self::ESSENTIAL, true)) {
			$text .= ' Este correo corresponde a tu registro y a tu boleto: es informativo y no puede darse de baja.';
		} elseif (!empty($payload['unsubscribe_url'])) {
			$text .= ' Para no recibir más avisos: ' . (string) $payload['unsubscribe_url'];
		}

		return $text;
	}
}
