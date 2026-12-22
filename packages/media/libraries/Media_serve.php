<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The headers a stored file is served with: the detected type it was stored as,
 * inline only for raster images, and `nosniff` so a browser never re-interprets
 * the bytes as something else.
 */
final class Media_serve
{
	/** Detected types served inline; every other type is downloaded. */
	public const INLINE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

	private int $max_age;

	public function __construct(int $max_age = 3600)
	{
		$this->max_age = max(0, $max_age);
	}

	/** True for a type a browser may render in place. */
	public function is_inline_type(string $mime): bool
	{
		return in_array($mime, self::INLINE_MIME_TYPES, true);
	}

	/**
	 * Headers for one stored file or variant.
	 *
	 * @param bool $force_attachment Download even a raster image (an explicit download link).
	 * @return array<string, string>
	 */
	public function headers(string $download_name, string $mime, int $length, bool $force_attachment = false): array
	{
		$disposition = ($this->is_inline_type($mime) && !$force_attachment) ? 'inline' : 'attachment';

		return [
			'Content-Type' => $mime,
			'Content-Disposition' => $disposition . '; ' . $this->filename_params($download_name),
			'X-Content-Type-Options' => 'nosniff',
			'Content-Length' => (string) max(0, $length),
			'Cache-Control' => 'private, max-age=' . $this->max_age,
		];
	}

	/**
	 * Sends the headers and the file. Only a controller may call this: headers
	 * are a no-op under the CLI SAPI the test suite runs in.
	 *
	 * @param array<string, string> $headers
	 */
	public function send(array $headers, string $path): bool
	{
		foreach ($headers as $name => $value) {
			header($name . ': ' . $value);
		}

		return readfile($path) !== false;
	}

	/** An ASCII fallback name plus the UTF-8 `filename*`; no header byte reaches the value raw. */
	public function filename_params(string $download_name): string
	{
		$ascii_name = preg_replace('/[^\x20-\x7e]|["\\\\%;]/', '_', $download_name) ?? 'file';

		return 'filename="' . $ascii_name . '"; filename*=UTF-8\'\'' . rawurlencode($download_name);
	}

	/** The name a variant is downloaded under: the display name with the variant's own extension. */
	public function variant_name(string $display_name, string $variant_extension): string
	{
		$stem = pathinfo($display_name, PATHINFO_FILENAME);
		$stem = $stem === '' ? 'file' : $stem;

		return $stem . '.' . $variant_extension;
	}
}
