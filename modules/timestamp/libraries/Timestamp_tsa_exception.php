<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Timestamp_exception.php';

/**
 * The TSA did not grant a token, or did not answer at all.
 *
 * The message is meant for an operator reading a terminal or a log: it names
 * the TSA host and what it said, never the credentials used to reach it.
 */
final class Timestamp_tsa_exception extends Timestamp_exception
{
}
