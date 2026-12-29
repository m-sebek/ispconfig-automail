<?php

// Part of ISPConfig Automail, published under the BSD licence, see LICENSE.

// Settings of one mail domain. Empty fields leave the settings of its mail server.

$hostname_filters = array(
	array('event' => 'SAVE', 'type' => 'IDNTOASCII'),
	array('event' => 'SHOW', 'type' => 'IDNTOUTF8'),
	array('event' => 'SAVE', 'type' => 'TOLOWER')
);
$ssl_values = array('' => 'server_setting_txt', 'y' => 'ssl_on_txt', 'n' => 'ssl_off_txt');

$form['title'] = 'Automail';
$form['description'] = '';
$form['name'] = 'automail_domain';
$form['action'] = 'domain_edit.php';
$form['db_table'] = 'automail_domain';
$form['db_table_idx'] = 'automail_domain_id';
$form['db_history'] = 'no';
$form['tab_default'] = 'domain';
$form['list_default'] = 'domain_list.php';
$form['auth'] = 'no'; // yes / no

$form['auth_preset']['userid'] = 0; // 0 = id of the user, > 0 id must match with id of current user
$form['auth_preset']['groupid'] = 0; // 0 = default groupid of the user, > 0 id must match with groupid of current user
$form['auth_preset']['perm_user'] = 'riud'; //r = read, i = insert, u = update, d = delete
$form['auth_preset']['perm_group'] = 'riud'; //r = read, i = insert, u = update, d = delete
$form['auth_preset']['perm_other'] = ''; //r = read, i = insert, u = update, d = delete

$form['tabs']['domain'] = array(
	'title' => 'Domain settings',
	'width' => 70,
	'template' => 'templates/domain_edit.htm',
	'fields' => array(
		'domain_id' => array(
			'datatype' => 'INTEGER',
			'formtype' => 'SELECT',
			'default' => '',
			'validators' => array(
				array('type' => 'NOTEMPTY', 'errmsg' => 'domain_error_empty'),
				array('type' => 'UNIQUE', 'allowempty' => 'n', 'errmsg' => 'domain_error_unique')
			),
			'datasource' => array(
				'type' => 'SQL',
				'querystring' => 'SELECT domain_id, domain FROM mail_domain WHERE {AUTHSQL} ORDER BY domain',
				'keyfield' => 'domain_id',
				'valuefield' => 'domain'
			),
			'value' => ''
		),
		'email_provider' => array(
			'datatype' => 'VARCHAR',
			'formtype' => 'TEXT',
			'default' => '',
			'validators' => array(array('type' => 'REGEX', 'regex' => '/^([a-zA-Z_\-\d\.]+)?$/', 'errmsg' => 'provider_error_regex')),
			'value' => '',
			'width' => '15',
			'maxlength' => '255'
		),
		'display_name' => array(
			'datatype' => 'VARCHAR',
			'formtype' => 'TEXT',
			'default' => '',
			'value' => '',
			'width' => '15',
			'maxlength' => '255'
		),
		'in_hostname' => array(
			'datatype' => 'VARCHAR',
			'formtype' => 'TEXT',
			'default' => '',
			'filters' => $hostname_filters,
			'validators' => array(array('type' => 'REGEX', 'regex' => '/^([\w\.\-]{2,255}\.[a-zA-Z0-9\-]{2,30})?$/', 'errmsg' => 'in_hostname_error_regex')),
			'value' => '',
			'width' => '40',
			'maxlength' => '255'
		),
		'out_hostname' => array(
			'datatype' => 'VARCHAR',
			'formtype' => 'TEXT',
			'default' => '',
			'filters' => $hostname_filters,
			'validators' => array(array('type' => 'REGEX', 'regex' => '/^([\w\.\-]{2,255}\.[a-zA-Z0-9\-]{2,30})?$/', 'errmsg' => 'out_hostname_error_regex')),
			'value' => '',
			'width' => '40',
			'maxlength' => '255'
		),
		'imap_port' => array(
			'datatype' => 'VARCHAR',
			'formtype' => 'TEXT',
			'default' => '',
			'validators' => array(array('type' => 'ISINT', 'errmsg' => 'port_error_isint')),
			'value' => '',
			'width' => '15',
			'maxlength' => '5'
		),
		'pop3_port' => array(
			'datatype' => 'VARCHAR',
			'formtype' => 'TEXT',
			'default' => '',
			'validators' => array(array('type' => 'ISINT', 'errmsg' => 'port_error_isint')),
			'value' => '',
			'width' => '15',
			'maxlength' => '5'
		),
		'smtp_port' => array(
			'datatype' => 'VARCHAR',
			'formtype' => 'TEXT',
			'default' => '',
			'validators' => array(array('type' => 'ISINT', 'errmsg' => 'port_error_isint')),
			'value' => '',
			'width' => '15',
			'maxlength' => '5'
		),
		'use_ssl_in' => array(
			'datatype' => 'VARCHAR',
			'formtype' => 'SELECT',
			'default' => '',
			'value' => $ssl_values
		),
		'use_ssl_out' => array(
			'datatype' => 'VARCHAR',
			'formtype' => 'SELECT',
			'default' => '',
			'value' => $ssl_values
		),
		'active' => array(
			'datatype' => 'VARCHAR',
			'formtype' => 'CHECKBOX',
			'default' => 'y',
			'value' => array(0 => 'n', 1 => 'y')
		),
	)
);

?>
