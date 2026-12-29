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

		$rows = $this->notification->list_for_api();

		if ($rows === null)
		{
			$this->response([
				'status'  => 0,
				'module'  => 'atenda_notifications',
				'message' => 'query failed',
			], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'  => 1,
			'module'  => 'atenda_notifications',
			'resource' => 'notifications',
			'total'   => $this->notification->total(),
			'data'    => $rows,
		], REST_Controller::HTTP_OK);
	}
}
