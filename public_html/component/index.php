<?php

/**
 * Bootstrap for /component and /component/ when the server maps this directory directly.
 * Contacts content is rendered in templates/ryba when contacts_page=1 (see index.php there).
 */
$_GET['contacts_page'] = '1';
$_REQUEST['contacts_page'] = '1';
if (empty($_GET['Itemid'])) {
	$_GET['Itemid'] = '171';
}
if (empty($_REQUEST['Itemid'])) {
	$_REQUEST['Itemid'] = $_GET['Itemid'];
}

require_once dirname(__DIR__) . '/index.php';