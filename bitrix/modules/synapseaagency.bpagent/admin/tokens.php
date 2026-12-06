<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Synapsea\BpAgent\Auth;
use Synapsea\BpAgent\Input;
use Synapsea\BpAgent\Model\TokenTable;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

Loc::loadMessages(__FILE__);

global $APPLICATION, $USER;

$moduleId = 'synapseaagency.bpagent';

// Ключи дают право править боевые бизнес-процессы, поэтому страница только
// для тех, у кого полный доступ к модулю. Права уровня «чтение» здесь
// недостаточно: выдача ключа — это не чтение.
if (!$USER->IsAuthorized() || $APPLICATION->GetGroupRight($moduleId) < 'W')
{
	$APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}

if (!Loader::includeModule($moduleId))
{
	$APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}

$APPLICATION->SetTitle(Loc::getMessage('BPAGENT_TOKENS_TITLE'));

$message = '';
$issuedToken = '';

// ------------------------------------------------------------------ действия

if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid())
{
	if (($_POST['action'] ?? '') === 'issue')
	{
		$scopes = array_values(array_intersect(
			(array)($_POST['scopes'] ?? []),
			Auth::ALL_SCOPES
		));

		$title = trim((string)($_POST['title'] ?? ''));

		if ($title === '')
		{
			$message = Loc::getMessage('BPAGENT_ERR_TITLE');
		}
		elseif (!$scopes)
		{
			$message = Loc::getMessage('BPAGENT_ERR_SCOPES');
		}
		else
		{
			try
			{
				$documentTypes = Input::documentTypes((string)($_POST['document_types'] ?? ''));
				$templateIds = Input::idList((string)($_POST['template_ids'] ?? ''));
				$result = TokenTable::issue(
					$title,
					$scopes,
					$documentTypes,
					$templateIds,
					(int)$USER->GetID()
				);

				$issuedToken = $result['token'];
			}
			catch (\InvalidArgumentException $e)
			{
				$message = Loc::getMessage('BPAGENT_ERR_INPUT');
			}
			catch (\Throwable $e)
			{
				$message = Loc::getMessage('BPAGENT_ERR_TABLES');
			}
		}
	}

	if (($_POST['action'] ?? '') === 'revoke' && !empty($_POST['id']))
	{
		try
		{
			TokenTable::revoke(Input::positiveId($_POST['id'], 'id'));
			$message = Loc::getMessage('BPAGENT_REVOKED');
		}
		catch (\Throwable $e)
		{
			$message = Loc::getMessage('BPAGENT_ERR_TABLES');
		}
	}
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

// Таблиц может не быть: установку прерывали, базу переносили, модуль
// ставили из архива поверх. Страница в этом случае должна объяснить,
// что делать, а не падать стеком на пол-экрана.
$rows = [];

try
{
	$rows = TokenTable::getList([
		'select' => [
			'ID', 'TITLE', 'SCOPES', 'ACTIVE', 'CREATED_AT',
			'LAST_USED_AT', 'DOCUMENT_TYPES', 'TEMPLATE_IDS',
		],
		'order' => ['ID' => 'DESC'],
	])->fetchAll();
}
catch (\Throwable $e)
{
	$message = Loc::getMessage('BPAGENT_ERR_TABLES');
}

?>

<?php if ($issuedToken !== ''): ?>
	<div class="adm-info-message-wrap adm-info-message-red">
		<div class="adm-info-message">
			<div class="adm-info-message-title"><?= Loc::getMessage('BPAGENT_ISSUED_TITLE') ?></div>
			<p style="font-family: monospace; font-size: 14px; word-break: break-all;">
				<?= htmlspecialcharsbx($issuedToken) ?>
			</p>
			<p><?= Loc::getMessage('BPAGENT_ISSUED_ONCE') ?></p>
		</div>
	</div>
<?php endif; ?>

<?php if ($message !== ''): ?>
	<div class="adm-info-message-wrap">
		<div class="adm-info-message"><?= htmlspecialcharsbx($message) ?></div>
	</div>
<?php endif; ?>

<form method="post" action="<?= POST_FORM_ACTION_URI ?>">
	<?= bitrix_sessid_post() ?>
	<input type="hidden" name="action" value="issue">

	<table class="adm-detail-content-table edit-table">
		<tr class="heading">
			<td colspan="2"><?= Loc::getMessage('BPAGENT_NEW_KEY') ?></td>
		</tr>
		<tr>
			<td class="adm-detail-content-cell-l" width="30%">
				<?= Loc::getMessage('BPAGENT_F_TITLE') ?>
			</td>
			<td class="adm-detail-content-cell-r">
				<input type="text" name="title" size="45"
				       placeholder="<?= Loc::getMessage('BPAGENT_F_TITLE_HINT') ?>">
			</td>
		</tr>
		<tr>
			<td class="adm-detail-content-cell-l"><?= Loc::getMessage('BPAGENT_F_SCOPES') ?></td>
			<td class="adm-detail-content-cell-r">
				<?php foreach (Auth::ALL_SCOPES as $scope): ?>
					<label style="display:block; margin-bottom:4px;">
						<input type="checkbox" name="scopes[]" value="<?= $scope ?>"
							<?= $scope === Auth::SCOPE_READ ? 'checked' : '' ?>>
						<code><?= $scope ?></code>
						<span style="color:#777;">
							— <?= Loc::getMessage('BPAGENT_SCOPE_' . strtoupper(str_replace(':', '_', $scope))) ?>
						</span>
					</label>
				<?php endforeach; ?>
				<p style="color:#a00; margin-top:8px;">
					<?= Loc::getMessage('BPAGENT_CODE_WARNING') ?>
				</p>
			</td>
		</tr>
		<tr>
			<td class="adm-detail-content-cell-l"><?= Loc::getMessage('BPAGENT_F_DOCTYPES') ?></td>
			<td class="adm-detail-content-cell-r">
				<input type="text" name="document_types" size="45" placeholder="DYNAMIC_1046, DEAL">
				<div style="color:#777;"><?= Loc::getMessage('BPAGENT_F_DOCTYPES_HINT') ?></div>
			</td>
		</tr>
		<tr>
			<td class="adm-detail-content-cell-l"><?= Loc::getMessage('BPAGENT_F_TEMPLATES') ?></td>
			<td class="adm-detail-content-cell-r">
				<input type="text" name="template_ids" size="45" placeholder="934, 2787">
				<div style="color:#777;"><?= Loc::getMessage('BPAGENT_F_TEMPLATES_HINT') ?></div>
			</td>
		</tr>
	</table>

	<div class="adm-detail-content-btns-wrap">
		<input type="submit" class="adm-btn-save" value="<?= Loc::getMessage('BPAGENT_ISSUE') ?>">
	</div>
</form>

<h4><?= Loc::getMessage('BPAGENT_EXISTING') ?></h4>

<table class="adm-list-table">
	<thead>
		<tr class="adm-list-table-header">
			<td class="adm-list-table-cell">ID</td>
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_C_TITLE') ?></td>
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_C_SCOPES') ?></td>
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_C_AREA') ?></td>
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_C_USED') ?></td>
			<td class="adm-list-table-cell"><?= Loc::getMessage('BPAGENT_C_STATE') ?></td>
			<td class="adm-list-table-cell"></td>
		</tr>
	</thead>
	<tbody>
	<?php foreach ($rows as $row): ?>
		<?php
		$area = [];
		if ($row['DOCUMENT_TYPES'])
		{
			$area[] = implode(', ', (array)json_decode((string)$row['DOCUMENT_TYPES'], true));
		}
		if ($row['TEMPLATE_IDS'])
		{
			$area[] = '#' . implode(', #', (array)json_decode((string)$row['TEMPLATE_IDS'], true));
		}
		?>
		<tr class="adm-list-table-row">
			<td class="adm-list-table-cell"><?= (int)$row['ID'] ?></td>
			<td class="adm-list-table-cell"><?= htmlspecialcharsbx((string)$row['TITLE']) ?></td>
			<td class="adm-list-table-cell" style="font-size:11px;">
				<?= htmlspecialcharsbx(str_replace(',', ', ', (string)$row['SCOPES'])) ?>
			</td>
			<td class="adm-list-table-cell" style="font-size:11px;">
				<?= $area
					? htmlspecialcharsbx(implode(' + ', $area))
					: '<span style="color:#a00;">' . Loc::getMessage('BPAGENT_WHOLE_PORTAL') . '</span>' ?>
			</td>
			<td class="adm-list-table-cell">
				<?= $row['LAST_USED_AT']
					? $row['LAST_USED_AT']->format('d.m.Y H:i')
					: '<span style="color:#777;">' . Loc::getMessage('BPAGENT_NEVER') . '</span>' ?>
			</td>
			<td class="adm-list-table-cell">
				<?= $row['ACTIVE'] === 'Y'
					? Loc::getMessage('BPAGENT_ACTIVE')
					: '<span style="color:#777;">' . Loc::getMessage('BPAGENT_REVOKED_STATE') . '</span>' ?>
			</td>
			<td class="adm-list-table-cell">
				<?php if ($row['ACTIVE'] === 'Y'): ?>
					<form method="post" action="<?= POST_FORM_ACTION_URI ?>" style="margin:0;">
						<?= bitrix_sessid_post() ?>
						<input type="hidden" name="action" value="revoke">
						<input type="hidden" name="id" value="<?= (int)$row['ID'] ?>">
						<input type="submit" value="<?= Loc::getMessage('BPAGENT_REVOKE') ?>"
						       onclick="return confirm('<?= Loc::getMessage('BPAGENT_REVOKE_CONFIRM') ?>');">
					</form>
				<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	<?php if (!$rows): ?>
		<tr class="adm-list-table-row">
			<td class="adm-list-table-cell" colspan="7" style="color:#777;">
				<?= Loc::getMessage('BPAGENT_NO_KEYS') ?>
			</td>
		</tr>
	<?php endif; ?>
	</tbody>
</table>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
