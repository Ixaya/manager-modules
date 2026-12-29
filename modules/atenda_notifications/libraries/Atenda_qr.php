<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * QR codes for the ticket email, without a package: byte mode, error
 * correction level M, versions 1 to 10 (up to 213 bytes — a ticket URL or a
 * ticket code, which is all the email carries).
 *
 * The output is a PNG built with GD, or the raw module matrix for tests.
 */
final class Atenda_qr
{
	/** Data bytes that fit, per version at level M: 1 => 16 … 10 => 216. */
	private const DATA_CODEWORDS = [
		1 => 16, 2 => 28, 3 => 44, 4 => 64, 5 => 86,
		6 => 108, 7 => 124, 8 => 154, 9 => 182, 10 => 216,
	];

	/** Per version: [ec codewords per block, blocks in group 1, data in group 1, blocks in group 2, data in group 2]. */
	private const BLOCKS = [
		1 => [10, 1, 16, 0, 0],
		2 => [16, 1, 28, 0, 0],
		3 => [26, 1, 44, 0, 0],
		4 => [18, 2, 32, 0, 0],
		5 => [24, 2, 43, 0, 0],
		6 => [16, 4, 27, 0, 0],
		7 => [18, 4, 31, 0, 0],
		8 => [22, 2, 38, 2, 39],
		9 => [22, 3, 36, 2, 37],
		10 => [26, 4, 43, 1, 44],
	];

	/** Alignment pattern centres, per version. */
	private const ALIGNMENT = [
		1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
		6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
	];

	/** @var array<int, int>|null GF(256) log table, built once */
	private static ?array $gf_log = null;
	/** @var array<int, int>|null GF(256) antilog table, built once */
	private static ?array $gf_exp = null;

	/**
	 * A PNG of the text as a QR code, at $scale pixels per module plus a quiet zone.
	 *
	 * @throws InvalidArgumentException when the text does not fit versions 1-10
	 */
	public static function png(string $text, int $scale = 8, int $margin = 4): string
	{
		$matrix = self::matrix($text);
		$size   = count($matrix);
		$pixels = ($size + 2 * $margin) * $scale;

		$image = imagecreatetruecolor($pixels, $pixels);
		if ($image === false) {
			throw new RuntimeException('Atenda_qr: GD refused to create the image.');
		}
		$white = (int) imagecolorallocate($image, 255, 255, 255);
		$black = (int) imagecolorallocate($image, 0, 0, 0);
		imagefilledrectangle($image, 0, 0, $pixels, $pixels, $white);

		foreach ($matrix as $row => $columns) {
			foreach ($columns as $column => $dark) {
				if ($dark === 0) {
					continue;
				}
				$x = ($column + $margin) * $scale;
				$y = ($row + $margin) * $scale;
				imagefilledrectangle($image, $x, $y, $x + $scale - 1, $y + $scale - 1, $black);
			}
		}

		ob_start();
		imagepng($image);
		$png = (string) ob_get_clean();

		return $png;
	}

	/**
	 * The QR module matrix: 1 is dark, 0 is light, indexed [$row][$column].
	 *
	 * @return list<list<int>>
	 * @throws InvalidArgumentException when the text does not fit versions 1-10
	 */
	public static function matrix(string $text): array
	{
		$version = self::version_for(strlen($text));
		$codewords = self::codewords($text, $version);
		$size = 17 + 4 * $version;

		[$modules, $reserved] = self::function_patterns($version, $size);
		$modules = self::place_data($modules, $reserved, self::interleave($codewords, $version), $size);

		$mask = self::best_mask($modules, $reserved, $version, $size);
		$masked = self::apply_mask($modules, $reserved, $mask, $size);
		self::write_format($masked, $mask, $size);
		if ($version >= 7) {
			self::write_version($masked, $version, $size);
		}

		return $masked;
	}

	/**
	 * The matrix with a fixed mask instead of the best-scoring one: deterministic
	 * output for tests and for comparing against another encoder.
	 *
	 * @return list<list<int>>
	 * @throws InvalidArgumentException when the text does not fit versions 1-10
	 */
	public static function masked_matrix(string $text, int $mask): array
	{
		if ($mask < 0 || $mask > 7) {
			throw new InvalidArgumentException('Atenda_qr: mask must be 0-7, got ' . $mask);
		}

		$version   = self::version_for(strlen($text));
		$codewords = self::codewords($text, $version);
		$size      = 17 + 4 * $version;

		[$modules, $reserved] = self::function_patterns($version, $size);
		$modules = self::place_data($modules, $reserved, self::interleave($codewords, $version), $size);
		$masked  = self::apply_mask($modules, $reserved, $mask, $size);
		self::write_format($masked, $mask, $size);
		if ($version >= 7) {
			self::write_version($masked, $version, $size);
		}

		return $masked;
	}

	/** The smallest version at level M that holds $length bytes. */
	private static function version_for(int $length): int
	{
		foreach (self::DATA_CODEWORDS as $version => $capacity) {
			$header_bits = 4 + ($version < 10 ? 8 : 16);
			if ((int) floor(($capacity * 8 - $header_bits) / 8) >= $length) {
				return $version;
			}
		}

		throw new InvalidArgumentException(
			'Atenda_qr: ' . $length . ' bytes do not fit a version 10-M code (213 max).'
		);
	}

	/**
	 * Data codewords: mode, length, bytes, terminator and the 0xEC/0x11 pad.
	 *
	 * @return list<int>
	 */
	private static function codewords(string $text, int $version): array
	{
		$bits = '0100';
		$bits .= $version < 10 ? str_pad(decbin(strlen($text)), 8, '0', STR_PAD_LEFT) : str_pad(decbin(strlen($text)), 16, '0', STR_PAD_LEFT);
		for ($i = 0; $i < strlen($text); $i++) {
			$bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
		}

		$capacity = self::DATA_CODEWORDS[$version] * 8;
		$bits .= str_repeat('0', min(4, $capacity - strlen($bits)));
		if (strlen($bits) % 8 !== 0) {
			$bits .= str_repeat('0', 8 - strlen($bits) % 8);
		}

		$codewords = [];
		foreach (str_split($bits, 8) as $byte) {
			$codewords[] = (int) bindec($byte);
		}
		$pad = [0xEC, 0x11];
		$i = 0;
		while (count($codewords) < self::DATA_CODEWORDS[$version]) {
			$codewords[] = $pad[$i % 2];
			$i++;
		}

		return $codewords;
	}

	/**
	 * Split into blocks, append Reed-Solomon parity, then interleave as the spec orders it.
	 *
	 * @param list<int> $codewords
	 * @return list<int>
	 */
	private static function interleave(array $codewords, int $version): array
	{
		[$ec_length, $blocks_first, $data_first, $blocks_second, $data_second] = self::BLOCKS[$version];

		$blocks = [];
		$offset = 0;
		foreach ([[$blocks_first, $data_first], [$blocks_second, $data_second]] as [$block_count, $data_length]) {
			for ($i = 0; $i < $block_count; $i++) {
				$data = array_slice($codewords, $offset, $data_length);
				$offset += $data_length;
				$blocks[] = ['data' => $data, 'ec' => self::reed_solomon($data, $ec_length)];
			}
		}

		$interleaved = [];
		$longest = max(array_map(static fn (array $block): int => count($block['data']), $blocks));
		for ($i = 0; $i < $longest; $i++) {
			foreach ($blocks as $block) {
				if (isset($block['data'][$i])) {
					$interleaved[] = $block['data'][$i];
				}
			}
		}
		for ($i = 0; $i < $ec_length; $i++) {
			foreach ($blocks as $block) {
				$interleaved[] = $block['ec'][$i];
			}
		}

		return $interleaved;
	}

	/**
	 * Reed-Solomon parity codewords for one block over GF(256), primitive 0x11D.
	 *
	 * @param list<int> $data
	 * @return list<int>
	 */
	private static function reed_solomon(array $data, int $ec_length): array
	{
		self::build_gf_tables();

		$generator = [1];
		for ($i = 0; $i < $ec_length; $i++) {
			$next = array_fill(0, count($generator) + 1, 0);
			foreach ($generator as $index => $coefficient) {
				$next[$index] ^= $coefficient;
				$next[$index + 1] ^= self::gf_multiply($coefficient, self::$gf_exp[$i]);
			}
			$generator = $next;
		}

		$remainder = array_fill(0, $ec_length, 0);
		foreach ($data as $byte) {
			$factor = $byte ^ $remainder[0];
			array_shift($remainder);
			$remainder[] = 0;
			for ($i = 0; $i < $ec_length; $i++) {
				$remainder[$i] ^= self::gf_multiply($generator[$i + 1], $factor);
			}
		}

		return $remainder;
	}

	private static function build_gf_tables(): void
	{
		if (self::$gf_exp !== null) {
			return;
		}

		$exp = [];
		$log = [];
		$value = 1;
		for ($i = 0; $i < 255; $i++) {
			$exp[$i] = $value;
			$log[$value] = $i;
			$value <<= 1;
			if (($value & 0x100) !== 0) {
				$value ^= 0x11D;
			}
		}
		$exp[255] = $exp[0];

		self::$gf_exp = $exp;
		self::$gf_log = $log;
	}

	private static function gf_multiply(int $a, int $b): int
	{
		if ($a === 0 || $b === 0) {
			return 0;
		}

		return self::$gf_exp[(self::$gf_log[$a] + self::$gf_log[$b]) % 255];
	}

	/**
	 * Finder patterns, separators, timing, alignment, the dark module and the
	 * reserved areas format/version information occupy.
	 *
	 * @return array{0: list<list<int>>, 1: list<list<int>>}
	 */
	private static function function_patterns(int $version, int $size): array
	{
		$modules  = array_fill(0, $size, array_fill(0, $size, 0));
		$reserved = array_fill(0, $size, array_fill(0, $size, 0));

		$finder = static function (int $row, int $column) use (&$modules, &$reserved): void {
			for ($i = -1; $i <= 7; $i++) {
				for ($j = -1; $j <= 7; $j++) {
					$r = $row + $i;
					$c = $column + $j;
					if ($r < 0 || $c < 0 || $r >= count($modules) || $c >= count($modules)) {
						continue;
					}
					$reserved[$r][$c] = 1;
					$in_ring = ($i >= 0 && $i <= 6 && ($j === 0 || $j === 6))
						|| ($j >= 0 && $j <= 6 && ($i === 0 || $i === 6));
					$in_core = $i >= 2 && $i <= 4 && $j >= 2 && $j <= 4;
					$modules[$r][$c] = ($in_ring || $in_core) ? 1 : 0;
				}
			}
		};

		$finder(0, 0);
		$finder(0, $size - 7);
		$finder($size - 7, 0);

		for ($i = 8; $i < $size - 8; $i++) {
			$modules[6][$i] = $i % 2 === 0 ? 1 : 0;
			$modules[$i][6] = $i % 2 === 0 ? 1 : 0;
			$reserved[6][$i] = 1;
			$reserved[$i][6] = 1;
		}

		$centres = self::ALIGNMENT[$version];
		$last = count($centres) - 1;
		foreach ($centres as $row_index => $row) {
			foreach ($centres as $column_index => $column) {
				$at_finder = ($row_index === 0 && $column_index === 0)
					|| ($row_index === 0 && $column_index === $last)
					|| ($row_index === $last && $column_index === 0);
				if ($at_finder) {
					continue;
				}
				for ($i = -2; $i <= 2; $i++) {
					for ($j = -2; $j <= 2; $j++) {
						$r = $row + $i;
						$c = $column + $j;
						$reserved[$r][$c] = 1;
						$ring = max(abs($i), abs($j));
						$modules[$r][$c] = ($ring === 2 || $ring === 0) ? 1 : 0;
					}
				}
			}
		}

		// the dark module and the format-information strips
		for ($i = 0; $i < 9; $i++) {
			$reserved[8][$i] = 1;
			$reserved[$i][8] = 1;
		}
		for ($i = 0; $i < 8; $i++) {
			$reserved[8][$size - 1 - $i] = 1;
			$reserved[$size - 1 - $i][8] = 1;
		}
		$modules[$size - 8][8] = 1;
		$reserved[$size - 8][8] = 1;

		if ($version >= 7) {
			for ($i = 0; $i < 6; $i++) {
				for ($j = 0; $j < 3; $j++) {
					$reserved[$i][$size - 11 + $j] = 1;
					$reserved[$size - 11 + $j][$i] = 1;
				}
			}
		}

		return [$modules, $reserved];
	}

	/**
	 * The zigzag placement from the bottom-right corner, skipping function modules.
	 *
	 * @param list<list<int>> $modules
	 * @param list<list<int>> $reserved
	 * @param list<int>       $codewords
	 * @return list<list<int>>
	 */
	private static function place_data(array $modules, array $reserved, array $codewords, int $size): array
	{
		$bits = '';
		foreach ($codewords as $codeword) {
			$bits .= str_pad(decbin($codeword), 8, '0', STR_PAD_LEFT);
		}

		$index = 0;
		$column = $size - 1;
		$upward = true;
		while ($column > 0) {
			if ($column === 6) {
				$column--;
			}
			for ($step = 0; $step < $size; $step++) {
				$row = $upward ? $size - 1 - $step : $step;
				foreach ([0, 1] as $offset) {
					$c = $column - $offset;
					if ($reserved[$row][$c] === 1) {
						continue;
					}
					$modules[$row][$c] = $index < strlen($bits) ? (int) $bits[$index] : 0;
					$index++;
				}
			}
			$upward = !$upward;
			$column -= 2;
		}

		return $modules;
	}

	/**
	 * @param list<list<int>> $modules
	 * @param list<list<int>> $reserved
	 * @return list<list<int>>
	 */
	private static function apply_mask(array $modules, array $reserved, int $mask, int $size): array
	{
		for ($row = 0; $row < $size; $row++) {
			for ($column = 0; $column < $size; $column++) {
				if ($reserved[$row][$column] === 1) {
					continue;
				}
				$invert = match ($mask) {
					0 => ($row + $column) % 2 === 0,
					1 => $row % 2 === 0,
					2 => $column % 3 === 0,
					3 => ($row + $column) % 3 === 0,
					4 => (intdiv($row, 2) + intdiv($column, 3)) % 2 === 0,
					5 => ($row * $column) % 2 + ($row * $column) % 3 === 0,
					6 => (($row * $column) % 2 + ($row * $column) % 3) % 2 === 0,
					7 => (($row + $column) % 2 + ($row * $column) % 3) % 2 === 0,
				};
				if ($invert) {
					$modules[$row][$column] ^= 1;
				}
			}
		}

		return $modules;
	}

	/**
	 * @param list<list<int>> $modules
	 * @param list<list<int>> $reserved
	 */
	private static function best_mask(array $modules, array $reserved, int $version, int $size): int
	{
		$best = 0;
		$best_score = PHP_INT_MAX;
		for ($mask = 0; $mask < 8; $mask++) {
			$candidate = self::apply_mask($modules, $reserved, $mask, $size);
			self::write_format($candidate, $mask, $size);
			if ($version >= 7) {
				self::write_version($candidate, $version, $size);
			}
			$score = self::penalty($candidate, $size);
			if ($score < $best_score) {
				$best_score = $score;
				$best = $mask;
			}
		}

		return $best;
	}

	/**
	 * @param list<list<int>> $modules
	 */
	private static function write_format(array &$modules, int $mask, int $size): void
	{
		// level M is 00; the 15-bit sequence is BCH(15,5) masked with 0x5412
		$data = (0b00 << 3) | $mask;
		$value = $data << 10;
		for ($i = 14; $i >= 10; $i--) {
			if ((($value >> $i) & 1) === 1) {
				$value ^= 0x537 << ($i - 10);
			}
		}
		$bits = (($data << 10) | $value) ^ 0x5412;

		for ($i = 0; $i < 15; $i++) {
			$bit = ($bits >> $i) & 1;
			// vertical strip, column 8
			if ($i < 6) {
				$modules[$i][8] = $bit;
			} elseif ($i < 8) {
				$modules[$i + 1][8] = $bit;
			} else {
				$modules[$size - 15 + $i][8] = $bit;
			}
			// horizontal strip, row 8
			if ($i < 8) {
				$modules[8][$size - 1 - $i] = $bit;
			} elseif ($i === 8) {
				$modules[8][7] = $bit;
			} else {
				$modules[8][14 - $i] = $bit;
			}
		}
	}

	/**
	 * @param list<list<int>> $modules
	 */
	private static function write_version(array &$modules, int $version, int $size): void
	{
		$value = $version << 12;
		for ($i = 17; $i >= 12; $i--) {
			if ((($value >> $i) & 1) === 1) {
				$value ^= 0x1F25 << ($i - 12);
			}
		}
		$bits = ($version << 12) | $value;

		for ($i = 0; $i < 18; $i++) {
			$bit = ($bits >> $i) & 1;
			$modules[intdiv($i, 3)][$size - 11 + $i % 3] = $bit;
			$modules[$size - 11 + $i % 3][intdiv($i, 3)] = $bit;
		}
	}

	/**
	 * The four penalty rules of the specification, summed.
	 *
	 * @param list<list<int>> $modules
	 */
	private static function penalty(array $modules, int $size): int
	{
		$score = 0;

		$runs = static function (array $line) use (&$score): void {
			$run = 1;
			for ($i = 1; $i < count($line); $i++) {
				if ($line[$i] === $line[$i - 1]) {
					$run++;
					continue;
				}
				if ($run >= 5) {
					$score += 3 + ($run - 5);
				}
				$run = 1;
			}
			if ($run >= 5) {
				$score += 3 + ($run - 5);
			}
		};

		for ($row = 0; $row < $size; $row++) {
			$runs($modules[$row]);
		}
		for ($column = 0; $column < $size; $column++) {
			$line = [];
			for ($row = 0; $row < $size; $row++) {
				$line[] = $modules[$row][$column];
			}
			$runs($line);
		}

		for ($row = 0; $row < $size - 1; $row++) {
			for ($column = 0; $column < $size - 1; $column++) {
				$first = $modules[$row][$column];
				if ($first === $modules[$row][$column + 1]
					&& $first === $modules[$row + 1][$column]
					&& $first === $modules[$row + 1][$column + 1]) {
					$score += 3;
				}
			}
		}

		$pattern_a = [1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0];
		$pattern_b = [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1];
		$matches = static function (array $line, array $pattern): bool {
			foreach ($pattern as $index => $value) {
				if ($line[$index] !== $value) {
					return false;
				}
			}

			return true;
		};
		for ($row = 0; $row < $size; $row++) {
			for ($column = 0; $column <= $size - 11; $column++) {
				$slice = array_slice($modules[$row], $column, 11);
				if ($matches($slice, $pattern_a) || $matches($slice, $pattern_b)) {
					$score += 40;
				}
			}
		}
		for ($column = 0; $column < $size; $column++) {
			for ($row = 0; $row <= $size - 11; $row++) {
				$slice = [];
				for ($i = 0; $i < 11; $i++) {
					$slice[] = $modules[$row + $i][$column];
				}
				if ($matches($slice, $pattern_a) || $matches($slice, $pattern_b)) {
					$score += 40;
				}
			}
		}

		$dark = 0;
		foreach ($modules as $row) {
			$dark += array_sum($row);
		}
		$percent = $dark / ($size * $size);
		$deviation = (int) (abs($percent * 100 - 50) / 5);
		$score += $deviation * 10;

		return $score;
	}
}
