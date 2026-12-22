<?php

require_once __DIR__ . '/../libraries/Sessions_device.php';

/**
 * The label is the whole point of the column: it has to be short, true, and
 * honest about what it cannot recognize.
 */
final class Sessions_deviceTest extends CITestCase
{
	public function test_labels_the_browsers_people_actually_use(): void
	{
		$device = new Sessions_device();

		$this->assertSame('Chrome on macOS', $device->label(
			'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'
		));
		$this->assertSame('Safari on iPhone', $device->label(
			'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1'
		));
		$this->assertSame('Firefox on Windows', $device->label(
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:132.0) Gecko/20100101 Firefox/132.0'
		));
	}

	public function test_a_browser_whose_agent_contains_another_is_not_confused(): void
	{
		$device = new Sessions_device();

		// Chrome and Edge both carry "Safari/" and "Chrome/"; the more specific family wins.
		$this->assertSame('Edge on Windows', $device->label(
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0'
		));
		$this->assertSame('Chrome on Android', $device->label(
			'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36'
		));
	}

	public function test_an_unknown_agent_says_so_instead_of_guessing(): void
	{
		$device = new Sessions_device();

		$this->assertSame(Sessions_device::UNKNOWN, $device->label('PHPUnit'));
		$this->assertSame(Sessions_device::UNKNOWN, $device->label(''));
		$this->assertFalse($device->is_known('curl/8.5.0'));
		$this->assertTrue($device->is_known('Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Firefox/132.0'));
	}

	public function test_a_known_browser_on_an_unknown_platform_keeps_the_browser(): void
	{
		$this->assertSame('Firefox', (new Sessions_device())->label('Mozilla/5.0 Firefox/132.0'));
	}
}
