<?
/**
 * Created by @aviseen
 * mitup.ru
 */

require_once($_SERVER['DOCUMENT_ROOT']."/bitrix/modules/main/include/prolog_admin_before.php");

use \Bitrix\Main\Loader;
use \Bitrix\Main\Localization\Loc;
use \Bitrix\Main\Application;
use \Bitrix\Main\UserTable;
use \Mitup\Ai\Orm\ModalTasksTable;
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

Loader::includeModule("iblock");
$APPLICATION->SetTitle(Loc::getMessage("MITUP_AI_TITLE"));

/* =========================================================== */

$db_name = ModalTasksTable::getTableName();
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
        "id" => "DATE_CREATED",
        "name" => Loc::getMessage("MITUP_AI_DATE_CREATED"),
        'type' => 'date',
    ),
    array(
        "id" => "STATUS_ID",
        "name" => Loc::getMessage("MITUP_AI_STATUS_ID"),
        'type' => 'number',
    ),
);
$arFilter = array();
$adminList->AddFilter($filter_list, $arFilter);

if ($adminList->EditAction())
{
    global $USER;
    if (isset($FIELDS) && is_array($FIELDS))
    {
        $conn = Application::getConnection();
        foreach ($FIELDS as $ID => $fields)
        {
            $ID = (int)$ID;
            if ($ID <= 0 || !$adminList->IsUpdated($ID))
                continue;

            $conn->startTransaction();
            $result = ModalTasksTable::update($ID, $fields);
            if ($result->isSuccess())
            {
                $conn->commitTransaction();
            }
            else
            {
                $conn->rollbackTransaction();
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
            $rowsIterator = ModalTasksTable::getList(array(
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
                        $result = ModalTasksTable::deleteWithElements((int)$itemID);
                        if (!$result->isSuccess())
                            $adminList->AddGroupError(implode('<br>', $result->getErrorMessages()), $itemID);
                        unset($result);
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
    "USER_CREATED" => array(
        'id' => 'USER_CREATED',
        'content' => Loc::getMessage("MITUP_AI_USER_CREATED"),
        'title' => Loc::getMessage("MITUP_AI_USER_CREATED"),
        'sort' => 'USER_CREATED',
        'default' => true,
    ),
    "DATE_CREATED" => array(
        'id' => 'DATE_CREATED',
        'content' => Loc::getMessage("MITUP_AI_DATE_CREATED"),
        'title' => Loc::getMessage("MITUP_AI_DATE_CREATED"),
        'sort' => 'DATE_CREATED',
        'default' => true,
    ),
    "STATUS_ID" => array(
        'id' => 'STATUS_ID',
        'content' => Loc::getMessage("MITUP_AI_STATUS_ID"),
        'title' => Loc::getMessage("MITUP_AI_STATUS_ID"),
        'sort' => 'STATUS_ID',
        'default' => true,
    ),
);
$adminList->AddHeaders($aHeaders);

$selectFields = array_fill_keys($adminList->GetVisibleHeaderColumns(), true);

$selectFields['ID'] = true;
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
    $getListParams['offset'] = $navyParams['SIZEN']*($navyParams['PAGEN']-1);
}
$totalCount = 0;
$totalPages = 0;
if ($usePageNavigation) {
    $totalCount = ModalTasksTable::getCount($getListParams['filter']);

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

$rowsIterator = new CAdminUiResult(ModalTasksTable::getList($getListParams), $db_name);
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

    $urlEdit = $module_id.'_tasks_view.php?id='.$arRow['ID'];
    $urlEdit = $adminSidePanelHelper->editUrlToPublicPage($urlEdit);

    $arRows[$arRow["ID"]] = $row = &$adminList->AddRow($arRow['ID'], $arRow, $urlEdit, "");

    $row->AddViewField("ID", "<a href='".$urlEdit."'>".$arRow['ID']."</a>");
    $row->AddViewField("DATE_CREATED", $arRow['DATE_CREATED']);
    if($arRow["STATUS_ID"] == 0) {
        $row->AddViewField("STATUS_ID", Loc::getMessage("MITUP_AI_STATUS_ID0"));
    }elseif($arRow["STATUS_ID"] == 1) {
        $row->AddViewField("STATUS_ID", Loc::getMessage("MITUP_AI_STATUS_ID1"));
    } elseif($arRow["STATUS_ID"] == 2) {
        $row->AddViewField("STATUS_ID", Loc::getMessage("MITUP_AI_STATUS_ID2"));
    } elseif($arRow["STATUS_ID"] == 3) {
        $row->AddViewField("STATUS_ID", Loc::getMessage("MITUP_AI_STATUS_ID3"));
    } elseif($arRow["STATUS_ID"] == 4) {
        $row->AddViewField("STATUS_ID", Loc::getMessage("MITUP_AI_STATUS_ID4"));
    }

    $rowAction = array(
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
            $userList[$arOneUser['ID']] = '<a href="/bitrix/admin/user_edit.php?lang='.LANGUAGE_ID.'&ID='.$arOneUser['ID'].'" target="_blank">['.$arOneUser['ID'].']</a> '
                .htmlspecialcharsbx(trim($arOneUser['NAME'].' '.$arOneUser['LAST_NAME']));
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
    ),
);
$adminList->CheckListMode();
?>

<?
require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_after.php");

if ($includeResult == MODULE_DEMO) {
    echo CMitupAi::GetMessage();
}

$adminList->DisplayFilter($filter_list);
$adminList->DisplayList();
?>
<div class="log-file" id="log_file"><a class="ui-btn ui-btn-xs ui-btn-primary" href="/bitrix/admin/fileman_file_view.php?path=%2Fbitrix%2Fmodules%2Fmitup.ai%2Flogs%2Fmitup.ai.log.txt" target="_blank"><?=Loc::getMessage("MITUP_AI_LINK_FILELOG")?></a></div>
<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");?>


