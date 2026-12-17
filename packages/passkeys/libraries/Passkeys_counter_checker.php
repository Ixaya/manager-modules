<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Passkeys_exception.php';
require_once __DIR__ . '/../helpers/passkeys_helper.php';

use Webauthn\Counter\CounterChecker;
use Webauthn\CredentialRecord;
use Webauthn\Exception\CounterException;

/**
 * Turns a signature counter that did not grow into a visible fact.
 *
 * The specification treats a non-increasing counter as evidence that more than
 * one copy of the private key is in use, so the answer is always to refuse the
 * assertion; this checker adds the mark on the credential row and the alert, so
 * the refusal is not silent and an operator can act on it.
 */
class Passkeys_counter_checker implements CounterChecker
{
	/** @var CI_Controller */
	protected $CI;

	public function __construct(protected readonly bool $alert = true)
	{
		$this->CI = &get_instance();
	}

	public function check(CredentialRecord $credentialRecord, int $currentCounter): void
	{
		if ($currentCounter > $credentialRecord->counter) {
			return;
		}

		$credential_id = passkeys_b64url_encode($credentialRecord->publicKeyCredentialId);

		$this->CI->load->model('passkeys/passkey_credential');
		$this->CI->passkey_credential->mark_clone($credential_id);

		if ($this->alert) {
			log_message('error', 'passkeys: signature counter did not grow for credential '
				. $credential_id . ' (stored ' . $credentialRecord->counter
				. ', received ' . $currentCounter . '); assertion refused and credential flagged');
		}

		throw CounterException::create($currentCounter, $credentialRecord->counter, 'Invalid counter.');
	}
}
