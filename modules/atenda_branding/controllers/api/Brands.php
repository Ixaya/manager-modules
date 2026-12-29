<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * GET /atenda_branding/api/brands.
 *
 * The module's read surface in v1: authenticated members of the tenant read
 * what the module owns. Writes are not part of the skeleton.
 */
class Brands extends APP_Rest_Controller
{
	public function __construct()
	{
		$this->group_methods['*']['level'] = LEVEL_MEMBER;

		parent::__construct();
	}

	public function index_get()
	{
		$this->load->language(
			'atenda_branding_lang',
			'english',
			false,
			true,
			dirname(__DIR__, 2) . '/'
		);
		$this->load->model('atenda_branding/brand');

		$rows = $this->brand->list_for_api();

		if ($rows === null)
		{
			$this->response([
				'status'  => 0,
				'module'  => 'atenda_branding',
				'message' => 'query failed',
			], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'  => 1,
			'module'  => 'atenda_branding',
			'resource' => 'brands',
			'total'   => $this->brand->total(),
			'data'    => $rows,
		], REST_Controller::HTTP_OK);
	}
}
