<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Refreshes the session row of the request that is already authenticated.
 *
 * Registered by the project on `post_controller_constructor`; a project without
 * that entry keeps recording sign-ins from its login route and nothing else.
 */
class Sessions_touch
{
	public function handle(): void
	{
		$ci = &get_instance();

		// No session library, no session to track — and loading it here would start one.
		if ($ci->load->is_loaded('session') === false) {
			return;
		}

		$ci->load->library('sessions/sessions_lib');
		$ci->sessions_lib->touch();
	}
}
