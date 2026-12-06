<?
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

require_once($_SERVER['DOCUMENT_ROOT']."/bitrix/modules/main/include/prolog_admin_before.php");

use \Bitrix\Main\Loader;
use \Bitrix\Main\Localization\Loc;
use \Bitrix\Main\UserTable;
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
if(!$includeResult)
{
    require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_after.php");
    echo CMitupAi::GetMessage();
    require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");
    die();
}

$APPLICATION->SetTitle(Loc::getMessage("MITUP_AI_PROMPT_TEMPLATES_TITLE"));

/* =========================================================== */

$db_name = PromptTemplatesTable::getTableName();
$adminSort = new CAdminUiSorting($db_name, 'ID', 'DESC');
$adminList = new CAdminUiList($db_name, $adminSort);

/** filter (must be built before the group action: "apply to all" uses $arFilter) */
$filter_list = array(
    array(
        "id" => "ID",
        "name" => Loc::getMessage("MITUP_AI_ID"),
        'type' => 'number',
        "default" => true,
    ),
    array(
        'id' => 'MODEL',
        'name' => Loc::getMessage("MITUP_AI_TEMPLATE_MODEL"),
        'sort' => 'text',
        'default' => true,
    ),
    array(
        "id" => "NAME",
        "name" => Loc::getMessage("MITUP_AI_TEMPLATE_NAME"),
        'type' => 'text',
        "default" => true,
    ),
    array(
        "id" => "DESCRIPTION",
        "name" => Loc::getMessage("MITUP_AI_TEMPLATE_DESCRIPTION"),
        'type' => 'text',
        "default" => false,
    ),
    array(
        "id" => "DATE_CREATED",
        "name" => Loc::getMessage("MITUP_AI_DATE_CREATED"),
        'type' => 'date',
        'default' => false,
    ),
    array(
        "id" => "USER_CREATED",
        "name" => Loc::getMessage("MITUP_AI_USER_CREATED"),
        'type' => 'number',
        'default' => false,
    ),
    array(
        "id" => "ACTIVE",
        "name" => Loc::getMessage("MITUP_AI_ACTIVE"),
        'type' => 'list',
        'items' => array(
            'Y' => Loc::getMessage("MITUP_AI_ACTIVE_Y"),
            'N' => Loc::getMessage("MITUP_AI_ACTIVE_N")
        ),
    ),
);
$arFilter = array();
$adminList->AddFilter($filter_list, $arFilter);

if ($adminList->EditAction())
{
    global $USER;
    if (isset($FIELDS) && is_array($FIELDS))
    {
        foreach ($FIELDS as $ID => $fields)
        {
            $ID = (int)$ID;
            if ($ID <= 0 || !$adminList->IsUpdated($ID))
                continue;

            if (empty($fields['NAME']) || empty($fields['TEMPLATE'])) {
                $adminList->AddUpdateError(Loc::getMessage("MITUP_AI_ERROR_REQUIRED_FIELDS"), $ID);
                continue;
            }

            $result = PromptTemplatesTable::update($ID, $fields);
            if (!$result->isSuccess()) {
                $adminList->AddUpdateError(implode('<br>', $result->getErrorMessages()), $ID);
            }
        }
        unset($fields, $ID);
    }
}

if ($listID = $adminList->GroupAction())
{
    $actionId = $adminList->GetAction();

    if ($actionId !== null) {

        if ($adminList->IsGroupActionToAll()) {
            $listID = array();
            $rowsIterator = PromptTemplatesTable::getList(array(
                'select' => array('ID'),
                'filter' => $arFilter
            ));
            while ($item = $rowsIterator->fetch())
                $listID[] = $item['ID'];
        }

        $listID = array_filter($listID);
        if (!empty($listID)) {
            switch ($actionId) {
                case 'delete':
                    foreach ($listID as &$itemID) {
                        $result = PromptTemplatesTable::delete($itemID);
                        if (!$result->isSuccess()) {
                            $adminList->AddGroupError(implode('<br>', $result->getErrorMessages()), $itemID);
                        }
                    }
                    unset($itemID);
                    break;
                    
                case 'copy':
                    foreach ($listID as &$itemID) {
                        $originalTemplate = PromptTemplatesTable::getById($itemID)->fetch();
                        if ($originalTemplate) {
                            $copyData = array(
                                'NAME' => $originalTemplate['NAME'] . ' (копия)',
                                'DESCRIPTION' => $originalTemplate['DESCRIPTION'],
                                'TEMPLATE' => $originalTemplate['TEMPLATE'],
                                'ACTIVE' => 'N',
                                'USER_CREATED' => $USER->GetID()
                            );
                            
                            $result = PromptTemplatesTable::add($copyData);
                            if (!$result->isSuccess()) {
                                $adminList->AddGroupError(implode('<br>', $result->getErrorMessages()), $itemID);
                            }
                        }
                    }
                    unset($itemID);
                    break;
            }
        }
        unset($listID);

        if ($adminList->hasGroupErrors()) {
            $adminSidePanelHelper->sendJsonErrorResponse($adminList->getGroupErrors());
        } else {
            $adminSidePanelHelper->sendSuccessResponse();
        }
    }
}

/** columns */
$aHeaders = array(
    "ID" => array(
        'id' => 'ID',
        'content' => Loc::getMessage("MITUP_AI_ID"),
        'title' => Loc::getMessage("MITUP_AI_ID"),
        'sort' => 'ID',
        'default' => true,
    ),
    "NAME" => array(
        'id' => 'NAME',
        'content' => Loc::getMessage("MITUP_AI_TEMPLATE_NAME"),
        'title' => Loc::getMessage("MITUP_AI_TEMPLATE_NAME"),
        'sort' => 'NAME',
        'default' => true,
    ),
    "DESCRIPTION" => array(
        'id' => 'DESCRIPTION',
        'content' => Loc::getMessage("MITUP_AI_TEMPLATE_DESCRIPTION"),
        'title' => Loc::getMessage("MITUP_AI_TEMPLATE_DESCRIPTION"),
        'sort' => 'DESCRIPTION',
        'default' => true,
    ),
    "MODEL" => array(
        'id' => 'MODEL',
        'content' => Loc::getMessage("MITUP_AI_TEMPLATE_MODEL"),
        'title' => Loc::getMessage("MITUP_AI_TEMPLATE_MODEL"),
        'sort' => 'MODEL',
        'default' => true,
    ),
    "TEMPLATE" => array(
        'id' => 'TEMPLATE',
        'content' => Loc::getMessage("MITUP_AI_TEMPLATE_CONTENT"),
        'title' => Loc::getMessage("MITUP_AI_TEMPLATE_CONTENT"),
        'sort' => 'TEMPLATE',
        'default' => true,
    ),
    "DATE_CREATED" => array(
        'id' => 'DATE_CREATED',
        'content' => Loc::getMessage("MITUP_AI_DATE_CREATED"),
        'title' => Loc::getMessage("MITUP_AI_DATE_CREATED"),
        'sort' => 'DATE_CREATED',
        'default' => true,
    ),
    "USER_CREATED" => array(
        'id' => 'USER_CREATED',
        'content' => Loc::getMessage("MITUP_AI_USER_CREATED"),
        'title' => Loc::getMessage("MITUP_AI_USER_CREATED"),
        'sort' => 'USER_CREATED',
        'default' => true,
    ),
    "ACTIVE" => array(
        'id' => 'ACTIVE',
        'content' => Loc::getMessage("MITUP_AI_ACTIVE"),
        'title' => Loc::getMessage("MITUP_AI_ACTIVE"),
        'sort' => 'ACTIVE',
        'default' => true,
    ),
);

$adminList->AddHeaders($aHeaders);

$selectFields = array_fill_keys($adminList->GetVisibleHeaderColumns(), true);
$selectFields['ID'] = true;
$selectFields['ACTIVE'] = true;
$selectFieldsMap = array_fill_keys(array_keys($aHeaders), false);
$selectFieldsMap = array_merge($selectFieldsMap, $selectFields);

/** pagination */
$usePageNavigation = true;
$navyParams = array();
if ($adminList->isExportMode()) {
    $usePageNavigation = false;
} else {
    $navyParams = CDBResult::GetNavParams(CAdminUiResult::GetNavSize($db_name));
    if ($navyParams['SHOW_ALL']) {
        $usePageNavigation = false;
    } else {
        $navyParams['PAGEN'] = (int)$navyParams['PAGEN'];
        $navyParams['SIZEN'] = (int)$navyParams['SIZEN'];
    }
}

global $by, $order;
if (!isset($by))
    $by = 'ID';
if (!isset($order))
    $order = 'ASC';

$getListParams = array(
    'select' => array_keys($selectFields),
    'filter' => $arFilter,
    'order' => array($by => $order)
);

if ($usePageNavigation) {
    $getListParams['limit'] = $navyParams['SIZEN'];
    $getListParams['limit'] = $navyParams['SIZEN'];
    $getListParams['offset'] = $navyParams['SIZEN']*($navyParams['PAGEN']-1);
}

$totalCount = 0;
$totalPages = 0;
if ($usePageNavigation) {
    $totalCount = PromptTemplatesTable::getCount($getListParams['filter']);

    if ($totalCount > 0) {
        $totalPages = ceil($totalCount/$navyParams['SIZEN']);
        if ($navyParams['PAGEN'] > $totalPages)
            $navyParams['PAGEN'] = $totalPages;
    } else {
        $navyParams['PAGEN'] = 1;
    }
    $getListParams['limit'] = $navyParams['SIZEN'];
    $getListParams['offset'] = $navyParams['SIZEN']*($navyParams['PAGEN']-1);
}

$rowsIterator = new CAdminUiResult(PromptTemplatesTable::getList($getListParams), $db_name);
if ($usePageNavigation) {
    $rowsIterator->NavStart($getListParams['limit'], $navyParams['SHOW_ALL'], $navyParams['PAGEN']);
    $rowsIterator->NavRecordCount = $totalCount;
    $rowsIterator->NavPageCount = $totalPages;
    $rowsIterator->NavPageNomer = $navyParams['PAGEN'];
} else {
    $rowsIterator->NavStart();
}

$adminList->SetNavigationParams($rowsIterator);

/** output */
$userList = array();
$arUserID = array();
$arRows = array();
while ($arRow = $rowsIterator->fetch())
{
    $id = intval($arRow['ID']);

    if ($selectFieldsMap['USER_CREATED'])
    {
        $arRow['USER_CREATED'] = (int)$arRow['USER_CREATED'];
        if ($arRow['USER_CREATED'] > 0) {
            $arUserID[$arRow['USER_CREATED']] = true;
        }
    }

    $urlEdit = $module_id.'_template_edit.php?id='.$arRow['ID'].'&lang=ru';
    $urlEdit = $adminSidePanelHelper->editUrlToPublicPage($urlEdit);
    

    $arRows[$arRow["ID"]] = $row = &$adminList->AddRow($arRow['ID'], $arRow, $urlEdit, "");

    $row->AddViewField("ID", "<a href='".$urlEdit."'>".$arRow['ID']."</a>");
    
    $row->AddInputField("NAME");
    $row->AddInputField("DESCRIPTION");
    $row->AddInputField("TEMPLATE"); 
    $row->AddInputField("MODEL");
    $row->AddSelectField("ACTIVE", array(
        'Y' => Loc::getMessage("MITUP_AI_ACTIVE_Y"),
        'N' => Loc::getMessage("MITUP_AI_ACTIVE_N")
    ));
    
    $row->AddViewField("DATE_CREATED", $arRow['DATE_CREATED']);


    $rowAction = array(
        array(
            "TEXT" => Loc::getMessage("MITUP_AI_ROW_ACTION_EDIT"),
            "ACTION" => "window.location.href='".$urlEdit."'"
        ),
        array(
            "TEXT" => Loc::getMessage("MITUP_AI_ROW_ACTION_COPY"),
            "ACTION" => "if(confirm('".\CUtil::JSEscape(Loc::getMessage("MITUP_AI_CONFIRM_COPY"))."')) ".$adminList->ActionDoGroup($id, "copy")
        ),
        array(
            "TEXT" => Loc::getMessage("MITUP_AI_ROW_ACTION_DELETE"),
            "ACTION" => "if(confirm('".\CUtil::JSEscape(Loc::getMessage("MITUP_AI_CONFIRM_DELETE"))."')) ".$adminList->ActionDoGroup($id, "delete")
        ),
    );
    $row->AddActions($rowAction);
}

if (isset($row))
    unset($row);

if (isset($arRow))
    unset($arRow);

/** define USER ID and change it to the name in table */
if ($selectFieldsMap['USER_CREATED'])
{
    if (!empty($arUserID))
    {
        $userIterator = UserTable::getList(array(
            'select' => array('ID', 'LOGIN', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'EMAIL'),
            'filter' => array('ID' => array_keys($arUserID)),
        ));

        while ($arOneUser = $userIterator->fetch())
        {
            $arOneUser['ID'] = (int)$arOneUser['ID'];
            $userDisplayName = trim($arOneUser['NAME'].' '.$arOneUser['LAST_NAME']);
            $userList[$arOneUser['ID']] = '<a href="/bitrix/admin/user_edit.php?lang='.LANGUAGE_ID.'&ID='.$arOneUser['ID'].'" target="_blank">['.$arOneUser['ID'].']</a> '.htmlspecialcharsbx($userDisplayName);
        }
        unset($arOneUser, $userIterator);
    }

    foreach ($arRows as &$row)
    {
        if ($selectFieldsMap['USER_CREATED'])
        {
            $strCreatedBy = '';
            if ($row->arRes['USER_CREATED'] > 0 && isset($userList[$row->arRes['USER_CREATED']]))
            {
                $strCreatedBy = $userList[$row->arRes['USER_CREATED']];
            }
            $row->AddViewField("USER_CREATED", $strCreatedBy);
        }
    }
    if (isset($row))
        unset($row);
}

/** group action */
$adminList->AddGroupActionTable(
    array(
        "delete" => true,
        "edit" => true,
        "copy" => "Копировать", 
    ),
);
$adminList->CheckListMode();
?>

<?
require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_after.php");

if ($includeResult == MODULE_DEMO) {
    echo CMitupAi::GetMessage();
}


if ($totalCount == 0) {
    echo '<div class="empty-templates-card">';
    echo '<div class="empty-templates-icon">🤖</div>';
    echo '<h2 class="empty-templates-title">Шаблоны промптов не найдены!</h2>';
    echo '<p class="empty-templates-subtitle">Похоже, еще не создано ни одного шаблона.</p>';
    echo '<div class="empty-templates-tips">';
    echo '<p class="empty-templates-tips-title">💡 Что можно сделать:</p>';
    echo '<ul class="empty-templates-tips-list">';
    echo '<li>Создать первый шаблон для генерации контента</li>';
    echo '<li>Настроить промпты для разных типов задач</li>';
    echo '<li>Добавить описания для лучшего понимания</li>';
    echo '</ul>';
    echo '</div>';
    echo '<div class="empty-templates-action">';
    echo '<a href="' . $module_id . '_template_edit.php?lang=ru" class="empty-templates-button">Создать первый шаблон</a>';
    echo '</div>';
    echo '</div>';
} else {
    $adminList->DisplayFilter($filter_list);
    $adminList->DisplayList();
}
?>
<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");?>