<?php

defined('BASEPATH') or exit('No direct script access allowed');

$lang['timestamp_title']  = 'Timestamp seals';
$lang['timestamp_intro']  = 'Every digest stamped by this installation, with the verdict its token gets when it is read back from storage.';
$lang['timestamp_empty']  = 'No digest has been stamped yet.';
$lang['timestamp_config_problems'] = 'This installation cannot stamp until its TSA configuration is fixed';

$lang['timestamp_column_digest'] = 'Digest';
$lang['timestamp_column_date']   = 'Stamped';
$lang['timestamp_column_actor']  = 'Requested by';
$lang['timestamp_column_result'] = 'Verification';
$lang['timestamp_actor_system']  = 'command line';

$lang['timestamp_error_login_required'] = 'Sign in first: the seals are not public.';
$lang['timestamp_error_denied']         = 'You are not allowed to read the timestamp seals.';
$lang['timestamp_error_unreadable']     = 'The seals could not be read.';

$lang['timestamp_verify_ok']               = 'The token carries this digest: the seal holds.';
$lang['timestamp_verify_malformed']        = 'The stored token is not a usable timestamp token: the seal cannot be trusted.';
$lang['timestamp_verify_imprint_mismatch'] = 'The token does not carry this digest: the signature does not hold.';
