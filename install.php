<?php

// Installs or updates the ISPConfig module Automail. Run it as root: php install.php

$ispconfig_dir = '/usr/local/ispconfig';

function fail($message) {
	fwrite(STDERR, 'ERROR: '.$message."\n");
	exit(1);
}

function run($command) {
	passthru($command, $exit_code);
	if($exit_code !== 0) fail('This command failed: '.$command);
}

chdir(__DIR__);

if(posix_geteuid() !== 0) fail('Please run this script as root.');
if(!is_dir($ispconfig_dir.'/interface/web')) fail('The ISPConfig interface was not found in '.$ispconfig_dir.'.');

// The database comes first, so that a failure does not leave a module without its table.
include $ispconfig_dir.'/server/lib/config.inc.php';
include $ispconfig_dir.'/server/lib/mysql_clientdb.conf';

mysqli_report(MYSQLI_REPORT_OFF);
$db_port = !empty($conf['db_port']) ? (int)$conf['db_port'] : 3306;
$db = @new mysqli($clientdb_host, $clientdb_user, $clientdb_password, $conf['db_database'], $db_port);
if($db->connect_error) fail('No connection to the database: '.$db->connect_error);
if(!$db->query(file_get_contents('sql/automail_db.sql'))) fail('The table mail_config was not created: '.$db->error);

$module_dir = $ispconfig_dir.'/interface/web/automail';
$installed = $module_dir.' '.$ispconfig_dir.'/interface/lib/classes/remote.d/automail.inc.php';
run('cp -rf interface '.$ispconfig_dir.'/');
run('chown -R ispconfig:ispconfig '.$installed);
run('chmod -R 750 '.$installed);
run('chmod -R 770 '.$module_dir.'/lib/lang');

echo "ISPConfig Automail module has been installed.\n";

?>
