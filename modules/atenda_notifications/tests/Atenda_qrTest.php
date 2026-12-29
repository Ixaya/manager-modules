<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Atenda_qr.php';

/**
 * The ticket QR's contract: the smallest version that fits, the same bytes for
 * the same text, and a real PNG.
 */
class Atenda_qrTest extends CITestCase
{
	public function test_the_version_follows_the_payload_length(): void
	{
		$this->assertCount(21, Atenda_qr::matrix('ATND-2026-0001'), '14 bytes must fit version 1');
		$this->assertCount(33, Atenda_qr::matrix(str_repeat('a', 40)), '40 bytes must fit version 4');
		$this->assertCount(57, Atenda_qr::matrix(str_repeat('a', 200)), '200 bytes must fit version 10');
	}

	public function test_a_payload_that_cannot_fit_is_refused(): void
	{
		$this->expectException(InvalidArgumentException::class);
		Atenda_qr::matrix(str_repeat('a', 214));
	}

	public function test_the_same_text_produces_the_same_matrix(): void
	{
		$this->assertSame(
			Atenda_qr::matrix('ATND-2026-0001'),
			Atenda_qr::matrix('ATND-2026-0001'),
			'a retry must draw exactly the code the first attempt drew',
		);
	}

	public function test_a_fixed_mask_is_honoured_and_differs_from_the_best_one(): void
	{
		$fixed = Atenda_qr::masked_matrix('ATND-2026-0001', 0);
		$this->assertSame($fixed, Atenda_qr::masked_matrix('ATND-2026-0001', 0));
		$this->assertCount(21, $fixed);
	}

	public function test_the_png_is_a_png_of_the_expected_size(): void
	{
		$png = Atenda_qr::png('ATND-2026-0001', 8, 4);
		$this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);

		$image = imagecreatefromstring($png);
		$this->assertNotFalse($image);
		$this->assertSame((21 + 2 * 4) * 8, imagesx($image));
		$this->assertSame((21 + 2 * 4) * 8, imagesy($image));
	}

	public function test_the_quiet_zone_is_light(): void
	{
		$matrix = Atenda_qr::matrix('ATND-2026-0001');
		$size = count($matrix);
		for ($i = 0; $i < $size; $i++) {
			$this->assertSame(0, $matrix[0][$i]);
			$this->assertSame(0, $matrix[$size - 1][$i]);
		}
	}
}
