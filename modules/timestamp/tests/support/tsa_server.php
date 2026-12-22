<?php

/*
| A throwaway RFC 3161 TSA for the live proof: it answers whatever DER query it
| is handed with `openssl ts -reply`, signing with the fixtures' key.
|
|	php -S 127.0.0.1:47123 tests/support/tsa_server.php
|
| It runs outside CodeIgniter (the BASEPATH guard would refuse it) and is not
| part of the module's runtime.
*/

$fixtures = __DIR__ . '/../fixtures';
$query = file_get_contents('php://input');

if (!is_string($query) || $query === '' || $query[0] !== "\x30") {
	http_response_code(400);
	header('Content-Type: text/plain');
	echo 'expected a DER TimeStampReq';
	return;
}

$query_file = tempnam(sys_get_temp_dir(), 'tsq');
$reply_file = tempnam(sys_get_temp_dir(), 'tsr');

if ($query_file === false || $reply_file === false) {
	http_response_code(500);
	return;
}

file_put_contents($query_file, $query);

$command = sprintf(
	'openssl ts -reply -queryfile %s -inkey %s -signer %s -chain %s -out %s 2>&1',
	escapeshellarg($query_file),
	escapeshellarg($fixtures . '/tsa.key'),
	escapeshellarg($fixtures . '/tsa.crt'),
	escapeshellarg($fixtures . '/ca.crt'),
	escapeshellarg($reply_file),
);

exec($command, $output, $exit);
$reply = (string) file_get_contents($reply_file);

unlink($query_file);
unlink($reply_file);

if ($exit !== 0 || $reply === '' || $reply[0] !== "\x30") {
	http_response_code(500);
	header('Content-Type: text/plain');
	echo 'openssl refused the query: ' . implode(' ', $output);

	return;
}

header('Content-Type: application/timestamp-reply');
echo $reply;
