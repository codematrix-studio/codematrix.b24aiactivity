<?php

const NO_KEEP_STATISTIC = 'Y';
const NO_AGENT_STATISTIC = 'Y';
const NO_AGENT_CHECK = true;
const DisableEventsCheck = true;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main;
use Bitrix\Catalog;

if (!\Bitrix\Main\Loader::includeModule('bestrank.businessaihelper'))
{
    return;
}

global $APPLICATION;

$request = Main\Context::getCurrent()->getRequest();

if (!$request->isPost() || !check_bitrix_sessid())
{
    return;
}

$action = $request->get('ACTION');
if ($action === 'SAVE')
{
    $id = $request->get('ACTION_ENTITY_ID');
    $title = $request->get('TITLE');
    if (!$title)
    {
        return;
    }

    $fields = [
        'TITLE' => $title,
    ];
//    $result = Catalog\v2\AgentContract\Manager::update($id, $fields);
}


//$contractorsProvider = Bitrix\Catalog\v2\Contractor\Provider\Manager::getActiveProvider(
//    Bitrix\Catalog\v2\Contractor\Provider\Manager::PROVIDER_AGENT_CONTRACT
//);
//if ($contractorsProvider)
//{
//    $contractorsProvider::processDocumentCardAjaxActions($action);
//}

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php';
die();