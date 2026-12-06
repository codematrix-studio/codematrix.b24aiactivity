<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Localization\Loc;

$arActivityDescription = [
    'NAME' => Loc::getMessage('BAH_FP_TITLE'),
    'DESCRIPTION' => Loc::getMessage('BAH_FP_DESC'),
    "TYPE" => "activity",
    'CLASS' => 'BrBusinessAiHelperFileParser',
    'JSCLASS' => 'BizProcActivity',
    "CATEGORY" => [
        "ID" => "BR_BUSINESS_AI_HELPER",
        "OWN_ID" => 'BR_BUSINESS_AI_HELPER',
        "OWN_NAME" => Loc::getMessage('BR_BUSINESS_AI_HELPER'),
    ],
    "RETURN" => [
        'Result' => [
            'NAME' => Loc::getMessage('BAH_FP_RESULT'),
            'TYPE' => \Bitrix\Bizproc\FieldType::STRING,
        ],
        'ExecuteError' => [
            'NAME' => Loc::getMessage('BAH_FP_EXECUTE_ERROR'),
            'TYPE' => \Bitrix\Bizproc\FieldType::STRING,
        ],
    ],
];