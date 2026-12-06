<?php

if (!check_bitrix_sessid())
{
	return;
}

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

/** @var CMain $APPLICATION */
global $APPLICATION;

if ($ex = $APPLICATION->GetException())
{
	echo CAdminMessage::ShowMessage([
		'TYPE' => 'ERROR',
		'MESSAGE' => Loc::getMessage('BPAGENT_UNSTEP_ERROR'),
		'DETAILS' => $ex->GetString(),
		'HTML' => true,
	]);
}
?>
<form action="<?= $APPLICATION->GetCurPage() ?>">
	<?= bitrix_sessid_post() ?>
	<input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
	<input type="hidden" name="id" value="synapseaagency.bpagent">
	<input type="hidden" name="uninstall" value="Y">
	<input type="hidden" name="step" value="2">

	<?= CAdminMessage::ShowMessage([
		'TYPE' => 'PROGRESS',
		'MESSAGE' => Loc::getMessage('BPAGENT_UNSTEP_WARNING'),
		'HTML' => true,
	]) ?>

	<p>
		<label>
			<input type="checkbox" name="savedata" value="Y" checked>
			<?= Loc::getMessage('BPAGENT_UNSTEP_SAVEDATA') ?>
		</label>
	</p>

	<input type="submit" name="" value="<?= Loc::getMessage('BPAGENT_UNSTEP_SUBMIT') ?>">
</form>
