<?
/**
 * Страница редактирования шаблона промпта
 */

require_once($_SERVER['DOCUMENT_ROOT']."/bitrix/modules/main/include/prolog_admin_before.php");

use \Bitrix\Main\Loader;
use \Bitrix\Main\Localization\Loc;
use \Mitup\Ai\Orm\PromptTemplatesTable;
use \Mitup\Ai\CMitupAi;

Loc::loadMessages(__FILE__);
$module_id = 'mitup.ai';

$POST_RIGHT = $APPLICATION->GetGroupRight($module_id);
if ($POST_RIGHT < "W") {
    $APPLICATION->AuthForm('');
}

$includeResult = Loader::includeSharewareModule($module_id);
if ($includeResult == MODULE_DEMO_EXPIRED) {
    require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_after.php");
    echo CMitupAi::GetMessage();
    require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");
    die();
}

$ID = (int)$_GET['id'];
$isEdit = $ID > 0;

$templateData = array(
    'NAME' => '',
    'DESCRIPTION' => '',
    'TEMPLATE' => '',
    'ACTIVE' => 'Y',
    'MODEL' => ''
);

if ($isEdit) {
    $result = PromptTemplatesTable::getById($ID);
    if ($row = $result->fetch()) {
        $templateData = $row;
    }
}

$APPLICATION->SetTitle($isEdit ? 
    Loc::getMessage("MITUP_AI_EDIT_TEMPLATE_TITLE") . " № " . $ID . " (" . $templateData['NAME'] . ")" : 
    Loc::getMessage("MITUP_AI_ADD_TEMPLATE_TITLE")
);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save']) && check_bitrix_sessid()) {
    $name = trim((string)($_POST['NAME'] ?? ''));
    $template = trim((string)($_POST['TEMPLATE'] ?? ''));
    $active = (string)($_POST['ACTIVE'] ?? 'N');
    $description = trim((string)($_POST['DESCRIPTION'] ?? ''));
    $model = trim((string)($_POST['MODEL'] ?? ''));
    
    
    if (empty($name) || empty($template) || empty($model)) {
        $error = Loc::getMessage("MITUP_AI_ERROR_REQUIRED_FIELDS");
    } else {
        $fields = array(
            'NAME' => $name,
            'DESCRIPTION' => $description,
            'TEMPLATE' => $template,
            'ACTIVE' => $active,
            'MODEL' => $model,
        );
        
        if ($isEdit) {
            $result = PromptTemplatesTable::update($ID, $fields);
        } else {
            global $USER;
            $fields['USER_CREATED'] = $USER->GetID();
            $result = PromptTemplatesTable::add($fields);
        }
        
        if ($result->isSuccess()) {
            LocalRedirect($module_id . '_template.php?lang=' . LANGUAGE_ID);
        } else {
            $error = Loc::getMessage("MITUP_AI_ERROR_SAVE");
        }
    }
}

require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_after.php");

if (isset($error)) {
    echo '<div class="adm-error-message">' . $error . '</div>';
}
?>
<script>
    BX.loadExt('ui.hint').then(function() {
        BX.UI.Hint.init();
    });
</script>
<form method="post" action="">
    <?= bitrix_sessid_post() ?>
    <table class="adm-detail-content-table edit-table">
        <tr>
            <td class="adm-detail-content-cell-l">
                <label for="NAME"><?= Loc::getMessage("MITUP_AI_TEMPLATE_NAME") ?>:</label>
            </td>
            <td class="adm-detail-content-cell-r" width="90%">
                <input type="text" name="NAME" id="NAME" value="<?= htmlspecialchars((string)($templateData['NAME'] ?? '')) ?>" class="adm-detail-content-cell-input" required>
            </td>
        </tr>

        <tr>
            <td class="adm-detail-content-cell-l" style="display: flex; align-items: center;">
                <label for="DESCRIPTION"><?= Loc::getMessage("MITUP_AI_TEMPLATE_DESCRIPTION") ?>:</label>
                <span 
                data-hint="Краткое пояснение, для чего предназначен этот шаблон и что он будет генерировать. Помогает вспомнить задачу шаблона при выборе."
                data-hint-html
                class="ui-hint">
            </td>
            <td class="adm-detail-content-cell-r">
                <textarea style="width: 35%;" name="DESCRIPTION" id="DESCRIPTION" rows="3" class="adm-detail-content-cell-input"><?= htmlspecialchars((string)($templateData['DESCRIPTION'] ?? '')) ?></textarea>
            </td>
        </tr>
        <tr>
            <td class="adm-detail-content-cell-l">
                <label for="MODEL">Модель:</label>
            </td>
            <td class="adm-detail-content-cell-r">
                <select name="MODEL" id="MODEL" class="adm-detail-content-cell-input" required>
                    <option value="">Выберите модель</option>
                    <?
                    $models = \Mitup\Ai\Helper\MitupHelper::getAllModelList();
                    if (is_array($models)) {
                        foreach ($models as $m) {
                            $sel = ($templateData['MODEL'] === $m) ? 'selected' : '';
                            echo '<option value="'.htmlspecialchars($m).'" '.$sel.'>'.htmlspecialchars($m).'</option>';
                        }
                    }
                    ?>
                </select>
            </td>
        </tr>
        <tr>
            <td class="adm-detail-content-cell-l">
                <label for="TEMPLATE"><?= Loc::getMessage("MITUP_AI_TEMPLATE_CONTENT") ?>:</label>
            </td>
            <td class="adm-detail-content-cell-r">
                <textarea style="width: 35%;" name="TEMPLATE" id="TEMPLATE" rows="5" class="adm-detail-content-cell-input" required><?= htmlspecialchars((string)($templateData['TEMPLATE'] ?? '')) ?></textarea>
            </td>
        </tr>
        <tr>
            <td class="adm-detail-content-cell-l">
                <label for="ACTIVE"><?= Loc::getMessage("MITUP_AI_ACTIVE") ?>:</label>
            </td>
            <td class="adm-detail-content-cell-r">
                <select name="ACTIVE" id="ACTIVE" class="adm-detail-content-cell-input">
                    <option value="Y" <?= $templateData['ACTIVE'] == 'Y' ? 'selected' : '' ?>><?= Loc::getMessage("MITUP_AI_ACTIVE_Y") ?></option>
                    <option value="N" <?= $templateData['ACTIVE'] == 'N' ? 'selected' : '' ?>><?= Loc::getMessage("MITUP_AI_ACTIVE_N") ?></option>
                </select>
            </td>
        </tr>
    </table>
    
    <div class="adm-detail-content-btns">
        <input type="submit" name="save" value="<?= Loc::getMessage("MITUP_AI_SAVE") ?>" class="adm-btn-save">
        <input type="button" value="<?= Loc::getMessage("MITUP_AI_CANCEL") ?>" onclick="window.location.href='<?= $module_id ?>_template.php?lang=<?= LANGUAGE_ID ?>'" class="adm-btn">
    </div>
</form>
<style>
    .adm-detail-content-table.edit-table tr{
        display: flex;
        flex-direction: column;
        align-items: start;
        margin-bottom: 10px;
    }
    .adm-detail-content-table.edit-table td{
        width: 100%;
    }
    .adm-detail-content-table.edit-table label{
        font-weight: bold;
    }
    .adm-detail-content-cell-l {
        text-align: left;
        padding: 0;
        padding-left: 7px;
    }
    .adm-detail-content-btns{
        padding-left: 0;
    }
    #bx-admin-prefix .adm-info-message{
        margin-top: 0;
    }
</style>

<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");?>