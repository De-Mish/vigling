<?php

\defined('_JEXEC') or die;

/**
 * Map short public paths before Joomla routing (SEF / nginx may not apply .htaccess aliases).
 */
$viglingReqPath = trim((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: ''), '/');
$viglingReqPath = strtolower($viglingReqPath);

if ($viglingReqPath === 'component' || $viglingReqPath === 'kontakty') {
	$_GET['contacts_page'] = '1';
	$_REQUEST['contacts_page'] = '1';
	$_GET['option'] = $_GET['option'] ?? 'com_content';
	$_REQUEST['option'] = $_REQUEST['option'] ?? $_GET['option'];
	$_GET['view'] = $_GET['view'] ?? 'featured';
	$_REQUEST['view'] = $_REQUEST['view'] ?? $_GET['view'];
	if (empty($_GET['Itemid'])) {
		$_GET['Itemid'] = '171';
		$_REQUEST['Itemid'] = '171';
	}
} elseif ($viglingReqPath === 'priloshenie') {
	$_GET['app_install_guide'] = '1';
	$_REQUEST['app_install_guide'] = '1';
	$_GET['option'] = $_GET['option'] ?? 'com_content';
	$_REQUEST['option'] = $_REQUEST['option'] ?? $_GET['option'];
	$_GET['view'] = $_GET['view'] ?? 'featured';
	$_REQUEST['view'] = $_REQUEST['view'] ?? $_GET['view'];
} elseif ($viglingReqPath === 'privacy-policy') {
	$_GET['privacy_page'] = '1';
	$_REQUEST['privacy_page'] = '1';
	$_GET['option'] = $_GET['option'] ?? 'com_content';
	$_REQUEST['option'] = $_REQUEST['option'] ?? $_GET['option'];
	$_GET['view'] = $_GET['view'] ?? 'featured';
	$_REQUEST['view'] = $_REQUEST['view'] ?? $_GET['view'];
}