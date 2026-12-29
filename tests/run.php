<?php
// Tests of the website part. Usage: php tests/run.php
// Needs Linux and the PHP extensions soap, dom and openssl. ISPConfig is not needed.

const WEB_PORT = 18081;
const API_PORT = 18082;
const TLS_PORT = 18083;

foreach(array('soap', 'dom', 'openssl') as $extension) {
	if(!extension_loaded($extension)) exit("The PHP extension $extension is missing.\n");
}

$dir = sys_get_temp_dir().'/automail-test-'.getmypid();
$failed = 0;
$processes = array();

function start($command) {
	global $dir, $processes;
	$log = array('file', $dir.'/server.log', 'a');
	$env = getenv();
	$env['AUTOMAIL_TEST_DIR'] = $dir;
	$processes[] = proc_open(array_merge(array(PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-d', 'html_errors=0'), $command), array(1 => $log, 2 => $log), $pipes, null, $env);
}

function wait_for_port($address) {
	for($i = 0; $i < 50; $i++) {
		$socket = @stream_socket_client('tcp://'.$address, $errno, $errstr, 1);
		if($socket) return fclose($socket);
		usleep(100000);
	}
	exit("Nothing listens on $address.\n");
}

function settings($changes = array()) {
	global $dir;
	file_put_contents($dir.'/settings.json', json_encode($changes + array(
		'email_provider' => 'example.com', 'display_name' => 'Example Mail',
		'in_hostname' => 'mail.example.com', 'out_hostname' => 'smtp.example.com',
		'imap_port' => '993', 'pop3_port' => '995', 'smtp_port' => '465',
		'use_ssl_in' => 'y', 'use_ssl_out' => 'y',
	)));
}

function config($changes = array()) {
	global $dir;
	$conf = $changes + array('remote_uri' => 'http://127.0.0.1:'.API_PORT.'/remote/', 'remote_user' => 'automail', 'remote_password' => 'secret');
	file_put_contents($dir.'/website/config.php', '<?php $conf = '.var_export($conf, true).';');
}

function request($host, $path, $body = null) {
	$http = array('header' => "Host: $host\r\nContent-Type: text/xml\r\n", 'ignore_errors' => true);
	if($body !== null) $http += array('method' => 'POST', 'content' => $body);
	return file_get_contents('http://127.0.0.1:'.WEB_PORT.$path, false, stream_context_create(array('http' => $http)));
}

function autoconfig($host = 'autoconfig.client.com', $address = 'test@client.com') {
	return request($host, '/mail/config-v1.1.xml?emailaddress='.urlencode($address));
}

function autodiscover($address = 'test@client.com') {
	return request('autodiscover.client.com', '/autodiscover/autodiscover.xml', '<?xml version="1.0"?><Autodiscover><Request><EMailAddress>'.$address.'</EMailAddress></Request></Autodiscover>');
}

// Values of all elements with one of the names, in document order
function values($xml, $names) {
	$dom = new DOMDocument();
	if(!@$dom->loadXML($xml)) return 'no XML: '.$xml;
	$out = array();
	foreach((new DOMXPath($dom))->query('//*') as $element) {
		if(in_array($element->localName, $names)) $out[] = $element->textContent;
	}
	return implode(' ', $out);
}

function check($name, $expected, $actual) {
	global $failed;
	if($expected === $actual) {
		echo "ok    $name\n";
	} else {
		$failed++;
		echo "FAIL  $name\n      expected: $expected\n      actual:   $actual\n";
	}
}

mkdir($dir);
mkdir($dir.'/website');
foreach(array('index.php', 'autoconfig.inc.php') as $file) copy(__DIR__.'/../website/'.$file, $dir.'/website/'.$file);
file_put_contents($dir.'/website/index.html', 'start page');

$key = openssl_pkey_new();
$cert = openssl_csr_sign(openssl_csr_new(array('commonName' => 'localhost'), $key), null, $key, 1);
openssl_x509_export($cert, $cert_pem);
openssl_pkey_export($key, $key_pem);
file_put_contents($dir.'/cert.pem', $cert_pem.$key_pem);

register_shutdown_function(function() use ($dir) {
	global $processes;
	foreach($processes as $process) proc_terminate($process);
	array_map('unlink', array_merge(glob($dir.'/website/*'), glob($dir.'/*.*')));
	rmdir($dir.'/website');
	rmdir($dir);
});

config();
settings();
start(array('-S', '127.0.0.1:'.WEB_PORT, '-t', $dir.'/website', __DIR__.'/router.php'));
start(array('-S', '127.0.0.1:'.API_PORT, __DIR__.'/fake-api.php'));
start(array(__DIR__.'/tls-proxy.php', '0.0.0.0:'.TLS_PORT, API_PORT, $dir.'/cert.pem'));
foreach(array(WEB_PORT, API_PORT, TLS_PORT) as $port) wait_for_port('127.0.0.1:'.$port);

// --- ports and encryption: IMAP, POP3, SMTP

$cases = array(
	array('direct TLS', array(),
		'993 SSL 995 SSL 465 SSL',
		'on 993 on 995 on 465'),
	array('SMTP with STARTTLS', array('smtp_port' => '587'),
		'993 SSL 995 SSL 587 STARTTLS',
		'on 993 on 995 off TLS 587'),
	array('IMAP and POP3 with STARTTLS', array('imap_port' => '143', 'pop3_port' => '110', 'smtp_port' => '587'),
		'143 STARTTLS 110 STARTTLS 587 STARTTLS',
		'off TLS 143 off TLS 110 off TLS 587'),
	array('no encryption', array('imap_port' => '143', 'pop3_port' => '110', 'smtp_port' => '587', 'use_ssl_in' => 'n', 'use_ssl_out' => 'n'),
		'143 plain 110 plain 587 plain',
		'off 143 off 110 off 587'),
	array('POP3 left out', array('pop3_port' => '0'),
		'993 SSL 465 SSL',
		'on 993 on 465'),
);
foreach($cases as list($name, $changes, $expected_autoconfig, $expected_autodiscover)) {
	settings($changes);
	check("Autoconfig: $name", $expected_autoconfig, values(autoconfig(), array('port', 'socketType')));
	check("Autodiscover: $name", $expected_autodiscover, values(autodiscover(), array('SSL', 'Encryption', 'Port')));
}
settings();

// --- login data

check('Autoconfig: server and user names', 'mail.example.com %EMAILADDRESS% mail.example.com %EMAILADDRESS% smtp.example.com %EMAILADDRESS%', values(autoconfig(), array('hostname', 'username')));
check('Autodiscover: the login name is the address, without SPA and domain', trim(str_repeat('test@client.com off off ', 3)), values(autodiscover(), array('LoginName', 'SPA', 'DomainRequired')));
check('Autodiscover: address with an escaped character', trim(str_repeat('a&b@client.com ', 3)), values(autodiscover('a&amp;b@client.com'), array('LoginName')));

// --- special characters in the settings

settings(array('display_name' => 'Müller & Söhne <Mail>'));
check('Autoconfig: display name with special characters', 'Müller & Söhne <Mail>', values(autoconfig(), array('displayName')));
settings();

// --- unusual requests

check('Autoconfig: host name in capitals', 'client.com', values(autoconfig('AutoConfig.client.com'), array('domain')));
check('Autoconfig: request without an address shows the start page', 'start page', request('autoconfig.client.com', '/mail/config-v1.1.xml'));
check('Autoconfig: address without a domain shows the start page', 'start page', autoconfig('autoconfig.client.com', 'test'));
check('Autodiscover: request without an address shows the start page', 'start page', request('autodiscover.client.com', '/autodiscover/autodiscover.xml', '<Autodiscover/>'));
check('Autodiscover: GET request shows the start page', 'start page', request('autodiscover.client.com', '/autodiscover/autodiscover.xml'));
check('Unknown domain', 'no data', autoconfig('autoconfig.client.com', 'test@unknown.com'));
check('Unknown host name', 'unknown mode', autoconfig('www.client.com'));

// --- connection to the remote API; 127.0.0.2 stands for another server

// PHP reports a refused certificate as warnings too, so only the end of the answer counts.
$end = function($text) { return substr($text, -7); };

config(array('remote_password' => 'wrong'));
check('API: wrong password', 'no data', autoconfig());
config(array('remote_uri' => 'https://localhost:'.TLS_PORT.'/remote/'));
check('API: self-signed certificate on localhost is accepted', 'client.com', values(autoconfig(), array('domain')));
config(array('remote_uri' => 'https://127.0.0.2:'.TLS_PORT.'/remote/'));
check('API: self-signed certificate of another server is refused', 'no data', $end(autoconfig()));
config(array('remote_uri' => 'https://127.0.0.2:'.TLS_PORT.'/remote/', 'verify_tls' => false));
check('API: verify_tls = false accepts it', 'client.com', values(autoconfig(), array('domain')));
config(array('remote_uri' => 'https://localhost:'.TLS_PORT.'/remote/', 'verify_tls' => true));
check('API: verify_tls = true refuses it on localhost too', 'no data', $end(autoconfig()));

echo $failed ? "\n$failed test(s) failed.\n" : "\nAll tests passed.\n";
exit($failed ? 1 : 0);
