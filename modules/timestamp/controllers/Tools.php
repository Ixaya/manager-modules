<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The two commands an operator runs without a browser: stamp a file, and check
 * a stored seal.
 *
 * Neither asks for a user. Shell access is the authority for an unattended run,
 * and the row keeps `actor_id` null so the record says a machine did it rather
 * than naming somebody who was not there.
 *
 * @property Timestamp_lib $timestamp_lib
 */
class Tools extends APP_Cli_Controller
{
	public function __construct()
	{
		parent::__construct();

		$this->load->library('timestamp/timestamp_lib');
	}

	/** Stamps the given file's digest and prints the seal it stored. */
	public function stamp(string $file = ''): void
	{
		$file = trim($file);

		if ($file === '' || !is_file($file) || !is_readable($file)) {
			throw new RuntimeException('usage: timestamp/tools/stamp <file>');
		}

		$contents = file_get_contents($file);

		if (!is_string($contents)) {
			throw new RuntimeException("timestamp: {$file} could not be read.");
		}

		$digest = hash($this->timestamp_lib->algorithm()->value, $contents);

		echo json_encode(
			$this->timestamp_lib->stamp(null, $digest),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
		) . PHP_EOL;
	}

	/** Re-reads one seal and exits 1 when its token no longer holds. */
	public function verify(string $id = ''): void
	{
		$id = trim($id);

		if ($id === '' || !ctype_digit($id)) {
			throw new RuntimeException('usage: timestamp/tools/verify <id>');
		}

		$seal = $this->timestamp_lib->verify(null, (int) $id);

		if ($seal === null) {
			throw new RuntimeException("timestamp: there is no seal {$id}.");
		}

		echo json_encode($seal, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;

		if ($seal['verification']['verified'] !== true) {
			throw new RuntimeException("timestamp: the seal {$id} does not hold ({$seal['verification']['reason']}).");
		}
	}
}
