<?
/**
 * Created by @aviseen
 * mitup.ru
 */

require_once($_SERVER['DOCUMENT_ROOT']."/bitrix/modules/main/include/prolog_admin_before.php");

use \Bitrix\Main\Loader;
use \Bitrix\Main\Localization\Loc;
use Mitup\Ai\Helper\SourceFieldHelper;
use \Mitup\Ai\Orm\ModalTasksTable;
use \Mitup\Ai\Orm\ModalTasksElementTable;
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

\Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/services/ajax.js');
\Bitrix\Main\UI\Extension::load('main.core');
\Bitrix\Main\UI\Extension::load('main.core.events');

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");

/*
\Bitrix\Main\UI\Extension::load("ui.alerts");
\Bitrix\Main\UI\Extension::load("ui.icons");*/

/* =========================================================== */

$id = intval($_REQUEST['id']);
$db_name = ModalTasksElementTable::getTableName();
$infoByTask = ModalTasksTable::getRowById($id);

if (!$infoByTask) {
    $APPLICATION->SetTitle(Loc::getMessage("MITUP_AI_TITLE404")); ?>
    <div class="ui-alert ui-alert-inline ui-alert-danger"><?=Loc::getMessage("MITUP_AI_DESCR404")?></div>
    <?php die();
}

$APPLICATION->SetTitle(Loc::getMessage("MITUP_AI_TITLE", array("#ID#" => $id, "#DATE_CREATED#" => $infoByTask["DATE_CREATED"])));

$aMenu[] = array(
    "TEXT" => Loc::getMessage("MITUP_AI_BACK_URL"),
    "TITLE" => Loc::getMessage("MITUP_AI_BACK_URL"),
    "ICON" => "btn_list",
    "LINK" => "/bitrix/admin/mitup.ai_tasks.php?lang=".LANGUAGE_ID,
);
$context = new CAdminContextMenu($aMenu);
$context->Show();

$adminSort = new CAdminUiSorting($db_name, 'ID', 'ASC');
$adminList = new CAdminUiList($db_name, $adminSort);

$arInfoElements = ModalTasksElementTable::getList(array(
    'select' => array('ID_ELEMENT', 'TYPE', 'ID_IBLOCK'),
    'filter' => array("ID_TASK" => $id),
    'group' => array('ID_ELEMENT'),
))->fetchAll();

$arElementsFilter = array();
foreach($arInfoElements as $key => $v) {
    if($v["ID_ELEMENT"] && $v["TYPE"] == "S") {
        $sectionName = \CIBlockSection::GetByID($v["ID_ELEMENT"])->fetch()["NAME"] ?? '';
        $arElementsFilter[$v["ID_ELEMENT"]] = htmlspecialcharsbx($sectionName);
    } else if($v["ID_ELEMENT"] && $v["TYPE"] == "E") {
        $elementName = \CIBlockElement::GetByID($v["ID_ELEMENT"])->fetch()["NAME"] ?? '';
        $arElementsFilter[$v["ID_ELEMENT"]] = htmlspecialcharsbx($elementName);
    } else {
        $arElementsFilter["0"] = Loc::getMessage("MITUP_AI_NULL_SECTION");
    }
}

$arIblocksFilter = array();
foreach($arInfoElements as $key => $v) {
    $iblockName = \CIBlock::GetByID($v["ID_IBLOCK"])->fetch()["NAME"] ?? '';
    $arIblocksFilter[$v["ID_IBLOCK"]] = htmlspecialcharsbx($iblockName);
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
        "id" => "SOURCE",
        "name" => Loc::getMessage("MITUP_AI_SOURCE"),
        'type' => 'text',
    ),
    array(
        "id" => "STATUS_ID",
        "name" => '',
        "default" => true,
    ),
    array(
        "id" => "STATUS_SET",
        "name" => '',
        "default" => true,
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
    "SOURCE" => array(
        'id' => 'SOURCE',
        'content' => Loc::getMessage("MITUP_AI_SOURCE"),
        'title' => Loc::getMessage("MITUP_AI_SOURCE"),
        'sort' => 'SOURCE',
    ),
    "MODEL" => array(
        'id' => 'MODEL',
        'content' => Loc::getMessage("MITUP_AI_MODEL"),
        'title' => Loc::getMessage("MITUP_AI_MODEL"),
        'sort' => 'MODEL',
    ),
    "AUTO_SET_FIELD" => array(
        'id' => 'AUTO_SET_FIELD',
        'content' => Loc::getMessage("MITUP_AI_AUTO_SET_FIELD"),
        'title' => Loc::getMessage("MITUP_AI_AUTO_SET_FIELD"),
        'sort' => 'AUTO_SET_FIELD',
    ),
    "RESULT" => array(
        'id' => 'RESULT',
        'content' => Loc::getMessage("MITUP_AI_RESULT"),
        'title' => Loc::getMessage("MITUP_AI_RESULT"),
        'sort' => 'RESULT',
        'default' => true,
    ),
    "ERROR" => array(
        'id' => 'ERROR',
        'content' => Loc::getMessage("MITUP_AI_ERROR"),
        'title' => Loc::getMessage("MITUP_AI_ERROR"),
        'sort' => 'ERROR',
        'default' => true,
    ),
    "API_TASK_ID" => array(
        'id' => 'API_TASK_ID',
        'content' => Loc::getMessage("MITUP_AI_API_TASK_ID"),
        'title' => Loc::getMessage("MITUP_AI_API_TASK_ID"),
        'sort' => 'API_TASK_ID',
        'default' => true,
    ),
    "STATUS_ID" => array(
        'id' => 'STATUS_ID',
        'content' => '',
        'title' => '',
        'sort' => 'STATUS_ID',
        'default' => true,
    ),
    "STATUS_SET" => array(
        'id' => 'STATUS_SET',
        'content' => '',
        'title' => '',
        'sort' => 'STATUS_SET',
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
    'select' => ['ID', 'ID_IBLOCK', 'ID_TASK', 'ID_ELEMENT', 'TYPE', 'RESULT', 'RESULT_TYPE', 'STATUS_ID', 'ERROR', 'API_TASK_ID'],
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
    $totalCount = ModalTasksElementTable::getCount($getListParams['filter']);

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
$rowsIterator = new CAdminUiResult(ModalTasksElementTable::getList($getListParams), $db_name);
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

    $row->AddViewField("ID", (int)$arRow['ID']);
    $row->AddViewField("ID_IBLOCK", htmlspecialcharsbx((string)($arIblocksFilter[$arRow['ID_IBLOCK']] ?? '')));

    $row->AddViewField("ID_ELEMENT", (int)$arRow['ID_ELEMENT']);

    if ($arRow['TYPE'] === 'S') {
        $El = \CIBlockSection::GetByID($arRow['ID_ELEMENT'])->getNext();
        if ($arRow['ID_ELEMENT'] && $El) {
            $editUrl = '/bitrix/admin/iblock_section_edit.php?IBLOCK_ID='.(int)$El['IBLOCK_ID']
                .'&amp;type='.urlencode((string)$El['IBLOCK_TYPE_ID'])
                .'&amp;lang='.urlencode(LANGUAGE_ID)
                .'&amp;ID='.(int)$El['ID']
                .'&amp;find_section_section=0&amp;WF=Y';
            $row->AddViewField(
                "NAME_ELEMENT",
                '<a href="'.$editUrl.'" target="_blank">'.htmlspecialcharsbx((string)$El['NAME']).'</a>'
            );
        } else {
            $row->AddViewField("NAME_ELEMENT", Loc::getMessage("MITUP_AI_NOT_SPECIFIED"));
        }
    } else {
        $El = \CIBlockElement::GetByID($arRow['ID_ELEMENT'])->getNext();
        if ($arRow['ID_ELEMENT'] && $El) {
            $editUrl = '/bitrix/admin/iblock_element_edit.php?IBLOCK_ID='.(int)$El['IBLOCK_ID']
                .'&amp;type='.htmlspecialcharsbx((string)$El['IBLOCK_TYPE_ID'])
                .'&amp;lang='.LANGUAGE_ID
                .'&amp;ID='.(int)$El['ID']
                .'&amp;find_section_section=0&amp;WF=Y';
            $row->AddViewField(
                "NAME_ELEMENT",
                '<a href="'.$editUrl.'" target="_blank">'.htmlspecialcharsbx((string)$El['NAME']).'</a>'
            );
        } else {
            $row->AddViewField("NAME_ELEMENT", Loc::getMessage("MITUP_AI_NOT_SPECIFIED"));
        }
    }

    $result = null;

    if ($arRow['TYPE'] == 'S'){
        $fields = SourceFieldHelper::getFields([$arRow['ID_ELEMENT']], []);
    } else {
        $fields = SourceFieldHelper::getFields([], [$arRow['ID_ELEMENT']]);
    }
    
    $sources = array_map('trim', explode(',', (string)($infoByTask['SOURCE'] ?? '')));
    $sourceLabels = [];
    foreach ($sources as $sourceField) {
        $sourceLabels[] = (!empty($fields[$sourceField]) ? $fields[$sourceField] : $sourceField);
    }
    $fieldLabel = implode(', ', $sourceLabels);

    $autoSetField = (!empty($infoByTask['AUTO_SET_FIELD']) ? $fields[$infoByTask['AUTO_SET_FIELD']] : $infoByTask['AUTO_SET_FIELD']);

    $row->AddViewField("SOURCE", htmlspecialcharsbx((string)$fieldLabel));

    $row->AddViewField("MODEL", htmlspecialcharsbx((string)$infoByTask['MODEL']));

    $row->AddViewField("AUTO_SET_FIELD", htmlspecialcharsbx((string)$autoSetField));

    $tasksInfoForResult = [(int)$id => $infoByTask];
    $result = MitupHelper::formatGenerationResultForGrid(
        (string)($arRow['RESULT'] ?? ''),
        (int)$id,
        $tasksInfoForResult,
        (int)$arRow['ID']
    );
    $row->AddViewField("RESULT", $result);

    // Error
    $errorText = !empty($arRow['ERROR']) ? htmlspecialchars($arRow['ERROR'], ENT_QUOTES, 'UTF-8') : '—';
    $row->AddViewField("ERROR", $errorText);

    $row->AddViewField("STATUS_ID", MitupHelper::renderStatusButtonTasksView($arRow['STATUS_ID'], $arRow['ID_ELEMENT'], $arRow['TYPE'], $arRow['ID_TASK']));

    $row->AddViewField("STATUS_SET", MitupHelper::getSetButtonTasksView($arRow['STATUS_ID'], $arRow['ID_ELEMENT'], $arRow['TYPE'], $arRow['ID_TASK']));
    $row->AddViewField("API_TASK_ID", htmlspecialcharsbx((string)$arRow['API_TASK_ID']));
}

if (isset($row))
    unset($row);

if (isset($arRow))
    unset($arRow);

$adminList->AddGroupActionTable([
    'set_values' => Loc::getMessage('MITUP_AI_GROUP_SET_VALUES'),
    'stop_values' => Loc::getMessage('MITUP_AI_GROUP_STOP_VALUES'),
]);

$adminList->CheckListMode();

$taskViewJsConfig = [
    'taskId' => (int)$id,
    'gridId' => $db_name,
    'messages' => [
        'demoExpired' => Loc::getMessage('MITUP_AI_JS_DEMO_EXPIRED'),
        'apiKeyEmpty' => Loc::getMessage('MITUP_AI_JS_API_KEY_EMPTY'),
        'selectInstallFieldLabel' => Loc::getMessage('MITUP_AI_JS_SELECT_INSTALL_FIELD_LABEL'),
        'selectInstallField' => Loc::getMessage('MITUP_AI_JS_SELECT_INSTALL_FIELD'),
        'installButton' => Loc::getMessage('MITUP_AI_SET'),
        'gridNotFound' => Loc::getMessage('MITUP_AI_JS_GRID_NOT_FOUND'),
        'selectAtLeastOne' => Loc::getMessage('MITUP_AI_JS_SELECT_AT_LEAST_ONE'),
        'noReadyElements' => Loc::getMessage('MITUP_AI_JS_NO_READY_ELEMENTS'),
        'noInstallFields' => Loc::getMessage('MITUP_AI_JS_NO_INSTALL_FIELDS'),
        'valuesSetCount' => Loc::getMessage('MITUP_AI_JS_VALUES_SET_COUNT'),
        'setValuesError' => Loc::getMessage('MITUP_AI_JS_SET_VALUES_ERROR'),
        'valueSetSuccess' => Loc::getMessage('MITUP_AI_JS_VALUE_SET_SUCCESS'),
        'setError' => Loc::getMessage('MITUP_AI_JS_SET_ERROR'),
        'regenSuccess' => Loc::getMessage('MITUP_AI_JS_REGEN_SUCCESS'),
        'errorPrefix' => Loc::getMessage('MITUP_AI_JS_ERROR_PREFIX'),
        'unknownError' => Loc::getMessage('MITUP_AI_JS_UNKNOWN_ERROR'),
        'stopElementNotFound' => Loc::getMessage('MITUP_AI_JS_STOP_ELEMENT_NOT_FOUND'),
        'stopSuccess' => Loc::getMessage('MITUP_AI_JS_STOP_SUCCESS'),
        'stopNothingActive' => Loc::getMessage('MITUP_AI_JS_STOP_NOTHING_ACTIVE'),
        'stopError' => Loc::getMessage('MITUP_AI_JS_STOP_ERROR'),
        'selectForStop' => Loc::getMessage('MITUP_AI_JS_SELECT_FOR_STOP'),
        'stopMassSuccess' => Loc::getMessage('MITUP_AI_JS_STOP_MASS_SUCCESS'),
        'stopMassNothing' => Loc::getMessage('MITUP_AI_JS_STOP_MASS_NOTHING'),
    ],
];
?>

<?
require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_after.php");

if ($includeResult == MODULE_DEMO) {
    echo CMitupAi::GetMessage();
}

$adminList->DisplayFilter($filter_list);
$adminList->DisplayList();
?>

<? CJSCore::Init(array("jquery")); ?>

<!-- Подключаем Fancybox -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.css">
<script src="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.umd.js"></script>

<div class="log-file" id="log_file"><a class="ui-btn ui-btn-xs ui-btn-primary" href="/bitrix/admin/fileman_file_view.php?path=%2Fbitrix%2Fmodules%2Fmitup.ai%2Flogs%2Fmitup.ai.log.txt" target="_blank"><?=Loc::getMessage("MITUP_AI_LINK_FILELOG")?></a></div>
<script>
    const mitupTasksViewConfig = <?= \CUtil::PhpToJSObject($taskViewJsConfig) ?>;

    function tasksViewMsg(code, replacements) {
        let text = (mitupTasksViewConfig.messages && mitupTasksViewConfig.messages[code]) || '';
        if (replacements) {
            Object.keys(replacements).forEach(function (key) {
                text = text.split(key).join(String(replacements[key]));
            });
        }
        return text;
    }

    function notifyTasksView(message) {
        BX.loadExt('ui.notification').then(() => {
            BX.UI.Notification.Center.notify({
                content: message,
                autoHideDelay: 3000
            });
        });
    }

    function reloadTasksViewGrid() {
        const reloadParams = { apply_filter: 'Y', clear_nav: 'Y' };
        const gridObject = BX.Main.gridManager.getById(mitupTasksViewConfig.gridId);

        if (gridObject && gridObject.instance) {
            gridObject.instance.reloadTable('POST', reloadParams);
        }
        setTimeout(initFancyboxTasksView, 100);
    }

    function clearTasksViewGridLoader() {
        BX.closeWait();

        const gridId = mitupTasksViewConfig.gridId;
        const gridObject = BX.Main.gridManager.getById(gridId);

        if (gridObject && gridObject.instance) {
            const grid = gridObject.instance;

            if (typeof grid.tableUnfade === 'function') {
                grid.tableUnfade();
            }
            if (typeof grid.hideLoader === 'function') {
                grid.hideLoader();
            }
            if (grid.rows && typeof grid.rows.hideLoader === 'function') {
                grid.rows.hideLoader();
            }
        }

        const gridNode = document.getElementById(gridId);
        if (gridNode) {
            gridNode.classList.remove('main-grid-load');
            gridNode.querySelectorAll('.main-grid-loader-container').forEach(function (node) {
                node.remove();
            });
        }
    }

    function isGroupActionInData(data, gridId, actionCode) {
        if (!data || typeof data !== 'object') {
            return false;
        }

        const directKeys = [
            'action',
            'action_button_' + gridId,
            gridId + '_action',
        ];

        for (let i = 0; i < directKeys.length; i++) {
            if (data[directKeys[i]] === actionCode) {
                return true;
            }
        }

        const walk = function (obj) {
            if (!obj || typeof obj !== 'object') {
                return false;
            }
            for (const key in obj) {
                if (!Object.prototype.hasOwnProperty.call(obj, key)) {
                    continue;
                }
                const value = obj[key];
                if (value === actionCode) {
                    return true;
                }
                if (typeof value === 'object' && walk(value)) {
                    return true;
                }
            }
            return false;
        };

        return walk(data);
    }

    function getGroupActionSelectElement(gridId) {
        const gridNode = document.getElementById(gridId);
        if (!gridNode) {
            return null;
        }

        return gridNode.querySelector('select[name="action"]')
            || gridNode.querySelector('select[name="action_button_' + gridId + '"]')
            || gridNode.querySelector('.main-grid-panel select')
            || document.querySelector('#form_' + gridId + ' select[name="action"]');
    }

    function isActionSelected(gridId, actionCode) {
        const select = getGroupActionSelectElement(gridId);
        return select && select.value === actionCode;
    }

    function bindGroupActionSetValues() {
        const gridId = mitupTasksViewConfig.gridId;

        if (window._mitupTasksViewGroupActionBound === 'Y') {
            return;
        }
        window._mitupTasksViewGroupActionBound = 'Y';

        const handlerName = '_mitupTasksViewGridBeforeRequest';
        if (window[handlerName] && BX.Event && BX.Event.EventEmitter) {
            BX.Event.EventEmitter.unsubscribe('Grid::beforeRequest', window[handlerName]);
        }

        window[handlerName] = function (event) {
            const eventData = event.getData();
            const requestOptions = eventData && eventData[1] ? eventData[1] : null;

            if (!requestOptions || requestOptions.gridId !== gridId) {
                return;
            }

            const isSetAction = isGroupActionInData(requestOptions.data, gridId, 'set_values') || isActionSelected(gridId, 'set_values');
            const isStopAction = isGroupActionInData(requestOptions.data, gridId, 'stop_values') || isActionSelected(gridId, 'stop_values');

            if (!isSetAction && !isStopAction) {
                return;
            }

            requestOptions.cancelRequest = true;
            clearTasksViewGridLoader();
            if (isStopAction) {
                handleMassStopTasksView(BX.Main.gridManager.getById(gridId));
            } else {
                massSetValuesTasksView();
            }
        };

        if (BX.Event && BX.Event.EventEmitter) {
            BX.Event.EventEmitter.subscribe('Grid::beforeRequest', window[handlerName]);
        }

        document.addEventListener('click', function (e) {
            const applyBtn = e.target.closest(
                '.main-grid-panel .ui-btn[data-role="apply"], ' +
                '.main-grid-panel .ui-btn-primary, ' +
                '.main-grid-panel input[type="submit"], ' +
                '.main-grid-panel button[type="submit"]'
            );

            if (!applyBtn) {
                return;
            }

            const gridNode = applyBtn.closest('#' + gridId) || document.getElementById(gridId);
            if (!gridNode) {
                return;
            }

            if (!isSetValuesActionSelected(gridId)) {
                return;
            }

            e.preventDefault();
            e.stopImmediatePropagation();
            massSetValuesTasksView();
        }, true);
    }

    function mitupEscapeHtml(str) {
        if (typeof BX !== 'undefined' && BX.util && typeof BX.util.htmlspecialchars === 'function') {
            return BX.util.htmlspecialchars(String(str ?? ''));
        }
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function mitupEscapeHtmlAttr(str) {
        return mitupEscapeHtml(str)
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function buildInstallFieldsOptionsHtml(fields) {
        if (!fields) {
            return '';
        }
        return Object.entries(fields)
            .map(([key, value]) => `<option value="${mitupEscapeHtmlAttr(key)}">${mitupEscapeHtml(value)}</option>`)
            .join('');
    }

    function getResultFormatFromTask(taskInfo) {
        const html = taskInfo && taskInfo['HTML'];
        return (html === '1' || html === 'true' || html === true) ? 'html' : 'text';
    }

    async function loadInstallContextTasksView(elementId, type, idTask) {
        const taskResponse = await Mitup.Services.getInfoByTask(idTask);
        const elementInfo = (taskResponse.data || []).find(el => String(el.ID_ELEMENT) === String(elementId));

        if (!elementInfo) {
            throw new Error('Element not found in task');
        }

        const response = await Mitup.Services.fetchElementInfo(elementId, type);

        if (response.error === 'DEMO_EXPIRED') {
            alert(tasksViewMsg('demoExpired'));
            throw new Error('DEMO_EXPIRED');
        }
        if (response.data.models && response.data.models === '["API key not found"]') {
            alert(tasksViewMsg('apiKeyEmpty'));
            throw new Error('API_KEY_NOT_FOUND');
        }

        const taskInfo = response.data.tasks.find(el => el.ID == elementInfo.ID_TASK);
        const fields = JSON.parse(response.data.fields);

        return { fields, elementInfo, taskInfo };
    }

    function showInstallFieldPopupTasksView(config) {
        const {
            popupId,
            selectId,
            fields,
            onInstall,
            onClose,
            titleBar = '',
        } = config;

        let popup = BX.PopupWindowManager.getPopupById(popupId);
        if (popup) {
            popup.destroy();
        }

        popup = new BX.PopupWindow(popupId, null, {
            content: `
                <div class="ui-form-row" style="padding: 15px;">
                    <div class="ui-form-label">
                        <div class="ui-ctl-label-text">${tasksViewMsg('selectInstallFieldLabel')}</div>
                    </div>
                    <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                        <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                        <select id="${selectId}" class="ui-ctl-element">
                            ${buildInstallFieldsOptionsHtml(fields)}
                        </select>
                    </div>
                </div>
            `,
            closeIcon: true,
            titleBar: titleBar,
            buttons: [
                new BX.PopupWindowButton({
                    text: tasksViewMsg('installButton'),
                    className: 'ui-btn ui-btn-success mitup-popup-button',
                    events: {
                        click: function () {
                            const installValue = document.getElementById(selectId).value;
                            if (!installValue) {
                                notifyTasksView(tasksViewMsg('selectInstallField'));
                                return;
                            }
                            onInstall(installValue, popup);
                        }
                    }
                })
            ],
            autoHide: false,
            draggable: true,
            events: {
                onPopupClose: function () {
                    clearTasksViewGridLoader();
                    if (typeof onClose === 'function') {
                        onClose();
                    }
                },
            },
        });

        clearTasksViewGridLoader();
        popup.show();
        return popup;
    }

    async function massSetValuesTasksView() {
        const gridObject = BX.Main.gridManager.getById(mitupTasksViewConfig.gridId);
        if (!gridObject || !gridObject.instance) {
            notifyTasksView(tasksViewMsg('gridNotFound'));
            return;
        }

        const selectedRows = gridObject.instance.getRows().getSelected();
        if (!selectedRows.length) {
            notifyTasksView(tasksViewMsg('selectAtLeastOne'));
            return;
        }

        const selectedIds = selectedRows.map(row => {
            if (typeof row.getId === 'function') {
                return String(row.getId());
            }
            return String(row.node?.dataset?.id || '');
        }).filter(id => id !== '');
        BX.showWait();

        let elements = [];
        try {
            const response = await Mitup.Services.getInfoByTask(mitupTasksViewConfig.taskId);
            elements = response.data || [];
        } catch (error) {
            console.error('Error in getInfoByTask:', error);
            clearTasksViewGridLoader();
            return;
        }

        const readyElements = elements.filter(el =>
            selectedIds.includes(String(el.ID)) && String(el.STATUS_ID) === '2' && el.RESULT
        );

        if (!readyElements.length) {
            clearTasksViewGridLoader();
            notifyTasksView(tasksViewMsg('noReadyElements'));
            return;
        }

        const first = readyElements[0];

        try {
            const { fields, taskInfo } = await loadInstallContextTasksView(
                first.ID_ELEMENT,
                first.TYPE,
                mitupTasksViewConfig.taskId
            );

            if (!fields || !Object.keys(fields).length) {
                clearTasksViewGridLoader();
                notifyTasksView(tasksViewMsg('noInstallFields'));
                return;
            }

            const resultFormat = getResultFormatFromTask(taskInfo);

            showInstallFieldPopupTasksView({
                popupId: 'setObjectPopupMassTasksView',
                selectId: 'install_select_mass_tasks_view',
                fields: fields,
                titleBar: '',
                onInstall: async function (installValue, popup) {
                    BX.showWait();

                    const items = readyElements.map(el => ({
                        id: el.ID,
                        iblockId: el.ID_IBLOCK,
                        type: el.TYPE,
                        elementId: el.ID_ELEMENT,
                        installValue: installValue,
                        result: el.RESULT,
                        resultFormat: resultFormat,
                        fillAltTitle: false
                    }));

                    try {
                        const response = await Mitup.Services.fetchSetValues(items);
                        const data = response.data || response;

                        if (data.status === 'success' || data.status === 'partial') {
                            const count = data.results?.length || items.length;
                            notifyTasksView(tasksViewMsg('valuesSetCount', {'#COUNT#': count}));
                            reloadTasksViewGrid();
                            popup.destroy();
                        } else {
                            notifyTasksView(tasksViewMsg('setValuesError'));
                        }
                    } catch (error) {
                        console.error('Error in fetchSetValues:', error);
                        notifyTasksView(tasksViewMsg('setValuesError'));
                    }

                    clearTasksViewGridLoader();
                }
            });
        } catch (error) {
            console.error('Error loading install context:', error);
            clearTasksViewGridLoader();
        }
    }

    // Инициализация Fancybox для просмотра изображений
    function initFancyboxTasksView() {
        if (typeof Fancybox !== 'undefined') {
            // Инициализируем только один раз
            if (!window.mitupFancyboxTasksViewInitialized) {
                // Привязываем Fancybox с настройками для работы в админке
                Fancybox.bind("[data-fancybox]", {
                    parentEl: document.body,
                    backdropClick: "close",
                    dragToClose: true,
                    Toolbar: {
                        display: {
                            left: ["infobar"],
                            middle: [],
                            right: ["close"]
                        }
                    }
                });
                
                window.mitupFancyboxTasksViewInitialized = true;
            }
        }
    }

    // Инициализируем Fancybox после загрузки страницы
    document.addEventListener('DOMContentLoaded', function() {
        initFancyboxTasksView();
        bindGroupActionSetValues();
    });

    BX.ready(function () {
        bindGroupActionSetValues();
    });

    async function setObjectTasksView(id, type, idTask) {
        BX.showWait();

        try {
            const { fields, elementInfo, taskInfo } = await loadInstallContextTasksView(id, type, idTask);
            const resultFormat = getResultFormatFromTask(taskInfo);

            showInstallFieldPopupTasksView({
                popupId: 'setObjectPopup',
                selectId: 'install_select_' + id,
                fields: fields,
                onInstall: function (installValue, popup) {
                    BX.showWait();

                    const requestData = {
                        id: elementInfo['ID'],
                        type: elementInfo['TYPE'],
                        iblockId: elementInfo['ID_IBLOCK'],
                        elementId: elementInfo['ID_ELEMENT'],
                        installValue: installValue,
                        result: elementInfo['RESULT'],
                        resultFormat: resultFormat
                    };

                    Mitup.Services.fetchSetValue(requestData)
                        .then(function (response) {
                            const data = response.data || response;
                            if (data.status === 'success') {
                                notifyTasksView(tasksViewMsg('valueSetSuccess'));
                                reloadTasksViewGrid();
                                popup.destroy();
                            } else {
                                notifyTasksView(tasksViewMsg('setError'));
                                popup.destroy();
                            }
                            clearTasksViewGridLoader();
                        })
                        .catch(function (error) {
                            console.error('Error in fetchSetValue:', error);
                            notifyTasksView(tasksViewMsg('setError'));
                            clearTasksViewGridLoader();
                        });
                }
            });
        } catch (error) {
            console.error('Error in setObjectTasksView:', error);
            clearTasksViewGridLoader();
        }
    }

    async function genObjectTasksView(id, type, idTask) {
        let elementInfo = {};

        try {
            const response = await Mitup.Services.getInfoByTask(idTask);
            elementInfo = response.data.find(el => el.ID_ELEMENT == id);
        } catch (error) {
            console.error('Error in getInfoByTask:', error);
            BX.closeWait();
            return;
        }

        const requestData = [{
            id: elementInfo['ID'],
            idTask: elementInfo['ID_TASK'],
            elementId: elementInfo['ID_ELEMENT'],
        }];

        if (requestData.length === 0) return;

        Mitup.Services.fetchRegeneration(requestData)
            .then((function (response) {
                BX.loadExt('ui.notification').then(() => {
                    BX.UI.Notification.Center.notify({
                        content: tasksViewMsg('regenSuccess'),
                        autoHideDelay: 3000,
                    });
                });
                var reloadParams = { apply_filter: 'Y', clear_nav: 'Y' };
                var gridObject = BX.Main.gridManager.getById('mitup_ai_modal_tasks_element');

                if (gridObject.hasOwnProperty('instance')){
                    gridObject.instance.reloadTable('POST', reloadParams);
                }
                // Инициализируем Fancybox после перезагрузки таблицы
                setTimeout(() => {
                    initFancyboxTasksView();
                }, 100);
            }))
            .catch(error => {
                BX.loadExt('ui.notification').then(() => {
                    BX.UI.Notification.Center.notify({
                        content: tasksViewMsg('errorPrefix') + (error.errors?.[0]?.message || error.message || tasksViewMsg('unknownError')),
                    });
                });
            });
    }

    async function stopObjectTasksView(id, type, idTask) {
        BX.showWait();
        try {
            const response = await Mitup.Services.getInfoByTask(idTask);
            const elementInfo = (response.data || []).find(el => String(el.ID_ELEMENT) === String(id) && String(el.TYPE) === String(type));
            if (!elementInfo || !elementInfo.ID) {
                notifyTasksView(tasksViewMsg('stopElementNotFound'));
                clearTasksViewGridLoader();
                return;
            }

            const stopResponse = await Mitup.Services.stopElements([String(elementInfo.ID)]);
            const stopped = (stopResponse && stopResponse.data && typeof stopResponse.data.stopped === 'number')
                ? stopResponse.data.stopped
                : 0;
            notifyTasksView(stopped > 0 ? tasksViewMsg('stopSuccess') : tasksViewMsg('stopNothingActive'));
            if (stopped > 0) {
                reloadTasksViewGrid();
            }
        } catch (error) {
            console.error('Error in stopObjectTasksView:', error);
            notifyTasksView(tasksViewMsg('stopError'));
        }
        clearTasksViewGridLoader();
    }

    async function handleMassStopTasksView(grid) {
        if (!grid || !grid.instance) {
            notifyTasksView(tasksViewMsg('gridNotFound'));
            return;
        }

        const selectedRows = grid.instance.getRows().getSelected();
        if (!selectedRows.length) {
            notifyTasksView(tasksViewMsg('selectForStop'));
            return;
        }

        const selectedIds = selectedRows.map(row => {
            if (typeof row.getId === 'function') {
                return String(row.getId());
            }
            return String(row.node?.dataset?.id || '');
        }).filter(id => id !== '');

        BX.showWait();
        try {
            const response = await Mitup.Services.stopElements(selectedIds);
            const stopped = (response && response.data && typeof response.data.stopped === 'number')
                ? response.data.stopped
                : 0;
            notifyTasksView(stopped > 0
                ? tasksViewMsg('stopMassSuccess', {'#COUNT#': stopped})
                : tasksViewMsg('stopMassNothing'));
            if (stopped > 0) {
                reloadTasksViewGrid();
            }
        } catch (error) {
            console.error('Error in handleMassStopTasksView:', error);
            notifyTasksView(tasksViewMsg('stopError'));
        }
        clearTasksViewGridLoader();
    }

    window.stopObjectTasksView = stopObjectTasksView;
    window.handleMassStopTasksView = handleMassStopTasksView;
    window.Mitup = window.Mitup || {};
    window.Mitup.UI = window.Mitup.UI || {};
    if (typeof window.Mitup.UI.handleMassStop !== 'function') {
        window.Mitup.UI.handleMassStop = function(grid) {
            return handleMassStopTasksView(grid);
        };
    }
</script>
<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");?>
