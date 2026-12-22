<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| The TSA this installation stamps with
|--------------------------------------------------------------------------
|
| Nothing is shipped verified: an empty URL means this installation cannot
| stamp, and it says so before it tries. `timestamp_policy` is the policy OID
| the TSA is asked for (empty lets the TSA choose, and the policy it granted is
| what gets stored). `timestamp_digest_algorithm` is the digest the module
| computes and asks for: sha256, sha384 or sha512.
|
| A TSA that needs a key goes in the URL's query string; one that needs basic
| auth takes the two settings below. Neither is ever written to a log.
|
*/
$config['timestamp_tsa_url']          = mgr_env('TIMESTAMP_TSA_URL', '');
$config['timestamp_tsa_username']     = mgr_env('TIMESTAMP_TSA_USERNAME', '');
$config['timestamp_tsa_password']     = mgr_env('TIMESTAMP_TSA_PASSWORD', '');
$config['timestamp_policy']           = mgr_env('TIMESTAMP_POLICY', '');
$config['timestamp_digest_algorithm'] = mgr_env('TIMESTAMP_DIGEST_ALGORITHM', 'sha256');
$config['timestamp_timeout']          = mgr_env_int('TIMESTAMP_TIMEOUT', 10);

/*
| The callable that performs the POST when the default one is not wanted — a
| TSA behind mTLS, a proxy, a test harness. It receives
| (string $url, string $query, list<string> $headers, int $timeout) and returns
| the response body, or throws Timestamp_tsa_exception.
*/
$config['timestamp_transport'] = null;

/*
|--------------------------------------------------------------------------
| Who may stamp and who may verify
|--------------------------------------------------------------------------
|
| Deny by default, and that is the point: both are their own permissions, never
| a side effect of being an administrator. A project grants one by listing a
| group name, a group level, or both — an empty list and a null level grant
| nothing. When `ixaya/manager-module-rbac` is installed, point
| timestamp_ability_resolver at a callable that answers the slug instead and
| these two lists stop being consulted:
|
|	$config['timestamp_ability_resolver'] = ['My_rbac_bridge', 'can'];
|
| The callable receives (string $ability, int $user_id) and returns bool.
|
*/
$config['timestamp_abilities'] = [
	'timestamp.stamp'  => ['groups' => [], 'level' => null],
	'timestamp.verify' => ['groups' => [], 'level' => null],
];

$config['timestamp_ability_resolver'] = null;
