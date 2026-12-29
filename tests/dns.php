<?php
// Tests of the DNS check in the ISPConfig module. Usage: php tests/dns.php
// Needs Linux, because the test server uses several addresses of 127.0.0.0/8.

require __DIR__.'/lib.php';
require __DIR__.'/../interface/web/automail/lib/classes/automail_dns.inc.php';

const DNS_PORT = 18085;

start(array(__DIR__.'/fake-dns.php', DNS_PORT));
for($i = 0; $i < 50 && !file_exists($dir.'/dns.ready'); $i++) usleep(100000);

function result($domain, $sites = array('autoconfig.example.com', 'autodiscover.direct.com'), $resolvers = array('127.0.0.1')) {
	$dns = new automail_dns($resolvers, DNS_PORT, 1);
	$out = array();
	foreach($dns->check($domain, 'mail.example.com', $sites) as $name => $result) $out[] = $name.': '.trim($result['state'].' '.$result['text']);
	return implode(', ', $out);
}

check('everything is set', 'mx: ok mail.example.com, autoconfig: ok autoconfig.example.com, autodiscover: ok autodiscover.example.com:443', result('client.com'));
check('subdomain without its own name server', 'mx: ok mail.example.com, autoconfig: missing, autodiscover: missing', result('sub.client.com'));
check('nothing is set', 'mx: missing, autoconfig: missing, autodiscover: missing', result('missing.com'));
check('all records point to another provider', 'mx: other mx.provider.net, autoconfig: other autodiscover.provider.net, autodiscover: other autodiscover.provider.net:443', result('elsewhere.com'));
check('addresses instead of CNAME and SRV, own name in MX', 'mx: ok mx.direct.com, autoconfig: ok 192.0.2.10, autodiscover: ok autodiscover.direct.com', result('direct.com'));
check('the name autodiscover leads here, but no website has it', 'mx: missing, autoconfig: missing, autodiscover: missing', result('wildcard.com'));
check('SRV record with a wrong port', 'mx: missing, autoconfig: missing, autodiscover: other autodiscover.example.com:433', result('port.com'));
check('only an IPv6 address', 'mx: missing, autoconfig: ok 2001:db8::10, autodiscover: missing', result('six.com'));
check('the first name server refuses the question', 'mx: ok mail.example.com, autoconfig: missing, autodiscover: missing', result('second.com'));
check('domain that does not exist', 'mx: missing, autoconfig: missing, autodiscover: missing', result('nothing.invalid'));
check('the website is not in ISPConfig', 'mx: ok mail.example.com, autoconfig: found autoconfig.example.com, autodiscover: found autodiscover.example.com:443', result('client.com', array()));
check('the first DNS server does not answer', 'mx: ok mail.example.com, autoconfig: ok autoconfig.example.com, autodiscover: ok autodiscover.example.com:443', result('client.com', array('autoconfig.example.com'), array('127.0.0.5', '127.0.0.1')));
check('no DNS server answers', 'mx: unknown, autoconfig: unknown, autodiscover: unknown', result('client.com', array('autoconfig.example.com'), array('127.0.0.5')));

finish();
