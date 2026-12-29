<?php
// Runs all tests. Usage: php tests/run.php

$exit_code = 0;
foreach(array('website.php', 'dns.php') as $test) {
	echo "== $test\n";
	passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/'.$test), $code);
	if($code !== 0) $exit_code = 1;
}
exit($exit_code);
