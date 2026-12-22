<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The media library over HTTP: store a file, list and search it, rename it,
 * delete it, and serve it back.
 *
 * Upload, delete and view are three different permissions (Media_access), and
 * the endpoint that serves also answers a browser, which carries a session
 * cookie and not an API key.
 *
 * @property Media_lib    $media_lib
 * @property Media_access $media_access
 */
class Files extends APP_Rest_Controller
{
	public function __construct()
	{
		// The controller resolves the actor itself: serving answers a browser
		// session, and the framework's own gate only knows key callers.
		$this->methods['*']['auth_override'] = 'allow';

		parent::__construct();

		$this->load->library('media/media_lib');
		$this->load->library('media/media_access');
	}

	/** One page of the library: search matches name, tags and folder. */
	public function index_get(): void
	{
		if ($this->authorize(Media_access::VIEW) === null) {
			return;
		}

		$result = $this->media_lib->listing([
			'search' => $this->get('search'),
			'folder' => $this->get('folder'),
			'scope' => $this->get('scope'),
			'page' => $this->get('page'),
			'per_page' => $this->get('per_page'),
		]);

		if ($result['ok'] !== true) {
			$this->response(['status' => 0, 'message' => $result['message']], $result['code']);
		}

		$this->response([
			'status' => 1,
			'message' => $result['message'],
			'response' => [
				'files' => array_map([$this, 'present'], $result['files'] ?? []),
				'total' => $result['total'] ?? 0,
				'page' => $result['page'] ?? 1,
				'per_page' => $result['per_page'] ?? 0,
			],
		], REST_Controller::HTTP_OK);
	}

	/** Stores the multipart `file` field, with an optional folder, scope and tags. */
	public function create_post(): void
	{
		$actor = $this->authorize(Media_access::UPLOAD);
		if ($actor === null) {
			return;
		}

		$result = $this->media_lib->upload('file', [
			'folder' => (string) $this->post('folder'),
			'scope' => (string) $this->post('scope'),
			'tags' => (string) $this->post('tags'),
		], $actor);

		if ($result['ok'] !== true) {
			$this->response(['status' => 0, 'message' => $result['message']], $result['code']);
		}

		$this->response([
			'status' => 1,
			'message' => $result['message'],
			'response' => $this->present($result['file'] ?? []),
		], REST_Controller::HTTP_OK);
	}

	/** One file with its declared variants, the ones on disk and who references it. */
	public function get_get($token = null): void
	{
		if ($this->authorize(Media_access::VIEW) === null) {
			return;
		}

		$result = $this->media_lib->find((string) $token);
		if ($result['ok'] !== true) {
			$this->response(['status' => 0, 'message' => $result['message']], $result['code']);
		}

		$this->response([
			'status' => 1,
			'message' => $result['message'],
			'response' => $this->present($result['file'] ?? []),
		], REST_Controller::HTTP_OK);
	}

	/** Renames a file; the extension of the stored content is kept. */
	public function rename_post(): void
	{
		if ($this->authorize(Media_access::UPLOAD) === null) {
			return;
		}

		$result = $this->media_lib->rename((string) $this->post('token'), (string) $this->post('name'));
		if ($result['ok'] !== true) {
			$this->response(['status' => 0, 'message' => $result['message']], $result['code']);
		}

		$this->response([
			'status' => 1,
			'message' => $result['message'],
			'response' => $this->present($result['file'] ?? []),
		], REST_Controller::HTTP_OK);
	}

	/** Deletes a file; a referenced one answers 409 naming who uses it. */
	public function delete_post(): void
	{
		if ($this->authorize(Media_access::DELETE) === null) {
			return;
		}

		$force = in_array(strtolower((string) $this->post('force')), ['1', 'true', 'yes'], true);

		$result = $this->media_lib->delete((string) $this->post('token'), $force);
		$body = ['status' => $result['ok'] === true ? 1 : 0, 'message' => $result['message']];

		if (isset($result['references'])) {
			$body['response'] = ['references' => $result['references']];
		}

		if ($result['ok'] !== true) {
			$this->response($body, $result['code']);
		}

		$this->response($body, REST_Controller::HTTP_OK);
	}

	/**
	 * Serves one file, or one of its variants, with its own type, a disposition
	 * and `nosniff`.
	 */
	public function view_get($token = null, $variant = null): void
	{
		if ($this->authorize(Media_access::VIEW) === null) {
			return;
		}

		$download = in_array(strtolower((string) $this->get('download')), ['1', 'true', 'yes'], true);

		$delivery = $this->media_lib->delivery((string) $token, (string) $variant, $download);
		if ($delivery['ok'] !== true) {
			$this->response(['status' => 0, 'message' => $delivery['message']], $delivery['code']);
		}

		$this->media_lib->send($delivery['headers'], $delivery['path']);
	}

	/** Resolves the actor and its permission; answers 401/403 and returns null when it cannot. */
	private function authorize(string $action): ?int
	{
		$actor = $this->actor_id();

		if ($actor === null) {
			$this->response(
				['status' => 0, 'message' => 'A signed-in user or an API key is required.'],
				REST_Controller::HTTP_UNAUTHORIZED,
			);

			return null;
		}

		if (!$this->media_access->can($actor, $action)) {
			$this->response(
				['status' => 0, 'message' => 'You are not allowed to ' . $action . ' media files (' . $this->media_access->slug($action) . ').'],
				REST_Controller::HTTP_FORBIDDEN,
			);

			return null;
		}

		return $actor;
	}

	/** The API key's user, else the browser session's. */
	private function actor_id(): ?int
	{
		if (isset($this->user_id) && (int) $this->user_id > 0) {
			return (int) $this->user_id;
		}

		$this->load->library('session');
		$session_user_id = (int) $this->session->userdata('user_id');

		return $session_user_id > 0 ? $session_user_id : null;
	}

	/**
	 * Adds the links the caller needs to the row the library returns.
	 *
	 * @param array<string, mixed> $file
	 * @return array<string, mixed>
	 */
	private function present(array $file): array
	{
		$token = (string) ($file['token'] ?? '');
		$view = '/media/api/files/view/' . $token;

		$variants = [];
		foreach ((array) ($file['variants'] ?? []) as $name => $definition) {
			$variants[(string) $name] = [
				'width' => (int) ($definition['width'] ?? 0),
				'height' => (int) ($definition['height'] ?? 0),
				'crop' => (bool) ($definition['crop'] ?? true),
				'url' => $view . '/' . $name . mgr_version_suffix(),
			];
		}

		$file['url'] = $view . mgr_version_suffix();
		$file['download_url'] = $view . '?download=1';
		$file['variants'] = $variants;

		return $file;
	}
}
