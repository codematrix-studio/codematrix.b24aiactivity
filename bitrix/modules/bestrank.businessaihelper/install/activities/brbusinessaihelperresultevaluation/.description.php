<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Localization\Loc;

$arActivityDescription = [
    'NAME' => Loc::getMessage('BAH_RE_NAME'),
    'DESCRIPTION' => Loc::getMessage('BAH_RE_DESC'),
    "TYPE" => "activity",
    'CLASS' => 'BrBusinessAiHelperResultEvaluation',
    'JSCLASS' => 'BizProcActivity',
    "CATEGORY" => [
        "ID" => "BR_BUSINESS_AI_HELPER",
        "OWN_ID" => 'BR_BUSINESS_AI_HELPER',
        "OWN_NAME" => Loc::getMessage('BR_BUSINESS_AI_HELPER'),
    ],
    "RETURN" => [
        'ExecuteError' => [
            'NAME' => Loc::getMessage('BAH_RE_EXECUTE_ERROR'),
            'TYPE' => \Bitrix\Bizproc\FieldType::STRING,
        ],
    ],
];