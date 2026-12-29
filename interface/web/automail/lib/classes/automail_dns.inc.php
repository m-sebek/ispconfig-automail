<?php

// Part of ISPConfig Automail, published under the BSD licence, see LICENSE.

// Checks the public DNS records that mail clients need. PHP can only ask the DNS server of the
// system, which may have its own version of a zone or an old answer. Therefore this class finds the
// name servers of the domain through public DNS servers, and then asks the name servers themselves.

class automail_dns {

	private $types = array('A' => 1, 'NS' => 2, 'CNAME' => 5, 'MX' => 15, 'AAAA' => 28, 'SRV' => 33);
	private $resolvers;
	private $port;
	private $timeout;

	public function __construct($resolvers, $port = 53, $timeout = 2) {
		$this->resolvers = $resolvers;
		$this->port = $port;
		$this->timeout = $timeout;
	}

	// $mail_host is the mail server of the domain, $sites are the names of the Automail website.
	// Returns the results for mx, autoconfig and autodiscover. Each one has a text with the record that
	// was found, and a state:
	// ok      = the record leads to this server
	// found   = there is a record, but $sites is empty, so there is nothing to compare it with
	// other   = the record leads somewhere else
	// missing = there is no record
	// unknown = no DNS server answered
	public function check($domain, $mail_host, $sites) {
		$servers = $this->name_servers($domain);
		if($servers === false) {
			$unknown = array('state' => 'unknown', 'text' => '');
			return array('mx' => $unknown, 'autoconfig' => $unknown, 'autodiscover' => $unknown);
		}

		$site_ips = array();
		foreach($sites as $site) $site_ips = array_merge($site_ips, $this->addresses($site, $this->resolvers)['ips']);

		return array(
			'mx' => $this->check_mx($domain, $servers, $mail_host),
			'autoconfig' => $this->check_host('autoconfig.'.$domain, $servers, $site_ips),
			'autodiscover' => $this->check_autodiscover($domain, $servers, $site_ips, $sites)
		);
	}

	private function check_mx($domain, $servers, $mail_host) {
		$records = $this->query($servers, $domain, 'MX');
		if($records === false) return array('state' => 'unknown', 'text' => '');

		$mail_ips = $this->addresses($mail_host, $this->resolvers)['ips'];
		$targets = array();
		foreach($records as $record) {
			if($record['type'] != 'MX') continue;
			$target = $record['target'];
			if($target == strtolower($mail_host) || $this->leads_to($target, $servers, $mail_ips)) return array('state' => 'ok', 'text' => $target);
			$targets[] = $target;
		}
		return array('state' => $targets ? 'other' : 'missing', 'text' => implode(' ', $targets));
	}

	private function check_autodiscover($domain, $servers, $site_ips, $sites) {
		$records = $this->query($servers, '_autodiscover._tcp.'.$domain, 'SRV');
		if($records === false) return array('state' => 'unknown', 'text' => '');

		$targets = array();
		foreach($records as $record) {
			if($record['type'] != 'SRV') continue;
			$text = $record['target'].':'.$record['port'];
			if(!$site_ips) return array('state' => 'found', 'text' => $text);
			// Outlook expects HTTPS
			if($record['port'] == 443 && $this->leads_to($record['target'], $servers, $site_ips)) return array('state' => 'ok', 'text' => $text);
			$targets[] = $text;
		}
		if($targets) return array('state' => 'other', 'text' => implode(' ', $targets));

		// Without the SRV record, Outlook tries this name
		$name = 'autodiscover.'.$domain;
		$result = $this->check_host($name, $servers, $site_ips);
		if($result['state'] == 'ok' || $result['state'] == 'found') $result['text'] = $name;
		// It leads to this server, for example through a wildcard record, but no website answers there
		if($result['state'] == 'ok' && !in_array($name, $sites)) return array('state' => 'missing', 'text' => '');
		return $result;
	}

	private function check_host($name, $servers, $site_ips) {
		$found = $this->addresses($name, $servers);
		if($found['ips'] === false) return array('state' => 'unknown', 'text' => '');
		$text = $found['target'] != '' ? $found['target'] : implode(' ', $found['ips']);
		if(!$found['ips']) return array('state' => $text != '' ? 'other' : 'missing', 'text' => $text);
		if(!$site_ips) return array('state' => 'found', 'text' => $text);
		return array('state' => array_intersect($found['ips'], $site_ips) ? 'ok' : 'other', 'text' => $text);
	}

	// The name can be in the checked domain, whose name servers know it best, or in any other domain
	private function leads_to($name, $servers, $ips) {
		foreach(array($this->resolvers, $servers) as $ask) {
			$found = $this->addresses($name, $ask)['ips'];
			if($found && array_intersect($found, $ips)) return true;
		}
		return false;
	}

	// Returns the addresses of a name (false when no server answers) and the target of its CNAME record
	private function addresses($name, $servers) {
		$ips = array();
		$target = '';
		$answered = false;
		foreach(array('A', 'AAAA') as $type) {
			$records = $this->query($servers, $name, $type);
			if($records === false) continue;
			$answered = true;
			foreach($records as $record) {
				if($record['type'] == $type) $ips[] = $record['target'];
				if($record['type'] == 'CNAME' && $target == '') $target = $record['target'];
			}
		}
		// A name server does not follow a CNAME into the domains of other name servers
		if(!$ips && $target != '' && $servers !== $this->resolvers) {
			$followed = $this->addresses($target, $this->resolvers)['ips'];
			if($followed) $ips = $followed;
		}
		return array('ips' => $answered ? array_unique($ips) : false, 'target' => $target);
	}

	// Returns the addresses of the name servers of a domain, or false when no DNS server answers
	private function name_servers($domain) {
		for($name = $domain; strpos($name, '.') !== false; $name = substr($name, strpos($name, '.') + 1)) {
			$records = $this->query($this->resolvers, $name, 'NS');
			if($records === false) return false;
			$ips = array();
			foreach($records as $record) {
				if($record['type'] != 'NS') continue;
				$found = $this->addresses($record['target'], $this->resolvers)['ips'];
				if($found) $ips = array_merge($ips, $found);
			}
			if($ips) return $ips;
		}
		return $this->resolvers;
	}

	// Asks the servers one by one until one of them answers. Returns its records, or false.
	private function query($servers, $name, $type) {
		foreach($servers as $server) {
			$records = $this->ask($server, $name, $type);
			if($records !== false) return $records;
		}
		return false;
	}

	private function ask($server, $name, $type) {
		$question = '';
		foreach(explode('.', $name) as $label) {
			if($label === '' || strlen($label) > 63) return array();
			$question .= chr(strlen($label)).$label;
		}
		$question .= "\0".pack('n2', $this->types[$type], 1);
		$id = random_bytes(2);

		if(strpos($server, ':') !== false) $server = '['.$server.']';
		$socket = @stream_socket_client('udp://'.$server.':'.$this->port, $errno, $errstr, $this->timeout);
		if(!$socket) return false;
		stream_set_timeout($socket, $this->timeout);
		@fwrite($socket, $id.pack('n5', 0x0100, 1, 0, 0, 0).$question);
		$packet = @fread($socket, 4096);
		fclose($socket);

		if(!is_string($packet) || strlen($packet) < 12 || substr($packet, 0, 2) !== $id) return false;
		$header = unpack('nflags/nquestions/nanswers', substr($packet, 2, 6));
		// 0 = answered, 3 = the name does not exist. Anything else is a problem of the server.
		$code = $header['flags'] & 0x0f;
		if($code == 3) return array();
		if($code != 0) return false;

		$offset = 12;
		for($i = 0; $i < $header['questions']; $i++) {
			$this->read_name($packet, $offset);
			$offset += 4;
		}
		$records = array();
		for($i = 0; $i < $header['answers']; $i++) {
			$this->read_name($packet, $offset);
			if($offset + 10 > strlen($packet)) break;
			$record = unpack('ntype/nclass/Nttl/nlength', substr($packet, $offset, 10));
			$offset += 10;
			$next = $offset + $record['length'];
			if($next > strlen($packet)) break;
			$record_type = array_search($record['type'], $this->types);
			$result = array('type' => $record_type);
			if($record_type == 'A' || $record_type == 'AAAA') {
				$result['target'] = (string)@inet_ntop(substr($packet, $offset, $record['length']));
			} elseif($record_type !== false) {
				if($record_type == 'MX') $offset += 2;
				if($record_type == 'SRV') {
					$result['port'] = $record['length'] > 6 ? unpack('n', substr($packet, $offset + 4, 2))[1] : 0;
					$offset += 6;
				}
				$result['target'] = strtolower($this->read_name($packet, $offset));
			}
			if($record_type !== false) $records[] = $result;
			$offset = $next;
		}
		return $records;
	}

	// Reads a name from a DNS packet and moves the offset behind it
	private function read_name($packet, &$offset) {
		$labels = array();
		$position = $offset;
		$jumped = false;
		// The limit stops packets whose pointers lead in a circle
		for($i = 0; $i < 128 && $position < strlen($packet); $i++) {
			$length = ord($packet[$position]);
			if($length >= 0xc0) {
				if($position + 1 >= strlen($packet)) break;
				if(!$jumped) $offset = $position + 2;
				$jumped = true;
				$position = (($length & 0x3f) << 8) | ord($packet[$position + 1]);
				continue;
			}
			$position++;
			if($length == 0) break;
			$labels[] = preg_replace('/[^\x21-\x7e]/', '?', substr($packet, $position, $length));
			$position += $length;
		}
		if(!$jumped) $offset = $position;
		return implode('.', $labels);
	}

}

?>
