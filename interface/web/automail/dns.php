<?php

// Part of ISPConfig Automail, published under the BSD licence, see LICENSE.

// Shows which mail domains have the DNS records for automatic setup. The page loads the result of
// each domain separately with ?domain_id=, because slow name servers would block the whole page.

require_once '../../lib/config.inc.php';
require_once '../../lib/app.inc.php';
require_once 'lib/classes/automail_dns.inc.php';

$app->auth->check_module_permissions('admin');

$lng_file = 'lib/lang/'.$_SESSION['s']['language'].'_automail_dns.lng';
if(!file_exists($lng_file)) $lng_file = 'lib/lang/en_automail_dns.lng';
include $lng_file;

// The names of the Automail website and its alias domains
$sites = array();
foreach($app->db->queryAllRecords("SELECT domain FROM web_domain WHERE (domain LIKE 'autoconfig.%' OR domain LIKE 'autodiscover.%') AND active = 'y' ORDER BY domain_id") as $site) {
	$sites[] = $site['domain'];
}

if(isset($_GET['domain_id'])) {
	$domain = $app->db->queryOneRecord('SELECT d.domain, s.server_name FROM mail_domain d, server s WHERE s.server_id = d.server_id AND d.domain_id = ?', $app->functions->intval($_GET['domain_id']));
	// The session is not needed any more and would make parallel requests wait
	session_write_close();

	$results = array();
	if($domain) {
		// Other public DNS servers can be set in interface/lib/config.inc.local.php
		$resolvers = !empty($conf['automail_dns_servers']) ? $conf['automail_dns_servers'] : array('1.1.1.1', '8.8.8.8');
		$dns = new automail_dns($resolvers);
		$results = $dns->check($domain['domain'], $domain['server_name'], $sites);
		foreach($results as $name => $result) $results[$name]['label'] = $wb['state_'.$result['state'].'_txt'];
	}
	header('Content-Type: application/json');
	echo json_encode($results);
	exit;
}

$app->uses('tpl');
$app->tpl->newTemplate('form.tpl.htm');
$app->tpl->setInclude('content_tpl', 'templates/dns.htm');
$app->tpl->setVar($wb);
$app->tpl->setLoop('domains', $app->db->queryAllRecords("SELECT domain_id, domain FROM mail_domain WHERE active = 'y' ORDER BY domain"));

// The recommended records, when the website is in ISPConfig
$names = array();
foreach($sites as $site) {
	$type = substr($site, 0, strpos($site, '.'));
	if(!isset($names[$type])) $names[$type] = $site;
}
if(count($names) == 2) {
	$app->tpl->setVar('autoconfig_name', $names['autoconfig']);
	$app->tpl->setVar('autodiscover_name', $names['autodiscover']);
}

$app->tpl_defaults();
$app->tpl->pparse();

?>
