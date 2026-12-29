<?php
// DNS server for the tests. It plays several servers, one on each address. Argument: port

$types = array('A' => 1, 'NS' => 2, 'CNAME' => 5, 'MX' => 15, 'AAAA' => 28, 'SRV' => 33);

$zones = array(
	// The recursive server. It does not know the newest records of client.com, like a cache.
	'127.0.0.1' => array(
		'client.com' => array('NS ns1.example.com'),
		'missing.com' => array('NS ns1.example.com'),
		'elsewhere.com' => array('NS ns1.example.com'),
		'direct.com' => array('NS ns1.example.com'),
		'port.com' => array('NS ns1.example.com'),
		'wildcard.com' => array('NS ns1.example.com'),
		'six.com' => array('NS ns1.example.com'),
		'second.com' => array('NS refusing.example.com', 'NS ns1.example.com'),
		'ns1.example.com' => array('A 127.0.0.3'),
		'refusing.example.com' => array('A 127.0.0.4'),
		'mail.example.com' => array('A 192.0.2.1'),
		'autoconfig.example.com' => array('A 192.0.2.10', 'AAAA 2001:db8::10'),
		'autodiscover.example.com' => array('CNAME autoconfig.example.com', 'A 192.0.2.10'),
		'mx.provider.net' => array('A 192.0.2.98'),
		'autodiscover.provider.net' => array('A 192.0.2.99'),
	),
	// The name server of the domains
	'127.0.0.3' => array(
		'client.com' => array('MX 10 mail.example.com'),
		'autoconfig.client.com' => array('CNAME autoconfig.example.com'),
		'_autodiscover._tcp.client.com' => array('SRV 0 0 443 autodiscover.example.com'),
		'sub.client.com' => array('MX 0 mail.example.com'),
		'missing.com' => array('A 192.0.2.50'),
		'elsewhere.com' => array('MX 10 mx.provider.net'),
		'autoconfig.elsewhere.com' => array('CNAME autodiscover.provider.net'),
		'_autodiscover._tcp.elsewhere.com' => array('SRV 0 0 443 autodiscover.provider.net'),
		'direct.com' => array('MX 20 mx.provider.net', 'MX 10 mx.direct.com'),
		'mx.direct.com' => array('A 192.0.2.1'),
		'autoconfig.direct.com' => array('A 192.0.2.10'),
		'autodiscover.direct.com' => array('A 192.0.2.10'),
		'autodiscover.wildcard.com' => array('A 192.0.2.10'),
		'_autodiscover._tcp.port.com' => array('SRV 0 0 433 autodiscover.example.com'),
		'autoconfig.six.com' => array('AAAA 2001:db8::10'),
		'second.com' => array('MX 10 mail.example.com'),
	),
	// Refuses every question
	'127.0.0.4' => null,
);

function encode_name($name, $question) {
	// Real servers shorten the name of the question to a pointer
	if($name === $question) return "\xc0\x0c";
	$out = '';
	foreach(explode('.', $name) as $label) $out .= chr(strlen($label)).$label;
	return $out."\0";
}

function answer($packet, $zone) {
	global $types;
	$offset = 12;
	$labels = array();
	while(($length = ord($packet[$offset])) > 0) {
		$labels[] = substr($packet, $offset + 1, $length);
		$offset += $length + 1;
	}
	$name = strtolower(implode('.', $labels));
	$question = substr($packet, 12, $offset + 5 - 12);
	$type = array_search(unpack('n', substr($packet, $offset + 1, 2))[1], $types);

	if($zone === null) return substr($packet, 0, 2).pack('n5', 0x8185, 1, 0, 0, 0).$question;

	$answers = '';
	$count = 0;
	foreach(isset($zone[$name]) ? $zone[$name] : array() as $record) {
		$parts = explode(' ', $record);
		$record_type = array_shift($parts);
		if($record_type !== $type && $record_type !== 'CNAME') continue;
		if($record_type === 'A' || $record_type === 'AAAA') $data = inet_pton($parts[0]);
		else {
			$target = array_pop($parts);
			$data = '';
			foreach($parts as $number) $data .= pack('n', $number);
			$data .= encode_name($target, $name);
		}
		$answers .= "\xc0\x0c".pack('nnNn', $types[$record_type], 1, 3600, strlen($data)).$data;
		$count++;
	}
	return substr($packet, 0, 2).pack('n5', isset($zone[$name]) ? 0x8180 : 0x8183, 1, $count, 0, 0).$question.$answers;
}

$sockets = array();
foreach($zones as $address => $zone) $sockets[$address] = stream_socket_server("udp://$address:$argv[1]", $errno, $errstr, STREAM_SERVER_BIND);
file_put_contents(getenv('AUTOMAIL_TEST_DIR').'/dns.ready', '1');

while(true) {
	$read = $sockets;
	$write = $except = null;
	stream_select($read, $write, $except, null);
	foreach($read as $address => $socket) {
		$packet = stream_socket_recvfrom($socket, 512, 0, $peer);
		stream_socket_sendto($socket, answer($packet, $zones[$address]), 0, $peer);
	}
}
