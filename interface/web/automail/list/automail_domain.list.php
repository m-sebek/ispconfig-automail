<?php

// Part of ISPConfig Automail, published under the BSD licence, see LICENSE.

$liste['table'] = 'automail_domain';
$liste['name'] = 'automail_domain';
$liste['table_idx'] = 'automail_domain_id';
$liste['search_prefix'] = 'search_';
$liste['records_per_page'] = '15';
$liste['file'] = 'domain_list.php';
$liste['edit_file'] = 'domain_edit.php';
$liste['delete_file'] = 'domain_del.php';
$liste['paging_tpl'] = 'templates/paging.tpl.htm';
$liste['auth'] = 'yes';

$liste['item'][] = array('field' => 'active',
	'datatype' => 'VARCHAR',
	'formtype' => 'SELECT',
	'op' => '=',
	'prefix' => '',
	'suffix' => '',
	'width' => '',
	'value' => array(
		'y' => $app->lng('yes_txt'),
		'n' => $app->lng('no_txt')
	)
);

$liste['item'][] = array('field' => 'domain_id',
	'datatype' => 'INTEGER',
	'formtype' => 'SELECT',
	'op' => '=',
	'prefix' => '',
	'suffix' => '',
	'datasource' => array(
		'type' => 'SQL',
		'querystring' => 'SELECT domain_id, domain FROM mail_domain WHERE domain_id IN (SELECT domain_id FROM automail_domain) AND {AUTHSQL} ORDER BY domain',
		'keyfield' => 'domain_id',
		'valuefield' => 'domain'
	),
	'width' => '',
	'value' => ''
);

$liste['item'][] = array('field' => 'in_hostname',
	'datatype' => 'VARCHAR',
	'formtype' => 'TEXT',
	'op' => 'like',
	'prefix' => '%',
	'suffix' => '%',
	'width' => '',
	'value' => ''
);

?>
