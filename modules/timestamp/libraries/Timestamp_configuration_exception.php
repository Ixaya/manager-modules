<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Timestamp_exception.php';

/**
 * The installation cannot stamp because its TSA settings are not usable.
 *
 * Thrown before anything leaves the server, which is the point: a broken TSA
 * address or policy is an operator problem, not something a caller discovers
 * while waiting for a seal.
 */
final class Timestamp_configuration_exception extends Timestamp_exception
{
}
