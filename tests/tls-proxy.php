<?php
// Accepts HTTPS with a self-signed certificate and passes each request to the fake API.
// Arguments: listen address, port of the fake API, certificate file

list(, $listen, $backend_port, $cert) = $argv;

$context = stream_context_create(array('ssl' => array('local_cert' => $cert)));
$server = stream_socket_server('tls://'.$listen, $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);

while(true) {
	// Fails when the client refuses the certificate, which some of the tests want.
	$client = @stream_socket_accept($server, -1);
	if(!$client) continue;

	$request = '';
	while(strpos($request, "\r\n\r\n") === false && !feof($client)) $request .= fread($client, 8192);
	list($headers, $body) = explode("\r\n\r\n", $request, 2) + array('', '');
	$length = preg_match('/^Content-Length: (\d+)/mi', $headers, $match) ? (int)$match[1] : 0;
	while(strlen($body) < $length && !feof($client)) $body .= fread($client, 8192);

	$backend = stream_socket_client('tcp://127.0.0.1:'.$backend_port);
	fwrite($backend, preg_replace('/^Connection: .*$/mi', 'Connection: close', $headers)."\r\n\r\n".$body);
	fwrite($client, stream_get_contents($backend));
	fclose($backend);
	fclose($client);
}
