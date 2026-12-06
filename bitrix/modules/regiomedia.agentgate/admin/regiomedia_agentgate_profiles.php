<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\Admin\RightsForm;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\Content\Schema;
use Regiomedia\AgentGate\Model\KeyTable;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

/** @global CMain $APPLICATION */
Loc::loadMessages(__FILE__);
// у формы прав тексты общие с карточкой ключа
Loc::loadMessages(__DIR__ . '/regiomedia_agentgate_keys.php');

$right = $APPLICATION->GetGroupRight('regiomedia.agentgate');
if ($right < 'R') {
    $APPLICATION->AuthForm(Loc::getMessage('ACCESS_DENIED'));
}
Loader::includeModule('regiomedia.agentgate');
Loader::includeModule('iblock');

$msg = static fn(string $code, array $replace = []): string => (string) (Loc::getMessage('OVERPLAN_AG_PROF_' . $code, $replace) ?: Loc::getMessage('OVERPLAN_AG_KEYS_' . $code, $replace));
$pageUrl = 'regiomedia_agentgate_profiles.php?lang=' . LANGUAGE_ID;
$canWrite = $right >= 'W';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$id = (int) ($_REQUEST['ID'] ?? 0);
$error = '';
$profiles = Config::profiles();

// сколько ключей на каждом профиле
$usage = [];
foreach (KeyTable::getList(['select' => ['ID', 'NAME', 'RULES']])->fetchAll() as $row) {
    $decoded = (array) json_decode((string) $row['RULES'], true);
    $profileId = (int) ($decoded['profile'] ?? 0);
    if ($profileId > 0) {
        $usage[$profileId][] = (string) $row['NAME'];
    }
}

if ($post && (!$canWrite || !check_bitrix_sessid())) {
    $error = $msg('DENIED');
} elseif ($post && isset($_POST['create'])) {
    $name = trim((string) ($_POST['NAME'] ?? ''));
    if ($name === '') {
        $error = $msg('NEED_NAME');
    } else {
        $template = (string) ($_POST['template'] ?? '');
        $newId = $profiles ? max(array_keys($profiles)) + 1 : 1;
        $profiles[$newId] = [
            'name' => mb_substr($name, 0, 100),
            'rules' => in_array($template, ['read', 'content', 'seo'], true) ? RightsForm::template($template) : Key::normalize([]),
        ];
        Config::saveProfiles($profiles);
        LocalRedirect($pageUrl . '&ID=' . $newId . '&saved=Y');
    }
} elseif ($post && isset($_POST['save']) && isset($profiles[$id])) {
    [$rules, $dropped] = \Regiomedia\AgentGate\Admin\Grant::limit(Key::normalize(RightsForm::fromPost($_POST)));
    if ($dropped) {
        $_SESSION['OVERPLAN_AG_LIMITED'] = $dropped;
    }
    // свои у ключа адреса и ключ в адресе в профиль не попадают
    unset($rules['ips'], $rules['url_key'], $rules['profile']);
    $name = trim((string) ($_POST['NAME'] ?? ''));
    $profiles[$id] = ['name' => $name !== '' ? mb_substr($name, 0, 100) : $profiles[$id]['name'], 'rules' => $rules];
    Config::saveProfiles($profiles);
    LocalRedirect($pageUrl . '&ID=' . $id . '&saved=Y' . ($dropped ? '&limited=Y' : ''));
} elseif ($post && isset($_POST['delete']) && isset($profiles[(int) $_POST['delete']])) {
    $deleteId = (int) $_POST['delete'];
    if (!empty($usage[$deleteId])) {
        $error = $msg('IN_USE', ['#LIST#' => implode(', ', $usage[$deleteId])]);
    } else {
        unset($profiles[$deleteId]);
        Config::saveProfiles($profiles);
        LocalRedirect($pageUrl . '&saved=Y');
    }
}

$edit = isset($profiles[$id]) ? $profiles[$id] : null;
$APPLICATION->SetTitle($edit ? $msg('TITLE_EDIT', ['#NAME#' => $edit['name']]) : $msg('TITLE'));
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
if (isset($_GET['limited']) && !empty($_SESSION['OVERPLAN_AG_LIMITED'])) {
    CAdminMessage::ShowMessage(['MESSAGE' => (string) Loc::getMessage('OVERPLAN_AG_KEYS_LIMITED'), 'DETAILS' => implode("\n", (array) $_SESSION['OVERPLAN_AG_LIMITED']), 'TYPE' => 'ERROR']);
    unset($_SESSION['OVERPLAN_AG_LIMITED']);
}

$menu = [];
if ($edit) {
    $menu[] = ['TEXT' => $msg('BACK'), 'LINK' => $pageUrl, 'ICON' => 'btn_list'];
}
$menu[] = ['TEXT' => $msg('TO_KEYS'), 'LINK' => 'regiomedia_agentgate_keys.php?lang=' . LANGUAGE_ID];
(new CAdminContextMenu($menu))->Show();

if ($error !== '') {
    CAdminMessage::ShowMessage(['MESSAGE' => $error, 'TYPE' => 'ERROR']);
}
if (($_GET['saved'] ?? '') === 'Y') {
    CAdminMessage::ShowMessage(['MESSAGE' => $msg('SAVED'), 'TYPE' => 'OK']);
}
?>
<style>
    .opg-box { max-width: 980px; margin: 0 0 18px; padding: 14px 20px; background: #fff; border: 1px solid #d5dde0; border-radius: 4px; }
    .opg-muted { color: #7b8691; }
    .opg-table td, .opg-table th { padding: 9px 12px; vertical-align: top; }
    .opg-fields { margin: 6px 0 0; }
    .opg-fields summary { cursor: pointer; color: #2067b0; }
    .opg-fields label { display: inline-block; min-width: 300px; margin: 3px 12px 3px 0; }
    .opg-off { color: #a8443a; }
</style>

<?php if ($edit): ?>
    <form method="post" action="<?= htmlspecialcharsbx($pageUrl . '&ID=' . $id) ?>">
        <?= bitrix_sessid_post() ?>
        <div class="opg-box">
            <label><?= $msg('F_NAME') ?>: <input type="text" name="NAME" size="40" maxlength="100" value="<?= htmlspecialcharsbx($edit['name']) ?>"></label>
            <p class="opg-muted"><?= !empty($usage[$id]) ? $msg('USED_BY', ['#LIST#' => htmlspecialcharsbx(implode(', ', $usage[$id]))]) : $msg('UNUSED') ?></p>
        </div>
        <?php RightsForm::render(new Key(0, $edit['name'], $edit['rules']), $msg); ?>
        <p><input type="submit" name="save" value="<?= $msg('SAVE') ?>" class="adm-btn-save"<?= $canWrite ? '' : ' disabled' ?>></p>
    </form>
<?php else: ?>
    <p class="opg-box"><?= $msg('INTRO') ?></p>
    <?php if ($profiles): ?>
        <table class="adm-list-table opg-table" style="max-width: 980px">
            <thead><tr class="adm-list-table-header">
                <?php foreach (['COL_NAME', 'COL_RIGHTS', 'COL_KEYS', 'COL_ACTIONS'] as $code): ?>
                    <td class="adm-list-table-cell"><div class="adm-list-table-cell-inner"><?= $msg($code) ?></div></td>
                <?php endforeach; ?>
            </tr></thead>
            <tbody>
            <?php $iblocks = Schema::iblocks(); foreach ($profiles as $profileId => $profile):
                $key = new Key(0, $profile['name'], $profile['rules']);
                $summary = [];
                foreach ($key->iblockIds() as $iblockId) {
                    $summary[] = htmlspecialcharsbx($iblocks[$iblockId]['NAME'] ?? '№ ' . $iblockId) . ' — ' . $msg('LEVEL_' . mb_strtoupper($key->level($iblockId)));
                }
                ?>
                <tr class="adm-list-table-row">
                    <td class="adm-list-table-cell"><a href="<?= htmlspecialcharsbx($pageUrl . '&ID=' . (int) $profileId) ?>"><?= htmlspecialcharsbx($profile['name']) ?></a></td>
                    <td class="adm-list-table-cell"><?= $summary ? implode('<br>', $summary) : '<span class="opg-muted">' . $msg('NO_RIGHTS') . '</span>' ?></td>
                    <td class="adm-list-table-cell"><?= !empty($usage[$profileId]) ? htmlspecialcharsbx(implode(', ', $usage[$profileId])) : '<span class="opg-muted">—</span>' ?></td>
                    <td class="adm-list-table-cell">
                        <form method="post" action="<?= htmlspecialcharsbx($pageUrl) ?>" onsubmit="return confirm(<?= htmlspecialcharsbx(CUtil::PhpToJSObject($msg('DELETE_CONFIRM'))) ?>)">
                            <?= bitrix_sessid_post() ?>
                            <button type="submit" name="delete" value="<?= (int) $profileId ?>" class="adm-btn"<?= $canWrite && empty($usage[$profileId]) ? '' : ' disabled' ?>><?= $msg('DELETE') ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <?php CAdminMessage::ShowMessage(['MESSAGE' => $msg('EMPTY'), 'TYPE' => 'OK']); ?>
    <?php endif; ?>

    <h3><?= $msg('H_NEW') ?></h3>
    <form method="post" action="<?= htmlspecialcharsbx($pageUrl) ?>" class="opg-box">
        <?= bitrix_sessid_post() ?>
        <label><?= $msg('F_NAME') ?>: <input type="text" name="NAME" size="40" maxlength="100" placeholder="<?= $msg('F_NAME_PLACEHOLDER') ?>"></label>
        <label><?= $msg('F_TEMPLATE') ?>:
            <select name="template">
                <?php foreach (['empty', 'read', 'content', 'seo'] as $template): ?>
                    <option value="<?= $template ?>"><?= $msg('TEMPLATE_' . mb_strtoupper($template)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <input type="submit" name="create" value="<?= $msg('CREATE') ?>" class="adm-btn-save"<?= $canWrite ? '' : ' disabled' ?>>
        <p class="opg-muted"><?= $msg('TEMPLATES_HINT') ?></p>
    </form>
<?php endif; ?>
<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
