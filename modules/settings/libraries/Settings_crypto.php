<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Settings_exception.php';

/**
 * Encrypts a secret for storage and reads it back.
 *
 * The material comes from the framework's own `encryption_key` (config.php),
 * the binary value of `CF_ENCRYPTION_KEY` that `manager/tools/generate_enc_key`
 * prints; 32 bytes are derived from it with HKDF so the module works with the
 * aes-128 and the aes-256 cipher size alike. The payload is
 * base64("v1" | iv | tag | ciphertext) with AES-256-GCM, which authenticates
 * the ciphertext: a tampered row fails instead of decrypting to garbage.
 */
final class Settings_crypto
{
	private const CIPHER = 'aes-256-gcm';

	private const VERSION = 'v1';

	private const VERSION_BYTES = 2;

	private const IV_BYTES = 12;

	private const TAG_BYTES = 16;

	private readonly string $material;

	/**
	 * @param string|null $master Defaults to the project's configured encryption key.
	 * @throws Settings_exception When the project has no encryption material.
	 */
	public function __construct(?string $master = null)
	{
		$master ??= (string) config_item('encryption_key');

		if (strlen($master) === 0) {
			throw new Settings_exception('settings_error_no_encryption_key');
		}

		$this->material = hash_hkdf('sha256', $master, 32, 'ixaya/manager-module-settings');
	}

	/** Whether the project configured a key at all — a secret write without one is refused. */
	public static function is_configured(): bool
	{
		$configured = config_item('encryption_key');

		return is_string($configured) && $configured !== '';
	}

	/** @throws Settings_exception When OpenSSL refuses the plaintext. */
	public function encrypt(string $plain_text): string
	{
		$iv = random_bytes(self::IV_BYTES);
		$tag = '';

		$cipher_text = openssl_encrypt(
			$plain_text,
			self::CIPHER,
			$this->material,
			OPENSSL_RAW_DATA,
			$iv,
			$tag,
			'',
			self::TAG_BYTES,
		);

		if ($cipher_text === false || strlen($tag) < self::TAG_BYTES) {
			throw new Settings_exception('settings_error_encrypt_failed');
		}

		return base64_encode(self::VERSION . $iv . $tag . $cipher_text);
	}

	/** @throws Settings_exception When the payload is unreadable or does not authenticate. */
	public function decrypt(string $payload): string
	{
		$raw = base64_decode($payload, true);
		$header_bytes = self::VERSION_BYTES + self::IV_BYTES + self::TAG_BYTES;

		if ($raw === false || strlen($raw) < $header_bytes || substr($raw, 0, self::VERSION_BYTES) !== self::VERSION) {
			throw new Settings_exception('settings_error_decrypt_failed', 'payload is not a v1 envelope');
		}

		$iv = substr($raw, self::VERSION_BYTES, self::IV_BYTES);
		$tag = substr($raw, self::VERSION_BYTES + self::IV_BYTES, self::TAG_BYTES);
		$cipher_text = substr($raw, $header_bytes);

		$plain_text = openssl_decrypt($cipher_text, self::CIPHER, $this->material, OPENSSL_RAW_DATA, $iv, $tag);

		if ($plain_text === false) {
			throw new Settings_exception('settings_error_decrypt_failed', 'authentication tag mismatch');
		}

		return $plain_text;
	}
}
