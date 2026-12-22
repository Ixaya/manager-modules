<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Timestamp_tsa_exception.php';

use OpenClockIn\Timestamp\TimeStampRequest;
use OpenClockIn\Timestamp\TimeStampResponse;
use OpenClockIn\Timestamp\TimestampException;

/**
 * The one place a seal request leaves the server.
 *
 * The query is whatever `ixaya/rfc3161` encoded, and the answer's token is
 * returned with the bytes the TSA sent: no parsing of the CMS, no re-encoding,
 * which is what NOM-151 A.4.1 asks of whoever stores it.
 */
final class Timestamp_tsa_client
{
	/** @var callable(string, string, list<string>, int): string|null */
	protected $transport;

	/**
	 * @param callable(string, string, list<string>, int): string|null $transport Replaces the HTTP call; the suite uses it to answer with a stored vector.
	 */
	public function __construct(
		protected readonly string $url,
		protected readonly int $timeout,
		protected readonly ?string $username = null,
		protected readonly ?string $password = null,
		?callable $transport = null,
	) {
		$this->transport = $transport;
	}

	/**
	 * Asks the TSA for a token over $request and answers its bytes as they arrived.
	 *
	 * @throws Timestamp_tsa_exception When the TSA is unreachable, answers something that is not a valid reply, or refuses the request.
	 */
	public function stamp(TimeStampRequest $request): string
	{
		$answer = $this->send($request->toDer());

		try {
			$response = TimeStampResponse::fromDer($answer);
		} catch (TimestampException $exception) {
			throw new Timestamp_tsa_exception(
				"timestamp: the TSA at {$this->host()} answered bytes that are not a TimeStampResp — {$exception->getMessage()}",
				0,
				$exception,
			);
		}

		if (!$response->isGranted()) {
			$labels = implode(', ', $response->failInfoLabels());
			$text = implode(' ', $response->statusStrings());

			throw new Timestamp_tsa_exception(sprintf(
				'timestamp: the TSA at %s refused the request (status %s%s%s)',
				$this->host(),
				$response->status()->name,
				$text === '' ? '' : ": {$text}",
				$labels === '' ? '' : " [{$labels}]",
			));
		}

		$token = $response->tokenDer();

		if ($token === null || $token === '') {
			throw new Timestamp_tsa_exception("timestamp: the TSA at {$this->host()} granted the request without a token");
		}

		return $token;
	}

	/**
	 * POSTs the query and answers the body.
	 *
	 * @throws Timestamp_tsa_exception
	 */
	protected function send(string $der): string
	{
		$headers = [
			'Content-Type: application/timestamp-query',
			'Accept: application/timestamp-reply',
			'Content-Length: ' . strlen($der),
		];

		if ($this->transport !== null) {
			return (string) call_user_func($this->transport, $this->url, $der, $headers, $this->timeout);
		}

		$handle = curl_init($this->url);

		if ($handle === false) {
			throw new Timestamp_tsa_exception("timestamp: the TSA at {$this->host()} could not be reached — curl did not start");
		}

		$options = [
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $der,
			CURLOPT_HTTPHEADER => $headers,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_TIMEOUT => $this->timeout,
			CURLOPT_CONNECTTIMEOUT => min($this->timeout, 5),
		];

		if ($this->username !== null) {
			$options[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
			$options[CURLOPT_USERPWD] = $this->username . ':' . ($this->password ?? '');
		}

		curl_setopt_array($handle, $options);

		$body = curl_exec($handle);
		$error = curl_error($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

		curl_close($handle);

		if (!is_string($body)) {
			log_message('error', "timestamp: the TSA at {$this->host()} did not answer — {$error}");

			throw new Timestamp_tsa_exception("timestamp: the TSA at {$this->host()} did not answer — {$error}");
		}

		if ($status < 200 || $status > 299) {
			log_message('error', "timestamp: the TSA at {$this->host()} answered HTTP {$status}");

			throw new Timestamp_tsa_exception("timestamp: the TSA at {$this->host()} answered HTTP {$status}");
		}

		return $body;
	}

	/** Host and path only: the URL may carry a query string with a key. */
	protected function host(): string
	{
		$host = (string) parse_url($this->url, PHP_URL_HOST);
		$path = (string) parse_url($this->url, PHP_URL_PATH);

		return $host === '' ? 'the configured TSA' : $host . $path;
	}
}
