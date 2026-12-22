<?php

/**
 * The declared variants against the files that end up on disk: each one is
 * exactly the width and height the configuration declares, whatever the aspect
 * ratio of the source.
 */
final class Media_variantsTest extends CITestCase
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

	public function test_every_declared_variant_lands_at_its_exact_declared_size(): void
	{
		// A 900x400 source: three declared box, each with another aspect ratio.
		$stored = $this->upload('banner.png', self::image_fixture(900, 400, 'png', 'image/png'));
		$this->assertTrue($stored['ok'], $stored['message']);

		$definitions = $this->media->present($this->row((string) $stored['file']['token']))['variants'];
		$this->assertNotEmpty($definitions);

		foreach ($definitions as $name => $definition) {
			$path = (string) mgr_file_path($this->media->variant_uri($this->storage_uri_of((string) $stored['file']['token']), (string) $name));

			$this->assertFileExists($path, "variant {$name} was not written");

			$size = getimagesize($path);
			$this->assertIsArray($size, "variant {$name} is not an image");
			$this->assertSame((int) $definition['width'], (int) $size[0], "variant {$name} width");
			$this->assertSame((int) $definition['height'], (int) $size[1], "variant {$name} height");
		}
	}

	public function test_a_portrait_source_is_cropped_and_a_wide_one_is_fitted_to_the_same_box(): void
	{
		$portrait = $this->upload('cartel.png', self::image_fixture(300, 900, 'png', 'image/png'));
		$wide = $this->upload('panorama.png', self::image_fixture(1600, 300, 'png', 'image/png'));
		$this->assertTrue($portrait['ok'], $portrait['message']);
		$this->assertTrue($wide['ok'], $wide['message']);

		foreach ([[$portrait, 'thumb'], [$wide, 'thumb']] as [$stored, $variant]) {
			$definition = $this->definition($variant);
			$path = (string) mgr_file_path($this->media->variant_uri($this->storage_uri_of((string) $stored['file']['token']), $variant));
			$size = getimagesize($path);

			$this->assertIsArray($size);
			$this->assertSame((int) $definition['width'], (int) $size[0]);
			$this->assertSame((int) $definition['height'], (int) $size[1]);
		}
	}

	public function test_a_jpeg_source_keeps_jpeg_variants_and_a_gif_lands_as_jpeg(): void
	{
		$jpeg = $this->upload('foto.jpg', self::image_fixture(640, 480, 'jpg', 'image/jpeg'));
		$gif = $this->upload('animacion.gif', self::image_fixture(320, 240, 'gif', 'image/gif'));
		$this->assertTrue($jpeg['ok'], $jpeg['message']);
		$this->assertTrue($gif['ok'], $gif['message']);

		$jpeg_variant = (string) mgr_file_path($this->media->variant_uri($this->storage_uri_of((string) $jpeg['file']['token']), 'thumb'));
		$gif_variant = (string) mgr_file_path($this->media->variant_uri($this->storage_uri_of((string) $gif['file']['token']), 'thumb'));

		$this->assertStringEndsWith('.jpg', $jpeg_variant);
		$this->assertSame('image/jpeg', (string) mgr_detect_mime_from_file($jpeg_variant));
		$this->assertStringEndsWith('.jpg', $gif_variant);
		$this->assertSame('image/jpeg', (string) mgr_detect_mime_from_file($gif_variant));
	}

	public function test_a_document_gets_no_variants_at_all(): void
	{
		$stored = $this->upload_bytes('informe.txt', "sin variantes\n");
		$this->assertTrue($stored['ok'], $stored['message']);

		$found = $this->media->find((string) $stored['file']['token']);

		$this->assertTrue($found['ok']);
		$this->assertSame([], $found['file']['generated']);

		$delivery = $this->media->delivery((string) $stored['file']['token'], 'thumb');
		$this->assertFalse($delivery['ok']);
		$this->assertSame(404, $delivery['code']);
	}

	/** @return array{width: int, height: int, crop: bool, quality: int} */
	private function definition(string $variant): array
	{
		$definitions = (array) config_item('media_variants');
		$definition = $definitions[$variant] ?? null;

		$this->assertIsArray($definition, "variant {$variant} is not declared");

		return [
			'width' => (int) $definition['width'],
			'height' => (int) $definition['height'],
			'crop' => (bool) $definition['crop'],
			'quality' => (int) $definition['quality'],
		];
	}

	private function row(string $token): array
	{
		$row = get_instance()->media_file->get_by_token($token);

		$this->assertIsArray($row);

		return $row;
	}

	private function storage_uri_of(string $token): string
	{
		return (string) $this->row($token)['storage_uri'];
	}

	private function upload(string $name, string $source_path): array
	{
		return $this->upload_bytes($name, (string) file_get_contents($source_path));
	}

	private function upload_bytes(string $name, string $bytes): array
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

		$result = $this->media->upload(self::UPLOAD_FIELD);

		unset($_FILES[self::UPLOAD_FIELD]);
		@unlink($path);

		return $result;
	}

	private static function image_fixture(int $width, int $height, string $encoder, string $mime): string
	{
		$path = (string) tempnam(sys_get_temp_dir(), 'media-src-');

		$image = imagecreatetruecolor($width, $height);
		$colour = (int) imagecolorallocate($image, 200, 40, 40);
		imagefilledrectangle($image, 0, 0, $width, $height, $colour);
		imagefilledrectangle($image, 0, 0, (int) ($width / 2), (int) ($height / 2), (int) imagecolorallocate($image, 20, 120, 200));

		match ($encoder) {
			'jpg' => imagejpeg($image, $path, 90),
			'gif' => imagegif($image, $path),
			'webp' => imagewebp($image, $path, 90),
			default => imagepng($image, $path),
		};

		imagedestroy($image);

		return $path;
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
}
