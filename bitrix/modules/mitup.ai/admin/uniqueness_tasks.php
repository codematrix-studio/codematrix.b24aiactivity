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
use \Mitup\Ai\Orm\ModalUniquenessTable;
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
$APPLICATION->SetTitle(Loc::getMessage("MITUP_AI_UNIQUENESS_TITLE") ?: "История проверки уникальности");

/* =========================================================== */

$db_name = ModalUniquenessTable::getTableName();
$adminSort = new CAdminUiSorting($db_name, 'ID_TASK', 'DESC');
$adminList = new CAdminUiList($db_name, $adminSort);

/** filter (must be built before the group action: "apply to all" uses $arFilter) */
$filter_list = array(
    array(
        "id" => "ID_TASK",
        "name" => Loc::getMessage("MITUP_AI_ID_TASK") ?: "ID задачи",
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
$arFilter = array('!ID_TASK' => false);
$adminList->AddFilter($filter_list, $arFilter);

if ($listID = $adminList->GroupAction())
{
    $actionId = $adminList->GetAction();

    if ($actionId !== null) {

        if ($adminList->IsGroupActionToAll()) {
            $listID = array();
            // Get unique ID_TASK values
            $rowsIterator = ModalUniquenessTable::getList(array(
                'select' => array('ID_TASK'),
                'filter' => array_merge($arFilter, ['!ID_TASK' => false]),
                'group' => array('ID_TASK')
            ));
            while ($item = $rowsIterator->fetch())
                $listID[] = $item['ID_TASK'];
        }

        $listID = array_filter($listID);
        if (!empty($listID)) {
            switch ($actionId) {
                case 'delete':
                    foreach ($listID as &$taskId) {
                        // Get all records with this ID_TASK
                        $records = ModalUniquenessTable::getList(array(
                            'select' => array('ID'),
                            'filter' => array('ID_TASK' => $taskId)
                        ))->fetchAll();
                        
                        foreach ($records as $rec) {
                            $result = ModalUniquenessTable::delete($rec['ID']);
                            if (!$result->isSuccess())
                                $adminList->AddGroupError(implode('<br>', $result->getErrorMessages()), $taskId);
                        }
                        unset($result);
                    }
                    unset($taskId);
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
    "ID_TASK" => array(
        'id' => 'ID_TASK',
        'content' => Loc::getMessage("MITUP_AI_ID_TASK") ?: "ID задачи",
        'title' => Loc::getMessage("MITUP_AI_ID_TASK") ?: "ID задачи",
        'sort' => 'ID_TASK',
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

$selectFields['ID_TASK'] = true;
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
    $by = 'ID_TASK';
if (!isset($order))
    $order = 'DESC';

// Get unique ID_TASK values with their first record data
$allRecords = ModalUniquenessTable::getList(array(
    'select' => array('ID_TASK', 'STATUS_ID', 'DATE_CREATED', 'USER_CREATED'),
    'filter' => array_merge($arFilter, ['!ID_TASK' => false]),
    'order' => array($by => $order, 'ID' => 'DESC'),
))->fetchAll();

// Group by ID_TASK and get first record for each task
$groups = array();
foreach ($allRecords as $record) {
    $taskKey = (int)$record['ID_TASK'];
    if ($taskKey > 0 && !isset($groups[$taskKey])) {
        $groups[$taskKey] = array(
            'ID_TASK' => $taskKey,
            'STATUS_ID' => $record['STATUS_ID'],
            'DATE_CREATED' => $record['DATE_CREATED'],
            'USER_CREATED' => $record['USER_CREATED']
        );
    }
}

// Sort groups
if ($order == 'DESC') {
    krsort($groups, SORT_NUMERIC);
} else {
    ksort($groups, SORT_NUMERIC);
}

$allTasks = array_values($groups);

// Apply pagination
$totalCount = count($allTasks);
$totalPages = 0;
if ($usePageNavigation) {
    if ($totalCount > 0) {
        $totalPages = ceil($totalCount/$navyParams['SIZEN']);
        if ($navyParams['PAGEN'] > $totalPages)
            $navyParams['PAGEN'] = $totalPages;
    } else {
        $navyParams['PAGEN'] = 1;
    }
    
    $offset = $navyParams['SIZEN']*($navyParams['PAGEN']-1);
    $allTasks = array_slice($allTasks, $offset, $navyParams['SIZEN']);
}

// Create iterator from array using CDBResult
$dbResult = new CDBResult();
$dbResult->InitFromArray($allTasks);
$rowsIterator = new CAdminUiResult($dbResult, $db_name);
if ($usePageNavigation) {
    $rowsIterator->NavStart($navyParams['SIZEN'], $navyParams['SHOW_ALL'], $navyParams['PAGEN']);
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
    $id = $arRow['ID_TASK'];

    if ($selectFieldsMap['USER_CREATED'])
    {
        $arRow['USER_CREATED'] = (int)$arRow['USER_CREATED'];
        if ($arRow['USER_CREATED'] > 0) {
            $arUserID[$arRow['USER_CREATED']] = true;
        }
    }

    $urlEdit = $module_id.'_uniqueness_tasks_view.php?id='.$arRow['ID_TASK'];
    $urlEdit = $adminSidePanelHelper->editUrlToPublicPage($urlEdit);

    $arRows[$arRow["ID_TASK"]] = $row = &$adminList->AddRow($arRow['ID_TASK'], $arRow, $urlEdit, "");

    $row->AddViewField("ID_TASK", "<a href='".$urlEdit."'>".$arRow['ID_TASK']."</a>");
    $row->AddViewField("DATE_CREATED", $arRow['DATE_CREATED']);
    if($arRow["STATUS_ID"] == 0) {
        $row->AddViewField("STATUS_ID", Loc::getMessage("MITUP_AI_STATUS_ID0"));
    }elseif($arRow["STATUS_ID"] == 1) {
        $row->AddViewField("STATUS_ID", Loc::getMessage("MITUP_AI_STATUS_ID1"));
    } elseif($arRow["STATUS_ID"] == 2) {
        $row->AddViewField("STATUS_ID", Loc::getMessage("MITUP_AI_STATUS_ID2"));
    } elseif($arRow["STATUS_ID"] == 3) {
        $row->AddViewField("STATUS_ID", Loc::getMessage("MITUP_AI_STATUS_ID3"));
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
            $userDisplayName = trim($arOneUser['NAME'].' '.$arOneUser['LAST_NAME']);
            $userList[$arOneUser['ID']] = '<a href="/bitrix/admin/user_edit.php?lang='.urlencode(LANGUAGE_ID).'&ID='.$arOneUser['ID'].'" target="_blank">['.$arOneUser['ID'].']</a> '.htmlspecialcharsbx($userDisplayName);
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

