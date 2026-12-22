<?php

/**
 * The headers a stored file is served with: its own detected type, inline only
 * for raster images, and `nosniff` on every answer.
 */
final class Media_serveTest extends CITestCase
{
	private Media_serve $serve;

	protected function setUp(): void
	{
		parent::setUp();

		$this->serve = new Media_serve(600);
	}

	public function test_a_png_is_served_inline_with_its_own_type_and_nosniff(): void
	{
		$headers = $this->serve->headers('foto.png', 'image/png', 2048);

		$this->assertSame('image/png', $headers['Content-Type']);
		$this->assertStringStartsWith('inline;', $headers['Content-Disposition']);
		$this->assertSame('nosniff', $headers['X-Content-Type-Options']);
		$this->assertSame('2048', $headers['Content-Length']);
		$this->assertSame('private, max-age=600', $headers['Cache-Control']);
	}

	public function test_every_non_raster_type_is_an_attachment_named_after_the_file(): void
	{
		$headers = $this->serve->headers('informe.pdf', 'application/pdf', 10);

		$this->assertSame('application/pdf', $headers['Content-Type']);
		$this->assertStringStartsWith('attachment;', $headers['Content-Disposition']);
		$this->assertStringContainsString('filename="informe.pdf"', $headers['Content-Disposition']);
		$this->assertStringContainsString("filename*=UTF-8''informe.pdf", $headers['Content-Disposition']);
		$this->assertSame('nosniff', $headers['X-Content-Type-Options']);
	}

	public function test_a_forced_download_sends_even_an_image_as_an_attachment(): void
	{
		$headers = $this->serve->headers('foto.png', 'image/png', 10, force_attachment: true);

		$this->assertStringStartsWith('attachment;', $headers['Content-Disposition']);
	}

	public function test_a_name_cannot_break_out_of_the_header(): void
	{
		$headers = $this->serve->headers("in\"forme\r\nX-Evil: 1.txt", 'text/plain', 10);

		$this->assertStringNotContainsString("\r", $headers['Content-Disposition']);
		$this->assertStringNotContainsString("\n", $headers['Content-Disposition']);
		$this->assertStringNotContainsString('"informe', $headers['Content-Disposition']);
	}

	public function test_a_variant_is_named_after_the_file_with_the_variant_extension(): void
	{
		$this->assertSame('foto.jpg', $this->serve->variant_name('foto.png', 'jpg'));
		$this->assertSame('informe-final.webp', $this->serve->variant_name('informe-final.pdf', 'webp'));
	}
}
