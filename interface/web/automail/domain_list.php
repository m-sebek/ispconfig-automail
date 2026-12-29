<?php

// Part of ISPConfig Automail, published under the BSD licence, see LICENSE.

require_once '../../lib/config.inc.php';
require_once '../../lib/app.inc.php';

$list_def_file = 'list/automail_domain.list.php';

$app->auth->check_module_permissions('admin');

$app->uses('listform_actions');

// Settings of deleted mail domains have no effect, so they are not listed.
$app->listform_actions->SQLExtWhere = 'automail_domain.domain_id IN (SELECT domain_id FROM mail_domain)';
$app->listform_actions->onLoad();

?>
