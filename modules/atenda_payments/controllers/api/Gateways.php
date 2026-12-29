<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * GET /atenda_payments/api/gateways.
 *
 * The module's read surface in v1: authenticated members of the tenant read
 * what the module owns. Writes are not part of the skeleton.
 */
class Gateways extends APP_Rest_Controller
{
	public function __construct()
	{
		$this->group_methods['*']['level'] = LEVEL_MEMBER;

		parent::__construct();
	}

	public function index_get()
	{
		$this->load->language(
			'atenda_payments_lang',
			'english',
			false,
			true,
			dirname(__DIR__, 2) . '/'
		);
		$this->load->model('atenda_payments/gateway');

		$rows = $this->gateway->list_for_api();

		if ($rows === null)
		{
			$this->response([
				'status'  => 0,
				'module'  => 'atenda_payments',
				'message' => 'query failed',
			], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'  => 1,
			'module'  => 'atenda_payments',
			'resource' => 'gateways',
			'total'   => $this->gateway->total(),
			'data'    => $rows,
		], REST_Controller::HTTP_OK);
	}
}
