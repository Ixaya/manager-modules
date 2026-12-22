<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Timestamp_access.php';
require_once __DIR__ . '/Timestamp_config.php';
require_once __DIR__ . '/Timestamp_configuration_exception.php';
require_once __DIR__ . '/Timestamp_denied_exception.php';
require_once __DIR__ . '/Timestamp_exception.php';
require_once __DIR__ . '/Timestamp_tsa_client.php';
require_once __DIR__ . '/Timestamp_tsa_exception.php';
require_once __DIR__ . '/Timestamp_verify_result.php';
require_once __DIR__ . '/Timestamp_verifier.php';

use OpenClockIn\Timestamp\DigestAlgorithm;
use OpenClockIn\Timestamp\TimeStampRequest;

/**
 * The rules behind the seals: who may stamp and verify, how a digest becomes a
 * stored token, and what a stored token says today.
 *
 * Every entry point takes the actor's id and checks it here, so a second caller
 * of this library — a CLI tool, a report, a future endpoint — cannot skip the
 * permission by reaching around a controller.
 */
final class Timestamp_lib
{
	/** Default and cap for how many seals a listing returns. */
	public const DEFAULT_LIMIT = 25;
	public const MAX_LIMIT = 100;

	/** @var CI_Controller */
	protected $CI;

	protected Timestamp_access $access;

	/** The shipped English lines, so a CLI run can say what went wrong. */
	protected static ?array $english = null;

	public function __construct()
	{
		$this->CI = &get_instance();

		Timestamp_config::load();
		$this->CI->load->model('timestamp/timestamp_seal');

		$this->access = new Timestamp_access();
	}

	/** Who is asking and may they; the controllers share this. */
	public function access(): Timestamp_access
	{
		return $this->access;
	}

	/**
	 * The digest algorithm this installation stamps with.
	 *
	 * @throws Timestamp_configuration_exception
	 */
	public function algorithm(): DigestAlgorithm
	{
		$settings = Timestamp_config::validated();

		return DigestAlgorithm::fromName($settings['digest_algorithm']);
	}

	/** @return list<string> Everything that would make a stamp fail today; empty when it would not. */
	public function configuration_problems(): array
	{
		return Timestamp_config::problems();
	}

	/**
	 * Stamps $digest_hex with the configured TSA and stores the token as it came.
	 *
	 * @param int|null $actor_id The caller; null is a CLI run, where shell access is the authority.
	 * @return array{id: int, digest: string, digest_algorithm: string, token_sha256: string, serial: ?string, gen_time: ?string, policy: ?string}
	 * @throws Timestamp_denied_exception When the actor may not stamp.
	 * @throws Timestamp_configuration_exception When the TSA settings cannot stamp.
	 * @throws Timestamp_tsa_exception When the TSA refuses, is unreachable, or answers a token that does not seal this digest.
	 * @throws InvalidArgumentException When $digest_hex is not a digest of the configured algorithm.
	 */
	public function stamp(?int $actor_id, string $digest_hex): array
	{
		$this->require_ability($actor_id, Timestamp_access::STAMP);

		$settings = Timestamp_config::validated();
		$algorithm = DigestAlgorithm::fromName($settings['digest_algorithm']);
		$digest = $this->normalise_digest($digest_hex, $algorithm);

		$request = new TimeStampRequest(
			hashedMessage: (string) hex2bin($digest),
			policyOid: $settings['policy'],
			digestAlgorithm: $algorithm,
			nonce: (string) random_int(1, PHP_INT_MAX),
			certReq: true,
		);

		$transport = Timestamp_config::get('timestamp_transport', null);

		$client = new Timestamp_tsa_client(
			url: $settings['tsa_url'],
			timeout: $settings['timeout'],
			username: $settings['username'],
			password: $settings['password'],
			transport: is_callable($transport) ? $transport : null,
		);

		$token = $client->stamp($request);
		$verifier = new Timestamp_verifier();
		$verdict = $verifier->verify($token, $digest, $algorithm->value);

		// Never store a token that does not seal the digest it was asked for.
		if (!$verdict->verified) {
			log_message('error', "timestamp: the TSA answered a token that does not seal the digest — {$verdict->reason}: {$verdict->detail}");

			throw new Timestamp_tsa_exception('timestamp: the TSA answered a token whose imprint is not the digest that was sent — nothing was stored.');
		}

		$id = $this->CI->timestamp_seal->append([
			'digest' => $digest,
			'digest_algorithm' => $algorithm->value,
			'token' => $token,
			'token_sha256' => hash('sha256', $token),
			'tsa_url' => $settings['tsa_url'],
			'policy' => $verdict->policy,
			'created_at' => date('Y-m-d H:i:s'),
			'actor_id' => $actor_id,
		]);

		if ($id === false) {
			throw new Timestamp_exception('timestamp: the token was granted but the seal could not be stored.');
		}

		return [
			'id' => $id,
			'digest' => $digest,
			'digest_algorithm' => $algorithm->value,
			'token_sha256' => hash('sha256', $token),
			'serial' => $verdict->serial,
			'gen_time' => $verdict->gen_time,
			'policy' => $verdict->policy,
		];
	}

	/**
	 * One stored seal, verified against the token that was stored.
	 *
	 * @return ?array The seal as present() shows it, or null when the id is not a seal.
	 * @throws Timestamp_denied_exception When the actor may not verify.
	 */
	public function verify(?int $actor_id, int $id): ?array
	{
		$this->require_ability($actor_id, Timestamp_access::VERIFY);

		$row = $this->CI->timestamp_seal->find($id);

		return $row === null ? null : $this->present($row);
	}

	/**
	 * One page of seals, newest first, each with the verdict its token gets now.
	 *
	 * @param array<string, mixed> $query Raw page and limit input.
	 * @return ?array{rows: array<int, array<string, mixed>>, total: int, page: int, limit: int, pages: int} Null when a query failed.
	 * @throws Timestamp_denied_exception When the actor may not verify.
	 * @throws InvalidArgumentException On a malformed page or limit.
	 */
	public function seals(?int $actor_id, array $query): ?array
	{
		$this->require_ability($actor_id, Timestamp_access::VERIFY);

		$limit = $this->limit($query);
		$page = $this->page($query);
		$total = $this->CI->timestamp_seal->count_seals();

		if ($total === null) {
			return null;
		}

		$rows = $this->CI->timestamp_seal->search($limit, ($page - 1) * $limit);

		if ($rows === null) {
			return null;
		}

		return [
			'rows' => array_map($this->present(...), $rows),
			'total' => $total,
			'page' => $page,
			'limit' => $limit,
			'pages' => $limit > 0 ? (int) ceil($total / $limit) : 0,
		];
	}

	/**
	 * One stored row as the screen and the API show it, token included.
	 *
	 * `token_sha256` is the hash of the bytes that were just read, and
	 * `stored_token_sha256` is what the row claims: when they differ, the row was
	 * rewritten behind the model's back.
	 *
	 * @param array<string, mixed> $row A row from the model.
	 * @return array<string, mixed>
	 */
	public function present(array $row): array
	{
		$token = $this->CI->timestamp_seal->token_bytes($row);
		$verdict = (new Timestamp_verifier())->verify($token, (string) $row['digest'], (string) $row['digest_algorithm']);

		return [
			'id' => (int) $row['id'],
			'digest' => (string) $row['digest'],
			'digest_algorithm' => (string) $row['digest_algorithm'],
			'tsa_url' => (string) $row['tsa_url'],
			'policy' => $row['policy'] === null ? null : (string) $row['policy'],
			'created_at' => (string) $row['created_at'],
			'actor_id' => $row['actor_id'] === null ? null : (int) $row['actor_id'],
			'token_sha256' => hash('sha256', $token),
			'stored_token_sha256' => (string) $row['token_sha256'],
			'token_length' => strlen($token),
			'verification' => $verdict->to_array() + [
				'message' => $this->message_for($verdict),
				'detail' => $verdict->detail,
			],
		];
	}

	/** The verdict in the reader's language, with the specifics when there are any. */
	public function message_for(Timestamp_verify_result $verdict): string
	{
		$key = 'timestamp_verify_' . $verdict->reason;
		$line = $this->CI->lang->line($key);

		// A CLI run has no language loaded; the shipped English file is the answer.
		if (!is_string($line) || $line === '') {
			$line = (string) ($this->english_lines()[$key] ?? $key);
		}

		return $verdict->detail === '' ? $line : $line . ' (' . $verdict->detail . ')';
	}

	/**
	 * The English lines as shipped, read once per request.
	 *
	 * @return array<string, string>
	 */
	protected function english_lines(): array
	{
		if (self::$english !== null) {
			return self::$english;
		}

		$lang = [];
		$file = __DIR__ . '/../language/english/timestamp_lang.php';

		if (is_file($file)) {
			require $file;
		}

		self::$english = array_filter($lang, is_string(...));

		return self::$english;
	}

	/**
	 * @throws InvalidArgumentException When it is not a hexadecimal digest of this algorithm's length.
	 */
	public function normalise_digest(string $digest_hex, DigestAlgorithm $algorithm): string
	{
		$digest = strtolower(trim($digest_hex));
		$expected = $algorithm->digestLength() * 2;

		if (strlen($digest) !== $expected || preg_match('/^[0-9a-f]+$/', $digest) !== 1) {
			throw new InvalidArgumentException("timestamp: a {$algorithm->value} digest is {$expected} hexadecimal characters, got '{$digest}'.");
		}

		return $digest;
	}

	/**
	 * A null actor is a CLI run, which shell access authorises.
	 *
	 * @throws Timestamp_denied_exception
	 */
	protected function require_ability(?int $actor_id, string $ability): void
	{
		if ($actor_id === null) {
			return;
		}

		if (!$this->access->can($actor_id, $ability)) {
			throw new Timestamp_denied_exception("timestamp: user {$actor_id} may not '{$ability}'.");
		}
	}

	/** @param array<string, mixed> $query */
	protected function limit(array $query): int
	{
		$value = $query['limit'] ?? self::DEFAULT_LIMIT;
		$limit = is_numeric($value) ? (int) $value : self::DEFAULT_LIMIT;

		if ($limit < 1) {
			throw new InvalidArgumentException('timestamp: limit must be a positive integer.');
		}

		return min($limit, self::MAX_LIMIT);
	}

	/** @param array<string, mixed> $query */
	protected function page(array $query): int
	{
		$value = $query['page'] ?? 1;
		$page = is_numeric($value) ? (int) $value : 1;

		if ($page < 1) {
			throw new InvalidArgumentException('timestamp: page must be a positive integer.');
		}

		return $page;
	}
}
