<?php

define('NO_KEEP_STATISTIC', 'Y');
define('NO_AGENT_STATISTIC', 'Y');
define('NO_AGENT_CHECK', true);
define('PUBLIC_AJAX_MODE', true);
define('DisableEventsCheck', true);

$siteID = isset($_REQUEST['site']) ? mb_substr(preg_replace('/[^a-z0-9_]/i', '', $_REQUEST['site']), 0, 2) : '';
if ($siteID !== '') {
    define('SITE_ID', $siteID);
}

require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}

if (!CModule::IncludeModule('bestrank.businessaihelper') || !check_bitrix_sessid()) {
    die();
}

global $APPLICATION, $USER;

if (!$USER->IsAuthorized() || ($APPLICATION->GetGroupRight('bestrank.businessaihelper') < 'W' && !$USER->IsAdmin())) {
    http_response_code(403);
    die();
}

Header('Content-Type: text/html; charset=' . LANG_CHARSET);
$APPLICATION->ShowAjaxHead();

$componentData = isset($_REQUEST['PARAMS']) && is_array($_REQUEST['PARAMS']) ? $_REQUEST['PARAMS'] : [];
$rawParams = is_array($componentData['params'] ?? null) ? $componentData['params'] : [];
$componentParams = [
    'PROMPT_ID' => (int)($rawParams['PROMPT_ID'] ?? 0),
    'MODEL_ID' => (int)($rawParams['MODEL_ID'] ?? 0),
    'GRID_ID' => (string)($rawParams['GRID_ID'] ?? ''),
    'SERVICE_URL' => (string)($rawParams['SERVICE_URL'] ?? ''),
];
$template = (($componentData['template'] ?? '') === '.default') ? '.default' : '';

$APPLICATION->IncludeComponent(
    'bestrank:businessaihelper.prompt.useslist',
    $template,
    $componentParams,
    false,
    ['HIDE_ICONS' => 'Y', 'ACTIVE_COMPONENT' => 'Y']
);


require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php');
die();