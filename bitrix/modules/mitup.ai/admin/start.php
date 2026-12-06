<?
/**
 * Created by @aviseen
 * mitup.ru
 */

require_once($_SERVER['DOCUMENT_ROOT']."/bitrix/modules/main/include/prolog_admin_before.php");

use \Bitrix\Main\Loader;
use \Bitrix\Main\Localization\Loc;
use \Mitup\Ai\CMitupAi;

Loc::loadMessages(__FILE__);
$module_id = 'mitup.ai';

$modulePermissions = $APPLICATION->GetGroupRight($module_id);
if ($modulePermissions < 'W')
    $APPLICATION->AuthForm('');

require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_after.php");
$APPLICATION->SetTitle(Loc::getMessage("MITUP_AI_TITLE"));
?>
<?=Loc::getMessage("MITUP_AI_PAGE_TEXT")?>
<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");?>