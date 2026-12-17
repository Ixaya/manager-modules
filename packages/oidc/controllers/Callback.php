<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Oidc_signin.php';

/**
 * `/oidc/callback` — verifies the provider's answer and opens the local session.
 *
 * A refusal is answered with the translated reason and its own status, from
 * Oidc_signin::explain(): an invalid token is the caller's 401, not a 500.
 */
class Callback extends MY_Controller
{
	protected bool $session_enabled = true;

	public function index(): void
	{
		$signin = new Oidc_signin();
		$this->lang->load('oidc', $this->config->item('language'), false, true, dirname(__DIR__) . '/');

		try {
			redirect($signin->complete((array) $this->input->get()));
		} catch (Oidc_exception $exception) {
			$answer = $signin->explain($exception);
			show_error($answer['message'], $answer['status']);
		}
	}
}
