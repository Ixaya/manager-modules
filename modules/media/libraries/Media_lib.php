<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Media_name.php';
require_once __DIR__ . '/Media_serve.php';
require_once __DIR__ . '/Media_variants.php';

/**
 * The library behind the media screen: what arrives becomes a row, a file the
 * server named and — for a raster image — a set of declared variants.
 *
 * The decision to accept a file is taken on the content `finfo` detects, never
 * on the extension the caller sent, and the stored name never comes from the
 * request either.
 */
class Media_lib
{
	/** Detected content that is code or a page, refused whatever the name says. */
	public const CODE_MARKERS = '/<\?(php|=)/i';

	/** @var CI_Controller */
	protected $CI;

	protected Media_variants $variants;

	protected Media_serve $serve;

	public function __construct()
	{
		$this->CI = &get_instance();

		$this->load_config();

		$this->CI->load->model('media/media_file');
		$this->CI->load->model('media/media_reference');
		$this->CI->load->library('upload_lib');

		$this->variants = new Media_variants((array) config_item('media_variants'));
		$this->serve = new Media_serve((int) config_item('media_cache_max_age'));
	}

	/**
	 * Stores one uploaded file and its variants.
	 *
	 * @param array{folder?: string, scope?: string, tags?: string} $options
	 * @return array{ok: bool, code: int, message: string, file?: array<string, mixed>}
	 */
	public function upload(string $field_name = 'file', array $options = [], ?int $uploader_id = null): array
	{
		$tmp_path = mgr_get_temp_upload_path($field_name, $sent_extension, $sent_type, $sent_name);
		if ($tmp_path === '' || !is_file($tmp_path)) {
			return $this->failure(400, 'The `' . $field_name . '` file field is required.');
		}

		$size = (int) filesize($tmp_path);
		$max_bytes = (int) config_item('media_max_bytes');

		if ($size < 1) {
			return $this->failure(400, 'The file is empty.');
		}

		if ($max_bytes > 0 && $size > $max_bytes) {
			return $this->failure(413, 'The file is larger than the ' . $max_bytes . ' bytes allowed.');
		}

		$detected = mgr_detect_mime_from_file($tmp_path);
		$detected = is_string($detected) && $detected !== '' ? $detected : 'application/octet-stream';

		$refused = (array) config_item('media_refused_mime_types');
		if (in_array($detected, $refused, true) || $this->carries_code($tmp_path)) {
			return $this->failure(415, 'The file content is not allowed (detected ' . $detected . ').');
		}

		$allowed = $this->allowed_types();
		if (!isset($allowed[$detected])) {
			return $this->failure(415, 'The file type ' . $detected . ' is not allowed.');
		}

		$extension = Media_name::extension_for($detected, $allowed);
		if ($extension === '') {
			return $this->failure(415, 'The file type ' . $detected . ' has no extension this library stores.');
		}

		$sent = is_string($sent_extension) ? strtolower($sent_extension) : '';
		if ($sent !== '' && !in_array($sent, $allowed[$detected], true)) {
			return $this->failure(415, 'The file name extension does not match its content (detected ' . $detected . ').');
		}

		$folder = $this->sanitize_folder((string) ($options['folder'] ?? ''));
		$scope = $this->sanitize_scope((string) ($options['scope'] ?? 'default'));
		$tags = $this->sanitize_tags($options['tags'] ?? null);
		$display_name = Media_name::sanitize((string) $sent_name, $detected, $allowed);

		$quotas = (array) config_item('media_quota_bytes');
		$quota = isset($quotas[$scope]) ? (int) $quotas[$scope] : 0;

		if ($quota > 0 && $this->CI->media_file->total_bytes($scope) + $size > $quota) {
			return $this->failure(507, 'The ' . $scope . ' quota of ' . $quota . ' bytes would be exceeded.');
		}

		// The stored name is the server's: a random stem, and the extension of the detected content.
		$stem = mgr_generate_hash(32);
		$storage_name = $stem . '.' . $extension;
		$relative_path = $this->storage_root() . $scope . '/' . substr($stem, 0, 2) . '/';

		$bytes = file_get_contents($tmp_path);
		if ($bytes === false) {
			return $this->failure(500, 'The file could not be read.');
		}

		$error = null;
		$stored = $this->CI->upload_lib->put_file($relative_path, $storage_name, $bytes, $error);
		if ($stored === null) {
			return $this->failure(500, 'The file could not be stored.');
		}

		$storage_uri = $relative_path . $storage_name;
		$written = [$storage_uri];
		$width = null;
		$height = null;

		if ($this->variants->is_raster_type($detected)) {
			$image_size = getimagesize($tmp_path);
			if ($image_size !== false) {
				$width = (int) $image_size[0];
				$height = (int) $image_size[1];
			}

			$generated = $this->variants->generate(
				source_path: $tmp_path,
				mime: $detected,
				target_stem: $stem,
				directory: dirname((string) mgr_file_path($storage_uri)),
			);

			foreach (array_keys($generated['written']) as $variant_name) {
				$written[] = $this->variant_uri($storage_uri, (string) $variant_name);
			}

			foreach ($generated['failed'] as $variant_name => $reason) {
				log_message('error', "media: variant {$variant_name} of {$storage_name} not written: {$reason}");
			}
		}

		$id = $this->CI->media_file->insert([
			'token' => mgr_generate_hash(32),
			'folder' => $folder,
			'name' => $display_name,
			'storage_name' => $storage_name,
			'storage_uri' => $storage_uri,
			'mime' => $detected,
			'size_bytes' => $size,
			'width' => $width,
			'height' => $height,
			'scope' => $scope,
			'tags' => $tags,
			'uploader_id' => $uploader_id,
			'created_at' => mgr_get_now_date_time_sql_format(),
		]);

		if ($id === false) {
			$this->discard($written);

			return $this->failure(500, 'The file could not be registered.');
		}

		$row = $this->CI->media_file->get((int) $id);
		if (!is_array($row)) {
			$this->discard($written);

			return $this->failure(500, 'The file could not be read back.');
		}

		return ['ok' => true, 'code' => 200, 'message' => 'File stored.', 'file' => $this->present($row)];
	}

	/**
	 * One page of the library, matching name, tags or folder with `search`.
	 *
	 * @param array{search?: string, folder?: string, scope?: string, page?: mixed, per_page?: mixed} $filters
	 * @return array{ok: bool, code: int, message: string, files?: array<int, array<string, mixed>>, total?: int, page?: int, per_page?: int}
	 */
	public function listing(array $filters = []): array
	{
		$search = trim((string) ($filters['search'] ?? ''));
		$where = [];

		if (($filters['folder'] ?? '') !== '') {
			$where['folder'] = $this->sanitize_folder((string) $filters['folder']);
		}

		if (($filters['scope'] ?? '') !== '') {
			$where['scope'] = $this->sanitize_scope((string) $filters['scope']);
		}

		$per_page = (int) ($filters['per_page'] ?? 0);
		$per_page = $per_page > 0 ? min(100, $per_page) : (int) config_item('media_per_page');

		$page = (int) ($filters['page'] ?? 0);
		$page = $page > 0 ? $page : 1;

		$rows = $this->CI->media_file->search($where, $search, $per_page, ($page - 1) * $per_page);
		if ($rows === null) {
			return $this->failure(500, 'The library could not be read.');
		}

		$total = $this->CI->media_file->count_search($where, $search);

		return [
			'ok' => true,
			'code' => 200,
			'message' => 'Library listed.',
			'files' => array_map([$this, 'present'], $rows),
			'total' => $total ?? count($rows),
			'page' => $page,
			'per_page' => $per_page,
		];
	}

	/**
	 * One file, with the variants on disk.
	 *
	 * @return array{ok: bool, code: int, message: string, file?: array<string, mixed>}
	 */
	public function find(string $token): array
	{
		$row = $this->row($token);
		if ($row === null) {
			return $this->failure(404, 'No file with that token.');
		}

		$file = $this->present($row);
		$file['generated'] = $this->generated_variants($row);

		return ['ok' => true, 'code' => 200, 'message' => 'File found.', 'file' => $file];
	}

	/**
	 * Renames a file. The extension stays the one of the stored content.
	 *
	 * @return array{ok: bool, code: int, message: string, file?: array<string, mixed>}
	 */
	public function rename(string $token, string $name): array
	{
		$row = $this->row($token);
		if ($row === null) {
			return $this->failure(404, 'No file with that token.');
		}

		$display_name = Media_name::sanitize($name, (string) $row['mime'], $this->allowed_types());
		if (trim($name) === '') {
			return $this->failure(400, 'The new name is required.');
		}

		if (!$this->CI->media_file->update_where(
			['name' => $display_name, 'updated_at' => mgr_get_now_date_time_sql_format()],
			['id' => (int) $row['id']],
		)) {
			return $this->failure(500, 'The file could not be renamed.');
		}

		$row['name'] = $display_name;

		return ['ok' => true, 'code' => 200, 'message' => 'File renamed.', 'file' => $this->present($row)];
	}

	/**
	 * Deletes a file, its variants and its row — but never while a module still
	 * references it, unless the caller forces it.
	 *
	 * @return array{ok: bool, code: int, message: string, references?: array<int, array<string, mixed>>}
	 */
	public function delete(string $token, bool $force = false): array
	{
		$row = $this->row($token);
		if ($row === null) {
			return $this->failure(404, 'No file with that token.');
		}

		$references = $this->CI->media_reference->modules_for_file((int) $row['id']) ?? [];
		if ($references !== [] && !$force) {
			$named = array_map(
				static fn (array $reference): string => (string) $reference['module'] . ' (' . (int) $reference['total'] . ')',
				$references,
			);

			return [
				'ok' => false,
				'code' => 409,
				'message' => 'The file is referenced by ' . implode(', ', $named) . '. Pass force to delete it anyway.',
				'references' => $references,
			];
		}

		foreach ($this->stored_uris($row) as $uri) {
			if (!$this->CI->upload_lib->delete_file($uri)) {
				return $this->failure(500, 'The stored file could not be removed.');
			}
		}

		if (!$this->CI->media_file->delete((int) $row['id'])) {
			return $this->failure(500, 'The row could not be removed.');
		}

		return ['ok' => true, 'code' => 200, 'message' => 'File deleted.'];
	}

	/**
	 * Records that a module uses a file, so a delete can name it instead of
	 * breaking it.
	 *
	 * @return array{ok: bool, code: int, message: string}
	 */
	public function add_reference(string $token, string $module, string $owner_type = '', string $owner_id = ''): array
	{
		$row = $this->row($token);
		if ($row === null) {
			return $this->failure(404, 'No file with that token.');
		}

		$module = $this->sanitize_scope($module);
		$owner_type = $this->sanitize_scope($owner_type);
		$owner_id = $this->sanitize_scope($owner_id);

		if (!$this->CI->media_reference->add((int) $row['id'], $module, $owner_type, $owner_id)) {
			return $this->failure(500, 'The reference could not be recorded.');
		}

		return ['ok' => true, 'code' => 200, 'message' => 'Reference recorded.'];
	}

	/** Removes one recorded use of a file. */
	public function remove_reference(string $token, string $module, string $owner_type = '', string $owner_id = ''): array
	{
		$row = $this->row($token);
		if ($row === null) {
			return $this->failure(404, 'No file with that token.');
		}

		if (!$this->CI->media_reference->remove(
			(int) $row['id'],
			$this->sanitize_scope($module),
			$this->sanitize_scope($owner_type),
			$this->sanitize_scope($owner_id),
		)) {
			return $this->failure(500, 'The reference could not be removed.');
		}

		return ['ok' => true, 'code' => 200, 'message' => 'Reference removed.'];
	}

	/**
	 * The bytes, path and headers to serve one file or one of its variants.
	 *
	 * @return array{ok: true, path: string, headers: array<string, string>}|array{ok: false, code: int, message: string}
	 */
	public function delivery(string $token, string $variant = '', bool $force_attachment = false): array
	{
		$row = $this->row($token);
		if ($row === null) {
			return ['ok' => false, 'code' => 404, 'message' => 'No file with that token.'];
		}

		$uri = (string) $row['storage_uri'];
		$mime = (string) $row['mime'];
		$download_name = (string) $row['name'];

		if ($variant !== '') {
			$definition = $this->variants->definition($variant);
			if ($definition === null || !in_array($mime, Media_variants::RASTER_MIME_TYPES, true)) {
				return ['ok' => false, 'code' => 404, 'message' => 'No variant with that name.'];
			}

			$uri = $this->variant_uri((string) $row['storage_uri'], $variant);
			$mime = Media_variants::target_type((string) $row['mime']);
			$download_name = $this->serve->variant_name((string) $row['name'], Media_variants::target_extension((string) $row['mime']));
		}

		// The URI comes from the row, never from the request; the guard is a second lock.
		if (!mgr_is_allowed_file_path($uri) || $this->is_php_family($uri)) {
			log_message('error', __METHOD__ . ': refused storage path ' . json_encode($uri, JSON_INVALID_UTF8_SUBSTITUTE));

			return ['ok' => false, 'code' => 404, 'message' => 'No file with that token.'];
		}

		$path = (string) mgr_file_path($uri);
		if (!is_file($path) || !is_readable($path)) {
			return ['ok' => false, 'code' => 404, 'message' => 'That file is not on disk.'];
		}

		return [
			'ok' => true,
			'path' => $path,
			'headers' => $this->serve->headers($download_name, $mime, (int) (filesize($path) ?: 0), $force_attachment),
		];
	}

	/**
	 * Sends a delivery produced by delivery(). Only a controller may call it:
	 * `header()` is a no-op under the CLI SAPI the suite runs in.
	 *
	 * @param array<string, string> $headers
	 */
	public function send(array $headers, string $path): bool
	{
		return $this->serve->send($headers, $path);
	}

	/**
	 * The public shape of one row: what the screen shows, plus who uses it.
	 *
	 * @return array<string, mixed>
	 */
	public function present(array $row): array
	{
		$references = $this->CI->media_reference->modules_for_file((int) $row['id']) ?? [];

		return [
			'token' => (string) $row['token'],
			'folder' => (string) $row['folder'],
			'name' => (string) $row['name'],
			'mime' => (string) $row['mime'],
			'size_bytes' => (int) $row['size_bytes'],
			'width' => $row['width'] === null ? null : (int) $row['width'],
			'height' => $row['height'] === null ? null : (int) $row['height'],
			'scope' => (string) $row['scope'],
			'tags' => (string) ($row['tags'] ?? ''),
			'uploader_id' => $row['uploader_id'] === null ? null : (int) $row['uploader_id'],
			'created_at' => (string) $row['created_at'],
			'variants' => $this->variants->definitions(),
			'referenced' => $references !== [],
			'references' => $references,
		];
	}

	/** The variant names present on disk for one row. @return array<int, string> */
	public function generated_variants(array $row): array
	{
		$generated = [];

		if (!in_array((string) $row['mime'], Media_variants::RASTER_MIME_TYPES, true)) {
			return $generated;
		}

		foreach ($this->variants->names() as $variant_name) {
			if (is_file((string) mgr_file_path($this->variant_uri((string) $row['storage_uri'], $variant_name)))) {
				$generated[] = $variant_name;
			}
		}

		return $generated;
	}

	/**
	 * The storage URI of one variant: the original's stem, the variant name, the
	 * variant's own extension, in the original's directory.
	 */
	public function variant_uri(string $storage_uri, string $variant_name): string
	{
		$directory = rtrim(dirname($storage_uri), '/');
		$stem = pathinfo($storage_uri, PATHINFO_FILENAME);
		$extension = Media_variants::target_extension($this->variant_source_type($storage_uri));

		return $directory . '/' . $stem . '.' . $variant_name . '.' . $extension;
	}

	/** The row a token names, or null. */
	private function row(string $token): ?array
	{
		$token = trim($token);
		if ($token === '') {
			return null;
		}

		return $this->CI->media_file->get_by_token($token);
	}

	/** Storage URI of every file one row owns: the original and its declared variants. */
	private function stored_uris(array $row): array
	{
		$uris = [(string) $row['storage_uri']];

		foreach ($this->variants->names() as $variant_name) {
			$variant_uri = $this->variant_uri((string) $row['storage_uri'], $variant_name);
			if (is_file((string) mgr_file_path($variant_uri))) {
				$uris[] = $variant_uri;
			}
		}

		return $uris;
	}

	/** Deletes what a failed upload already wrote, logging each failure. @param array<int, string> $uris */
	private function discard(array $uris): void
	{
		foreach ($uris as $uri) {
			$this->CI->upload_lib->delete_file($uri);
		}
	}

	/** True when the first bytes carry a PHP open tag, whatever `finfo` called the file. */
	private function carries_code(string $path): bool
	{
		$handle = fopen($path, 'rb');
		if ($handle === false) {
			return true;
		}

		$chunk = fread($handle, 2048);
		fclose($handle);

		return is_string($chunk) && preg_match(self::CODE_MARKERS, $chunk) === 1;
	}

	/** True for a storage URI whose last segment is a PHP-family file. */
	private function is_php_family(string $uri): bool
	{
		$extension = strtolower(pathinfo($uri, PATHINFO_EXTENSION));

		return in_array($extension, ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phtml', 'phps', 'phar'], true);
	}

	/** @return array<string, array<int, string>> Detected type => extensions it may carry. */
	private function allowed_types(): array
	{
		$allowed = (array) config_item('media_allowed_types');
		$normalized = [];

		foreach ($allowed as $mime => $extensions) {
			$normalized[(string) $mime] = array_map(static fn (mixed $extension): string => strtolower((string) $extension), (array) $extensions);
		}

		return $normalized;
	}

	/** Folder names are one path segment of `[a-z0-9_-]`; anything else falls back to the default. */
	private function sanitize_folder(string $folder): string
	{
		$folder = strtolower(trim($folder));
		$folder = preg_replace('/[^a-z0-9_-]+/', '-', $folder) ?? '';
		$folder = trim($folder, '-');

		if ($folder === '') {
			$folder = (string) config_item('media_default_folder');
		}

		return substr($folder, 0, 100);
	}

	/** Scope names land in a path and in the quota map: one segment, nothing else. */
	private function sanitize_scope(string $scope): string
	{
		$scope = strtolower(trim($scope));
		$scope = preg_replace('/[^a-z0-9_-]+/', '-', $scope) ?? '';
		$scope = trim($scope, '-');

		return substr($scope === '' ? 'default' : $scope, 0, 50);
	}

	/** Tags are one comma-separated line, so a search can match any of them. */
	private function sanitize_tags(mixed $tags): ?string
	{
		if (is_array($tags)) {
			$tags = implode(',', array_map(static fn (mixed $tag): string => (string) $tag, $tags));
		}

		if (!is_string($tags)) {
			return null;
		}

		$parts = array_filter(array_map('trim', explode(',', $tags)), static fn (string $tag): bool => $tag !== '');

		return $parts === [] ? null : substr(implode(',', array_unique($parts)), 0, 255);
	}

	/** Storage root with a trailing slash. */
	private function storage_root(): string
	{
		$root = trim((string) config_item('media_storage_root'), '/');

		return ($root === '' ? 'private/media/library' : $root) . '/';
	}

	/** The type a variant of this stored file is written as, read from the row's own name. */
	private function variant_source_type(string $storage_uri): string
	{
		$extension = strtolower(pathinfo($storage_uri, PATHINFO_EXTENSION));

		return match ($extension) {
			'png' => 'image/png',
			'webp' => 'image/webp',
			default => 'image/jpeg',
		};
	}

	/**
	 * Reads the module defaults and lets the project's own file win, because
	 * `load->config()` resolves against the dispatching module and answers
	 * nothing when another module calls this library.
	 */
	private function load_config(): void
	{
		$defaults = $this->CI->config->read('media', 'media', true) ?? [];
		$project = $this->CI->config->read('media', '', true) ?? [];

		foreach ([...$defaults, ...$project] as $name => $value) {
			$this->CI->config->set_item($name, $value);
		}
	}

	/** @return array{ok: false, code: int, message: string} */
	private function failure(int $code, string $message): array
	{
		return ['ok' => false, 'code' => $code, 'message' => $message];
	}
}
