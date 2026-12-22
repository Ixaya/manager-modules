<?php

/**
 * The rules of the library against the project's own database and its own
 * storage root: what is refused and with which message, what a stored file is
 * called, and what a delete does when another module is still using the file.
 */
final class Media_libTest extends CITestCase
{
	private const UPLOAD_FIELD = 'file';

	private Media_lib $media;

	public static function setUpBeforeClass(): void
	{
		get_instance()->load->library('media/media_lib');
	}

	protected function setUp(): void
	{
		parent::setUp();

		self::clear_library();

		$this->media = get_instance()->media_lib;
	}

	protected function tearDown(): void
	{
		self::clear_library();

		unset($_FILES[self::UPLOAD_FIELD]);

		parent::tearDown();
	}

	public function test_an_upload_of_php_code_named_png_is_rejected_by_its_content(): void
	{
		$result = $this->upload('evil.png', "<?php echo 'pwned'; ?>\n");

		$this->assertFalse($result['ok']);
		$this->assertSame(415, $result['code']);
		$this->assertStringContainsString('The file content is not allowed', $result['message']);
		$this->assertStringContainsString('detected', $result['message']);
		$this->assertSame(0, $this->rows());
	}

	public function test_an_upload_of_a_page_named_png_is_rejected_by_its_content(): void
	{
		$result = $this->upload('photo.png', '<!doctype html><html><body><script>alert(1)</script></body></html>');

		$this->assertFalse($result['ok']);
		$this->assertSame(415, $result['code']);
		$this->assertStringContainsString('The file content is not allowed', $result['message']);
		$this->assertSame(0, $this->rows());
	}

	public function test_an_upload_of_a_type_outside_the_list_is_rejected(): void
	{
		$result = $this->upload('payload.bin', random_bytes(256));

		$this->assertFalse($result['ok']);
		$this->assertSame(415, $result['code']);
		$this->assertSame('The file type application/octet-stream is not allowed.', $result['message']);
		$this->assertSame(0, $this->rows());
	}

	public function test_an_image_whose_extension_does_not_match_its_content_is_rejected(): void
	{
		$png = self::png_fixture(20, 20);

		$result = $this->upload('photo.pdf', (string) file_get_contents($png));

		$this->assertFalse($result['ok']);
		$this->assertSame(415, $result['code']);
		$this->assertStringContainsString('does not match its content (detected image/png)', $result['message']);
		$this->assertSame(0, $this->rows());
	}

	public function test_an_upload_larger_than_the_configured_size_is_rejected(): void
	{
		$config = get_instance()->config;
		$previous = config_item('media_max_bytes');
		$config->set_item('media_max_bytes', 32);

		try {
			$result = $this->upload('note.txt', str_repeat('a', 100));
		} finally {
			$config->set_item('media_max_bytes', $previous);
		}

		$this->assertFalse($result['ok']);
		$this->assertSame(413, $result['code']);
		$this->assertSame('The file is larger than the 32 bytes allowed.', $result['message']);
		$this->assertSame(0, $this->rows());
	}

	public function test_a_stored_file_gets_a_sanitized_name_and_a_path_nobody_can_guess(): void
	{
		$png = self::png_fixture(24, 18);

		$result = $this->upload('../Acta de Reunión (1).png', (string) file_get_contents($png));

		$this->assertTrue($result['ok'], $result['message']);
		$file = $result['file'];

		$this->assertSame('Acta-de-Reunion-1.png', $file['name']);

		$row = get_instance()->media_file->get_by_token((string) $file['token']);
		$this->assertIsArray($row);
		$this->assertNotSame('Acta-de-Reunion-1.png', $row['storage_name']);
		$this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string) $file['token']);
		$this->assertMatchesRegularExpression(
			'#^private/media/library/default/[a-f0-9]{2}/[a-f0-9]{32}\.png$#',
			(string) $row['storage_uri'],
		);
		$this->assertSame([24, 18], $this->stored_size($file['token']));
	}

	public function test_renaming_keeps_the_extension_of_the_detected_content(): void
	{
		$stored = $this->upload('note.txt', "contrato firmado\n");
		$this->assertTrue($stored['ok'], $stored['message']);

		$result = $this->media->rename((string) $stored['file']['token'], 'Contrato 2026.php');

		$this->assertTrue($result['ok'], $result['message']);
		$this->assertSame('Contrato-2026.txt', $result['file']['name']);
	}

	public function test_a_referenced_file_is_not_deleted_and_the_answer_names_who_uses_it(): void
	{
		$stored = $this->upload('note.txt', "used elsewhere\n");
		$this->assertTrue($stored['ok'], $stored['message']);

		$token = (string) $stored['file']['token'];
		$this->assertTrue($this->media->add_reference($token, 'wiki', 'page', '7')['ok']);
		$this->assertTrue($this->media->add_reference($token, 'audit', 'entry', '9')['ok']);

		$refused = $this->media->delete($token);

		$this->assertFalse($refused['ok']);
		$this->assertSame(409, $refused['code']);
		$this->assertStringContainsString('referenced by audit (1), wiki (1)', $refused['message']);
		$this->assertSame([['module' => 'audit', 'total' => '1'], ['module' => 'wiki', 'total' => '1']], $this->normalize_references($refused['references'] ?? []));
		$this->assertTrue($this->media->find($token)['ok'], 'the row must still exist');
		$this->assertFileExists((string) mgr_file_path($this->storage_uri_of($token)));
	}

	public function test_forcing_the_delete_removes_the_file_its_row_and_its_references(): void
	{
		$stored = $this->upload('note.txt', "used elsewhere\n");
		$this->assertTrue($stored['ok'], $stored['message']);

		$token = (string) $stored['file']['token'];
		$this->media->add_reference($token, 'wiki', 'page', '7');
		$path = (string) mgr_file_path($this->storage_uri_of($token));

		$result = $this->media->delete($token, force: true);

		$this->assertTrue($result['ok'], $result['message']);
		$this->assertFileDoesNotExist($path);
		$this->assertFalse($this->media->find($token)['ok']);
		$this->assertSame(0, $this->reference_rows());
	}

	public function test_search_matches_the_name_the_tags_and_the_folder(): void
	{
		$this->upload('Acta de entrega.txt', "uno\n", ['folder' => 'actas', 'tags' => 'entrega,2026']);
		$this->upload('Contrato marco.txt', "dos\n", ['folder' => 'contratos', 'tags' => 'marco']);
		$this->upload('Factura 14.txt', "tres\n", ['folder' => 'facturas', 'tags' => 'enero']);

		$this->assertSame(1, $this->media->listing(['search' => 'Acta'])['total']);
		$this->assertSame(1, $this->media->listing(['search' => 'enero'])['total']);
		$this->assertSame(1, $this->media->listing(['folder' => 'contratos'])['total']);
		$this->assertSame(3, $this->media->listing()['total']);
	}

	public function test_the_quota_refuses_an_upload_that_would_exceed_it(): void
	{
		$config = get_instance()->config;
		$previous = config_item('media_quota_bytes');
		$config->set_item('media_quota_bytes', ['default' => 60]);

		try {
			$first = $this->upload('uno.txt', str_repeat('a', 40));
			$second = $this->upload('dos.txt', str_repeat('b', 40));
		} finally {
			$config->set_item('media_quota_bytes', $previous);
		}

		$this->assertTrue($first['ok'], $first['message']);
		$this->assertFalse($second['ok']);
		$this->assertSame(507, $second['code']);
		$this->assertSame('The default quota of 60 bytes would be exceeded.', $second['message']);
	}

	public function test_delivery_answers_the_three_headers_for_an_image_and_for_a_document(): void
	{
		$png = self::png_fixture(30, 30);
		$image = $this->upload('foto.png', (string) file_get_contents($png));
		$document = $this->upload('informe.txt', "informe\n");
		$this->assertTrue($image['ok'], $image['message']);
		$this->assertTrue($document['ok'], $document['message']);

		$image_delivery = $this->media->delivery((string) $image['file']['token']);
		$this->assertTrue($image_delivery['ok']);
		$this->assertFileExists($image_delivery['path']);
		$this->assertSame('image/png', $image_delivery['headers']['Content-Type']);
		$this->assertStringStartsWith('inline;', $image_delivery['headers']['Content-Disposition']);
		$this->assertSame('nosniff', $image_delivery['headers']['X-Content-Type-Options']);

		$document_delivery = $this->media->delivery((string) $document['file']['token']);
		$this->assertTrue($document_delivery['ok']);
		$this->assertSame('text/plain', $document_delivery['headers']['Content-Type']);
		$this->assertStringStartsWith('attachment;', $document_delivery['headers']['Content-Disposition']);
		$this->assertSame('nosniff', $document_delivery['headers']['X-Content-Type-Options']);

		$download = $this->media->delivery((string) $image['file']['token'], force_attachment: true);
		$this->assertTrue($download['ok']);
		$this->assertStringStartsWith('attachment;', $download['headers']['Content-Disposition']);
	}

	public function test_a_file_missing_from_the_disk_answers_404(): void
	{
		$stored = $this->upload('note.txt', "gone soon\n");
		$this->assertTrue($stored['ok'], $stored['message']);

		unlink((string) mgr_file_path($this->storage_uri_of((string) $stored['file']['token'])));

		$delivery = $this->media->delivery((string) $stored['file']['token']);

		$this->assertFalse($delivery['ok']);
		$this->assertSame(404, $delivery['code']);
	}

	/** Fakes one multipart upload and calls the library. */
	private function upload(string $name, string $bytes, array $options = []): array
	{
		$path = (string) tempnam(sys_get_temp_dir(), 'media-upload-');
		file_put_contents($path, $bytes);

		$_FILES[self::UPLOAD_FIELD] = [
			'name' => $name,
			'type' => 'application/octet-stream',
			'tmp_name' => $path,
			'error' => UPLOAD_ERR_OK,
			'size' => strlen($bytes),
		];

		$result = $this->media->upload(self::UPLOAD_FIELD, $options);

		unset($_FILES[self::UPLOAD_FIELD]);
		@unlink($path);

		return $result;
	}

	private function storage_uri_of(string $token): string
	{
		$row = get_instance()->media_file->get_by_token($token);

		$this->assertIsArray($row);

		return (string) $row['storage_uri'];
	}

	/** @return array{0: int, 1: int} */
	private function stored_size(string $token): array
	{
		$size = getimagesize((string) mgr_file_path($this->storage_uri_of($token)));

		$this->assertIsArray($size);

		return [(int) $size[0], (int) $size[1]];
	}

	/** @param array<int, array<string, mixed>> $references */
	private function normalize_references(array $references): array
	{
		return array_map(
			static fn (array $reference): array => [
				'module' => (string) $reference['module'],
				'total' => (string) $reference['total'],
			],
			$references,
		);
	}

	private function rows(): int
	{
		return (int) get_instance()->db->where('id >', 0)->count_all_results('media_file');
	}

	private function reference_rows(): int
	{
		return (int) get_instance()->db->where('id >', 0)->count_all_results('media_reference');
	}

	private static function clear_library(): void
	{
		$db = get_instance()->db;
		$db->where('id >', 0)->delete('media_reference');
		$db->where('id >', 0)->delete('media_file');

		self::delete_tree((string) mgr_file_path('private/media/library'));
	}

	private static function delete_tree(string $path): void
	{
		if (!is_dir($path)) {
			return;
		}

		foreach ((array) scandir($path) as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}

			$child = $path . '/' . $entry;
			if (is_dir($child)) {
				self::delete_tree($child);
				continue;
			}

			unlink($child);
		}

		rmdir($path);
	}

	/** A real PNG of the given size, so the content check and the dimensions are both real. */
	private static function png_fixture(int $width, int $height): string
	{
		$path = (string) tempnam(sys_get_temp_dir(), 'media-png-');

		$image = imagecreatetruecolor($width, $height);
		imagefilledrectangle($image, 0, 0, $width, $height, (int) imagecolorallocate($image, 51, 102, 204));
		imagepng($image, $path);
		imagedestroy($image);

		return $path;
	}
}
