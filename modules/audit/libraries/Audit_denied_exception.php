<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Asking for something the caller may not have.
 *
 * Its own class so a controller can answer 403 for this and 400 for a
 * malformed filter, without reading the message of a RuntimeException.
 */
final class Audit_denied_exception extends RuntimeException
{
}
