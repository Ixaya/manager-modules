<?php

// The suite needs the consumer project that has this module installed: the
// framework boots there, and the database is that project's test database.
$project_root = getenv('MGR_PROJECT_ROOT');

if (!is_string($project_root) || $project_root === '') {
	fwrite(STDERR, "MGR_PROJECT_ROOT must point at the Manager project that has this module installed.\n");
	exit(1);
}

require_once rtrim($project_root, '/') . '/tests/Bootstrap.php';

// MX loads the module's classes through CI's loader, not Composer's autoloader,
// so the suite primes the library whose require chain pulls the rest before a
// test can name an ability constant.
get_instance()->load->library('timestamp/timestamp_lib');

require_once __DIR__ . '/support/TimestampTestCase.php';
require_once __DIR__ . '/support/Timestamp_tsa_fixture.php';
