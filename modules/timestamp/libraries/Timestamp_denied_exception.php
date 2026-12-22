<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Timestamp_exception.php';

/**
 * Asking for a seal this caller may not stamp or verify.
 *
 * Its own type so a controller answers 403 for this and 400 for bad input,
 * without reading the message of a RuntimeException.
 */
final class Timestamp_denied_exception extends Timestamp_exception
{
}
