<?php
$module['name'] = 'automail';
$module['title'] = 'Automail';
$module['template'] = 'module.tpl.htm';
$module['startpage'] = 'automail/automail_list.php';
$module['tab_width'] = '';
$module['order'] = '50';
$module['icon'] = 'icon icon-mailuser';

$items = array();
$items[] = array(
	'title'   => 'Mail servers',
	'target'  => 'content',
	'link'    => 'automail/automail_list.php',
	'html_id' => 'automail_list'
);
$items[] = array(
	'title'   => 'Domain settings',
	'target'  => 'content',
	'link'    => 'automail/domain_list.php',
	'html_id' => 'automail_domain_list'
);
$items[] = array(
	'title'   => 'DNS status',
	'target'  => 'content',
	'link'    => 'automail/dns.php',
	'html_id' => 'automail_dns_status'
);
$items[] = array(
	'title'   => 'Info',
	'target'  => 'content',
	'link'    => 'automail/about.php',
	'html_id' => 'automail_about'
);

$module['nav'][] = array(
	'title' => 'Automail',
	'open'  => 1,
	'items' => $items
);

?>
