<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The two commands an operator runs without a browser: verify the seal, and
 * drop entries past the retention window.
 *
 * Neither asks for a user. Shell access is the authority for the unattended
 * run, and the purge still records itself — with `auth_method` system and no
 * user id — so the trail says a machine did it.
 */
class Tools extends APP_Cli_Controller
{
	public function __construct()
	{
		parent::__construct();

		$this->load->library('audit/audit_lib');
	}

	/** Recomputes the chain; exits 1 when it does not hold. */
	public function verify(): void
	{
		$result = $this->audit_lib->verify_chain();

		if ($result === null) {
			throw new RuntimeException('audit: the history could not be read.');
		}

		echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;

		if ($result['ok'] !== true) {
			throw new RuntimeException("audit: the seal does not hold at entry {$result['broken_at']} ({$result['reason']}).");
		}
	}

	/** Deletes entries recorded before the date argument; prints how many. */
	public function purge(string $before = ''): void
	{
		$before = trim($before);

		if ($before === '') {
			throw new RuntimeException('usage: audit/tools/purge <YYYY-MM-DD>');
		}

		$result = $this->audit_lib->purge_older_than($before);

		if ($result === null) {
			throw new RuntimeException('audit: the purge failed.');
		}

		echo "removed {$result['removed']} entries recorded before {$result['before']}" . PHP_EOL;
	}
}
