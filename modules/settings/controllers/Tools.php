<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Operator commands: why a key resolves the way it does, and the audit
 * retention the config asks for. Neither writes a setting — a change carries an
 * actor, and these run without one.
 *
 * @property Settings_lib $settings_lib
 */
class Tools extends APP_Cli_Controller
{
	public function __construct()
	{
		parent::__construct();

		$this->load->library('settings/settings_lib');
	}

	/**
	 * `settings/tools/explain <key> [module] [user_id]` — the five layers as JSON;
	 * exits 1 when no layer defines the key.
	 */
	public function explain(string $key = '', string $module = '', string $user_id = ''): void
	{
		if ($key === '') {
			fwrite(STDERR, 'usage: settings/tools/explain <key> [module] [user_id]' . PHP_EOL);
			exit(1);
		}

		$trace = $this->settings_lib->explain(
			key: $key,
			user_id: $user_id === '' ? null : (int) $user_id,
			module: $module === '' ? null : $module,
		);

		echo json_encode($trace, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

		if ($trace['winner'] === null) {
			fwrite(STDERR, "settings/tools/explain: no layer defines '{$key}'." . PHP_EOL);
			exit(1);
		}
	}

	/** `settings/tools/prune_audit [days]` — deletes trail rows older than the window. */
	public function prune_audit(string $days = ''): void
	{
		$this->load->model('settings/setting_audit');

		$retention = $days === '' ? (int) config_item('settings_audit_retention_days') : (int) $days;
		$cutoff = date('Y-m-d H:i:s', time() - max(0, $retention) * 86400);

		$removed = $this->setting_audit->prune($cutoff);
		if ($removed === null) {
			throw new RuntimeException('settings/tools/prune_audit: the audit table could not be pruned.');
		}

		echo "audit rows removed: {$removed}" . PHP_EOL;
	}
}
