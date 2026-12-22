<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The one screen: the seals this installation holds, each with the verdict its
 * token gets on the way out of the database.
 *
 * Read-only on purpose — a seal is evidence, so there is nothing here to edit,
 * and the token itself is never shown.
 *
 * @property Timestamp_lib $timestamp_lib
 * @property Ion_auth $ion_auth
 */
class Seals_panel extends APP_Site_Controller
{
	protected bool $session_enabled = true;

	protected bool $language_enabled = true;

	protected array|string|null $language_file = 'timestamp';

	public function __construct()
	{
		parent::__construct();

		$this->load->helper('url');
		$this->load->library(['timestamp/timestamp_lib', 'ion_auth']);
	}

	public function index(): void
	{
		$user_id = $this->ion_auth->get_user_id();

		if (!is_numeric($user_id) || (int) $user_id < 1) {
			show_error((string) $this->lang->line('timestamp_error_login_required'), 401);

			return;
		}

		try {
			$page = $this->timestamp_lib->seals((int) $user_id, ['limit' => Timestamp_lib::DEFAULT_LIMIT]);
		} catch (Timestamp_denied_exception $exception) {
			log_message('error', 'timestamp: the screen refused a request — ' . $exception->getMessage());
			show_error((string) $this->lang->line('timestamp_error_denied'), 403);

			return;
		}

		if ($page === null) {
			show_error((string) $this->lang->line('timestamp_error_unreadable'), 500);

			return;
		}

		$this->load->view('timestamp/seals', [
			'title' => $this->lang->line('timestamp_title'),
			'intro' => $this->lang->line('timestamp_intro'),
			'page' => $page,
			'problems' => $this->timestamp_lib->configuration_problems(),
			'language' => substr((string) config_item('language'), 0, 2),
			'labels' => [
				'config_problems' => $this->lang->line('timestamp_config_problems'),
				'empty' => $this->lang->line('timestamp_empty'),
				'digest' => $this->lang->line('timestamp_column_digest'),
				'date' => $this->lang->line('timestamp_column_date'),
				'actor' => $this->lang->line('timestamp_column_actor'),
				'result' => $this->lang->line('timestamp_column_result'),
				'actor_system' => $this->lang->line('timestamp_actor_system'),
			],
		]);
	}
}
