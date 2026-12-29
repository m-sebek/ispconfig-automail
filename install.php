<?php

// Installs or updates ISPConfig Automail. Run it as root:
//   php install.php                     the ISPConfig module
//   php install.php --website=FOLDER    the ISPConfig module and the files of the Automail website

$ispconfig_dir = '/usr/local/ispconfig';
$backup_dir = '/var/backups';

// MD5 of website/htaccess in the versions up to 1.4.0
$old_htaccess = array('fb5903229671fa008cf4665b21ee478c');

function fail($message) {
	fwrite(STDERR, 'ERROR: '.$message."\n");
	exit(1);
}

function run($command) {
	passthru($command, $exit_code);
	if($exit_code !== 0) fail('This command failed: '.$command);
}

// Writes a new file and renames it, so that a symbolic link in its place is replaced and not followed
function install_file($source, $target, $mode, $owner) {
	$new = $target.'.automail-new';
	if(is_link($new) || file_exists($new)) unlink($new);
	$file = fopen($new, 'x');
	if(!$file || fwrite($file, file_get_contents($source)) === false || !fclose($file)) fail('This file cannot be written: '.$new);
	if(!chown($new, $owner['uid']) || !chgrp($new, $owner['gid']) || !chmod($new, $mode) || !rename($new, $target)) fail('This file cannot be installed: '.$target);
}

chdir(__DIR__);

// --- checks, before anything is changed

if($argc > 2 || ($argc == 2 && !preg_match('/^--website=./', $argv[1]))) fail('Usage: php install.php [--website=FOLDER]');
if(posix_geteuid() !== 0) fail('Please run this script as root.');
if(!is_dir($ispconfig_dir.'/interface/web')) fail('The ISPConfig interface was not found in '.$ispconfig_dir.'.');

$website = null;
if($argc == 2) {
	$folder = substr($argv[1], strlen('--website='));
	$website = realpath($folder);
	if($website === false || !is_dir($website)) fail('This folder does not exist: '.$folder);
	if(is_file($website.'/index.php') && strpos(file_get_contents($website.'/index.php'), 'autoconfig.inc.php') === false) fail('This folder contains a different website: '.$website);
}

include $ispconfig_dir.'/server/lib/config.inc.php';
include $ispconfig_dir.'/server/lib/mysql_clientdb.conf';

mysqli_report(MYSQLI_REPORT_OFF);
$db_port = !empty($conf['db_port']) ? (int)$conf['db_port'] : 3306;
$db = @new mysqli($clientdb_host, $clientdb_user, $clientdb_password, $conf['db_database'], $db_port);
if($db->connect_error) fail('No connection to the database: '.$db->connect_error);

// --- backup of the installed files

$module_dir = $ispconfig_dir.'/interface/web/automail';
$api_file = $ispconfig_dir.'/interface/lib/classes/remote.d/automail.inc.php';
$website_files = array('index.php', 'automail.php', 'autoconfig.inc.php', 'index.html', 'config.php', '.htaccess');

$backup = array($module_dir, $api_file);
if($website) foreach($website_files as $file) $backup[] = $website.'/'.$file;
$backup = array_filter($backup, 'file_exists');
if($backup) {
	if(!is_dir($backup_dir) && !mkdir($backup_dir, 0755, true)) fail('The backup folder cannot be created: '.$backup_dir);
	while(file_exists($backup_file = $backup_dir.'/ispconfig-automail-'.date('Ymd-His').'.tgz')) sleep(1);
	// Only root may read it, because it contains the password from config.php
	umask(0077);
	run('tar -C / -czf '.$backup_file.' '.implode(' ', array_map(function($path) { return escapeshellarg(ltrim($path, '/')); }, $backup)));
	umask(0022);
	echo "Backup of the previous files: $backup_file\n";
}

// --- database, before the files, so that a failure does not leave a module without its tables

$success = $db->multi_query(file_get_contents('sql/automail_db.sql'));
while($success && $db->more_results()) $success = $db->next_result();
if(!$success) fail('The database tables were not created: '.$db->error);

// --- ISPConfig module

$installed = $module_dir.' '.$api_file;
run('cp -rf interface '.$ispconfig_dir.'/');
run('chown -R ispconfig:ispconfig '.$installed);
run('chmod -R 750 '.$installed);
run('chmod -R 770 '.$module_dir.'/lib/lang');
echo "The ISPConfig module has been installed.\n";

// --- website

if($website) {
	// New files get the owner of the existing ones, or of the folder
	$owner = stat(is_file($website.'/autoconfig.inc.php') ? $website.'/autoconfig.inc.php' : $website);
	foreach(array('index.php', 'automail.php', 'autoconfig.inc.php') as $file) install_file('website/'.$file, $website.'/'.$file, 0644, $owner);

	if(!is_file($website.'/index.html')) install_file('website/index.html', $website.'/index.html', 0644, $owner);

	if(!is_file($website.'/.htaccess') || in_array(md5_file($website.'/.htaccess'), $old_htaccess)) {
		install_file('website/htaccess', $website.'/.htaccess', 0644, $owner);
	} elseif(md5_file($website.'/.htaccess') !== md5_file('website/htaccess')) {
		echo "NOTE: .htaccess has your own changes and was not replaced. Please compare it with website/htaccess.\n";
	}

	// config.php contains a password. ISPConfig runs PHP as the owner of the folder, so only this user may
	// read it. The group of the folder is not used, because it has all websites of the client in it.
	$config = $website.'/config.php';
	$folder_uid = fileowner($website);
	if(!is_file($config)) {
		install_file('website/config.php', $config, 0640, array('uid' => $folder_uid, 'gid' => 0));
		echo "NOTE: Please enter the remote user in $config.\n";
		if($folder_uid === 0) echo "NOTE: The folder belongs to root, so the user that runs PHP is not known. Please make sure that this user can read config.php.\n";
	} elseif(fileperms($config) & 0004) {
		echo "NOTE: Every user of this server can read the password in $config.";
		$user = posix_getpwuid($folder_uid);
		if($user && $folder_uid !== 0) {
			$file = escapeshellarg($config);
			echo " To change this, run:\nchown {$user['name']}:root $file && chmod 640 $file\n";
		} else {
			echo " Please allow it only to the user that runs PHP.\n";
		}
	}
	echo "The website has been installed in $website.\n";
}

?>
