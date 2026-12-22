<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Oidc_signin.php';

/**
 * `/oidc/login` — starts the authorization code + PKCE flow.
 *
 * `?return_to=` is a local path only: an absolute URL would make this an open
 * redirect, so the sign-in helper drops anything that is not one.
 */
class Login extends MY_Controller
{
	protected bool $session_enabled = true;

	public function index(): void
	{
		$signin = new Oidc_signin();
		$this->lang->load('oidc', $this->config->item('language'), false, true, dirname(__DIR__) . '/');

		try {
			redirect($signin->start((string) ($this->input->get('return_to') ?? '/')));
		} catch (Oidc_exception $exception) {
			$answer = $signin->explain($exception);
			show_error($answer['message'], $answer['status']);
		}
	}
}
