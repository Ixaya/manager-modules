<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * GET /atenda_notifications/api/notifications.
 *
 * The module's read surface in v1: authenticated members of the tenant read
 * what the module owns. Writes are not part of the skeleton.
 */
class Notifications extends APP_Rest_Controller
{
	public function __construct()
	{
		$this->group_methods['*']['level'] = LEVEL_MEMBER;

		parent::__construct();
	}

	public function index_get()
	{
		$this->load->language(
			'atenda_notifications_lang',
			'english',
			false,
			true,
			dirname(__DIR__, 2) . '/'
		);
		$this->load->model('atenda_notifications/notification');

		$account_id = $this->caller_account_id();

		if ($account_id === null)
		{
			log_message('error', 'atenda_notifications: the API caller is not a member of any atenda_account');

			$this->response([
				'status'  => 0,
				'module'  => 'atenda_notifications',
				'message' => 'tenant not found',
				'code'    => 'tenant_not_found',
			], REST_Controller::HTTP_FORBIDDEN);

			return;
		}

		$params = $this->build_list_params(default_limit: 50);
		$page   = $params['page'];
		$limit  = min(max($params['limit'], 1), 100);
		$offset = ($page - 1) * $limit;

		$rows = $this->notification->list_for_api($account_id, $limit, $offset);

		if ($rows === null)
		{
			$this->response([
				'status'  => 0,
				'module'  => 'atenda_notifications',
				'message' => 'query failed',
				'code'    => 'query_failed',
			], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'  => 1,
			'module'  => 'atenda_notifications',
			'resource' => 'notifications',
			'total'    => $this->notification->total($account_id),
			'page'     => $page,
			'limit'    => $limit,
			'data'     => $rows,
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
