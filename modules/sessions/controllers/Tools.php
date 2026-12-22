<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Keeps user_session from growing forever: closed sign-ins past the history
 * window and sessions idle past the session expiration are removed.
 *
 * @property Sessions_lib $sessions_lib
 */
class Tools extends APP_Cli_Controller
{
	public function __construct()
	{
		parent::__construct();

		$this->load->library('sessions/sessions_lib');
	}

	/** `sessions/tools/prune` — one line per rule, and a non-zero exit on failure. */
	public function prune(): void
	{
		$purged = $this->sessions_lib->purge();
		if ($purged === null) {
			throw new RuntimeException('sessions/tools/prune: the purge could not run.');
		}

		echo "revoked rows removed: {$purged['revoked']}" . PHP_EOL;
		echo "expired rows removed: {$purged['expired']}" . PHP_EOL;
	}
}
