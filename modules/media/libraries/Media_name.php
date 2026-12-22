<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The name a file is shown and downloaded under: bounded ASCII, and its
 * extension taken from the content the server detected, never from the one the
 * caller sent.
 */
final class Media_name
{
	/** Longest display name kept, extension included. */
	public const MAX_LENGTH = 120;

	private const FALLBACK_STEM = 'file';

	/** Latin accents folded before the ASCII filter, so a Spanish name keeps its letters. */
	private const TRANSLITERATION = [
		'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a',
		'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
		'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
		'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
		'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
		'ñ' => 'n', 'ç' => 'c', 'ý' => 'y', 'ÿ' => 'y',
		'Á' => 'A', 'À' => 'A', 'Ä' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Å' => 'A',
		'É' => 'E', 'È' => 'E', 'Ë' => 'E', 'Ê' => 'E',
		'Í' => 'I', 'Ì' => 'I', 'Ï' => 'I', 'Î' => 'I',
		'Ó' => 'O', 'Ò' => 'O', 'Ö' => 'O', 'Ô' => 'O', 'Õ' => 'O',
		'Ú' => 'U', 'Ù' => 'U', 'Ü' => 'U', 'Û' => 'U',
		'Ñ' => 'N', 'Ç' => 'C', 'Ý' => 'Y',
	];

	/**
	 * Sanitizes a caller-supplied name against the content the server detected.
	 *
	 * @param array<string, array<int, string>> $allowed_types Detected type => extensions it may carry.
	 */
	public static function sanitize(string $original_name, string $detected_mime, array $allowed_types): string
	{
		$extension = self::extension_for($detected_mime, $allowed_types);

		$stem = pathinfo(basename($original_name), PATHINFO_FILENAME);
		$stem = strtr($stem, self::TRANSLITERATION);

		if (preg_match('/[^\x20-\x7e]/', $stem) === 1 && function_exists('iconv')) {
			$transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $stem);
			if (is_string($transliterated) && $transliterated !== '') {
				$stem = $transliterated;
			}
		}

		$stem = preg_replace('/[^A-Za-z0-9._-]+/', '-', $stem) ?? '';
		$stem = preg_replace('/-{2,}/', '-', $stem) ?? '';
		$stem = trim($stem, '.-');

		if ($stem === '') {
			$stem = self::FALLBACK_STEM;
		}

		$room = self::MAX_LENGTH - ($extension === '' ? 0 : strlen($extension) + 1);
		$stem = rtrim(substr($stem, 0, $room), '.-');

		if ($stem === '') {
			$stem = self::FALLBACK_STEM;
		}

		return $extension === '' ? $stem : $stem . '.' . $extension;
	}

	/**
	 * First extension a detected type may carry, or '' when it carries none.
	 *
	 * @param array<string, array<int, string>> $allowed_types
	 */
	public static function extension_for(string $detected_mime, array $allowed_types): string
	{
		$extensions = $allowed_types[$detected_mime] ?? [];

		return isset($extensions[0]) ? (string) $extensions[0] : '';
	}
}
