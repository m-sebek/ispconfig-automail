<?php
// Shared by the tests: a temporary directory, background servers and the comparison of results

$dir = sys_get_temp_dir().'/automail-test-'.getmypid();
mkdir($dir);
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

function check($name, $expected, $actual) {
	global $failed;
	if($expected === $actual) {
		echo "ok    $name\n";
	} else {
		$failed++;
		echo "FAIL  $name\n      expected: $expected\n      actual:   $actual\n";
	}
}

function finish() {
	global $failed;
	echo $failed ? "\n$failed test(s) failed.\n" : "\nAll tests passed.\n";
	exit($failed ? 1 : 0);
}

register_shutdown_function(function() {
	global $dir, $processes;
	foreach($processes as $process) proc_terminate($process);
	array_map('unlink', array_merge(glob($dir.'/website/*'), glob($dir.'/*.*')));
	if(is_dir($dir.'/website')) rmdir($dir.'/website');
	rmdir($dir);
});
