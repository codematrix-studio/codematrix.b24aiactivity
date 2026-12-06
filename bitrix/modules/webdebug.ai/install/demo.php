<?php

declare(strict_types=1);

namespace WD\AI\Install;

use CModule as BxModule;

$ModuleID = basename(dirname(__DIR__));

global $MESS, $APPLICATION, $USER;

/** @var \CMain $APPLICATION */

$MESS['WD_AI_MODULE_DEMO_NOTICE'] = '<div style="color:red"><b>Модуль &laquo;<a href="https://marketplace.1c-bitrix.ru/solutions/#MODULE_ID#/" target="_blank" style="color:red">#MODULE_NAME#</a>&raquo; работает в демонстрационном режиме.</b></div><div>До завершения демо-режима осталось <b>#DAYS#</b>.</div><div>После завершения демо-режима модуль перестанет функционировать.</div><div>Для снятия ограничений необходимо <a href="https://marketplace.1c-bitrix.ru/tobasket.php?ID=#MODULE_ID#" target="_blank">приобрести лицензию</a>.</div>';
$MESS['WD_AI_MODULE_EXPIRED'] = '<div style="color:red"><b>Демонстрационный срок работы модуля &laquo;<a href="https://marketplace.1c-bitrix.ru/solutions/#MODULE_ID#/" target="_blank" style="color:red">#MODULE_NAME#</a>&raquo; завершен.</b></div><div>Для продолжения работы модуля необходимо <a href="https://marketplace.1c-bitrix.ru/tobasket.php?ID=#MODULE_ID#" target="_blank">приобрести лицензию</a>.</div>';
$MESS['WD_AI_MODULE_DAYS'] = ',день,дня,,,дней';

if(!defined('BX_UTF')){
	$MESS['WD_AI_MODULE_DEMO_NOTICE'] = $APPLICATION->ConvertCharset($MESS['WD_AI_MODULE_DEMO_NOTICE'], 'UTF-8', 'CP1251');
	$MESS['WD_AI_MODULE_EXPIRED'] = $APPLICATION->ConvertCharset($MESS['WD_AI_MODULE_EXPIRED'], 'UTF-8', 'CP1251');
	$MESS['WD_AI_MODULE_DAYS'] = $APPLICATION->ConvertCharset($MESS['WD_AI_MODULE_DAYS'], 'UTF-8', 'CP1251');
}

$ModuleID_ = str_replace('.', '_', $ModuleID);
$ModuleName = $ModuleID;
require_once __DIR__.'/index.php';

$moduleClass = str_replace('.', '_', $ModuleID);
$module = new $moduleClass();
if ($module instanceof BxModule) {
	$ModuleName = $module->MODULE_NAME;
}
unset($module);

$messageReplace = [
	'#MODULE_NAME#' => $ModuleName,
	'#MODULE_ID#' => $ModuleID,
];
$MESS['WD_AI_MODULE_DEMO_NOTICE'] = str_replace(
	array_keys($messageReplace),
	array_values($messageReplace),
	(string)($MESS['WD_AI_MODULE_DEMO_NOTICE'] ?? '')
);
$MESS['WD_AI_MODULE_EXPIRED'] = str_replace(
	array_keys($messageReplace),
	array_values($messageReplace),
	(string)($MESS['WD_AI_MODULE_EXPIRED'] ?? '')
);

$isExpired = false;
$skipIncludeProlog = $skipIncludeProlog ?? false;

$ModuleMode = BxModule::IncludeModuleEx($ModuleID);

$APPLICATION->AddHeadString('<style>#'.$ModuleID_.'_demo_note > .adm-info-message{margin:0!important;}</style>');

if(!function_exists(__NAMESPACE__ . '\\WdAiModuleWordForm')){
	/**
	 * @param array<int,string> $words
	 * @return string
	 */
	function WdAiModuleWordForm(string $value, array $words): string
	{
		$value = trim($value);
		$lastSymbol = substr($value, -1);
		$subLastSymbol = substr($value, -2, 1);
		if(strlen($value) >= 2 && $subLastSymbol == '1'){
			return $words['5'];
		}
		if($lastSymbol == '1'){
			return $words['1'];
		}
		if($lastSymbol >= 2 && $lastSymbol <= 4){
			return $words['2'];
		}
		return $words['5'];
	}
}

if($ModuleMode == MODULE_DEMO){
	$now = time();
	if(defined($ModuleID_.'_OLDSITEEXPIREDATE') && $now < constant($ModuleID_.'_OLDSITEEXPIREDATE')){
		$expire = getdate(constant($ModuleID_.'_OLDSITEEXPIREDATE'));
		$nowParts = getdate($now);
		$expireTimestamp = gmmktime($expire['hours'], $expire['minutes'], $expire['seconds'], $expire['mon'], $expire['mday'], $expire['year']);
		$nowTimestamp = gmmktime($expire['hours'], $expire['minutes'], $expire['seconds'], $nowParts['mon'], $nowParts['mday'], $nowParts['year']);
		$days = ($expireTimestamp - $nowTimestamp) / 86400;
		if($skipIncludeProlog !== true){
			require_once $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_admin_after.php';
		}
		print BeginNote('id="'.$ModuleID_.'_demo_note"');
		print GetMessage('WD_AI_MODULE_DEMO_NOTICE', [
			'#DAYS#' => $days.' '.WdAiModuleWordForm((string)$days, explode(',', GetMessage('WD_AI_MODULE_DAYS'))),
		]);
		print EndNote();
		print '<br/>';
	}
	else{
		$isExpired = true;
	}
}

if($ModuleMode == MODULE_DEMO_EXPIRED || $isExpired){
	if($skipIncludeProlog !== true){
		require_once $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_admin_after.php';
	}
	print BeginNote('id="'.$ModuleID_.'_demo_note"');
	print GetMessage('WD_AI_MODULE_EXPIRED');
	print EndNote();
}
