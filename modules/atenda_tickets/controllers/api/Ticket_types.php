<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * GET /atenda_tickets/api/ticket_types.
 *
 * The module's read surface in v1: authenticated members of the tenant read
 * what the module owns. Writes are not part of the skeleton.
 */
class Ticket_types extends APP_Rest_Controller
{
	public function __construct()
	{
		$this->group_methods['*']['level'] = LEVEL_MEMBER;

		parent::__construct();
	}

	public function index_get()
	{
		$this->load->language(
			'atenda_tickets_lang',
			'english',
			false,
			true,
			dirname(__DIR__, 2) . '/'
		);
		$this->load->model('atenda_tickets/ticket_type');

		$rows = $this->ticket_type->list_for_api();

		if ($rows === null)
		{
			$this->response([
				'status'  => 0,
				'module'  => 'atenda_tickets',
				'message' => 'query failed',
			], REST_Controller::HTTP_INTERNAL_SERVER_ERROR);

			return;
		}

		$this->response([
			'status'  => 1,
			'module'  => 'atenda_tickets',
			'resource' => 'ticket types',
			'total'   => $this->ticket_type->total(),
			'data'    => $rows,
		], REST_Controller::HTTP_OK);
	}
}
