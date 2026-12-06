<?php

global $APPLICATION;

$MESS['WD_AI_MODULE_DEMO_NOTICE'] = '<div style="color:red"><b>The module &laquo;<a href="https://marketplace.1c-bitrix.ru/solutions/#MODULE_ID#/" target="_blank" style="color:red">#MODULE_NAME#</a>&raquo; is running in demo mode.</b></div><div><b>#DAYS#</b> left until the demo mode ends.</div><div>After the demo mode ends, the module will stop working.</div><div>To remove the restrictions, you need to <a href="https://marketplace.1c-bitrix.ru/tobasket.php?ID=#MODULE_ID#" target="_blank">purchase a license</a>.</div>';
$MESS['WD_AI_MODULE_EXPIRED'] = '<div style="color:red"><b>The demo period of the module &laquo;<a href="https://marketplace.1c-bitrix.ru/solutions/#MODULE_ID#/" target="_blank" style="color:red">#MODULE_NAME#</a>&raquo; has expired.</b></div><div>To continue using the module, you need to <a href="https://marketplace.1c-bitrix.ru/tobasket.php?ID=#MODULE_ID#" target="_blank">purchase a license</a>.</div>';
$MESS['WD_AI_MODULE_DAYS'] = ',day,days,,,days';

if(!(defined('BX_UTF') && BX_UTF === true)){
	$MESS['WD_AI_MODULE_DEMO_NOTICE'] = $APPLICATION->ConvertCharset($MESS['WD_AI_MODULE_DEMO_NOTICE'], 'UTF-8', 'CP1251');
	$MESS['WD_AI_MODULE_EXPIRED'] = $APPLICATION->ConvertCharset($MESS['WD_AI_MODULE_EXPIRED'], 'UTF-8', 'CP1251');
	$MESS['WD_AI_MODULE_DAYS'] = $APPLICATION->ConvertCharset($MESS['WD_AI_MODULE_DAYS'], 'UTF-8', 'CP1251');
}
