<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * GET /atenda_memberships/api/levels.
 *
 * The module's read surface in v1: authenticated members of the tenant read
 * what the module owns. Writes are not part of the skeleton.
 */
class Levels extends APP_Rest_Controller
{
	public function __construct()
	{
		$this->group_methods['*']['level'] = LEVEL_MEMBER;

		parent::__construct();
	}

	public function index_get()
	{
		$this->load->language(
			'atenda_memberships_lang',
			'english',
			false,
			true,
			dirname(__DIR__, 2) . '/'
		);
		$this->load->model('atenda_memberships/membership_level');

		$rows = $this->membership_level->list_for_api();

		if ($rows === null)
		{
			$this->response([
				'status'  => 0,
				'module'  => 'atenda_memberships',
				'message' => 'query failed',
			], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'  => 1,
			'module'  => 'atenda_memberships',
			'resource' => 'membership levels',
			'total'   => $this->membership_level->total(),
			'data'    => $rows,
		], REST_Controller::HTTP_OK);
	}
}
