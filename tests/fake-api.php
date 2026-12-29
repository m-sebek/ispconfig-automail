<?php
// Stand-in for the ISPConfig remote API: knows one mail domain, client.com.

class FakeApi {

	private function log($call) {
		file_put_contents(getenv('AUTOMAIL_TEST_DIR').'/calls.log', $call."\n", FILE_APPEND);
	}

	public function login($user, $password) {
		$this->log('login');
		if($password !== 'secret') throw new SoapFault('login_failed', 'The login failed. Username or password wrong.');
		return 'session1';
	}

	public function logout($session_id) {
		$this->log('logout '.$session_id);
		return true;
	}

	public function automail_get($session_id, $domain) {
		$this->log('get');
		if($domain !== 'client.com') return 'no data found';
		return json_decode(file_get_contents(getenv('AUTOMAIL_TEST_DIR').'/settings.json'), true);
	}

}

$server = new SoapServer(null, array('uri' => 'http://localhost/remote/'));
$server->setObject(new FakeApi());
$server->handle();
