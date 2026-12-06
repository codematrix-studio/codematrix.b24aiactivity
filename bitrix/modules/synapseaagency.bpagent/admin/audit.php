<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Synapsea\BpAgent\Model\AuditTable;
use Synapsea\BpAgent\Model\TokenTable;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

Loc::loadMessages(__FILE__);

global $APPLICATION, $USER;

$moduleId = 'synapseaagency.bpagent';

if (!$USER->IsAuthorized() || $APPLICATION->GetGroupRight($moduleId) < 'R')
{
	$APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}

if (!Loader::includeModule($moduleId))
{
	$APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}

$APPLICATION->SetTitle(Loc::getMessage('BPAGENT_AUDIT_TITLE'));

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

$onlyWrites = ($_GET['writes'] ?? '') === 'Y';

$filter = [];
if ($onlyWrites)
{
	// Чтения в журнале намного больше, и при разборе «кто трогал шаблон»
	// они только мешают.
	$filter['@METHOD'] = ['POST', 'PUT'];
}

// См. комментарий на странице ключей: отсутствие таблиц — это сообщение,
// а не стек вызовов.
$rows = [];
$titles = [];
$tablesError = '';

try
{
	$rows = AuditTable::getList([
		'select' => ['ID', 'CREATED_AT', 'TOKEN_ID', 'METHOD', 'PATH', 'TEMPLATE_ID', 'STATUS', 'FORCED', 'CODE_TOUCHED', 'DETAILS'],
		'filter' => $filter,
		'order' => ['ID' => 'DESC'],
		'limit' => 200,
	])->fetchAll();

	foreach (TokenTable::getList(['select' => ['ID', 'TITLE']])->fetchAll() as $token)
	{
		$titles[(int)$token['ID']] = $token['TITLE'];
	}
}
catch (\Throwable $e)
{
	$tablesError = Loc::getMessage('BPAGENT_ERR_TABLES');
}

?>

<?php if ($tablesError !== ''): ?>
	<div class="adm-info-message-wrap adm-info-message-red">
		<div class="adm-info-message"><?= htmlspecialcharsbx($tablesError) ?></div>
	</div>
<?php endif; ?>

<p>
	<?php if ($onlyWrites): ?>
		<a href="synapseaagency_bpagent_audit.php?lang=<?= LANGUAGE_ID ?>"><?= Loc::getMessage('BPAGENT_SHOW_ALL') ?></a>
	<?php else: ?>
		<a href="synapseaagency_bpagent_audit.php?lang=<?= LANGUAGE_ID ?>&writes=Y"><?= Loc::getMessage('BPAGENT_ONLY_WRITES') ?></a>
	<?php endif; ?>
	&nbsp;·&nbsp;
	<a href="synapseaagency_bpagent_tokens.php?lang=<?= LANGUAGE_ID ?>"><?= Loc::getMessage('BPAGENT_TO_KEYS') ?></a>
</p>

<table class="adm-list-table">
	<thead>
		<tr class="adm-list-table-header">
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_A_WHEN') ?></td>
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_A_KEY') ?></td>
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_A_WHAT') ?></td>
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_A_TEMPLATE') ?></td>
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_A_RESULT') ?></td>
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_A_NOTE') ?></td>
		</tr>
	</thead>
	<tbody>
	<?php foreach ($rows as $row): ?>
		<?php
		$details = $row['DETAILS'] ? json_decode((string)$row['DETAILS'], true) : null;
		$notes = [];

		if ($row['FORCED'] === 'Y')
		{
			$notes[] = '<b style="color:#a00;">' . Loc::getMessage('BPAGENT_A_FORCED') . '</b>';
		}
		if ($row['CODE_TOUCHED'] === 'Y')
		{
			$notes[] = '<b style="color:#a00;">' . Loc::getMessage('BPAGENT_A_CODE') . '</b>';
		}
		if (!empty($details['comment']))
		{
			$notes[] = htmlspecialcharsbx((string)$details['comment']);
		}
		if (!empty($details['version_id']))
		{
			$notes[] = Loc::getMessage('BPAGENT_A_VERSION') . ' #' . (int)$details['version_id'];
		}
		if (!empty($details['restored_from']))
		{
			$notes[] = Loc::getMessage('BPAGENT_A_RESTORED') . ' #' . (int)$details['restored_from'];
		}
		if (!empty($details['ignored_errors']))
		{
			$notes[] = Loc::getMessage('BPAGENT_A_IGNORED')
				. ': ' . count($details['ignored_errors']);
		}

		$isWrite = in_array($row['METHOD'], ['POST', 'PUT'], true);
		$status = (int)$row['STATUS'];
		?>
		<tr class="adm-list-table-row"<?= $isWrite ? ' style="background:#fffdf0;"' : '' ?>>
			<td class="adm-list-table-cell" style="white-space:nowrap;">
				<?= $row['CREATED_AT'] ? $row['CREATED_AT']->format('d.m.Y H:i:s') : '' ?>
			</td>
			<td class="adm-list-table-cell">
				<?= htmlspecialcharsbx($titles[(int)$row['TOKEN_ID']] ?? ('#' . (int)$row['TOKEN_ID'])) ?>
			</td>
			<td class="adm-list-table-cell" style="font-size:11px;">
				<b><?= htmlspecialcharsbx((string)$row['METHOD']) ?></b>
				<?= htmlspecialcharsbx((string)$row['PATH']) ?>
			</td>
			<td class="adm-list-table-cell">
				<?= $row['TEMPLATE_ID'] ? '#' . (int)$row['TEMPLATE_ID'] : '' ?>
			</td>
			<td class="adm-list-table-cell">
				<span style="color:<?= $status < 300 ? '#0a0' : '#a00' ?>;"><?= $status ?></span>
			</td>
			<td class="adm-list-table-cell" style="font-size:11px;">
				<?= implode('<br>', $notes) ?>
			</td>
		</tr>
	<?php endforeach; ?>
	<?php if (!$rows): ?>
		<tr class="adm-list-table-row">
			<td class="adm-list-table-cell" colspan="6" style="color:#777;">
				<?= Loc::getMessage('BPAGENT_A_EMPTY') ?>
			</td>
		</tr>
	<?php endif; ?>
	</tbody>
</table>

<p style="color:#777;"><?= Loc::getMessage('BPAGENT_A_LIMIT') ?></p>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
