<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * GET /atenda_exhibitors/api/exhibitors.
 *
 * The module's read surface in v1: authenticated members of the tenant read
 * what the module owns. Writes are not part of the skeleton.
 */
class Exhibitors extends APP_Rest_Controller
{
	public function __construct()
	{
		$this->group_methods['*']['level'] = LEVEL_MEMBER;

		parent::__construct();
	}

	public function index_get()
	{
		$this->load->language(
			'atenda_exhibitors_lang',
			'english',
			false,
			true,
			dirname(__DIR__, 2) . '/'
		);
		$this->load->model('atenda_exhibitors/exhibitor');

		$rows = $this->exhibitor->list_for_api();

		if ($rows === null)
		{
			$this->response([
				'status'  => 0,
				'module'  => 'atenda_exhibitors',
				'message' => 'query failed',
			], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'  => 1,
			'module'  => 'atenda_exhibitors',
			'resource' => 'exhibitors',
			'total'   => $this->exhibitor->total(),
			'data'    => $rows,
		], REST_Controller::HTTP_OK);
	}
}
