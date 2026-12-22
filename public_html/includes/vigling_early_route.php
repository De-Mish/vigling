<?php

\defined('_JEXEC') or die;

/**
 * Map short public paths before Joomla routing (SEF / nginx may not apply .htaccess aliases).
 */
$viglingReqPath = trim((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: ''), '/');
$viglingReqPath = strtolower($viglingReqPath);
if (str_ends_with($viglingReqPath, '/index.php')) {
	$viglingReqPath = substr($viglingReqPath, 0, -10);
	$viglingReqPath = rtrim($viglingReqPath, '/');
}
$viglingReqPathBase = $viglingReqPath;
if (str_contains($viglingReqPathBase, '/')) {
	$viglingReqPathBase = substr($viglingReqPathBase, strrpos($viglingReqPathBase, '/') + 1);
}

if ($viglingReqPath === 'component' || $viglingReqPath === 'kontakty' || $viglingReqPathBase === 'component' || $viglingReqPathBase === 'kontakty') {
	$itemId = (string) ($_GET['Itemid'] ?? $_REQUEST['Itemid'] ?? '171');
	$_GET['contacts_page'] = '1';
	$_REQUEST['contacts_page'] = '1';
	$_GET['Itemid'] = $itemId;
	$_REQUEST['Itemid'] = $itemId;
	unset($_GET['option'], $_GET['view'], $_REQUEST['option'], $_REQUEST['view']);
	$query = 'contacts_page=1&Itemid=' . rawurlencode($itemId);
	$extraQs = (string) ($_SERVER['QUERY_STRING'] ?? '');
	if ($extraQs !== '') {
		parse_str($extraQs, $extraParams);
		unset($extraParams['option'], $extraParams['view'], $extraParams['contacts_page'], $extraParams['Itemid']);
		if ($extraParams !== []) {
			$query .= '&' . http_build_query($extraParams);
		}
	}
	$_SERVER['QUERY_STRING'] = $query;
	$_SERVER['REQUEST_URI'] = '/index.php?' . $query;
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