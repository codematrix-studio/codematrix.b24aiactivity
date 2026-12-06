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
		'MESSAGE' => Loc::getMessage('BPAGENT_STEP_ERROR'),
		'DETAILS' => $ex->GetString(),
		'HTML' => true,
	]);
}
else
{
	echo CAdminMessage::ShowNote(Loc::getMessage('BPAGENT_STEP_OK'));
	?>
	<p><?= Loc::getMessage('BPAGENT_STEP_NEXT') ?></p>
	<ol>
		<li><?= Loc::getMessage('BPAGENT_STEP_SELFCHECK') ?></li>
		<li><?= Loc::getMessage('BPAGENT_STEP_TOKEN') ?></li>
		<li><?= Loc::getMessage('BPAGENT_STEP_SKILL') ?></li>
	</ol>
	<?php
}
?>
<form action="<?= $APPLICATION->GetCurPage() ?>">
	<input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
	<input type="submit" name="" value="<?= Loc::getMessage('BPAGENT_BACK') ?>">
</form>
