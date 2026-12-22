<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The demo module's single route: GET /demo/api/ping.
 *
 * Counts its own calls so the migration is visible from HTTP, and answers in
 * the request's language. Nothing else — the point is the lifecycle.
 */
class Ping extends APP_Rest_Controller
{
	/**
	 * The module's permission: any authenticated member.
	 * MGR_Rest_Controller::_remap() checks it before index_get() runs, so an
	 * unidentified or under-leveled caller never reaches the method.
	 */
	public function __construct()
	{
		$this->group_methods['*']['level'] = LEVEL_MEMBER;

		parent::__construct();
	}

	public function index_get()
	{
		$language = $this->_request_language();
		// The module's own language/ directory: a packaged module is not a
		// package path, so the loader is given the root explicitly.
		$this->load->language('demo_lang', $language, false, true, dirname(__DIR__, 2) . '/');
		$this->load->database();

		$this->db->insert('demo_ping', [
			'origin'     => 'route',
			'created_at' => date('Y-m-d H:i:s'),
		]);

		$this->response([
			'status'   => 1,
			'module'   => 'demo',
			'language' => $language,
			'message'  => $this->lang->line('demo_running'),
			'pings'    => $this->db->count_all('demo_ping'),
		], REST_Controller::HTTP_OK);
	}

	/** Accept-Language first, the project's configured language last. */
	protected function _request_language(): string
	{
		$requested = $this->response->lang;
		$requested = is_array($requested) ? ($requested[0] ?? '') : (string) $requested;

		$map = [
			'en'    => 'english',
			'en-us' => 'english',
			'es'    => 'spanish',
			'es-es' => 'spanish',
			'es-mx' => 'spanish',
		];

		$code = strtolower(trim(explode(';', $requested)[0]));

		return $map[$code] ?? ($this->config->item('language') ?: 'english');
	}
}
