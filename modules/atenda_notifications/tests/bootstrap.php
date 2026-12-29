<?php

// The suite needs the consumer project that has this module installed: the
// framework boots there and the database is that project's test database.
$project_root = getenv('MGR_PROJECT_ROOT');

if (!is_string($project_root) || $project_root === '') {
	fwrite(STDERR, "MGR_PROJECT_ROOT must point at the Manager project that has this module installed.\n");
	exit(1);
}

require_once rtrim($project_root, '/') . '/tests/Bootstrap.php';

// MX loads module classes through CI's loader, so the suite primes the libraries
// whose require chain pulls the rest before a test names one of them.
get_instance()->load->library('atenda_notifications/email_composer');
get_instance()->load->library('atenda_notifications/atenda_qr');
