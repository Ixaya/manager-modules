<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The opt-out page behind every non-essential email: one signature in the link,
 * one button, one row recorded.
 *
 * The boleto email is transactional and is never gated by this page; only
 * reminders and agenda notices are.
 */
class Unsubscribe extends APP_Site_Controller
{
	public function __construct()
	{
		parent::__construct();

		$this->load->library('atenda_notifications/email_queue');
	}

	public function index()
	{
		$token = (string) ($this->input->get('token') ?? $this->input->post('token') ?? '');
		$person = $token === '' ? null : $this->email_queue->decode_token($token);

		if ($person === null) {
			$this->output->set_status_header(400);
			echo $this->load->view('atenda_notifications/unsubscribe', [
				'state'   => 'invalid',
				'message' => 'Este enlace no es válido. Los enlaces se generan al pie de cada aviso.',
			], true);

			return;
		}

		if ($this->input->method(true) !== 'POST') {
			echo $this->load->view('atenda_notifications/unsubscribe', [
				'state'   => 'confirm',
				'message' => 'Si confirmas, no volverás a recibir recordatorios ni avisos de agenda de este organizador. Tu boleto y la confirmación de tu registro no se ven afectados.',
				'token'   => $token,
			], true);

			return;
		}

		$result = $this->email_queue->apply_unsubscribe($token);
		$this->output->set_status_header($result['ok'] === true ? 200 : 400);
		echo $this->load->view('atenda_notifications/unsubscribe', [
			'state'   => $result['ok'] === true ? 'done' : 'invalid',
			'message' => $result['ok'] === true
				? 'Listo. No volverás a recibir recordatorios ni avisos de agenda. Tu boleto sigue siendo válido.'
				: 'Este enlace no es válido.',
		], true);
	}
}
