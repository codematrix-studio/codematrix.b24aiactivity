<?php
namespace Mitup\Ai\Handler;

use Mitup\Ai\Orm\ModalTasksTable;
use Mitup\Ai\Orm\ModalTasksElementTable;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Config\Option;

Loc::loadMessages(__FILE__);

/**
 * Class EventHandler
 * Handles Bitrix events for MitupAI module: button injection, list generation, and cleanup on delete.
 */
class EventHandler
{
    /**
     * Initializes event handlers for the MitupAI module.
     * @return void
     */
    public static function init()
    {
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/ui/popupButtons.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/ui/popupEvents.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/ui/popupResize.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/ui/popupContent.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/ui/popup.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/services/ajax.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/modal.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/unique/unique.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/ui/toolbar.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/unique/uniqueContent.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/unique/uniqueEvents.js');
        \Bitrix\Main\Page\Asset::getInstance()->addJs('/bitrix/js/mitup.ai/unique/uniqueButtons.js');
        
        // Load Fancybox CSS and JS via string (for external CDN)
        \Bitrix\Main\Page\Asset::getInstance()->addString('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.css">');
        \Bitrix\Main\Page\Asset::getInstance()->addString('<script src="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.umd.js"></script>');
    }

    /**
     * Adds the MitupAI generator button to the admin list rows and actions.
     * @param object $list Bitrix admin list object
     * @return void
     */
    public static function addGeneratorButton(&$list)
    {
        $prefixes = ['tbl_iblock_element', 'tbl_iblock_list', 'tbl_product_admin', 'tbl_product_list', 'tbl_iblock_section'];

        foreach ($prefixes as $prefix) {
            if (strpos($list->table_id, $prefix) === 0) {
                foreach ($list->aRows as $row) {
                    $id = $row->arRes['ID'];

                    $info = json_encode($row->arRes);

                    $data = [
                        'id' => $id,
                        'info' => $info
                    ];
                    
                    $row->aActions["generate_element"] = [
                        "ICON" => "",
                        "TEXT" => Loc::getMessage("MITUP_AI_GENERATE_ACTION"),
                        "ACTION" => "Mitup.Actions.elementAction(" . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) . ");",
                    ];
                    $row->aActions["check_unique_element"] = [
                        "ICON" => "",
                        "TEXT" => Loc::getMessage("MITUP_AI_CHECK_UNIQUENESS_ACTION"),
                        "ACTION" => "Mitup.Unique.openUniquePopup(" . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) . ");",
                    ];
                }
                $list->arActions = array_merge(
                    [
                        "mitup_generate_list" => [
                            "action" => "
                                var selectedIds = [];
                                var checkboxes = document.querySelectorAll('input[name=\"ID[]\"]:checked');
                                checkboxes.forEach(function(cb) {
                                    if(cb.value !== 'template_0') { // exclude select all checkbox
                                        selectedIds.push(cb.value);
                                    }
                                });
                                
                                if (selectedIds.length === 0) {
                                    alert('" . addslashes(Loc::getMessage("MITUP_AI_SELECT_ELEMENTS_FOR_GENERATION")) . "');
                                } else {
                                    var isSection = window.location.href.indexOf('iblock_section') !== -1;
                                    Mitup.Actions.runListGenerate('" . \CUtil::JSEscape($list->table_id) . "', selectedIds, isSection);
                                }
                            ",
                            "value" => "mitup_generate_list",
                            "name" => Loc::getMessage("MITUP_AI_GENERATE_ACTION"),
                            "title" => Loc::getMessage("MITUP_AI_GENERATE_ACTION")
                        ]
                        ,
                        "mitup_check_unique" => [
                            "action" => "
                                var selectedIds = [];
                                var checkboxes = document.querySelectorAll('input[name=\"ID[]\"]:checked');
                                checkboxes.forEach(function(cb) {
                                    if(cb.value !== 'template_0') { // exclude select all checkbox
                                        selectedIds.push(cb.value);
                                    }
                                });
                                if (selectedIds.length === 0) {
                                    alert('" . addslashes(Loc::getMessage("MITUP_AI_SELECT_ELEMENTS_FOR_UNIQUENESS")) . "');
                                } else {
                                    var isSection = window.location.href.indexOf('iblock_section') !== -1;
                                    Mitup.Actions.runListUniqueCheck('" . \CUtil::JSEscape($list->table_id) . "', selectedIds, isSection);
                                }
                            ",
                            "value" => "mitup_check_unique",
                            "name" => Loc::getMessage("MITUP_AI_CHECK_UNIQUENESS_ACTION"),
                            "title" => Loc::getMessage("MITUP_AI_CHECK_UNIQUENESS_ACTION")
                        ]
                    ],
                    $list->arActions
                );

                if (class_exists('\Bitrix\UI\Toolbar\Facade\Toolbar')) {
                    $connectButton = new \Bitrix\UI\Buttons\Button([
                        "text" => Loc::getMessage("MITUP_AI_GENERATE_ACTION")
                    ]);
                    $connectButton->addClass('mitupai-toolbar-btn ui-btn ui-btn-primary');
                    \Bitrix\UI\Toolbar\Facade\Toolbar::addButton($connectButton);
                    \Bitrix\Main\Page\Asset::getInstance()->addString(
                        '<script>window.MitupToolbarMessages = window.MitupToolbarMessages || {};'
                        . 'window.MitupToolbarMessages.selectForGeneration = '
                        . \CUtil::PhpToJSObject(Loc::getMessage('MITUP_AI_SELECT_ELEMENTS_FOR_GENERATION'))
                        . ';</script>'
                    );
                }
                break;
            }
        }
    }

    /**
     * Cleans up MitupAI data after an element is deleted (removes related modal and task records).
     * @param array|int $arFields Element fields or ID
     * @return void
     */
    public static function onAfterElementDelete($arFields)
    {
        $elementId = is_array($arFields) && isset($arFields['ID']) ? $arFields['ID'] : $arFields;
        $type = "E";
        $elements = ModalTasksElementTable::getList([
            'filter' => ['ID_ELEMENT' => $elementId, 'TYPE' => $type]
        ])->fetchAll();

        foreach ($elements as $element) {
            $taskId = $element['ID_TASK'];
            ModalTasksElementTable::deleteResultFilesFromRow($element);
            ModalTasksElementTable::delete($element['ID']);
            $count = ModalTasksElementTable::getCount(['ID_TASK' => $taskId]);
            if ($count === 0) {
                ModalTasksTable::delete($taskId);
            }
        }
    }

    /**
     * Cleans up MitupAI data after a section is deleted (removes related modal and task records).
     * @param array|int $arFields Section fields or ID
     * @return void
     */
    public static function onAfterSectionDelete($arFields)
    {
        $sectionId = is_array($arFields) && isset($arFields['ID']) ? $arFields['ID'] : $arFields;
        $type = "S";
        $elements = ModalTasksElementTable::getList([
            'filter' => ['ID_ELEMENT' => $sectionId, 'TYPE' => $type]
        ])->fetchAll();

        foreach ($elements as $element) {
            $taskId = $element['ID_TASK'];
            ModalTasksElementTable::deleteResultFilesFromRow($element);
            ModalTasksElementTable::delete($element['ID']);
            $count = ModalTasksElementTable::getCount(['ID_TASK' => $taskId]);
            if ($count === 0) {
                ModalTasksTable::delete($taskId);
            }
        }
    }
}
