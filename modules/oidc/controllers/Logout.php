<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Oidc_signin.php';

/**
 * `/oidc/logout` — closes the local session, then the provider's when it
 * publishes an end-session endpoint.
 */
class Logout extends MY_Controller
{
	protected bool $session_enabled = true;

	public function index(): void
	{
		$redirect = (new Oidc_signin())->end();

		redirect($redirect ?? '/');
	}
}
