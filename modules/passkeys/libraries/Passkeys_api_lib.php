<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Passkeys_exception.php';
require_once __DIR__ . '/Passkeys_register_lib.php';
require_once __DIR__ . '/Passkeys_login_lib.php';

/**
 * The module's surface, independent of who is calling it.
 *
 * A REST client authenticated by API key and a panel screen authenticated by
 * session ask the same questions; this library answers them and returns the
 * pair (status code, body) both controllers send. Every reason maps to one
 * readable message and one status, so the browser never reads a verifier dump.
 */
class Passkeys_api_lib
{
	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
		$this->CI->load->library([
			'passkeys/passkeys_settings_lib',
			'passkeys/passkeys_register_lib',
			'passkeys/passkeys_login_lib',
		]);
	}

	/** @return array{code: int, body: array<string,mixed>} */
	public function options(object $user): array
	{
		return $this->call(fn (): array => $this->CI->passkeys_register_lib->options($user));
	}

	/**
	 * @param array<string,mixed> $payload `challenge_id`, `credential`, `name`
	 *
	 * @return array{code: int, body: array<string,mixed>}
	 */
	public function register(object $user, array $payload): array
	{
		return $this->call(fn (): array => $this->CI->passkeys_register_lib->register(
			$user,
			$payload['challenge_id'] ?? '',
			$this->credential($payload),
			is_string($payload['name'] ?? null) ? $payload['name'] : ''
		));
	}

	/** @return array{code: int, body: array<string,mixed>} */
	public function credentials(object $user): array
	{
		return $this->call(fn (): array => $this->CI->passkeys_register_lib->list_for($user));
	}

	/** @param array<string,mixed> $payload `id`, `name` */
	public function rename(object $user, array $payload): array
	{
		return $this->call(fn (): array => $this->CI->passkeys_register_lib->rename(
			$user,
			$payload['id'] ?? '',
			is_string($payload['name'] ?? null) ? $payload['name'] : ''
		));
	}

	/** @param array<string,mixed> $payload `id` */
	public function forget(object $user, array $payload): array
	{
		return $this->call(fn (): array => $this->CI->passkeys_register_lib->forget($user, $payload['id'] ?? ''));
	}

	/** @param array<string,mixed> $payload `username`, optional: without it the key is discoverable */
	public function login_options(array $payload): array
	{
		$username = $payload['username'] ?? null;

		return $this->call(fn (): array => $this->CI->passkeys_login_lib->options(
			is_string($username) && trim($username) !== '' ? trim($username) : null
		));
	}

	/**
	 * The assertion: opens the session, or asks for the password when the policy
	 * is the second factor.
	 *
	 * @param array<string,mixed> $payload `challenge_id`, `credential`, optional `username`, `device_uuid`
	 */
	public function login(array $payload, bool $session): array
	{
		return $this->call(function () use ($payload, $session): array {
			$username = $payload['username'] ?? null;

			$verified = $this->CI->passkeys_login_lib->verify(
				$payload['challenge_id'] ?? '',
				$this->credential($payload),
				is_string($username) && trim($username) !== '' ? trim($username) : null
			);

			$user = $verified['user'];

			if ($this->CI->passkeys_settings_lib->requires_password(true)) {
				return ['next' => 'password'] + $this->CI->passkeys_login_lib->ticket($user);
			}

			return $this->CI->passkeys_login_lib->complete(
				$user,
				$session,
				is_string($payload['device_uuid'] ?? null) ? $payload['device_uuid'] : null
			);
		});
	}

	/**
	 * The password half: with a ticket it completes a second factor, without one
	 * it is the sign-in a user without a passkey still uses.
	 *
	 * @param array<string,mixed> $payload `username`, `password`, optional `ticket`, `device_uuid`
	 */
	public function password(array $payload, bool $session): array
	{
		return $this->call(function () use ($payload, $session): array {
			$username = $payload['username'] ?? '';
			$password = $payload['password'] ?? '';

			if (!is_string($username) || trim($username) === '' || !is_string($password) || $password === '') {
				throw new Passkeys_exception('credentials_required');
			}

			$ticket = $payload['ticket'] ?? null;

			return $this->CI->passkeys_login_lib->password(
				trim($username),
				$password,
				is_string($ticket) && $ticket !== '' ? $ticket : null,
				$session,
				is_string($payload['device_uuid'] ?? null) ? $payload['device_uuid'] : null
			);
		});
	}

	/** The readable message for a reason; the reason itself when a language line is missing. */
	public function message(Passkeys_exception $exception): string
	{
		$line = $this->CI->lang->line('passkeys_error_' . $exception->reason());

		return is_string($line) && $line !== '' ? $line : $exception->reason();
	}

	/** The status a reason answers with: what the client may do about it. */
	public function status(string $reason): int
	{
		return match ($reason) {
			'credential_already_registered'          => 409,
			'credential_unknown',
			'credential_of_another_user',
			'password_invalid',
			'cloned_credential',
			'user_verification_required'             => 401,
			'passkey_required',
			'user_inactive'                          => 403,
			'credential_not_found'                   => 404,
			'configuration_incomplete'               => 503,
			'credential_not_stored',
			'session_failed'                         => 500,
			default                                  => 400,
		};
	}

	/**
	 * Runs one operation and wraps its outcome.
	 *
	 * @param callable(): array<string,mixed> $operation
	 *
	 * @return array{code: int, body: array<string,mixed>}
	 */
	protected function call(callable $operation): array
	{
		try {
			$result = $operation();
		} catch (Passkeys_exception $exception) {
			log_message('error', 'passkeys: ' . $exception->getMessage());

			return [
				'code' => $this->status($exception->reason()),
				'body' => ['status' => 0, 'message' => $this->message($exception)],
			];
		} catch (Throwable $exception) {
			log_message('error', 'passkeys: unexpected ' . get_class($exception) . ': ' . $exception->getMessage());

			return [
				'code' => 500,
				'body' => ['status' => 0, 'message' => $this->message(new Passkeys_exception('internal_error', $exception->getMessage()))],
			];
		}

		return ['code' => 200, 'body' => ['status' => 1, 'response' => $result]];
	}

	/**
	 * The credential object a browser posts, whichever shape it used.
	 *
	 * @param array<string,mixed> $payload
	 *
	 * @return array<string,mixed>
	 */
	protected function credential(array $payload): array
	{
		if (isset($payload['credential']) && is_array($payload['credential'])) {
			return $payload['credential'];
		}

		if (isset($payload['response']) && is_array($payload['response'])) {
			return $payload;
		}

		return [];
	}
}
