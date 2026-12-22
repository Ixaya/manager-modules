<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The image variants a project declares in `media_variants`, written beside the
 * original on upload. Every variant is exactly the width and height declared:
 * `crop` cover-crops, otherwise the image is fitted inside the box and padded.
 */
final class Media_variants
{
	/** Detected types a variant is generated for. */
	public const RASTER_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

	/** Largest width x height a source may have before GD is asked to decode it. */
	public const MAX_SOURCE_PIXELS = 16_777_216;

	/** @var array<string, array{width: int, height: int, crop: bool, quality: int}> */
	private array $definitions;

	/**
	 * @param array<string, mixed> $definitions Declared variants, `name => [width, height, crop, quality]`.
	 * @throws InvalidArgumentException When a declared variant cannot produce an exact box.
	 */
	public function __construct(array $definitions)
	{
		$this->definitions = self::normalize($definitions);
	}

	/** @return array<string, array{width: int, height: int, crop: bool, quality: int}> */
	public function definitions(): array
	{
		return $this->definitions;
	}

	/** @return array<int, string> */
	public function names(): array
	{
		return array_keys($this->definitions);
	}

	/** @return array{width: int, height: int, crop: bool, quality: int}|null */
	public function definition(string $name): ?array
	{
		return $this->definitions[$name] ?? null;
	}

	/** True when $mime is a type every declared variant is generated for. */
	public function is_raster_type(string $mime): bool
	{
		return in_array($mime, self::RASTER_MIME_TYPES, true) && $this->definitions !== [];
	}

	/** The detected type a variant of $mime is stored as: PNG and WebP keep theirs, the rest flatten to JPEG. */
	public static function target_type(string $mime): string
	{
		return match ($mime) {
			'image/png' => 'image/png',
			'image/webp' => 'image/webp',
			default => 'image/jpeg',
		};
	}

	/** The extension a variant of $mime is stored with. */
	public static function target_extension(string $mime): string
	{
		return match (self::target_type($mime)) {
			'image/png' => 'png',
			'image/webp' => 'webp',
			default => 'jpg',
		};
	}

	/**
	 * Writes every declared variant of a raster image into `$directory`.
	 *
	 * A variant that cannot be written is reported in `failed` and the others are
	 * kept: an unreadable source must not cost the original upload.
	 *
	 * @return array{
	 *     written: array<string, array{width: int, height: int, bytes: int, path: string}>,
	 *     failed: array<string, string>
	 * }
	 */
	public function generate(string $source_path, string $mime, string $target_stem, string $directory): array
	{
		$written = [];
		$failed = [];

		$source_size = getimagesize($source_path);
		if ($source_size === false || $source_size[0] * $source_size[1] > self::MAX_SOURCE_PIXELS) {
			return ['written' => [], 'failed' => ['*' => 'The source image cannot be decoded within the pixel ceiling.']];
		}

		$source_bytes = file_get_contents($source_path);
		$source_image = is_string($source_bytes) ? imagecreatefromstring($source_bytes) : false;
		if ($source_image === false) {
			return ['written' => [], 'failed' => ['*' => 'The source image cannot be decoded.']];
		}

		$target_type = self::target_type($mime);
		$extension = self::target_extension($mime);

		foreach ($this->definitions as $variant_name => $definition) {
			$target_path = rtrim($directory, '/') . '/' . $target_stem . '.' . $variant_name . '.' . $extension;

			if (!$this->write($source_image, $definition, $target_type, $target_path)) {
				$failed[$variant_name] = 'The variant could not be written.';
				log_message('error', __METHOD__ . ": variant {$variant_name} of {$target_stem} could not be written.");

				continue;
			}

			$size = getimagesize($target_path);
			$written[$variant_name] = [
				'width' => $size === false ? 0 : (int) $size[0],
				'height' => $size === false ? 0 : (int) $size[1],
				'bytes' => (int) (filesize($target_path) ?: 0),
				'path' => $target_path,
			];
		}

		return ['written' => $written, 'failed' => $failed];
	}

	/**
	 * Draws one variant onto an exact `width x height` canvas and encodes it.
	 *
	 * @param array{width: int, height: int, crop: bool, quality: int} $definition
	 */
	private function write(GdImage $source, array $definition, string $target_type, string $target_path): bool
	{
		$width = $definition['width'];
		$height = $definition['height'];
		$source_width = imagesx($source);
		$source_height = imagesy($source);

		$canvas = imagecreatetruecolor($width, $height);
		if ($canvas === false) {
			return false;
		}

		if ($target_type === 'image/jpeg') {
			$background = imagecolorallocate($canvas, 255, 255, 255);
		} else {
			imagealphablending($canvas, false);
			imagesavealpha($canvas, true);
			$background = imagecolorallocatealpha($canvas, 255, 255, 255, 127);
		}

		imagefilledrectangle($canvas, 0, 0, $width, $height, (int) $background);

		// crop scales past the box and the centred copy is cut by the canvas;
		// otherwise the image fits inside and the canvas is the padding.
		$scale = $definition['crop']
			? max($width / $source_width, $height / $source_height)
			: min($width / $source_width, $height / $source_height);

		$scaled_width = max(1, (int) round($source_width * $scale));
		$scaled_height = max(1, (int) round($source_height * $scale));
		$dest_x = (int) floor(($width - $scaled_width) / 2);
		$dest_y = (int) floor(($height - $scaled_height) / 2);

		imagecopyresampled($canvas, $source, $dest_x, $dest_y, 0, 0, $scaled_width, $scaled_height, $source_width, $source_height);

		$encoded = match ($target_type) {
			'image/png' => imagepng($canvas, $target_path, self::png_compression($definition['quality'])),
			'image/webp' => imagewebp($canvas, $target_path, $definition['quality']),
			default => imagejpeg($canvas, $target_path, $definition['quality']),
		};

		imagedestroy($canvas);

		return (bool) $encoded;
	}

	/** PNG is lossless: `quality` becomes the compression level, high quality meaning less compression. */
	private static function png_compression(int $quality): int
	{
		return max(0, min(9, 9 - (int) round($quality / 100 * 9)));
	}

	/**
	 * Validates the declared variants; an invalid one is a configuration error
	 * that must surface on the first request, not a silently missing thumbnail.
	 *
	 * @param array<string, mixed> $definitions
	 * @return array<string, array{width: int, height: int, crop: bool, quality: int}>
	 * @throws InvalidArgumentException
	 */
	private static function normalize(array $definitions): array
	{
		$normalized = [];

		foreach ($definitions as $name => $definition) {
			$variant_name = (string) $name;

			if (preg_match('/^[a-z][a-z0-9_]{0,31}$/', $variant_name) !== 1) {
				throw new InvalidArgumentException("media_variants: '{$variant_name}' is not a valid variant name.");
			}

			if (!is_array($definition)) {
				throw new InvalidArgumentException("media_variants: '{$variant_name}' must declare width, height, crop and quality.");
			}

			$width = (int) ($definition['width'] ?? 0);
			$height = (int) ($definition['height'] ?? 0);
			$quality = (int) ($definition['quality'] ?? 0);

			if ($width < 1 || $height < 1) {
				throw new InvalidArgumentException("media_variants: '{$variant_name}' needs a width and a height above zero.");
			}

			if ($quality < 1 || $quality > 100) {
				throw new InvalidArgumentException("media_variants: '{$variant_name}' needs a quality between 1 and 100.");
			}

			$normalized[$variant_name] = [
				'width' => $width,
				'height' => $height,
				'crop' => (bool) ($definition['crop'] ?? true),
				'quality' => $quality,
			];
		}

		return $normalized;
	}
}
