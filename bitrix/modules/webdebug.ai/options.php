<?php

declare(strict_types=1);

namespace WD\AI\Admin;

use CAdminTabControl as BxAdminTabControl;
use Bitrix\Main\Loader as BxLoader;

use WD\AI\Bitrix\Access;

/** @var \CMain $APPLICATION */
global $APPLICATION;

$moduleId = basename(__DIR__);
$module_id = $moduleId;

if (!BxLoader::includeModule($moduleId)) {
	return;
}

IncludeModuleLangFile($_SERVER['DOCUMENT_ROOT'] . BX_ROOT . '/modules/main/options.php');

$right = Access::getRight($moduleId);
if ($right < Access::READ) {
	return;
}
$canEdit = $right >= Access::WRITE;

$tabs = [
	[
		'DIV' => 'rights',
		'TAB' => GetMessage('MAIN_TAB_RIGHTS'),
		'TITLE' => GetMessage('MAIN_TAB_TITLE_RIGHTS'),
	],
];

$tabControl = new BxAdminTabControl('wd_ai_options', $tabs);
$actionUrl = $APPLICATION->GetCurPage()
	. '?mid=' . urlencode($moduleId)
	. '&lang=' . LANGUAGE_ID;

?>
<form method="post" action="<?=$actionUrl?>" name="wd_ai_options">
	<?=bitrix_sessid_post()?>
	<?php $tabControl->Begin();?>
	<?php $tabControl->BeginNextTab();?>
	<?php require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/admin/group_rights.php');?>
	<?php $tabControl->Buttons();?>
	<?php if ($canEdit) :?>
		<input type="submit" name="Update" value="<?=GetMessage('MAIN_SAVE')?>" />
		<input type="hidden" name="Update" value="Y" />
		<input type="submit" name="Apply" value="<?=GetMessage('MAIN_APPLY')?>" />
	<?php endif?>
	<?php $tabControl->End();?>
</form>
<?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid()) :?>
	<?php
	LocalRedirect(
		$APPLICATION->GetCurPage()
		. '?mid=' . urlencode($moduleId)
		. '&lang=' . urlencode(LANGUAGE_ID)
		. '&' . $tabControl->ActiveTabParam()
	);
	?>
<?php endif?>
