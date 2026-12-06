<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Localization\Loc;

$arActivityDescription = [
    'NAME' => Loc::getMessage('BAH_STAA_TITLE'),
    'DESCRIPTION' => Loc::getMessage('BAH_STAA_DESC'),
    "TYPE" => "activity",
    'CLASS' => 'BrBusinessAiHelperSendToAiAgent',
    'JSCLASS' => 'BizProcActivity',
    "CATEGORY" => [
        "ID" => "BR_BUSINESS_AI_HELPER",
        "OWN_ID" => 'BR_BUSINESS_AI_HELPER',
        "OWN_NAME" => Loc::getMessage('BR_BUSINESS_AI_HELPER'),
    ],
    'ADDITIONAL_RESULT' => ['ResultFields']
];