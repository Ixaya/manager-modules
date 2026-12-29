<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Fixture half that needs the framework: the authenticated callers the contract
 * suite calls the API with. Data rows come from tests/contract/fixture.sql.
 *
 *   php -f public/index.php contract_fixture/seed
 *       CONTRACT_API_KEY=<member of the tenant>
 *       CONTRACT_API_KEY_NO_TENANT=<caller with no atenda_account>
 *
 * Lives outside modules/ on purpose: it is test scaffolding, not a module.
 */
class Seed extends APP_Cli_Controller
{
	public function __construct()
	{
		parent::__construct();

		$this->load->database();
	}

	public function index()
	{
		echo 'CONTRACT_API_KEY=' . $this->seed('contract-member', 1) . PHP_EOL;
		echo 'CONTRACT_API_KEY_NO_TENANT=' . $this->seed('contract-nomember', null) . PHP_EOL;
	}

	/**
	 * A framework user with a REST key, member of $account_id when it is not null.
	 */
	private function seed(string $username, ?int $account_id): string
	{
		$_SERVER['REMOTE_ADDR']     = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
		$_SERVER['HTTP_USER_AGENT'] = $_SERVER['HTTP_USER_AGENT'] ?? 'contract';

		$existing = $this->db->select('id')->where('username', $username)->get('user')->row();

		if ($existing === null)
		{
			$this->db->insert('user', [
				'ip_address' => '127.0.0.1',
				'username'   => $username,
				'password'   => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
				'email'      => $username . '@example.test',
				'created_on' => time(),
				'active'     => 1,
				'first_name' => 'Contract',
				'last_name'  => 'Fixture',
			]);
			$user_id = (int) $this->db->insert_id();
			$this->db->insert('user_group', ['user_id' => $user_id, 'group_id' => GROUP_ADMIN_ID]);
		}
		else
		{
			$user_id = (int) $existing->id;
		}

		$this->db->where('user_id', $user_id)->delete('atenda_account_user');

		if ($account_id !== null)
		{
			$now = date('Y-m-d H:i:s');
			$this->db->insert('atenda_account_user', [
				'account_id'  => $account_id,
				'user_id'     => $user_id,
				'create_date' => $now,
				'last_update' => $now,
			]);
		}

		$this->load->model('rest_key_model');

		$key = $this->rest_key_model->get_user_key($user_id);

		if (!is_string($key) || $key === '')
		{
			throw new RuntimeException('could not issue the contract API key');
		}

		return $key;
	}
}
