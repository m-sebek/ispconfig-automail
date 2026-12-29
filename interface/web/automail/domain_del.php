<?php

// Part of ISPConfig Automail, published under the BSD licence, see LICENSE.

$list_def_file = 'list/automail_domain.list.php';
$tform_def_file = 'form/automail_domain.tform.php';

require_once '../../lib/config.inc.php';
require_once '../../lib/app.inc.php';

$app->auth->check_module_permissions('admin');

$app->uses('tpl,tform,tform_actions');
$app->load('tform_actions');

$page = new tform_actions;
$page->onDelete();

?>
