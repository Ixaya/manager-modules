<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * GET /atenda_speakers/api/speakers.
 *
 * The module's read surface in v1: authenticated members of the tenant read
 * what the module owns. Writes are not part of the skeleton.
 */
class Speakers extends APP_Rest_Controller
{
	public function __construct()
	{
		$this->group_methods['*']['level'] = LEVEL_MEMBER;

		parent::__construct();
	}

	public function index_get()
	{
		$this->load->language(
			'atenda_speakers_lang',
			'english',
			false,
			true,
			dirname(__DIR__, 2) . '/'
		);
		$this->load->model('atenda_speakers/speaker');

		$account_id = $this->caller_account_id();

		if ($account_id === null)
		{
			log_message('error', 'atenda_speakers: the API caller is not a member of any atenda_account');

			$this->response([
				'status'  => 0,
				'module'  => 'atenda_speakers',
				'message' => 'tenant not found',
			], REST_Controller::HTTP_FORBIDDEN);

			return;
		}

		$rows = $this->speaker->list_for_api($account_id);

		if ($rows === null)
		{
			$this->response([
				'status'  => 0,
				'module'  => 'atenda_speakers',
				'message' => 'query failed',
			], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'  => 1,
			'module'  => 'atenda_speakers',
			'resource' => 'speakers',
			'total'   => $this->speaker->total($account_id),
			'data'    => $rows,
		], REST_Controller::HTTP_OK);
	}

	/**
	 * The tenant of the authenticated caller, or null when the caller belongs to none.
	 */
	private function caller_account_id(): ?int
	{
		if (!isset($this->user_id))
		{
			return null;
		}

		$row = $this->db->select('account_id')->where('user_id', (int) $this->user_id)
			->get('atenda_account_user')->row();

		return $row === null ? null : (int) $row->account_id;
	}
}
