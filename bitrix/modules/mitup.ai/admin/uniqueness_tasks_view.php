<?
/**
 * Created by @aviseen
 * mitup.ru
 */

require_once($_SERVER['DOCUMENT_ROOT']."/bitrix/modules/main/include/prolog_admin_before.php");

use \Bitrix\Main\Loader;
use \Bitrix\Main\Localization\Loc;
use Mitup\Ai\Helper\SourceFieldHelper;
use \Mitup\Ai\Orm\ModalUniquenessTable;
use \Mitup\Ai\CMitupAi;
use \Mitup\Ai\Helper\MitupHelper;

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

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");

/* =========================================================== */

$id = intval($_REQUEST['id']);
$db_name = ModalUniquenessTable::getTableName();

// Get first record to check if task exists
$firstRecord = ModalUniquenessTable::getList(array(
    'select' => array('ID_TASK', 'DATE_CREATED'),
    'filter' => array('ID_TASK' => $id),
    'limit' => 1
))->fetch();

if (!$firstRecord) {
    $APPLICATION->SetTitle(Loc::getMessage("MITUP_AI_TITLE404")); ?>
    <div class="ui-alert ui-alert-inline ui-alert-danger"><?=Loc::getMessage("MITUP_AI_DESCR404")?></div>
    <?php die();
}

$APPLICATION->SetTitle((Loc::getMessage("MITUP_AI_UNIQUENESS_TITLE_VIEW") ?: "Проверка уникальности") . " #" . $id);

$aMenu[] = array(
    "TEXT" => Loc::getMessage("MITUP_AI_BACK_URL"),
    "TITLE" => Loc::getMessage("MITUP_AI_BACK_URL"),
    "ICON" => "btn_list",
    "LINK" => "/bitrix/admin/mitup.ai_uniqueness_tasks.php?lang=".LANGUAGE_ID,
);
$context = new CAdminContextMenu($aMenu);
$context->Show();

$adminSort = new CAdminUiSorting($db_name, 'ID', 'ASC');
$adminList = new CAdminUiList($db_name, $adminSort);

$arInfoElements = ModalUniquenessTable::getList(array(
    'select' => array('ID_ELEMENT', 'TYPE', 'ID_IBLOCK'),
    'filter' => array("ID_TASK" => $id),
    'group' => array('ID_ELEMENT', 'TYPE', 'ID_IBLOCK'),
))->fetchAll();

$arElementsFilter = array();
foreach($arInfoElements as $key => $v) {
    if($v["ID_ELEMENT"] && $v["TYPE"] == "S") {
        $section = \CIBlockSection::GetByID($v["ID_ELEMENT"])->fetch();
        $arElementsFilter[(int)$v["ID_ELEMENT"]] = htmlspecialcharsbx($section ? $section["NAME"] : '');
    } else if($v["ID_ELEMENT"] && $v["TYPE"] == "E") {
        $element = \CIBlockElement::GetByID($v["ID_ELEMENT"])->fetch();
        $arElementsFilter[(int)$v["ID_ELEMENT"]] = htmlspecialcharsbx($element ? $element["NAME"] : '');
    } else {
        $arElementsFilter["0"] = Loc::getMessage("MITUP_AI_NULL_SECTION");
    }
}

$arIblocksFilter = array();
foreach($arInfoElements as $key => $v) {
    $iblock = \CIBlock::GetByID($v["ID_IBLOCK"])->fetch();
    $arIblocksFilter[(int)$v["ID_IBLOCK"]] = htmlspecialcharsbx($iblock ? $iblock["NAME"] : '');
}

/** filter */
$filter_list = array(
    array(
        "id" => "ID",
        "name" => Loc::getMessage("MITUP_AI_ID"),
        'type' => 'number',
    ),
    array(
        "id" => "ID_IBLOCK",
        "name" => Loc::getMessage("MITUP_AI_ID_IBLOCK"),
        'type' => 'list',
        'items' => $arIblocksFilter,
        'params' => array(
            'multiple' => "Y",
        ),
    ),
    array(
        "id" => "ID_ELEMENT",
        "name" => Loc::getMessage("MITUP_AI_ID_ELEMENT"),
        'type' => 'number',
        "default" => true,
    ),
    array(
        "id" => "STATUS_ID",
        "name" => '',
        "default" => true,
    ),
    array(
        "id" => "UNIQUE_PERCENT",
        "name" => Loc::getMessage("MITUP_AI_UNIQUE_PERCENT"),
        'type' => 'number',
    ),
);
$arFilter = array("ID_TASK" => $id);
$adminList->AddFilter($filter_list, $arFilter);

/** columns */
$aHeaders = array(
    "ID" => array(
        'id' => 'ID',
        'content' => Loc::getMessage("MITUP_AI_ID"),
        'title' => Loc::getMessage("MITUP_AI_ID"),
        'sort' => 'ID',
    ),
    "ID_IBLOCK" => array(
        'id' => 'ID_IBLOCK',
        'content' => Loc::getMessage("MITUP_AI_ID_IBLOCK"),
        'title' => Loc::getMessage("MITUP_AI_ID_IBLOCK"),
        'sort' => 'ID_IBLOCK',
        'default' => true,
    ),
    "ID_ELEMENT" => array(
        'id' => 'ID_ELEMENT',
        'content' => Loc::getMessage("MITUP_AI_ID_ELEMENT"),
        'title' => Loc::getMessage("MITUP_AI_ID_ELEMENT"),
        'sort' => 'ID_ELEMENT',
        'default' => true,
    ),
    "NAME_ELEMENT" => array(
        'id' => 'NAME_ELEMENT',
        'content' => Loc::getMessage("MITUP_AI_NAME_ELEMENT"),
        'title' => Loc::getMessage("MITUP_AI_NAME_ELEMENT"),
        'default' => true,
    ),
    "UNIQUE_PERCENT" => array(
        'id' => 'UNIQUE_PERCENT',
        'content' => Loc::getMessage("MITUP_AI_UNIQUE_PERCENT"),
        'title' => Loc::getMessage("MITUP_AI_UNIQUE_PERCENT"),
        'sort' => 'UNIQUE_PERCENT',
        'default' => true,
    ),
    "ERROR" => array(
        'id' => 'ERROR',
        'content' => Loc::getMessage("MITUP_AI_ERROR"),
        'title' => Loc::getMessage("MITUP_AI_ERROR"),
        'sort' => 'ERROR',
        'default' => true,
    ),
    "API_UUID" => array(
        'id' => 'API_UUID',
        'content' => Loc::getMessage("MITUP_AI_API_UUID"),
        'title' => Loc::getMessage("MITUP_AI_API_UUID"),
        'sort' => 'API_UUID',
        'default' => true,
    ),
    "STATUS_ID" => array(
        'id' => 'STATUS_ID',
        'content' => '',
        'title' => '',
        'sort' => 'STATUS_ID',
        'default' => true,
    ),
);
$adminList->AddHeaders($aHeaders);

$selectFields = array_fill_keys($adminList->GetVisibleHeaderColumns(), true);

unset(
    $selectFields['NAME_ELEMENT'], $aHeaders['NAME_ELEMENT'],
);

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
    'select' => ['ID', 'ID_IBLOCK', 'ID_TASK', 'ID_ELEMENT', 'TYPE', 'UNIQUE_PERCENT', 'JSON_DATA', 'STATUS_ID', 'ERROR', 'API_UUID', 'DATE_CREATED'],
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
    $totalCount = ModalUniquenessTable::getCount($getListParams['filter']);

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
$rowsIterator = new CAdminUiResult(ModalUniquenessTable::getList($getListParams), $db_name);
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
while ($arRow = $rowsIterator->fetch())
{
    $row = &$adminList->AddRow($arRow['ID'], $arRow, "", "");

    $row->AddViewField("ID", $arRow['ID']);
    $iblockId = (int)$arRow['ID_IBLOCK'];
    $row->AddViewField("ID_IBLOCK", isset($arIblocksFilter[$iblockId]) ? $arIblocksFilter[$iblockId] : '');

    $row->AddViewField("ID_ELEMENT", (int)$arRow['ID_ELEMENT']);

    if ($arRow['TYPE'] == 'S') {
        $El = \CIBlockSection::GetByID($arRow['ID_ELEMENT'])->getNext();
        if ($arRow['ID_ELEMENT'] && $El) {
            $elIblockId = (int)$El['IBLOCK_ID'];
            $elId = (int)$El['ID'];
            $elType = urlencode((string)$El['IBLOCK_TYPE_ID']);
            $elName = htmlspecialcharsbx((string)($El['NAME'] ?? ''));
            $row->AddViewField("NAME_ELEMENT", "<a href='/bitrix/admin/iblock_section_edit.php?IBLOCK_ID=".$elIblockId."&amp;type=".$elType."&amp;lang=".urlencode(LANGUAGE_ID)."&amp;ID=".$elId."&amp;find_section_section=0&amp;WF=Y' target='_blank'>".$elName."</a>");
        } else {
            $row->AddViewField("NAME_ELEMENT", Loc::getMessage("MITUP_AI_NOT_SPECIFIED"));
        }
    } else {
        $El = \CIBlockElement::GetByID($arRow['ID_ELEMENT'])->getNext();
        if ($arRow['ID_ELEMENT'] && $El) {
            $elIblockId = (int)$El['IBLOCK_ID'];
            $elId = (int)$El['ID'];
            $elType = urlencode((string)$El['IBLOCK_TYPE_ID']);
            $elName = htmlspecialcharsbx((string)($El['NAME'] ?? ''));
            $row->AddViewField("NAME_ELEMENT", "<a href='/bitrix/admin/iblock_element_edit.php?IBLOCK_ID=".$elIblockId."&amp;type=".$elType."&amp;lang=".urlencode(LANGUAGE_ID)."&amp;ID=".$elId."&amp;find_section_section=0&amp;WF=Y' target='_blank'>".$elName."</a>");
        } else {
            $row->AddViewField("NAME_ELEMENT", Loc::getMessage("MITUP_AI_NOT_SPECIFIED"));
        }
    }

    // Unique percent - show loader during check (status 0 or 1), otherwise show result
    $statusId = (int)$arRow['STATUS_ID'];
    if ($statusId === 0 || $statusId === 1) {
        // Show loading SVG during uniqueness check
        $uniquePercentHtml = '<div style="position: relative; width: 20px; height: 20px; margin-right: auto;"><svg style="width:20px;height:20px;position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><circle cx="4" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle><circle cx="12" cy="12" r="3"><animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/></circle><circle cx="20" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle></svg></div>';
    } else {
        // Show result when check is complete
        $uniquePercent = $arRow['UNIQUE_PERCENT'] !== null ? number_format((float)$arRow['UNIQUE_PERCENT'], 2, '.', '') . '%' : '—';
        $uniquePercentHtml = $uniquePercent;
        
        if ($uniquePercent !== '—' && !empty($arRow['JSON_DATA'])) {
            $jsonData = json_decode($arRow['JSON_DATA'], true);
            if ($jsonData && isset($jsonData['urls']) && is_array($jsonData['urls']) && !empty($jsonData['urls'])) {
                $urlsJson = htmlspecialchars(json_encode($jsonData['urls'], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                $uniquePercentHtml = '<a href="#" class="mitup-uniq-percent-link" data-urls="' . $urlsJson . '" style="color: #1976d2; text-decoration: none; cursor: pointer; border-bottom: 1px dashed #1976d2;">' . $uniquePercent . '</a>';
            }
        }
    }
    
    $row->AddViewField("UNIQUE_PERCENT", $uniquePercentHtml);

    // Error
    $errorText = !empty($arRow['ERROR']) ? htmlspecialchars($arRow['ERROR'], ENT_QUOTES, 'UTF-8') : '—';
    $row->AddViewField("ERROR", $errorText);

    // API UUID
    $apiUuidText = !empty($arRow['API_UUID']) ? htmlspecialchars($arRow['API_UUID'], ENT_QUOTES, 'UTF-8') : '—';
    $row->AddViewField("API_UUID", $apiUuidText);

    $row->AddViewField("STATUS_ID", MitupHelper::renderStatusButtonUniquenessView($arRow['STATUS_ID'], $arRow['ID_ELEMENT'], $arRow['TYPE'], $arRow['ID_TASK'], $arRow['ID']));
}

if (isset($row))
    unset($row);

if (isset($arRow))
    unset($arRow);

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
<style>
    .mitup-uniq-urls-container { display: flex; flex-direction: column; gap: 8px; }
    .mitup-uniq-url-item { display: flex; align-items: center; gap: 10px; padding: 6px; background: #ffffff; border-radius: 4px; }
    .mitup-uniq-url-link { flex: 1; color: #1976d2; text-decoration: none; word-break: break-all; }
    .mitup-uniq-url-link:hover { text-decoration: underline; }
</style>
<script>
    let uniquenessViewPollingInterval = null;
    let uniquenessViewPrevStatusMap = {};

    function startUniquenessViewPolling(taskId) {
        if (uniquenessViewPollingInterval) {
            clearInterval(uniquenessViewPollingInterval);
        }
        
        let isFirstPoll = true;
        
        uniquenessViewPollingInterval = setInterval(function() {
            if (typeof Mitup === 'undefined' || !Mitup.Services || typeof Mitup.Services.getUniquenessByTask !== 'function') {
                return;
            }

            Mitup.Services.getUniquenessByTask(taskId).then(function(response) {
                const results = response.data || [];
                let needUpdate = false;

                results.forEach(obj => {
                    const recordId = obj.RECORD_ID || obj.ID;
                    const prev = uniquenessViewPrevStatusMap[recordId];
                    
                    if (prev) {
                        const statusChanged = (prev.STATUS_ID !== obj.STATUS_ID);
                        const percentChanged = (prev.UNIQUE_PERCENT !== obj.UNIQUE_PERCENT);
                        const errorChanged = (prev.ERROR !== obj.ERROR);
                        const urlsChanged = (JSON.stringify(prev.URLS || []) !== JSON.stringify(obj.URLS || []));

                        if (statusChanged || percentChanged || errorChanged || urlsChanged) {
                            needUpdate = true;
                        }
                    } else if (!isFirstPoll) {
                        // New record appeared (not on first poll)
                        needUpdate = true;
                    }

                    uniquenessViewPrevStatusMap[recordId] = {
                        STATUS_ID: obj.STATUS_ID,
                        UNIQUE_PERCENT: obj.UNIQUE_PERCENT,
                        ERROR: obj.ERROR,
                        URLS: obj.URLS ? JSON.parse(JSON.stringify(obj.URLS)) : null
                    };
                });

                // Skip update on first poll (just initialize the map)
                if (needUpdate && !isFirstPoll) {
                    var gridObject = BX.Main.gridManager.getById('<?=\CUtil::JSEscape($db_name)?>');
                    if (gridObject && gridObject.instance) {
                        gridObject.instance.reloadTable('POST', { apply_filter: 'Y', clear_nav: 'Y' });
                    }
                }
                
                isFirstPoll = false;

                // Stop polling if no tasks in progress
                const inProgress = results.some(task => task.STATUS_ID == "0" || task.STATUS_ID == "1");
                if (!inProgress) {
                    stopUniquenessViewPolling();
                }
            }).catch(function(err) {
                console.error('Error in uniqueness view polling:', err);
            });
        }, 10000);
    }

    function stopUniquenessViewPolling() {
        if (uniquenessViewPollingInterval) {
            clearInterval(uniquenessViewPollingInterval);
            uniquenessViewPollingInterval = null;
        }
        uniquenessViewPrevStatusMap = {};
    }

    function recheckUniquenessTasksView(recordId, taskId) {
        if (!recordId || recordId <= 0) {
            BX.loadExt('ui.notification').then(() => {
                BX.UI.Notification.Center.notify({
                    content: 'Ошибка: не указан ID записи',
                    autoHideDelay: 3000
                });
            });
            return;
        }

        BX.showWait();
        BX.ajax.runAction('mitup:ai.modal.ModalActions.regenerationUniqueness', {
            data: { data: [{ id: recordId }] }
        }).then(function(response) {
            BX.closeWait();
            if (response.data && response.data.status === 'success') {
                BX.loadExt('ui.notification').then(() => {
                    BX.UI.Notification.Center.notify({
                        content: 'Перепроверка уникальности успешно запущена!<br>Данные будут обновляться автоматически.',
                        autoHideDelay: 3000
                    });
                });

                // Start polling with change detection
                startUniquenessViewPolling(taskId);

                // Reload table immediately
                var gridObject = BX.Main.gridManager.getById('<?=\CUtil::JSEscape($db_name)?>');
                if (gridObject && gridObject.instance) {
                    gridObject.instance.reloadTable('POST', { apply_filter: 'Y', clear_nav: 'Y' });
                } else {
                    setTimeout(function() {
                        window.location.reload();
                    }, 2000);
                }
            } else {
                const errorMsg = response.data && response.data.message ? response.data.message : 'Произошла ошибка при перепроверке';
                BX.loadExt('ui.notification').then(() => {
                    BX.UI.Notification.Center.notify({
                        content: errorMsg,
                        autoHideDelay: 5000
                    });
                });
            }
        }).catch(function(error) {
            BX.closeWait();
            const errorMsg = error.errors && error.errors[0] && error.errors[0].message ? error.errors[0].message : 'Произошла ошибка при перепроверке';
            BX.loadExt('ui.notification').then(() => {
                BX.UI.Notification.Center.notify({
                    content: errorMsg,
                    autoHideDelay: 5000
                });
            });
        });
    }

    // Start polling on page load if there are tasks in progress
    BX.ready(function() {
        // Bind click handlers for uniqueness percent links
        if (typeof Mitup !== 'undefined' && Mitup.Unique && Mitup.Unique.Events && typeof Mitup.Unique.Events.bindUniqPercentClicks === 'function') {
            Mitup.Unique.Events.bindUniqPercentClicks();
        }
        
        const taskId = <?=intval($id)?>;
        if (taskId > 0 && typeof Mitup !== 'undefined' && Mitup.Services && typeof Mitup.Services.getUniquenessByTask === 'function') {
            Mitup.Services.getUniquenessByTask(taskId).then(function(response) {
                const results = response.data || [];
                const inProgress = results.some(task => task.STATUS_ID == "0" || task.STATUS_ID == "1");
                
                // Initialize status map
                results.forEach(obj => {
                    const recordId = obj.RECORD_ID || obj.ID;
                    uniquenessViewPrevStatusMap[recordId] = {
                        STATUS_ID: obj.STATUS_ID,
                        UNIQUE_PERCENT: obj.UNIQUE_PERCENT,
                        ERROR: obj.ERROR,
                        URLS: obj.URLS ? JSON.parse(JSON.stringify(obj.URLS)) : null
                    };
                });
                
                if (inProgress) {
                    startUniquenessViewPolling(taskId);
                }
            }).catch(function(err) {
                console.error('Error checking initial status:', err);
            });
        }
    });

    // Stop polling when page unloads
    window.addEventListener('beforeunload', function() {
        stopUniquenessViewPolling();
    });
</script>
<style>
    .mitup-uniq-regenerate { display: flex; height: 34px; width: 38px; padding: 0;}
</style>
<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");?>

