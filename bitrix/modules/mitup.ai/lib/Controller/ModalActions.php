<?php
namespace Mitup\Ai\Controller;

use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Engine\ActionFilter;
use \Bitrix\Main\Type\DateTime;
use \Bitrix\Main\Config\Option;
use Bitrix\Main\Grid\Options;
use Bitrix\Main\UI\PageNavigation;
use Mitup\Ai\Helper\SourceFieldHelper;
use Mitup\Ai\Helper\MitupHelper;
use Mitup\Ai\Orm\ModalTasksTable;
use Mitup\Ai\Orm\ModalTasksElementTable;
use Mitup\Ai\Orm\ModalUniquenessTable;
use Mitup\Ai\Service\AjaxComponent;
use Bitrix\Main\Localization\Loc;
use Mitup\Ai\Orm\PromptTemplatesTable;
use Mitup\Ai\Helper\EmojiParser\Emoji as UnicodeEmojiParser;
use Mitup\Ai\Service\TaskProcessor\SourceDataProcessor;
use Mitup\Ai\Service\TaskProcessor\ResultProcessor;
use Mitup\Ai\Controller\Filter\ModuleAccess;

require_once($_SERVER['DOCUMENT_ROOT']."/bitrix/modules/main/include/prolog_admin_before.php");
\Bitrix\Main\Loader::includeModule("iblock");
Loc::loadMessages(__FILE__);

class ModalActions extends Controller
{
    /** Action-методы, изменяющие данные (требуют прав W на модуль). */
    private const WRITE_ACTIONS = [
        'setModel',
        'deleteTask',
        'setValue',
        'setValues',
        'stopElements',
        'deleteElements',
        'saveTemplate',
        'startGeneration',
        'regeneration',
        'uniquenessCheck',
        'regenerationUniqueness',
        'deleteUniquenessTask',
        'deleteUniquenessRecords',
    ];

    /**
     * Контентные поля элемента/раздела, которые setValue/setValues вправе записывать.
     *
     * Служебные поля (ACTIVE, SORT, CODE, XML_ID, IBLOCK_ID, IBLOCK_SECTION_ID,
     * DATE_CREATE, TIMESTAMP_X, *_TYPE и пр.) сюда намеренно не входят: код поля
     * приходит из запроса и раньше использовался ключом $updateData / IPROPERTY_TEMPLATES.
     */
    private const WRITABLE_CONTENT_FIELDS = [
        'NAME',
        'PREVIEW_TEXT',
        'DETAIL_TEXT',
        'DESCRIPTION',
        'PICTURE',
        'PREVIEW_PICTURE',
        'DETAIL_PICTURE',
        'ELEMENT_META_TITLE',
        'ELEMENT_META_DESCRIPTION',
        'SECTION_META_TITLE',
        'SECTION_META_DESCRIPTION',
    ];

    /**
     * Configures available actions and their prefilters.
     * @return array Array of action configurations
     */
    public function configureActions(): array
    {
        $readActions = [
            'infoElement',
            'infoElementAll',
            'getNewTasks',
            'getInfoByTask',
            'getColumns',
            'getGrid',
            'getResponse',
            'uniquenessInfo',
            'getUniquenessTasks',
            'getUniquenessByTask',
            'getUniquenessColumns',
            'getUniquenessGrid',
            'getSelection',
        ];

        $config = [];
        foreach ($readActions as $action) {
            $config[$action] = $this->buildActionConfig('R');
        }
        foreach (self::WRITE_ACTIONS as $action) {
            $config[$action] = $this->buildActionConfig('W');
        }

        return $config;
    }

    private function buildActionConfig(string $minModuleRight): array
    {
        return [
            'prefilters' => [
                new ActionFilter\Authentication(),
                new ActionFilter\HttpMethod(['POST']),
                new ActionFilter\Csrf(),
                new ModuleAccess($minModuleRight),
            ],
        ];
    }

    /**
     * Сообщения для JS UI модального окна (остановка генерации и т.п.).
     */
    private static function getJsUiMessages(): array
    {
        return [
            'stopSuccessCount' => Loc::getMessage('MITUP_AI_JS_STOP_SUCCESS_COUNT'),
            'stopNothingToStop' => Loc::getMessage('MITUP_AI_JS_STOP_NOTHING_TO_STOP'),
            'stopError' => Loc::getMessage('MITUP_AI_JS_STOP_ERROR'),
            'selectForStop' => Loc::getMessage('MITUP_AI_JS_SELECT_FOR_STOP'),
        ];
    }

    /**
     * Retrieves element information and related data for the modal window.
     * @param int $id Element ID
     * @param string $type Element type (E - element, S - section)
     * @return array Data for modal window initialization
     */
    public function infoElementAction(int $id, string $type): array
    {
        if ($this->resolveIblockObjectWithReadAccess($type, $id) === null) {
            return [
                'success' => false,
                'error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
            ];
        }

        $module_id = 'mitup.ai';
        $includeResult = \Bitrix\Main\Loader::includeSharewareModule($module_id);

        $isDemo = false;
        $isDemoExpired = false;

        if ($includeResult === MODULE_DEMO) {
            $isDemo = true;
        }
        if ($includeResult === MODULE_DEMO_EXPIRED) {
            $isDemo = true;
            $isDemoExpired = true;
        }

        if ($type == "E"){
            $fields = SourceFieldHelper::getFields([], [$id]);
            $fieldsByType = SourceFieldHelper::getFieldsByType([], [$id]);
        } else {
            $fields = SourceFieldHelper::getFields([$id], []);
            $fieldsByType = SourceFieldHelper::getFieldsByType([$id], []);
        }

        $fieldsJson = json_encode($fields);
        $fieldsByTypeJson = json_encode($fieldsByType);

        // Один запрос к API get_models (второй вызов берёт данные из кеша запроса/Option)
        $allModels = MitupHelper::getAllModelsDictionary();
        $allModelsJson = json_encode($allModels);

        $models = MitupHelper::getModelList();
        $modelsJson = json_encode($models);

        $promptTemplates = PromptTemplatesTable::getList([
            'select' => ['ID', 'NAME', 'TEMPLATE', 'MODEL'],
            'filter' => ['ACTIVE' => 'Y'],
            'order' => ['NAME' => 'ASC']
        ])->fetchAll();

        $tasks = ModalTasksTable::getList([
            'select' => ['ID', 'MODEL', 'SOURCE', 'HTML', 'PROMPT', 'AUTO_SET', 'AUTO_SET_FIELD', 'GENERATE_EMPTY_ONLY', 'STATUS_ID', 'THINKING', 'WEB_SEARCH'],
            'order' => ['DATE_CREATED' => 'DESC'],
            'limit' => 3
        ])->fetchAll();

        $taskIds = array_column($tasks, 'ID');

        $rawElements = ModalTasksElementTable::getList([
            'filter' => ['ID_TASK' => $taskIds],
            'select' => ['ID_TASK', 'ID_IBLOCK', 'ID_ELEMENT', 'TYPE', 'RESULT_TYPE']
        ])->fetchAll();
        
        $elementMap = [];
        foreach ($rawElements as $element) {
            $elementMap[$element['ID_TASK']] = $element;
        }

        foreach ($tasks as &$task) {
            $taskId = $task['ID'];
            $sourceFields = (string)($task['SOURCE'] ?? '');

            $isSection = ($elementMap[$taskId]['TYPE'] ?? '') === 'S';

            if ($isSection){
                $sectionId = $elementMap[$taskId]['ID_ELEMENT'];
                $fields = SourceFieldHelper::getFields([$sectionId], []);
                $fieldsAll = SourceFieldHelper::getAllFields([$sectionId], []); // includes image fields
            } else {
                $elementId = $elementMap[$taskId]['ID_ELEMENT'];
                $fields = SourceFieldHelper::getFields([], [$elementId]);
                $fieldsAll = SourceFieldHelper::getAllFields([], [$elementId]); // includes image fields
            }
            
            // Empty sources
            if ($sourceFields === '') {
                $task['SOURCE_HUMAN'] = '';
            } else {
                // Process multiple sources
                $sources = array_map('trim', explode(',', $sourceFields));
                $sourceLabels = [];
                foreach ($sources as $sourceField) {
                    if ($sourceField === '') { continue; }
                    $sourceLabels[] = (!empty($fields[$sourceField]) ? $fields[$sourceField] : $sourceField);
                }
                $task['SOURCE_HUMAN'] = implode(', ', $sourceLabels);
            }
        
            if ((int)$task['AUTO_SET'] === 1) {
                $autoSetField = (string)$task['AUTO_SET_FIELD'];
                if ($autoSetField !== '') {
                    // Get from full field list (with images)
                    $task['AUTO_SET_HUMAN'] = $fieldsAll[$autoSetField] ?? $fields[$autoSetField] ?? $autoSetField;
                } else {
                    $task['AUTO_SET_HUMAN'] = '';
                }
            }
            
            // Get RESULT_TYPE from first element of the task
            $task['RESULT_TYPE'] = $elementMap[$taskId]['RESULT_TYPE'] ?? 'text';
            self::setTaskResultFormat($task);
        }
        unset($task);

        $tasks = $this->filterModalTasksByElementReadAccess($tasks, $elementMap);

        $modelSelected = Option::get('mitup.ai', "MODEL_MODAL");

        return [
            'success' => true,
            'id' => $id,
            'type' => $type,
            'models' => $modelsJson,
            'allModels' => $allModelsJson,
            'fields' => $fieldsJson,
            'fieldsByType' => $fieldsByTypeJson,
            'promptTemplates' => $promptTemplates, 
            'tasks' => $tasks,
            'modelSelected' => $modelSelected,
            'isDemo' => $isDemo,
            'isDemoExpired' => $isDemoExpired,
            'uiMessages' => self::getJsUiMessages(),
        ];
    }

    /**
     * Retrieves ALL element information including image fields for setValue operations.
     * @param int $id Element ID
     * @param string $type Element type (E - element, S - section)
     * @return array Data for setValue operations
     */
    public function infoElementAllAction(int $id, string $type): array
    {
        if ($this->resolveIblockObjectWithReadAccess($type, $id) === null) {
            return [
                'success' => false,
                'error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
            ];
        }

        $module_id = 'mitup.ai';
        $includeResult = \Bitrix\Main\Loader::includeSharewareModule($module_id);

        $isDemo = false;
        $isDemoExpired = false;

        if ($includeResult === MODULE_DEMO) {
            $isDemo = true;
        }
        if ($includeResult === MODULE_DEMO_EXPIRED) {
            $isDemo = true;
            $isDemoExpired = true;
        }

        if ($type == "E"){
            $fields = SourceFieldHelper::getAllFields([], [$id]);
        } else {
            $fields = SourceFieldHelper::getAllFields([$id], []);
        }

        $fieldsJson = json_encode($fields);

        return [
            'success' => true,
            'id' => $id,
            'type' => $type,
            'fields' => $fieldsJson,
            'isDemo' => $isDemo,
            'isDemoExpired' => $isDemoExpired,
        ];
    }

    /**
     * Returns fields for uniqueness modal (similar to infoElement but without tasks/models).
     * @param int $id Element/Section ID
     * @param string $type E|S
     * @return array
     */
    public function uniquenessInfoAction(int $id, string $type): array
    {
        if ($this->resolveIblockObjectWithReadAccess($type, $id) === null) {
            return [
                'success' => false,
                'error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
            ];
        }

        $module_id = 'mitup.ai';
        $includeResult = \Bitrix\Main\Loader::includeSharewareModule($module_id);

        $isDemo = false;
        $isDemoExpired = false;

        if ($includeResult === MODULE_DEMO) {
            $isDemo = true;
        }
        if ($includeResult === MODULE_DEMO_EXPIRED) {
            $isDemo = true;
            $isDemoExpired = true;
        }

        if ($type == 'E') {
            $fields = SourceFieldHelper::getFields([], [$id]);
            $fieldsByType = SourceFieldHelper::getFieldsByType([], [$id]);
        } else {
            $fields = SourceFieldHelper::getFields([$id], []);
            $fieldsByType = SourceFieldHelper::getFieldsByType([$id], []);
        }

        return [
            'success' => true,
            'id' => $id,
            'type' => $type,
            'fields' => json_encode($fields),
            'fieldsByType' => json_encode($fieldsByType),
            'isDemo' => $isDemo,
            'isDemoExpired' => $isDemoExpired,
        ];
    }

    /**
     * Starts uniqueness check for selected items and sources.
     * Creates records in ModalUniquenessTable and sends requests to API.
     * If records already exist for these elements, returns their current status.
     * @param mixed $id Element/Section ID or array of IDs (with E/S prefix allowed)
     * @param string $type E|S
     * @param string $iblockId IBlock ID
     * @param array|string $source Source field codes (array or comma-separated string)
     * @return array
     */
    public function uniquenessCheckAction($id, string $type, string $iblockId, $source)
    {
        global $USER;

        if (empty($id) || !in_array($type, ['E', 'S'])) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_PARAMS')];
        }

        $iblockId = $this->normalizeIblockId($iblockId);
        if ($iblockId === null) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_PARAMS')];
        }

        $config = MitupHelper::getMitupConfig();
        if (!$config || !$config['key']) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_KEY_EMPTY')];
        }

        $ids = is_array($id)
            ? array_map(fn($item) => (int)preg_replace('/^[ES]/', '', $item), $id)
            : [(int)preg_replace('/^[ES]/', '', $id)];

        // Проверка лимита на массовый запуск
        $massLimitEnabled = Option::get('mitup.ai', 'MASS_LIMIT_ENABLED', 'Y');
        if ($massLimitEnabled === 'Y' && count($ids) > 10000) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_MASS_LIMIT')];
        }

        $sources = [];
        if (!empty($source)) {
            $sources = is_array($source) ? $source : array_map('trim', explode(',', (string)$source));
        }

        if (empty($sources)) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_NO_SOURCE')];
        }

        $results = [];
        $date = new \Bitrix\Main\Type\DateTime;
        
        $allTasksRaw = ModalUniquenessTable::getList([
            'select' => ['ID_TASK'],
            'filter' => ['!ID_TASK' => false],
        ])->fetchAll();
        $maxTaskId = 0;
        foreach ($allTasksRaw as $tRow) {
            $val = isset($tRow['ID_TASK']) ? (int)$tRow['ID_TASK'] : 0;
            if ($val > $maxTaskId) { $maxTaskId = $val; }
        }
        $taskId = $maxTaskId + 1;

        foreach ($ids as $elementId) {
            $elementId = (int)$elementId;
            $access = $this->resolveIblockObjectWithReadAccess($type, $elementId);
            if ($access === null || (int)$access['iblockId'] !== $iblockId) {
                $results[] = [
                    'ID' => $elementId,
                    'ELEMENT' => '',
                    'RECORD_ID' => null,
                    'ID_TASK' => (int)$taskId,
                    'STATUS_ID' => 3,
                    'UNIQUE_PERCENT' => null,
                    'URLS' => null,
                    'ERROR' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                    'TYPE' => $type,
                    'ID_IBLOCK' => $iblockId,
                ];
                continue;
            }

            $elementName = '';
            $elementLink = '';

            if ($type === 'E') {
                $res = \CIBlockElement::GetList([], [
                    'IBLOCK_ID' => (int)$iblockId,
                    'ID' => $elementId,
                    'CHECK_PERMISSIONS' => 'Y',
                    'MIN_PERMISSION' => 'R',
                    'SHOW_NEW' => 'Y',
                ], false, false, ['ID', 'NAME']);
                if ($el = $res->Fetch()) {
                    $elementName = (string)$el['NAME'];
                }
                $elementLink = MitupHelper::getIblockPathWithLinks($elementId, 'E', ['ID_ELEMENT' => $elementId]);
            } else {
                $res = \CIBlockSection::GetList([], [
                    'ID' => $elementId,
                    'CHECK_PERMISSIONS' => 'Y',
                    'MIN_PERMISSION' => 'R',
                ], false, ['ID', 'NAME']);
                if ($sec = $res->Fetch()) {
                    $elementName = (string)$sec['NAME'];
                }
                $elementLink = MitupHelper::getIblockPathWithLinks($elementId, 'S', ['ID_ELEMENT' => $elementId]);
            }

            // Get property list once for all sources
            $propertyCodes = [];
            if ($type === 'E') {
                $propsCheck = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
                while ($prop = $propsCheck->Fetch()) {
                    $propertyCodes[] = $prop['CODE'];
                }
            }
            
            // Белый список кодов полей инфоблока: в $arSelect должны попадать только
            // реально существующие поля/свойства, а не произвольные строки из запроса.
            $allowedSourceCodes = SourceFieldHelper::filterSourceCodes($sources, $type, (int)$iblockId);

            // Build field list for SELECT (for elements)
            $selectFields = ['ID', 'IBLOCK_ID'];
            if ($type === 'E') {
                foreach ($allowedSourceCodes as $srcCode) {
                    // If this is a regular field (not a property and not SEO), add to SELECT
                    if (!in_array($srcCode, ['ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION']) 
                        && !in_array($srcCode, $propertyCodes)) {
                        if (!in_array($srcCode, $selectFields)) {
                            $selectFields[] = $srcCode;
                        }
                    }
                }
            }

            // UF-поля возвращаются ядром только при наличии 'UF_*' в выборке
            $selectFields = SourceFieldHelper::withUserFieldsSelect($selectFields, $sources);

            $textParts = [];
            $hasEmpty = false;
            $emptyFieldName = '';

            foreach ($sources as $srcCode) {
                $value = '';
                
                if ($type === 'E') {
                    $res = \CIBlockElement::GetList([], [
                        'IBLOCK_ID' => (int)$iblockId,
                        'ID' => $elementId,
                        'SHOW_NEW' => 'Y',
                        'CHECK_PERMISSIONS' => 'Y',
                        'MIN_PERMISSION' => 'R',
                    ], false, false, $selectFields);
                    
                    if ($el = $res->GetNextElement()) {
                        $fields = $el->GetFields();
                        $props = $el->GetProperties();
                        
                        // Check regular fields first
                        if (array_key_exists($srcCode, $fields)) {
                            $value = (string)($fields[$srcCode] ?? '');
                        }
                        // Check properties
                        elseif (isset($props[$srcCode])) {
                            $propValue = $props[$srcCode]['VALUE'] ?? '';
                            if (is_array($propValue)) {
                                $value = (string)(reset($propValue) ?? '');
                            } else {
                                $value = (string)$propValue;
                            }
                        }
                        // Check SEO fields
                        elseif (in_array($srcCode, ['ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION'])) {
                            $ipropValues = new \Bitrix\Iblock\InheritedProperty\ElementValues((int)$iblockId, $elementId);
                            $seo = $ipropValues->getValues();
                            $value = (string)($seo[$srcCode] ?? '');
                        }
                    }
                } else {
                    // Get section
                    $res = \CIBlockSection::GetList([], [
                        'ID' => $elementId,
                        'CHECK_PERMISSIONS' => 'Y',
                        'MIN_PERMISSION' => 'R',
                    ], false, SourceFieldHelper::withUserFieldsSelect(
                        array_merge(['ID', 'IBLOCK_ID'], in_array($srcCode, $allowedSourceCodes, true) ? [$srcCode] : []),
                        [$srcCode]
                    ));
                    
                    if ($sec = $res->GetNext()) {
                        // Check regular fields first
                        if (array_key_exists($srcCode, $sec)) {
                            $value = (string)($sec[$srcCode] ?? '');
                        }
                        // Пользовательские поля раздела (значение из USER_FIELD_MANAGER)
                        elseif (strpos($srcCode, 'UF_') === 0) {
                            $ufValue = SourceFieldHelper::getUserFieldValue('S', (int)$sec['IBLOCK_ID'], (int)$elementId, $srcCode);
                            $value = is_array($ufValue) ? (string)(reset($ufValue) ?: '') : (string)($ufValue ?? '');
                        }
                        // Check SEO fields
                        elseif (in_array($srcCode, ['SECTION_META_TITLE', 'SECTION_META_DESCRIPTION'])) {
                            $ipropValues = new \Bitrix\Iblock\InheritedProperty\SectionValues($sec['IBLOCK_ID'], (int)$elementId);
                            $seo = $ipropValues->getValues();
                            $value = (string)($seo[$srcCode] ?? '');
                        }
                    }
                }

                // Check for emptiness: remove HTML tags and spaces
                $valueStripped = trim(strip_tags($value));
                if ($valueStripped === '' && $value !== '') {
                    // If only HTML tags without text remain, consider empty
                    $valueStripped = '';
                }
                
                if ($value === '' || $valueStripped === '') {
                    $hasEmpty = true;
                    // Get field name for error
                    $fieldLabel = $srcCode;
                    try {
                        $fields = SourceFieldHelper::getFields(
                            $type === 'S' ? [(int)$elementId] : [],
                            $type === 'E' ? [(int)$elementId] : []
                        );
                        if (isset($fields[$srcCode])) {
                            $fieldLabel = $fields[$srcCode];
                        }
                    } catch (\Exception $e) {
                        // Use code if helper fails
                    }
                    $emptyFieldName = $fieldLabel;
                    break;
                }

                $textParts[] = trim($value);
            }

            if ($hasEmpty || empty($textParts)) {
                $errorMsg = Loc::getMessage('MITUP_AI_MODAL_ERROR_EMPTY_FIELD');
                if ($emptyFieldName) {
                    $errorMsg .= ' ' . $emptyFieldName;
                }
                
                // Save sources in JSON_DATA for subsequent regeneration/recheck
                $jsonDataArray = ['sources' => $sources];
                $jsonDataWithSources = json_encode($jsonDataArray, JSON_UNESCAPED_UNICODE);
                
                $errorFields = [
                    "ID_IBLOCK" => $iblockId,
                    "ID_ELEMENT" => $elementId,
                    "TYPE" => $type,
                    "TEXT" => '-',
                    "STATUS_ID" => 3,
                    "DATE_CREATED" => $date,
                    "USER_CREATED" => $USER->GetID(),
                    "ID_TASK" => $taskId,
                    "ERROR" => $errorMsg,
                    "JSON_DATA" => $jsonDataWithSources,
                    "API_UUID" => "",
                ];
                $addErr = ModalUniquenessTable::add($errorFields);
                $recId = $addErr->isSuccess() ? $addErr->getId() : null;

                $results[] = [
                    'ID' => $elementId,
                    'ELEMENT' => $elementLink ?: htmlspecialchars($elementName, ENT_QUOTES, 'UTF-8'),
                    'RECORD_ID' => $recId,
                    'ID_TASK' => (int)$taskId,
                    'STATUS_ID' => 3,
                    'UNIQUE_PERCENT' => null,
                    'URLS' => null,
                    'ERROR' => $errorMsg,
                    'TYPE' => $type,
                    'ID_IBLOCK' => $iblockId
                ];
                continue;
            }

            $textToCheck = implode("\n", $textParts);

            // Save sources in JSON_DATA for subsequent regeneration
            $jsonDataArray = ['sources' => $sources];
            $jsonDataWithSources = json_encode($jsonDataArray, JSON_UNESCAPED_UNICODE);

            // Create record in ModalUniquenessTable with STATUS_ID = 0
            // Agent will pick it up and start the uniqueness check
            $arFields = [
                "ID_IBLOCK" => $iblockId,
                "ID_ELEMENT" => $elementId,
                "TYPE" => $type,
                "TEXT" => $textToCheck,
                "STATUS_ID" => 0,
                "DATE_CREATED" => $date,
                "USER_CREATED" => $USER->GetID(),
                "ID_TASK" => $taskId,
                "JSON_DATA" => $jsonDataWithSources,
            ];

            $addResult = ModalUniquenessTable::add($arFields);
            if (!$addResult->isSuccess()) {
                $results[] = [
                    'ID' => $elementId,
                    'ELEMENT' => $elementLink ?: htmlspecialchars($elementName, ENT_QUOTES, 'UTF-8'),
                    'RECORD_ID' => null,
                    'ID_TASK' => (int)$taskId,
                    'STATUS_ID' => 3,
                    'UNIQUE_PERCENT' => null,
                    'URLS' => null,
                    'ERROR' => implode('<br>', $addResult->getErrorMessages()),
                    'TYPE' => $type,
                    'ID_IBLOCK' => $iblockId
                ];
                continue;
            }

            $recordId = $addResult->getId();

            // Return initial status - agent will process it
            $record = ModalUniquenessTable::getById($recordId)->fetch();
            if ($record) {
                $jsonData = !empty($record['JSON_DATA']) ? json_decode($record['JSON_DATA'], true) : null;
                $urls = ($jsonData && isset($jsonData['urls'])) ? $jsonData['urls'] : null;
                
                $results[] = [
                    'ID' => $elementId,
                    'ELEMENT' => $elementLink ?: htmlspecialchars($elementName, ENT_QUOTES, 'UTF-8'),
                    'RECORD_ID' => $recordId,
                    'ID_TASK' => (int)$record['ID_TASK'],
                    'STATUS_ID' => (int)$record['STATUS_ID'],
                    'UNIQUE_PERCENT' => $record['UNIQUE_PERCENT'] !== null ? (float)$record['UNIQUE_PERCENT'] : null,
                    'URLS' => $urls,
                    'ERROR' => $record['ERROR'] ?: '',
                    'TYPE' => $record['TYPE'] ?? $type,
                    'ID_IBLOCK' => $record['ID_IBLOCK'] ?? $iblockId
                ];
            } else {
                $results[] = [
                    'ID' => $elementId,
                    'ELEMENT' => $elementLink ?: htmlspecialchars($elementName, ENT_QUOTES, 'UTF-8'),
                    'RECORD_ID' => $recordId,
                    'ID_TASK' => (int)$taskId,
                    'STATUS_ID' => 0,
                    'UNIQUE_PERCENT' => null,
                    'URLS' => null,
                    'ERROR' => '',
                    'TYPE' => $type,
                    'ID_IBLOCK' => $iblockId
                ];
            }
        }

        return [
            'success' => true,
            'results' => $results,
        ];
    }

    /**
     * Gets a list of last 3 uniqueness task groups (grouped by ID_TASK).
     * @return array Array of task groups (with representative ID)
     */
    public function getUniquenessTasksAction()
    {
        // Get all unique ID_TASK values, newest first
        $allRecords = ModalUniquenessTable::getList([
            'select' => ['ID', 'STATUS_ID', 'DATE_CREATED', 'ID_TASK', 'JSON_DATA', 'ID_IBLOCK', 'ID_ELEMENT', 'TYPE'],
            'filter' => ['!ID_TASK' => false],
            'order' => ['ID_TASK' => 'DESC', 'ID' => 'DESC'],
        ])->fetchAll();

        // Group by ID_TASK
        $groups = [];
        foreach ($allRecords as $record) {
            $taskKey = (int)($record['ID_TASK'] ?? 0);
            $recordType = (string)($record['TYPE'] ?? 'E');
            $recordElementId = (int)($record['ID_ELEMENT'] ?? 0);
            if (
                $taskKey > 0
                && !isset($groups[$taskKey])
                && $recordElementId > 0
                && $this->resolveIblockObjectWithReadAccess($recordType, $recordElementId) !== null
            ) {
                // Get sources from JSON_DATA
                $sources = [];
                $sourcesHuman = '';
                if (!empty($record['JSON_DATA'])) {
                    $jsonData = json_decode($record['JSON_DATA'], true);
                    if ($jsonData && isset($jsonData['sources']) && is_array($jsonData['sources'])) {
                        $sources = $jsonData['sources'];
                        // Get human-readable field names
                        $fieldNames = [];
                        if (!empty($record['ID_ELEMENT']) && !empty($record['ID_IBLOCK'])) {
                            $elementId = (int)$record['ID_ELEMENT'];
                            $iblockId = (int)$record['ID_IBLOCK'];
                            $type = $record['TYPE'] ?? 'E';
                            
                            if ($type === 'S') {
                                $fields = \Mitup\Ai\Helper\SourceFieldHelper::getFields([$elementId], []);
                            } else {
                                $fields = \Mitup\Ai\Helper\SourceFieldHelper::getFields([], [$elementId]);
                            }
                            
                            foreach ($sources as $sourceCode) {
                                if (isset($fields[$sourceCode])) {
                                    $fieldNames[] = $fields[$sourceCode];
                                } else {
                                    $fieldNames[] = $sourceCode;
                                }
                            }
                        } else {
                            $fieldNames = $sources;
                        }
                        $sourcesHuman = implode(', ', $fieldNames);
                    }
                }
                
                $groups[$taskKey] = [
                    'ID_TASK' => $taskKey,
                    'STATUS_ID' => $record['STATUS_ID'],
                    'DATE_CREATED' => $record['DATE_CREATED'],
                    'SOURCES' => $sources,
                    'SOURCES_HUMAN' => $sourcesHuman
                ];
            }
        }

        // Ensure tasks are ordered by ID_TASK DESC even if DB order is not strictly preserved
        if (!empty($groups)) {
            krsort($groups, SORT_NUMERIC);
        }
        $allTasks = array_values($groups);
        
        // Get last 3 tasks
        $tasks = array_slice($allTasks, 0, 3);
        
        return $tasks;
    }

    /**
     * Gets uniqueness results by task ID (groups all records with the same ID_TASK).
     * @param int $idTask ID_TASK (numeric: 1, 2, 3, ...)
     * @return array Array of uniqueness records
     */
    public function getUniquenessByTaskAction($idTask)
    {
        // Get all records with the same ID_TASK
        $taskId = (int)$idTask;
        
        $records = ModalUniquenessTable::getList([
            'select' => ['*'],
            'filter' => [
                '=ID_TASK' => $taskId
            ],
            'order' => ['ID' => 'ASC']
        ])->fetchAll();

        $results = [];
        $sourcesHuman = '';
        $firstRecord = null;
        
        foreach ($records as $rec) {
            $recType = (string)($rec['TYPE'] ?? 'E');
            $recElementId = (int)($rec['ID_ELEMENT'] ?? 0);
            if ($recElementId <= 0 || $this->resolveIblockObjectWithReadAccess($recType, $recElementId) === null) {
                continue;
            }

            if (!$firstRecord) {
                $firstRecord = $rec;
            }
            
            $elementLink = MitupHelper::getIblockPathWithLinks(
                $rec['ID_ELEMENT'], 
                $rec['TYPE'], 
                ['ID_ELEMENT' => $rec['ID_ELEMENT']]
            );
            
            $jsonData = !empty($rec['JSON_DATA']) ? json_decode($rec['JSON_DATA'], true) : null;
            $urls = ($jsonData && isset($jsonData['urls'])) ? $jsonData['urls'] : null;

            $results[] = [
                'ID' => $rec['ID_ELEMENT'],
                'ELEMENT' => $elementLink,
                'RECORD_ID' => $rec['ID'],
                'STATUS_ID' => (int)$rec['STATUS_ID'],
                'UNIQUE_PERCENT' => $rec['UNIQUE_PERCENT'] !== null ? (float)$rec['UNIQUE_PERCENT'] : null,
                'URLS' => $urls,
                'URLS_JSON' => $rec['JSON_DATA'],
                'ERROR' => $rec['ERROR'] ?: '',
                'TYPE' => $rec['TYPE'],
                'ID_IBLOCK' => $rec['ID_IBLOCK']
            ];
        }
        
        // Get sources from first record for hint
        if ($firstRecord && !empty($firstRecord['JSON_DATA'])) {
            $jsonData = json_decode($firstRecord['JSON_DATA'], true);
            if ($jsonData && isset($jsonData['sources']) && is_array($jsonData['sources'])) {
                $sources = $jsonData['sources'];
                $fieldNames = [];
                
                if (!empty($firstRecord['ID_ELEMENT']) && !empty($firstRecord['ID_IBLOCK'])) {
                    $elementId = (int)$firstRecord['ID_ELEMENT'];
                    $iblockId = (int)$firstRecord['ID_IBLOCK'];
                    $type = $firstRecord['TYPE'] ?? 'E';
                    
                    if ($type === 'S') {
                        $fields = \Mitup\Ai\Helper\SourceFieldHelper::getFields([$elementId], []);
                    } else {
                        $fields = \Mitup\Ai\Helper\SourceFieldHelper::getFields([], [$elementId]);
                    }
                    
                    foreach ($sources as $sourceCode) {
                        if (isset($fields[$sourceCode])) {
                            $fieldNames[] = $fields[$sourceCode];
                        } else {
                            $fieldNames[] = $sourceCode;
                        }
                    }
                } else {
                    $fieldNames = $sources;
                }
                $sourcesHuman = implode(', ', $fieldNames);
            }
        }

        return [
            'results' => $results,
            'sources_human' => $sourcesHuman
        ];
    }

    /**
     * Restarts uniqueness check for selected records.
     * @param array $data Array of data for re-checking uniqueness (with record IDs)
     * @return array Status and error/success message
     */
    public function regenerationUniquenessAction($data)
    {
        global $USER;

        $config = MitupHelper::getMitupConfig();
        if (!$config || !$config['key']) {
            return ['status' => 'error', 'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_KEY_EMPTY')];
        }

        if (isset($data[0]) && is_array($data)) {
            $items = $data;
        } elseif (is_array($data)) {
            $items = [$data];
        } else {
            return ['status' => 'error', 'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_INPUT_FORMAT')];
        }

        $errors = [];

        foreach ($items as $item) {
            $recordId = (int)($item['id'] ?? 0);
            if (!$recordId) {
                $errorMsg = Loc::getMessage('MITUP_AI_MODAL_ERROR_NOT_FOUND');
                $errors[] = !empty($errorMsg) ? $errorMsg : Loc::getMessage('MITUP_AI_MODAL_ERROR_RECORD_NOT_FOUND');
                continue;
            }

            $record = ModalUniquenessTable::getById($recordId)->fetch();
            if (!$record) {
                $errorMsg = Loc::getMessage('MITUP_AI_MODAL_ERROR_NOT_FOUND');
                $errors[] = !empty($errorMsg) ? $errorMsg : Loc::getMessage('MITUP_AI_MODAL_ERROR_RECORD_NOT_FOUND');
                continue;
            }

            // Только записи текущего пользователя (защита от IDOR по чужим проверкам)
            if (!$this->isOwnedByCurrentUser($record)) {
                $errors[] = Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED');
                continue;
            }

            // Get saved sources from JSON_DATA
            $jsonData = !empty($record['JSON_DATA']) ? json_decode($record['JSON_DATA'], true) : null;
            $sources = [];
            if ($jsonData && isset($jsonData['sources']) && is_array($jsonData['sources'])) {
                $sources = $jsonData['sources'];
            }

            // This may be for old records created before adding source saving
            if (empty($sources)) {
                $errorMsg = Loc::getMessage('MITUP_AI_MODAL_ERROR_NO_SOURCES_FOR_RECORD');
                $errors[] = !empty($errorMsg) ? str_replace('#ID#', $recordId, $errorMsg) : 'No saved sources found for record #' . $recordId . '. Create a new uniqueness check.';
                continue;
            }

            $elementId = (int)$record['ID_ELEMENT'];
            $type = (string)$record['TYPE'];
            $iblockId = (int)$record['ID_IBLOCK'];

            $access = $this->resolveIblockObjectWithReadAccess($type, $elementId);
            if ($access === null || (int)$access['iblockId'] !== $iblockId) {
                $errors[] = Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED');
                continue;
            }

            // Get current field values from element
            $propertyCodes = [];
            if ($type === 'E') {
                $propsCheck = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
                while ($prop = $propsCheck->Fetch()) {
                    $propertyCodes[] = $prop['CODE'];
                }
            }

            // Белый список кодов полей инфоблока: в $arSelect должны попадать только
            // реально существующие поля/свойства, а не произвольные строки из сохранённых данных.
            $allowedSourceCodes = SourceFieldHelper::filterSourceCodes($sources, $type, $iblockId);

            // Build field list for SELECT (for elements)
            $selectFields = ['ID', 'IBLOCK_ID'];
            if ($type === 'E') {
                foreach ($allowedSourceCodes as $srcCode) {
                    if (!in_array($srcCode, ['ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION']) 
                        && !in_array($srcCode, $propertyCodes)) {
                        if (!in_array($srcCode, $selectFields)) {
                            $selectFields[] = $srcCode;
                        }
                    }
                }
            }

            // UF-поля возвращаются ядром только при наличии 'UF_*' в выборке
            $selectFields = SourceFieldHelper::withUserFieldsSelect($selectFields, $sources);

            $textParts = [];
            $hasEmpty = false;
            $emptyFieldName = '';

            foreach ($sources as $srcCode) {
                $value = '';

                if ($type === 'E') {
                    $res = \CIBlockElement::GetList([], [
                        'IBLOCK_ID' => (int)$iblockId,
                        'ID' => $elementId,
                        'SHOW_NEW' => 'Y',
                        'CHECK_PERMISSIONS' => 'Y',
                        'MIN_PERMISSION' => 'R',
                    ], false, false, $selectFields);

                    if ($el = $res->GetNextElement()) {
                        $fields = $el->GetFields();
                        $props = $el->GetProperties();

                        // Check regular fields first
                        if (array_key_exists($srcCode, $fields)) {
                            $value = (string)($fields[$srcCode] ?? '');
                        }
                        // Check properties
                        elseif (isset($props[$srcCode])) {
                            $propValue = $props[$srcCode]['VALUE'] ?? '';
                            if (is_array($propValue)) {
                                $value = (string)(reset($propValue) ?? '');
                            } else {
                                $value = (string)$propValue;
                            }
                        }
                        // Check SEO fields
                        elseif (in_array($srcCode, ['ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION'])) {
                            $ipropValues = new \Bitrix\Iblock\InheritedProperty\ElementValues((int)$iblockId, $elementId);
                            $seo = $ipropValues->getValues();
                            $value = (string)($seo[$srcCode] ?? '');
                        }
                    }
                } else {
                    // Get section
                    $res = \CIBlockSection::GetList([], [
                        'ID' => $elementId,
                        'CHECK_PERMISSIONS' => 'Y',
                        'MIN_PERMISSION' => 'R',
                    ], false, SourceFieldHelper::withUserFieldsSelect(
                        array_merge(['ID', 'IBLOCK_ID'], in_array($srcCode, $allowedSourceCodes, true) ? [$srcCode] : []),
                        [$srcCode]
                    ));

                    if ($sec = $res->GetNext()) {
                        // Check regular fields first
                        if (array_key_exists($srcCode, $sec)) {
                            $value = (string)($sec[$srcCode] ?? '');
                        }
                        // Пользовательские поля раздела (значение из USER_FIELD_MANAGER)
                        elseif (strpos($srcCode, 'UF_') === 0) {
                            $ufValue = SourceFieldHelper::getUserFieldValue('S', (int)$sec['IBLOCK_ID'], (int)$elementId, $srcCode);
                            $value = is_array($ufValue) ? (string)(reset($ufValue) ?: '') : (string)($ufValue ?? '');
                        }
                        // Check SEO fields
                        elseif (in_array($srcCode, ['SECTION_META_TITLE', 'SECTION_META_DESCRIPTION'])) {
                            $ipropValues = new \Bitrix\Iblock\InheritedProperty\SectionValues($sec['IBLOCK_ID'], $elementId);
                            $seo = $ipropValues->getValues();
                            $value = (string)($seo[$srcCode] ?? '');
                        }
                    }
                }

                // Check for emptiness: remove HTML tags and spaces
                $valueStripped = trim(strip_tags($value));
                if ($valueStripped === '' && $value !== '') {
                    $valueStripped = '';
                }

                if ($value === '' || $valueStripped === '') {
                    $hasEmpty = true;
                    $fieldLabel = $srcCode;
                    try {
                        $fields = SourceFieldHelper::getFields(
                            $type === 'S' ? [$elementId] : [],
                            $type === 'E' ? [$elementId] : []
                        );
                        if (isset($fields[$srcCode])) {
                            $fieldLabel = $fields[$srcCode];
                        }
                    } catch (\Exception $e) {
                        // Use code if helper fails
                    }
                    $emptyFieldName = $fieldLabel;
                    break;
                }

                $textParts[] = trim($value);
            }

            // Build new text for check
            $textToCheck = '';
            $errorMsg = '';

            if ($hasEmpty || empty($textParts)) {
                $errorMsg = Loc::getMessage('MITUP_AI_MODAL_ERROR_EMPTY_FIELD');
                if ($emptyFieldName) {
                    $errorMsg .= ' ' . $emptyFieldName;
                }
                $textToCheck = '-';
            } else {
                $textToCheck = implode("\n", $textParts);
            }

            $jsonDataArray = ['sources' => $sources];
            if ($jsonData && isset($jsonData['urls'])) {
                $jsonDataArray['urls'] = $jsonData['urls'];
            }
            $jsonDataWithSources = json_encode($jsonDataArray, JSON_UNESCAPED_UNICODE);

            // Reset status to 0 and update TEXT with fresh values - agent will pick it up and start new check
            $updateFields = [
                "STATUS_ID" => $hasEmpty ? 3 : 0,
                "UNIQUE_PERCENT" => null,
                "TEXT" => $textToCheck,
                "JSON_DATA" => $jsonDataWithSources,
                "ERROR" => $errorMsg,
                "API_UUID" => "",
                "USER_CREATED" => $USER->GetID(),
                "DATE_CREATED" => new \Bitrix\Main\Type\DateTime(),
            ];

            $result = ModalUniquenessTable::update($recordId, $updateFields);
            if (!$result->isSuccess()) {
                $errorMessages = $result->getErrorMessages();
                if (!empty($errorMessages)) {
                    $errors[] = implode('<br>', $errorMessages);
                } else {
                    $errorMsg = Loc::getMessage('MITUP_AI_MODAL_ERROR_UPDATE_RECORD');
                    $errors[] = !empty($errorMsg) ? $errorMsg : 'Error updating record';
                }
                continue;
            }
        }

        if (!empty($errors)) {
            $errors = array_values(array_filter($errors, function($error) {
                $errorStr = trim((string)$error);
                return !empty($errorStr);
            }));
            
            if (!empty($errors)) {
                return ['status' => 'error', 'message' => implode('<br>', $errors)];
            }
            $errorMsg = Loc::getMessage('MITUP_AI_MODAL_ERROR_REGENERATION_FAILED');
            return ['status' => 'error', 'message' => !empty($errorMsg) ? $errorMsg : 'An error occurred during uniqueness regeneration'];
        }

        return [
            'status' => 'success',
            'message' => Loc::getMessage('MITUP_AI_MODAL_SUCCESS_REGENERATION'),
        ];
    }

    /**
     * Deletes uniqueness records by task ID (ID_TASK).
     * @param int $idTask ID_TASK (numeric: 1, 2, 3, ...)
     * @return array Status and error/success message
     */
    public function deleteUniquenessTaskAction($idTask)
    {
        $taskId = (int)$idTask;

        $userId = $this->getCurrentUserId();
        if ($userId <= 0) {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                'code' => 'ACCESS_DENIED',
            ];
        }

        // Get all records with the same ID_TASK, созданные текущим пользователем
        $records = ModalUniquenessTable::getList([
            'select' => ['ID'],
            'filter' => [
                '=ID_TASK' => $taskId,
                '=USER_CREATED' => $userId,
            ]
        ])->fetchAll();

        if (empty($records)) {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                'code' => 'ACCESS_DENIED',
            ];
        }

        $errors = [];
        foreach ($records as $rec) {
            $deleteResult = ModalUniquenessTable::delete($rec['ID']);
            if (!$deleteResult->isSuccess()) {
                $errors = array_merge($errors, $deleteResult->getErrorMessages());
            }
        }

        if (!empty($errors)) {
            return ['status' => 'error', 'message' => implode('<br>', $errors)];
        }

        return ['status' => 'success', 'message' => Loc::getMessage('MITUP_AI_MODAL_SUCCESS_DELETE')];
    }

    /**
     * Deletes uniqueness records by their IDs (RECORD_ID).
     * @param array $ids Array of record IDs
     * @return array Status and error/success message
     */
    public function deleteUniquenessRecordsAction($ids)
    {
        if (!is_array($ids) || empty($ids)) {
            return ['status' => 'error', 'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_NO_ID')];
        }

        $userId = $this->getCurrentUserId();
        if ($userId <= 0) {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                'code' => 'ACCESS_DENIED',
            ];
        }

        $recordIds = [];
        foreach ($ids as $id) {
            $recordId = (int)$id;
            if ($recordId > 0) {
                $recordIds[] = $recordId;
            }
        }

        if (empty($recordIds)) {
            return ['status' => 'error', 'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_NO_ID')];
        }

        // Только записи текущего пользователя (защита от IDOR по чужим записям)
        $allowedRecords = ModalUniquenessTable::getList([
            'select' => ['ID'],
            'filter' => [
                '=ID' => $recordIds,
                '=USER_CREATED' => $userId,
            ],
        ])->fetchAll();

        if (empty($allowedRecords)) {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                'code' => 'ACCESS_DENIED',
            ];
        }

        $errors = [];
        foreach ($allowedRecords as $record) {
            $recordId = (int)$record['ID'];

            $deleteResult = ModalUniquenessTable::delete($recordId);
            if (!$deleteResult->isSuccess()) {
                $errors = array_merge($errors, $deleteResult->getErrorMessages());
            }
        }

        if (!empty($errors)) {
            return ['status' => 'error', 'message' => implode('<br>', $errors)];
        }

        return ['status' => 'success', 'message' => Loc::getMessage('MITUP_AI_MODAL_SUCCESS_DELETE')];
    }

    /**
     * Gets the structure of columns and rows for the uniqueness grid by task.
     * @param array $globalData Global data (results from getUniquenessByTask)
     * @return array Data for grid building
     */
    public function getUniquenessColumnsAction($globalData)
    {
        if (empty($globalData['elements']) || !is_array($globalData['elements'])) {
            return [
                'globalData' => $globalData,
                'error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_NO_DATA'),
                'grids' => []
            ];
        }

        $taskId = $globalData['taskId'] ?? "0";
        $type = $globalData['type'] ?? 'E';
        $iblockId = $globalData['iblockId'] ?? '';

        $columns = [
            ['id' => 'ID', 'name' => 'ID', 'default' => true],
            ['id' => 'ELEMENT', 'name' => Loc::getMessage('MITUP_AI_MODAL_COL_IBLOCK_PATH'), 'default' => true],
            ['id' => 'UNIQUE_PERCENT', 'name' => Loc::getMessage('MITUP_AI_MODAL_COL_UNIQUENESS'), 'default' => true, 'sort' => 'UNIQUE_PERCENT', 'first_order' => 'desc'],
            ['id' => 'ERROR', 'name' => Loc::getMessage('MITUP_AI_MODAL_COL_ERROR'), 'default' => true, 'sort' => 'ERROR', 'first_order' => 'desc'],
            ['id' => 'ACTIONS', 'name' => Loc::getMessage('MITUP_AI_MODAL_COL_ACTIONS'), 'default' => true],
        ];

        $rows = [];
        foreach ($globalData['elements'] as $element) {
            $recordId = $element['RECORD_ID'] ?? $element['ID'] ?? '';
            $elementId = $element['ID'] ?? '';
            $elementLink = $element['ELEMENT'] ?? '';
            $uniquePercent = ($element['UNIQUE_PERCENT'] === null || $element['UNIQUE_PERCENT'] === false) 
                ? '—' 
                : number_format((float)$element['UNIQUE_PERCENT'], 2, '.', '') . '%';
            $statusId = $element['STATUS_ID'] ?? $element['STATUS'] ?? 0;
            $isLoading = ($statusId == 0 || $statusId == 1);
            $error = htmlspecialcharsbx((string)($element['ERROR'] ?? ''));
            
            // Prepare URLs array (for popup) and make percent clickable when available
            if ($isLoading) {
                // Show spinner while uniqueness is in progress
                $percentHtml = '<svg style="width:24px;height:24px;vertical-align:middle;" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><circle cx="4" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle><circle cx="12" cy="12" r="3"><animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/></circle><circle cx="20" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle></svg>';
            } else {
                $percentHtml = $uniquePercent;
                $urlsData = $element['URLS'] ?? $element['URLS_JSON'] ?? null;
                if ($urlsData) {
                    try {
                        $urls = null;
                        if (is_array($urlsData)) {
                            $urls = isset($urlsData['urls']) ? $urlsData['urls'] : $urlsData;
                        } else if (is_string($urlsData)) {
                            $parsed = json_decode($urlsData, true);
                            if (is_array($parsed)) {
                                $urls = isset($parsed['urls']) ? $parsed['urls'] : $parsed;
                            }
                        }
                        if (is_array($urls) && count($urls) > 0 && $uniquePercent !== '—') {
                            $urlsJson = htmlspecialchars(json_encode($urls, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            $percentHtml = '<a href="#" class="mitup-uniq-percent-link" data-urls=' . '\'' . $urlsJson . '\'' . '>' . $uniquePercent . '</a>';
                        }
                    } catch (\Exception $e) {
                        // leave plain percent
                    }
                }
            }

            // Actions buttons
            $actionsHtml = '';
            if ($isLoading) {
                $singleGenerateBtn = '
                <button type="button" class="ui-btn ui-btn-xs ui-btn-success ui-btn-disabled mitup-uniq-generate" data-element-id="' . htmlspecialchars($elementId, ENT_QUOTES, 'UTF-8') . '" title="' . Loc::getMessage('MITUP_AI_MODAL_ACTION_REGENERATE') . '">
                    <svg width="20px" height="15px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><g id="SVGRepo_bgCarrier" stroke-width="0"></g><g id="SVGRepo_tracerCarrier" stroke-linecap="round" stroke-linejoin="round"></g><g id="SVGRepo_iconCarrier"> <path d="M4.5 22V17M4.5 7V2M2 4.5H7M2 19.5H7M13 3L11.2658 7.50886C10.9838 8.24209 10.8428 8.60871 10.6235 8.91709C10.4292 9.1904 10.1904 9.42919 9.91709 9.62353C9.60871 9.84281 9.24209 9.98381 8.50886 10.2658L4 12L8.50886 13.7342C9.24209 14.0162 9.60871 14.1572 9.91709 14.3765C10.1904 14.5708 10.4292 14.8096 10.6235 15.0829C10.8428 15.3913 10.9838 15.7579 11.2658 16.4911L13 21L14.7342 16.4911C15.0162 15.7579 15.1572 15.3913 15.3765 15.0829C15.5708 14.8096 15.8096 14.5708 16.0829 14.3765C16.3913 14.1572 16.7579 14.0162 17.4911 13.7342L22 12L17.4911 10.2658C16.7579 9.98381 16.3913 9.8428 16.0829 9.62353C15.8096 9.42919 15.5708 9.1904 15.3765 8.91709C15.1572 8.60871 15.0162 8.24209 14.7342 7.50886L13 3Z" stroke="#5f5f5f" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path> </g></svg>   
                </button>';
                $singleRecheckBtn = '
                <button type="button" class="ui-btn ui-btn-sm ui-btn-primary ui-btn-disabled ui-btn-icon-business mitup-uniq-regenerate" data-record-id="' . htmlspecialchars($recordId, ENT_QUOTES, 'UTF-8') . '" title="' . Loc::getMessage('MITUP_AI_MODAL_ACTION_RECHECK') . '"></button>';
                $actionsHtml = '<div class="mitup-uniq-actions">' . $singleRecheckBtn . ' ' . $singleGenerateBtn . '</div>';
            } else {
                $singleGenerateBtn = '
                <button type="button" class="ui-btn ui-btn-xs ui-btn-success mitup-uniq-generate" data-element-id="' . htmlspecialchars($elementId, ENT_QUOTES, 'UTF-8') . '" title="' . Loc::getMessage('MITUP_AI_MODAL_ACTION_REGENERATE') . '">
                    <svg width="20px" height="15px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><g id="SVGRepo_bgCarrier" stroke-width="0"></g><g id="SVGRepo_tracerCarrier" stroke-linecap="round" stroke-linejoin="round"></g><g id="SVGRepo_iconCarrier"> <path d="M4.5 22V17M4.5 7V2M2 4.5H7M2 19.5H7M13 3L11.2658 7.50886C10.9838 8.24209 10.8428 8.60871 10.6235 8.91709C10.4292 9.1904 10.1904 9.42919 9.91709 9.62353C9.60871 9.84281 9.24209 9.98381 8.50886 10.2658L4 12L8.50886 13.7342C9.24209 14.0162 9.60871 14.1572 9.91709 14.3765C10.1904 14.5708 10.4292 14.8096 10.6235 15.0829C10.8428 15.3913 10.9838 15.7579 11.2658 16.4911L13 21L14.7342 16.4911C15.0162 15.7579 15.1572 15.3913 15.3765 15.0829C15.5708 14.8096 15.8096 14.5708 16.0829 14.3765C16.3913 14.1572 16.7579 14.0162 17.4911 13.7342L22 12L17.4911 10.2658C16.7579 9.98381 16.3913 9.8428 16.0829 9.62353C15.8096 9.42919 15.5708 9.1904 15.3765 8.91709C15.1572 8.60871 15.0162 8.24209 14.7342 7.50886L13 3Z" stroke="#5f5f5f" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path> </g></svg>   
                </button>';
                $singleRecheckBtn = '
                <button type="button" class="ui-btn ui-btn-sm ui-btn-primary ui-btn-icon-business mitup-uniq-regenerate" data-record-id="' . htmlspecialchars($recordId, ENT_QUOTES, 'UTF-8') . '" title="' . Loc::getMessage('MITUP_AI_MODAL_ACTION_RECHECK') . '"></button>';
                $actionsHtml = '<div class="mitup-uniq-actions">' . $singleRecheckBtn . ' ' . $singleGenerateBtn . '</div>';
            }

            $data = [
                'ID' => $elementId, // Element ID for proper mass regeneration
                'RECORD_ID' => $recordId, // Save RECORD_ID for recheck button and delete
                'ELEMENT' => $elementLink,
                'UNIQUE_PERCENT' => $percentHtml,
                'ERROR' => $error,
                'ACTIONS' => $actionsHtml,
            ];

            $actions = [
                [
                    'text' => Loc::getMessage('MITUP_AI_MODAL_ACTION_DELETE'),
                    'onclick' => "deleteUniquenessRecord([" . $recordId . "]);",
                    'className' => 'main-grid-action-button-disabled',
                ],
            ];

            $rows[] = ['data' => $data, 'actions' => $actions];
        }

        return [
            'globalData' => $globalData,
            'grids' => [[
                'taskId' => $taskId,
                'columns' => $columns,
                'rows' => $rows,
            ]],
        ];
    }

    /**
     * Returns the grid component for a uniqueness task.
     * @param array|string|null $grid Grid data (taskId, columns, rows), JSON string or null
     * @return AjaxComponent Grid component
     */
    public function getUniquenessGridAction($grid = null)
    {
        $request = $this->getRequest();
        
        // Get data from POST (for AJAX requests with sorting)
        // Bitrix Grid can send data directly as action parameter or in POST
        $postData = $request->getPostList()->toArray();
        if (!empty($postData['grid'])) {
            if (is_array($postData['grid'])) {
                $grid = $postData['grid'];
            } elseif (is_string($postData['grid'])) {
                // Try to decode JSON string
                $decoded = json_decode($postData['grid'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $grid = $decoded;
                }
            }
        }
        
        // Handle case when $grid is passed as string (JSON)
        if (is_string($grid) && !empty($grid)) {
            $decoded = json_decode($grid, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $grid = $decoded;
            } else {
                $grid = null;
            }
        }
        
        // Get grid_id from request to determine taskId
        $gridId = $request->getQuery('grid_id') ?: $request->getPost('grid_id');
        $taskId = 0;
        
        // Determine taskId from grid_id or from passed data
        if ($gridId && preg_match('/^UNIQUENESS_GRID_(\d+)$/', $gridId, $matches)) {
            $taskId = (int)$matches[1];
        } elseif (!empty($grid) && is_array($grid) && !empty($grid[0]) && is_array($grid[0]) && !empty($grid[0]['taskId'])) {
            $taskId = (int)$grid[0]['taskId'];
        }
        
        // Check if we need to get current data from DB
        // This should be done if:
        // 1. grid is empty or invalid
        // 2. grid is passed, but this is not sorting (no 'by' parameter in request)
        // 3. This is an AJAX request for pagination or update (grid_action can be showpage, reload, etc.)
        $queryParams = $request->getQueryList()->toArray();
        $gridAction = $queryParams['grid_action'] ?? '';
        $hasSortParam = isset($queryParams['by']);
        
        $shouldFetchFromDb = false;
        if (empty($grid) || !is_array($grid) || empty($grid[0]) || empty($grid[0]['rows'])) {
            // Grid is empty or invalid - must get from DB
            $shouldFetchFromDb = true;
        } elseif (!empty($gridAction) && !$hasSortParam) {
            // This is an AJAX request (pagination, update), but not sorting - get current data
            $shouldFetchFromDb = true;
        }
        
        // Get current data from DB if needed
        if ($shouldFetchFromDb && $taskId > 0) {
            // taskId is now ID_TASK directly (1, 2, 3, ...)
            $idTask = $taskId;
            $response = $this->getUniquenessByTaskAction($idTask);
            // getUniquenessByTaskAction now returns ['results' => ..., 'sources_human' => ...]
            $records = is_array($response) && isset($response['results']) ? $response['results'] : (is_array($response) ? $response : []);
            if (!empty($records) && is_array($records)) {
                // Build globalData for getting columns
                $type = $records[0]['TYPE'] ?? 'E';
                $iblockId = $this->normalizeIblockId($records[0]['ID_IBLOCK'] ?? '') ?? 0;
                $globalData = [
                    'elements' => $records,
                    'taskId' => $idTask,
                    'type' => $type,
                    'iblockId' => $iblockId
                ];
                $columnsResponse = $this->getUniquenessColumnsAction($globalData);
                if (!empty($columnsResponse['grids'][0])) {
                    $grid = [$columnsResponse['grids'][0]];
                }
            }
        }
        
        // If grid is still not obtained, try to get taskId from it
        if ($taskId <= 0 && !empty($grid) && is_array($grid) && !empty($grid[0]) && is_array($grid[0]) && !empty($grid[0]['taskId'])) {
            $taskId = (int)$grid[0]['taskId'];
        }

        $sortBy = $queryParams['by'] ?? null;
        $sortOrder = strtolower($queryParams['order'] ?? 'asc');
        
        // If still empty, return empty grid
        if (empty($grid) || !is_array($grid) || empty($grid[0]) || !is_array($grid[0])) {
            $emptyNav = new PageNavigation('UNIQUENESS_GRID_' . $taskId);
            $emptyNav->allowAllRecords(false);
            $emptyNav->setPageSize(20);
            $emptyNav->setRecordCount(0);
            $emptyNav->setCurrentPage(1);
            
            return new AjaxComponent(
                'bitrix:main.ui.grid',
                '',
                [
                'GRID_ID' => 'UNIQUENESS_GRID_' . $taskId,
                'COLUMNS' => [],
                'ROWS' => [],
                'TOTAL_ROWS_COUNT' => 0,
                'PAGE_SIZES' => [
                    ['NAME' => 20, 'VALUE' => 20],
                    ['NAME' => 50, 'VALUE' => 50],
                    ['NAME' => 100, 'VALUE' => 100],
                    ['NAME' => 200, 'VALUE' => 200],
                    ['NAME' => 500, 'VALUE' => 500],
                    ['NAME' => 1000, 'VALUE' => 1000],
                    ['NAME' => 2000, 'VALUE' => 2000],
                    ['NAME' => 5000, 'VALUE' => 5000],
                    ['NAME' => 10000, 'VALUE' => 10000],
                ],
                'DEFAULT_PAGE_SIZE' => 20,
                'SHOW_PAGESIZE' => true,
                    'SHOW_ROW_CHECKBOXES' => true,
                    'SHOW_GRID_SETTINGS_MENU' => true,
                    'SHOW_NAVIGATION_PANEL' => true,
                    'SHOW_PAGINATION' => false,
                    'SHOW_SELECTED_COUNTER' => true,
                    'ALLOW_COLUMNS_SORT' => true,
                    'NAV_OBJECT' => $emptyNav,
                    'AJAX_MODE' => 'Y',
                    'AJAX_ID' => \CAjax::getComponentID('bitrix:main.ui.grid', '.default', ''),
                    'AJAX_OPTION_JUMP' => 'N',
                    'AJAX_OPTION_STYLE' => 'Y',
                    'AJAX_OPTION_HISTORY' => 'N',
                ],
                [
                    'BACKEND_URL' => $this->getRequest()->getRequestUri(),
                ]
            );
        }

        if (!is_array($grid[0])) {
            $grid[0] = [];
        }
        
        $columns = $grid[0]['columns'] ?? [];
        $rows = &$grid[0]['rows'];
        
        // Ensure rows is an array
        if (!is_array($rows)) {
            $rows = [];
        }

        if (in_array($sortBy, ['ERROR', 'UNIQUE_PERCENT']) && in_array($sortOrder, ['asc', 'desc'])) {
            usort($rows, function($a, $b) use ($sortBy, $sortOrder) {
                $aValue = trim(strip_tags($a['data'][$sortBy] ?? ''));
                $bValue = trim(strip_tags($b['data'][$sortBy] ?? ''));

                if ($sortBy === 'ERROR') {
                    $aEmpty = $aValue === '' || $aValue === '—';
                    $bEmpty = $bValue === '' || $bValue === '—';
                    if ($aEmpty && !$bEmpty) return $sortOrder === 'asc' ? -1 : 1;
                    if (!$aEmpty && $bEmpty) return $sortOrder === 'asc' ? 1 : -1;
                    if ($aEmpty && $bEmpty) return 0;
                    $result = strcmp($aValue, $bValue);
                    return $sortOrder === 'asc' ? $result : -$result;
                } elseif ($sortBy === 'UNIQUE_PERCENT') {
                    $aNum = (float)str_replace(['%', '—'], '', $aValue);
                    $bNum = (float)str_replace(['%', '—'], '', $bValue);
                    if ($aNum == $bNum) return 0;
                    return $sortOrder === 'asc' ? ($aNum < $bNum ? -1 : 1) : ($aNum > $bNum ? -1 : 1);
                }

                return 0;
            });
        }

        $totalRowsCount = count($rows);
        $gridId = 'UNIQUENESS_GRID_' . $taskId;
        $gridOptions = new Options($gridId);
        
        $requestPage = null;
        if (isset($_REQUEST[$gridId])) {
            $pageValue = $_REQUEST[$gridId];
            if (preg_match('/^page-(\d+)$/i', $pageValue, $matches)) {
                $requestPage = max(1, (int)$matches[1]);
            }
        }
        
        $navParams = $gridOptions->GetNavParams();
        
        $perPage = (isset($navParams['nPageSize']) && $navParams['nPageSize'] > 0 
            ? (int)$navParams['nPageSize'] 
            : 20);
        $page = $requestPage ?: (isset($navParams['iNumPage']) && $navParams['iNumPage'] > 0 
            ? (int)$navParams['iNumPage'] 
            : 1);
        
        $allowedPageSizes = [20, 50, 100, 200, 500, 1000, 2000, 5000, 10000];
        if (!in_array($perPage, $allowedPageSizes)) {
            $perPage = 20;
        }
        
        $offset = ($page - 1) * $perPage;
        $rows = array_slice($rows, $offset, $perPage);
        
        $nav = new PageNavigation($gridId);
        $nav->allowAllRecords(false);
        $nav->setPageSize($perPage);
        $nav->setRecordCount($totalRowsCount);
        $nav->setCurrentPage($page);

        // Скрываем пагинацию, если всего одна страница
        $showPagination = $totalRowsCount > $perPage;

        $type = 'E';
        $iblockId = '';
        if (!empty($rows[0]['data']['ID'])) {
            $recordId = (int)$rows[0]['data']['RECORD_ID'] ?? (int)$rows[0]['data']['ID'];
            $record = ModalUniquenessTable::getById($recordId)->fetch();
            if ($record) {
                $type = $record['TYPE'] ?? 'E';
                if (!in_array($type, ['E', 'S'], true)) {
                    $type = 'E';
                }
                $iblockId = $this->normalizeIblockId($record['ID_IBLOCK'] ?? '') ?? 0;
            }
        }

        $gridInstanceId = json_encode('UNIQUENESS_GRID_' . $taskId);
        $typeJs = json_encode($type);
        $iblockIdJs = json_encode((string)$iblockId);

        return new AjaxComponent(
            'bitrix:main.ui.grid',
            '',
            [
                'GRID_ID' => 'UNIQUENESS_GRID_' . $taskId,
                'COLUMNS' => $columns,
                'ROWS' => $rows,
                'TOTAL_ROWS_COUNT' => $totalRowsCount,
                'PAGE_SIZES' => [
                    ['NAME' => 20, 'VALUE' => 20],
                    ['NAME' => 50, 'VALUE' => 50],
                    ['NAME' => 100, 'VALUE' => 100],
                    ['NAME' => 200, 'VALUE' => 200],
                    ['NAME' => 500, 'VALUE' => 500],
                    ['NAME' => 1000, 'VALUE' => 1000],
                    ['NAME' => 2000, 'VALUE' => 2000],
                    ['NAME' => 5000, 'VALUE' => 5000],
                    ['NAME' => 10000, 'VALUE' => 10000],
                ],
                'DEFAULT_PAGE_SIZE' => $perPage,
                'SHOW_PAGESIZE' => true,
                'SHOW_ROW_CHECKBOXES' => true,
                'ALLOW_COLUMNS_SORT' => true,
                'SHOW_GRID_SETTINGS_MENU' => true,
                'SHOW_NAVIGATION_PANEL' => true,
                'SHOW_PAGINATION' => $showPagination,
                'SHOW_SELECTED_COUNTER' => true,
                'NAV_OBJECT' => $nav,
                'AJAX_MODE' => 'Y',
                'AJAX_ID' => \CAjax::getComponentID('bitrix:main.ui.grid', '.default', ''),
                'AJAX_OPTION_JUMP' => 'N',
                'AJAX_OPTION_STYLE' => 'Y',
                'AJAX_OPTION_HISTORY' => 'N',
                'ACTION_PANEL' => [
                    'GROUPS' => [
                        'TYPE' => [
                            'ITEMS' => [
                                [
                                    'TYPE' => 'BUTTON',
                                    'ID' => 'uniqueness_grid_mass_recheck',
                                    'NAME' => 'uniqueness_grid_mass_recheck',
                                    'TEXT' => Loc::getMessage('MITUP_AI_MODAL_ACTION_RECHECK'),
                                    'CLASS' => 'ui-btn ui-btn-light-border',
                                    'ONCHANGE' => [
                                        [
                                            'ACTION' => 'CALLBACK',
                                            'DATA' => [
                                                ['JS' => 'Mitup.Unique.Events.handleMassRecheck(BX.Main.gridManager.getInstanceById("UNIQUENESS_GRID_' . $taskId . '"), ' . json_encode($taskId) . ')']
                                            ]
                                        ]
                                    ]
                                ],
                                [
                                    'TYPE' => 'BUTTON',
                                    'ID' => 'uniqueness_grid_regenerate',
                                    'NAME' => 'uniqueness_grid_regenerate',
                                    'TEXT' => Loc::getMessage('MITUP_AI_MODAL_ACTION_REGENERATE'),
                                    'CLASS' => 'ui-btn ui-btn-light-border',
                                    'ONCHANGE' => [
                                        [
                                            'ACTION' => 'CALLBACK',
                                            'DATA' => [
                                                ['JS' => 'Mitup.Unique.Events.handleMassRegeneration(BX.Main.gridManager.getInstanceById(' . $gridInstanceId . '), ' . $typeJs . ', ' . $iblockIdJs . ')']
                                            ]
                                        ]
                                    ]
                                ],
                                [
                                    'TYPE' => 'BUTTON',
                                    'ID' => 'uniqueness_grid_delete',
                                    'NAME' => 'uniqueness_grid_delete',
                                    'TEXT' => Loc::getMessage('MITUP_AI_MODAL_ACTION_DELETE'),
                                    'CLASS' => 'ui-btn ui-btn-light-border',
                                    'ONCHANGE' => [
                                        [
                                            'ACTION' => 'CALLBACK',
                                            'DATA' => [
                                                ['JS' => 'Mitup.Unique.Events.handleMassDelete(BX.Main.gridManager.getInstanceById("UNIQUENESS_GRID_' . $taskId . '"), ' . json_encode($taskId) . ')']
                                            ]
                                        ]
                                    ]
                                ],
                            ]
                        ]
                    ]
                ],
            ],
            [
                'BACKEND_URL' => $this->getRequest()->getRequestUri(),
            ]
        );
    }

    /**
     * Gets a list of new tasks (last 5).
     * @return array Array of tasks
     */
    public function getNewTasksAction(){

        $tasks = ModalTasksTable::getList([
            'select' => ['ID', 'MODEL', 'SOURCE', 'HTML', 'PROMPT', 'AUTO_SET', 'AUTO_SET_FIELD', 'GENERATE_EMPTY_ONLY', 'STATUS_ID', 'THINKING', 'WEB_SEARCH'],
            'order' => ['DATE_CREATED' => 'DESC'],
            'limit' => 3
        ])->fetchAll();

        $taskIds = array_column($tasks, 'ID');

        $rawElements = ModalTasksElementTable::getList([
            'filter' => ['ID_TASK' => $taskIds],
            'select' => ['ID_TASK', 'ID_IBLOCK', 'ID_ELEMENT', 'TYPE', 'RESULT_TYPE']
        ])->fetchAll();
        
        $elementMap = [];
        foreach ($rawElements as $element) {
            $elementMap[$element['ID_TASK']] = $element;
        }

        foreach ($tasks as &$task) {
            $taskId = $task['ID'];
            $sourceFields = (string)($task['SOURCE'] ?? '');
        
            $isSection = ($elementMap[$taskId]['TYPE'] ?? '') === 'S';

            if ($isSection){
                $fields = SourceFieldHelper::getFields([$elementMap[$taskId]['ID_ELEMENT']], []);
                // Полный список полей (включая картинку/файлы) для корректного AUTO_SET_HUMAN
                $fieldsAll = SourceFieldHelper::getAllFields([$elementMap[$taskId]['ID_ELEMENT']], []);
            } else {
                $fields = SourceFieldHelper::getFields([], [$elementMap[$taskId]['ID_ELEMENT']]);
                // Полный список полей (включая картинку/файлы) для корректного AUTO_SET_HUMAN
                $fieldsAll = SourceFieldHelper::getAllFields([], [$elementMap[$taskId]['ID_ELEMENT']]);
            }
        
            // Process multiple sources
            $sources = array_map('trim', explode(',', $sourceFields));
            $sourceLabels = [];
            foreach ($sources as $sourceField) {
                $sourceLabels[] = (!empty($fields[$sourceField]) ? $fields[$sourceField] : $sourceField);
            }
            $task['SOURCE_HUMAN'] = implode(', ', $sourceLabels);
        
            if ((int)$task['AUTO_SET'] === 1) {
                $autoSetField = (string)$task['AUTO_SET_FIELD'];
                if ($autoSetField !== '') {
                    // Сначала ищем в полном списке (есть и картинки), затем в обычных полях, затем показываем код
                    $task['AUTO_SET_HUMAN'] = $fieldsAll[$autoSetField] ?? $fields[$autoSetField] ?? $autoSetField;
                } else {
                    $task['AUTO_SET_HUMAN'] = '';
                }
            }
            
            // Get RESULT_TYPE from first element of the task
            $task['RESULT_TYPE'] = $elementMap[$taskId]['RESULT_TYPE'] ?? 'text';
            self::setTaskResultFormat($task);
        }
        unset($task);

        return $this->filterModalTasksByElementReadAccess($tasks, $elementMap);
    }

    /**
     * Retrieves elements by task ID.
     * @param int $id Task ID
     * @return array Array of task elements
     */
    public function getInfoByTaskAction($id){
        $mitupElements = ModalTasksElementTable::getList([
            'select' => ['*'],
            'filter' => ['ID_TASK' => $id],
        ])->fetchAll();

        return $this->filterTaskElementsByReadAccess($mitupElements);
    }

    /**
     * Sets the selected model for generation.
     * @param mixed $model Model ID or code
     * @return void
     */
    public function setModelAction($model){
        Option::set('mitup.ai', "MODEL_MODAL", $model);
    }

    /**
     * Deletes a task and its related elements.
     * @param int $id Task ID
     * @return array Status and error/success message
     */
    public function deleteTaskAction($id)
    {
        $taskId = (int)$id;
        $task = ModalTasksTable::getById($taskId)->fetch();

        if (!$task || !$this->isOwnedByCurrentUser($task)) {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                'code' => 'ACCESS_DENIED',
            ];
        }

        $taskDeleteResult = ModalTasksTable::deleteWithElements($taskId);

        if (!$taskDeleteResult->isSuccess()) {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_DELETE'),
                'errors' => $taskDeleteResult->getErrorMessages(),
            ];
        }

        return ['status' => 'success', 'message' => Loc::getMessage('MITUP_AI_MODAL_SUCCESS_DELETE')];
    }

    /**
     * Sets a value for an element or section, including SEO fields.
     * @param int $id ModalTasksElementTable record ID
     * @param string $iblockId IBlock ID
     * @param string $type Element type (E/S)
     * @param int $elementId Element ID
     * @param string $installValue Field or property code
     * @param string $result Value to set
     * @param string $resultFormat Format of result: 'text' or 'html'
     * @param bool $fillAltTitle Fill ALT and TITLE for images
     * @return array Status and error/success message
     */
    public function setValueAction(int $id, string $iblockId, string $type, int $elementId, string $installValue, string $result, $resultFormat = 'text', $fillAltTitle = false)
    {
        $access = $this->resolveIblockObjectWithWriteAccess($type, $elementId);
        if ($access === null) {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                'code' => 'ACCESS_DENIED',
            ];
        }
        $iblockId = (string)$access['iblockId'];

        $propertyCodes = [];
        $properties = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
        while ($prop = $properties->Fetch()) {
            $propertyCodes[] = $prop['CODE'];
        }

        $isProperty = in_array($installValue, $propertyCodes);
        $isFileField = in_array($installValue, ['PREVIEW_PICTURE', 'DETAIL_PICTURE']) || ($type === 'S' && in_array($installValue, ['PICTURE', 'PREVIEW_PICTURE', 'DETAIL_PICTURE']));
            $isUfField = strpos($installValue, 'UF_') === 0;

        // Защита от массового присваивания: installValue приходит из запроса и раньше
        // попадал ключом в $updateData / IPROPERTY_TEMPLATES, что позволяло записать
        // служебные поля (ACTIVE, SORT, CODE, XML_ID, IBLOCK_ID, CREATED_BY и т.п.).
        // Разрешаем только контентные поля, реальные свойства инфоблока,
        // существующие UF-поля и поля-картинки.
        $isContentField = in_array($installValue, self::WRITABLE_CONTENT_FIELDS, true);
        if (
            !$isProperty
            && !$isFileField
            && !$isContentField
            && (!$isUfField || !SourceFieldHelper::isAllowedSourceCode($installValue, $type, (int)$iblockId))
        ) {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                'code' => 'ACCESS_DENIED',
            ];
        }
            
        if ($isFileField || $isProperty || $isUfField) {

            $propInfo = null;
            if ($isProperty) {
                $propInfo = \CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $installValue])->Fetch();
            }

            $isFileProperty = $isProperty && isset($propInfo['PROPERTY_TYPE']) && $propInfo['PROPERTY_TYPE'] === 'F';

            // Check if UF field is a file field
            $isUfFileField = false;

            if ($isUfField) {
                global $USER_FIELD_MANAGER;
                if (is_object($USER_FIELD_MANAGER)) {
                    $entity = $type === 'E' ? 'IBLOCK_' . $iblockId . '_ELEMENT' : 'IBLOCK_' . $iblockId . '_SECTION';
                    $ufs = $USER_FIELD_MANAGER->GetUserFields($entity, $elementId);
                    $uf = $ufs[$installValue] ?? null;
                    if ($uf && (($uf['USER_TYPE_ID'] ?? '') === 'file')) {
                        $isUfFileField = true;
                    }
                }
            }

            if ($isFileField || $isFileProperty || $isUfFileField) {
                $paths = array_values(array_filter(array_map('trim', explode(',', (string)$result))));

                $elementName = '';
                if (($fillAltTitle === true || $fillAltTitle === 'true' || $fillAltTitle === '1') && $elementId > 0) {
                    if ($type === 'E') {
                        $element = \CIBlockElement::GetByID($elementId)->GetNextElement();
                        $fields = $element->GetFields();
                        $elementName = (string)$fields['NAME'];
                    } else {
                        $section = \CIBlockSection::GetByID($elementId)->GetNext();
                        $elementName = $section['NAME'];
                    }
                }

                $files = [];
                foreach ($paths as $rel) {
                    $abs = MitupHelper::resolveModuleUploadPath($rel);
                    if ($abs === null) { continue; }
                    $fileArr = \CFile::MakeFileArray($abs);
                    if (is_array($fileArr)) {
                        $fileArr['MODULE_ID'] = 'mitup.ai';
                        $files[] = $fileArr;
                    }
                }

                if (empty($files)) {
                    return [
                        'status' => 'error',
                        'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_SET')
                    ];
                }

                if ($type === 'E' && $elementId > 0) {
                    $el = new \CIBlockElement;
                    if ($isFileField) {
                        $updateData = [];
                        if ($installValue === 'PREVIEW_PICTURE') {
                            $updateData['PREVIEW_PICTURE'] = $files[0];
                            $updateData['PREVIEW_PICTURE']['description'] = $elementName;
                        } elseif ($installValue === 'DETAIL_PICTURE') {
                            $updateData['DETAIL_PICTURE'] = $files[0];
                            $updateData['DETAIL_PICTURE']['description'] = $elementName;
                        }

                        $success = $el->Update($elementId, $updateData);
                        if (!$success) {
                            $error = $el->LAST_ERROR;
                            return [
                                'status' => 'error',
                                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_SET'),
                            ];
                        }

                        if ($elementName !== '') {
                            $res = \CIBlockElement::GetList([], ['ID' => $elementId, 'IBLOCK_ID' => $iblockId], false, false, ['ID', $installValue]);
                            if ($elData = $res->Fetch()) {
                                $fileId = (int)($elData[$installValue] ?? 0);
                                if ($fileId > 0) {
                                    \CFile::UpdateDesc($fileId, $elementName);
                                }
                            }
                        }
                    } elseif ($isFileProperty) {
                        $isMultiple = ($propInfo['MULTIPLE'] === 'Y');
                        $value = $isMultiple ? $files : $files[0];
                        $el->SetPropertyValuesEx($elementId, $iblockId, [
                            $installValue => $value,
                        ]);

                        if ($elementName !== '') {
                            $props = \CIBlockElement::GetProperty($iblockId, $elementId, [], ['CODE' => $installValue]);
                            while ($prop = $props->Fetch()) {
                                $fileId = (int)($prop['VALUE'] ?? 0);
                                if ($fileId > 0) {
                                    \CFile::UpdateDesc($fileId, $elementName);
                                }
                            }
                        }
                    } elseif (strpos($installValue, 'UF_') === 0) {
                        global $USER_FIELD_MANAGER;
                        if (is_object($USER_FIELD_MANAGER)) {
                            $entity = 'IBLOCK_' . $iblockId . '_ELEMENT';
                            $ufs = $USER_FIELD_MANAGER->GetUserFields($entity, $elementId);
                            $uf = $ufs[$installValue] ?? null;
                            if ($uf && (($uf['USER_TYPE_ID'] ?? '') === 'file')) {
                                $isMultipleUf = (($uf['MULTIPLE'] ?? 'N') === 'Y');
                                $value = $isMultipleUf ? $files : $files[0];
                                $USER_FIELD_MANAGER->Update($entity, $elementId, [ $installValue => $value ]);

                                if ($elementName !== '') {
                                    $ufData = $USER_FIELD_MANAGER->GetUserFieldValue($entity, $elementId, $installValue);
                                    if ($isMultipleUf && is_array($ufData)) {
                                        foreach ($ufData as $fileId) {
                                            $fileId = (int)$fileId;
                                            if ($fileId > 0) {
                                                \CFile::UpdateDesc($fileId, $elementName);
                                            }
                                        }
                                    } elseif (!empty($ufData)) {
                                        $fileId = (int)$ufData;
                                        if ($fileId > 0) {
                                            \CFile::UpdateDesc($fileId, $elementName);
                                        }
                                    }
                                }
                            }
                        }
                    }
                } elseif ($type === 'S' && $elementId > 0) {
                    if (in_array($installValue, ['PICTURE', 'PREVIEW_PICTURE', 'DETAIL_PICTURE'])) {
                        $bs = new \CIBlockSection;
                        $updateData = [];
                        if ($installValue === 'PICTURE') {
                            $updateData['PICTURE'] = $files[0];
                        } elseif ($installValue === 'PREVIEW_PICTURE') {
                            $updateData['PREVIEW_PICTURE'] = $files[0];
                        } elseif ($installValue === 'DETAIL_PICTURE') {
                            $updateData['DETAIL_PICTURE'] = $files[0];
                        }
                        $success = $bs->Update($elementId, $updateData);
                        if (!$success) {
                            global $APPLICATION;
                            $error = $APPLICATION->GetException();
                            return [
                                'status' => 'error',
                                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_SET'),
                            ];
                        }

                        // Обновляем description файла после установки
                        if ($elementName !== '') {
                            $res = \CIBlockSection::GetList([], ['ID' => $elementId], false, ['ID', $installValue]);
                            if ($secData = $res->Fetch()) {
                                $fileId = (int)($secData[$installValue] ?? 0);
                                if ($fileId > 0) {
                                    \CFile::UpdateDesc($fileId, $elementName);
                                }
                            }
                        }
                    } elseif (strpos($installValue, 'UF_') === 0) {
                        global $USER_FIELD_MANAGER;
                        if (is_object($USER_FIELD_MANAGER)) {
                            $entity = 'IBLOCK_' . $iblockId . '_SECTION';
                            $ufs = $USER_FIELD_MANAGER->GetUserFields($entity, $elementId);
                            $uf = $ufs[$installValue] ?? null;
                            if ($uf && (($uf['USER_TYPE_ID'] ?? '') === 'file')) {
                                $isMultipleUf = (($uf['MULTIPLE'] ?? 'N') === 'Y');
                                $value = $isMultipleUf ? $files : $files[0];
                                $USER_FIELD_MANAGER->Update($entity, $elementId, [ $installValue => $value ]);

                                if ($elementName !== '') {
                                    $ufData = $USER_FIELD_MANAGER->GetUserFieldValue($entity, $elementId, $installValue);
                                    if ($isMultipleUf && is_array($ufData)) {
                                        foreach ($ufData as $fileId) {
                                            $fileId = (int)$fileId;
                                            if ($fileId > 0) {
                                                \CFile::UpdateDesc($fileId, $elementName);
                                            }
                                        }
                                    } elseif (!empty($ufData)) {
                                        $fileId = (int)$ufData;
                                        if ($fileId > 0) {
                                            \CFile::UpdateDesc($fileId, $elementName);
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                ModalTasksElementTable::update($id, array("STATUS_SET" => 1));
                return [
                    'status' => 'success',
                    'message' => Loc::getMessage('MITUP_AI_MODAL_SUCCESS_SET'),
                ];
            }
        }
        
        $isHtmlField = in_array($installValue, [
            'PREVIEW_TEXT', 'DETAIL_TEXT', 'DESCRIPTION'
        ]);

        if (
            ($type === 'E' && $elementId > 0 && in_array($installValue, ['ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION'])) ||
            ($type === 'S' && $elementId > 0 && in_array($installValue, ['SECTION_META_TITLE', 'SECTION_META_DESCRIPTION']))
        ) {
            if ($type === 'E') {
                $el = new \CIBlockElement;
                $updateData = [];
                
                if ($installValue === 'ELEMENT_META_TITLE') {
                    $updateData['IPROPERTY_TEMPLATES']['ELEMENT_META_TITLE'] = $result;
                }
                if ($installValue === 'ELEMENT_META_DESCRIPTION') {
                    $updateData['IPROPERTY_TEMPLATES']['ELEMENT_META_DESCRIPTION'] = $result;
                }
                
                $success = $el->Update($elementId, $updateData);
                if (!$success) {
                    $error = $el->LAST_ERROR;
                    return [
                        'status' => 'error',
                        'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_SET'),
                    ];
                }
            } elseif ($type === 'S') {
                $bs = new \CIBlockSection;
                $updateData = [];
                
                if ($installValue === 'SECTION_META_TITLE') {
                    $updateData['IPROPERTY_TEMPLATES']['SECTION_META_TITLE'] = $result;
                }
                if ($installValue === 'SECTION_META_DESCRIPTION') {
                    $updateData['IPROPERTY_TEMPLATES']['SECTION_META_DESCRIPTION'] = $result;
                }
                
                $success = $bs->Update($elementId, $updateData);
                if (!$success) {
                    global $APPLICATION;
                    $error = $APPLICATION->GetException();
                    return [
                        'status' => 'error',
                        'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_SET'),
                    ];
                }
            }
            ModalTasksElementTable::update($id, array("STATUS_SET" => 1));
            return [
                'status' => 'success',
                'message' => Loc::getMessage('MITUP_AI_MODAL_SUCCESS_SET'),
            ];
        }

        if ($type === 'E' && $elementId > 0) {
            $el = new \CIBlockElement;

            if ($isProperty) {
                $el->SetPropertyValuesEx($elementId, $iblockId, [
                    $installValue => $result,
                ]);
            } else {
                $updateData = [];
                
                $isHtmlValue = ($resultFormat === 'html' || $resultFormat === 'true' || $resultFormat === true || $resultFormat === '1');
                $result = mb_convert_encoding($result, 'UTF-8', 'UTF-8');
                if ($isHtmlField && $isHtmlValue) {
                    $Parsedown = ResultProcessor::createSafeParsedown();
                    $htmlValue = $Parsedown->text(html_entity_decode($result, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $htmlValue = UnicodeEmojiParser::encodeText($htmlValue);
                    if ($installValue === 'PREVIEW_TEXT') {
                        $updateData['PREVIEW_TEXT'] = $htmlValue;
                        $updateData['PREVIEW_TEXT_TYPE'] = 'html';
                    } elseif ($installValue === 'DETAIL_TEXT') {
                        $updateData['DETAIL_TEXT'] = $htmlValue;
                        $updateData['DETAIL_TEXT_TYPE'] = 'html';
                    } else {
                        $updateData[$installValue] = $htmlValue;
                    }
                } else {
                    if ($isHtmlField) {
                        $Parsedown = ResultProcessor::createSafeParsedown();
                        $htmlValue = $Parsedown->text(html_entity_decode($result, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        $result = $Parsedown->htmlToText($htmlValue);
                    }
                    // Эмодзи кодируем в HTML-сущности перед сохранением в инфоблок
                    $result = UnicodeEmojiParser::encodeText($result);
                    if ($installValue === 'PREVIEW_TEXT') {
                        $updateData['PREVIEW_TEXT'] = $result;
                        $updateData['PREVIEW_TEXT_TYPE'] = 'text';
                    } elseif ($installValue === 'DETAIL_TEXT') {
                        $updateData['DETAIL_TEXT'] = $result;
                        $updateData['DETAIL_TEXT_TYPE'] = 'text';
                    } else {
                        $updateData[$installValue] = $result;
                    }
                }
                
                $success = $el->Update($elementId, $updateData);
                if (!$success) {
                    $error = $el->LAST_ERROR;
                    return [
                        'status' => 'error',
                        'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_SET'),
                    ];
                }
            }
        } elseif ($type === 'S' && $elementId > 0) {
            $bs = new \CIBlockSection;
            
            if ($isProperty) {
                // For section properties use IPROPERTY_TEMPLATES
                $updateData = [
                    'IPROPERTY_TEMPLATES' => [
                        $installValue => $result
                    ]
                ];
                
                $success = $bs->Update($elementId, $updateData);
                if (!$success) {
                    global $APPLICATION;
                    $error = $APPLICATION->GetException();
                    return [
                        'status' => 'error',
                        'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_SET'),
                    ];
                }
            } else {
                $updateData = [];
                $isHtmlValue = ($resultFormat === 'html' || $resultFormat === 'true' || $resultFormat === true || $resultFormat === '1');
                $result = mb_convert_encoding($result, 'UTF-8', 'UTF-8');
                if ($isHtmlField && $isHtmlValue) {
                    $Parsedown = ResultProcessor::createSafeParsedown();
                    $htmlValue = $Parsedown->text(html_entity_decode($result, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    // Эмодзи кодируем в HTML-сущности перед сохранением в инфоблок
                    $htmlValue = UnicodeEmojiParser::encodeText($htmlValue);
                    if ($installValue === 'DESCRIPTION') {
                        $updateData['DESCRIPTION'] = $htmlValue;
                        $updateData['DESCRIPTION_TYPE'] = 'html';
                    } else {
                        $updateData[$installValue] = $htmlValue;
                    }
                } else {
                    if ($isHtmlField) {
                        $Parsedown = ResultProcessor::createSafeParsedown();
                        $htmlValue = $Parsedown->text(html_entity_decode($result, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        $result = $Parsedown->htmlToText($htmlValue);
                    }
                    // Эмодзи кодируем в HTML-сущности перед сохранением в инфоблок
                    $result = UnicodeEmojiParser::encodeText($result);
                    if ($installValue === 'DESCRIPTION') {
                        $updateData['DESCRIPTION'] = $result;
                        $updateData['DESCRIPTION_TYPE'] = 'text';
                    } else {
                        $updateData[$installValue] = $result;
                    }
                }
                
                $success = $bs->Update($elementId, $updateData);
                if (!$success) {
                    global $APPLICATION;
                    $error = $APPLICATION->GetException();
                    return [
                        'status' => 'error',
                        'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_SET'),
                    ];
                }
            }
        }

        ModalTasksElementTable::update($id, array("STATUS_SET" => 1));
        return [
            'status' => 'success',
            'message' => Loc::getMessage('MITUP_AI_MODAL_SUCCESS_SET'),
        ];
    }

    /**
     * Sets values for multiple elements/sections in a single request.
     * @param array $items Each item: { id, iblockId, type, elementId, installValue, result, resultFormat, fillAltTitle }
     * @return array { status, results: [...], errors?: [...] }
     */
    public function setValuesAction($items)
    {
        if (!is_array($items) || empty($items)) {
            return [ 'status' => 'error', 'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_NO_DATA') ];
        }

        $results = [];
        $errors = [];

        foreach ($items as $idx => $item) {
            $id = (int)($item['id'] ?? 0);
            $iblockId = (string)($item['iblockId'] ?? '');
            $type = (string)($item['type'] ?? '');
            $elementId = (int)($item['elementId'] ?? 0);
            $installValue = (string)($item['installValue'] ?? '');
            $result = (string)($item['result'] ?? '');
            $resultFormat = $item['resultFormat'] ?? 'text';
            $fillAltTitle = $item['fillAltTitle'] ?? false;

            if (!$id || !$iblockId || !$type || !$elementId || $installValue === '') {
                $errors[] = 'Invalid item at index ' . $idx;
                continue;
            }

            $resp = $this->setValueAction($id, $iblockId, $type, $elementId, $installValue, $result, $resultFormat, $fillAltTitle);
            if (is_array($resp) && ($resp['status'] ?? '') === 'success') {
                $results[] = ['id' => $id, 'status' => 'success'];
            } else {
                $errors[] = 'Failed for id ' . $id;
            }
        }

        if (!empty($errors)) {
            return [ 'status' => 'partial', 'results' => $results, 'errors' => $errors ];
        }

        return [ 'status' => 'success', 'results' => $results ];
    }

    /**
     * Bulk deletes elements and related tasks if they become empty.
     * @param array $ids Array of element IDs
     * @return array Status and error/success message
     */
    public function deleteElementsAction($ids)
    {

        if (!is_array($ids) || empty($ids)) {
            return ['status' => 'error', 'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_NO_ID')];
        }

        $userId = $this->getCurrentUserId();
        if ($userId <= 0) {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                'code' => 'ACCESS_DENIED',
            ];
        }

        // Только записи текущего пользователя (защита от IDOR по чужим задачам)
        $elements = ModalTasksElementTable::getList([
            'filter' => [
                'ID' => $ids,
                'USER_CREATED' => $userId,
            ],
        ])->fetchAll();

        if (empty($elements)) {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED'),
                'code' => 'ACCESS_DENIED',
            ];
        }

        $tasksToUpdate = [];
        foreach ($elements as $element) {
            $taskId = $element['ID_TASK'];
            $elId = $element['ID_ELEMENT'];
            $tasksToUpdate[$taskId][] = $elId;
        }
    
        // Удаляем только строки, прошедшие фильтр по владельцу (защита от IDOR)
        foreach ($elements as $element) {
            ModalTasksElementTable::deleteResultFilesFromRow($element);
            ModalTasksElementTable::delete((int)$element['ID']);
        }
    
        foreach ($tasksToUpdate as $taskId => $elements) {
            $task = ModalTasksTable::getById($taskId)->fetch();
            if (!$task) continue;

            $count = ModalTasksElementTable::getCount(['ID_TASK' => $taskId]);
            if ($count === 0) {
                ModalTasksTable::delete($taskId);
            }
        }
    
        return ['status' => 'success'];
    }

    /**
     * Stops queued/running generation rows (STATUS_ID 0/1) without deleting them.
     * Stopped rows get STATUS_ID=4 and a user-facing stop reason.
     *
     * @param array<int|string> $ids Row IDs from ModalTasksElementTable
     * @return array{status:string,stopped:int}
     */
    public function stopElementsAction($ids): array
    {
        if (!is_array($ids) || empty($ids)) {
            return ['status' => 'success', 'stopped' => 0];
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (empty($ids)) {
            return ['status' => 'success', 'stopped' => 0];
        }

        $userId = $this->getCurrentUserId();
        if ($userId <= 0) {
            return ['status' => 'error', 'stopped' => 0, 'code' => 'ACCESS_DENIED'];
        }

        $rows = ModalTasksElementTable::getList([
            'select' => ['ID', 'ID_TASK', 'STATUS_ID'],
            'filter' => [
                'ID' => $ids,
                'USER_CREATED' => $userId,
            ],
        ])->fetchAll();

        $stopped = 0;
        $tasksToUpdate = [];
        foreach ($rows as $row) {
            $statusId = (int)($row['STATUS_ID'] ?? 0);
            if (!in_array($statusId, [0, 1], true)) {
                continue;
            }

            $updateResult = ModalTasksElementTable::update((int)$row['ID'], [
                'STATUS_ID' => 4,
                'ERROR' => Loc::getMessage('MITUP_AI_MODAL_STATUS_STOPPED'),
                'RESULT' => '',
                'API_TASK_ID' => '',
            ]);
            if ($updateResult->isSuccess()) {
                $stopped++;
                $tasksToUpdate[(int)$row['ID_TASK']] = true;
            }
        }

        foreach (array_keys($tasksToUpdate) as $taskId) {
            $this->updateTaskStatusByElements($taskId);
        }

        return ['status' => 'success', 'stopped' => $stopped];
    }

    /**
     * Recalculates parent task status from children element statuses.
     */
    private function updateTaskStatusByElements(int $taskId): void
    {
        $elements = ModalTasksElementTable::getList([
            'select' => ['STATUS_ID'],
            'filter' => ['ID_TASK' => $taskId],
        ])->fetchAll();

        if (empty($elements)) {
            ModalTasksTable::delete($taskId);
            return;
        }

        $hasStatus0 = false;
        $hasStatus1 = false;
        $hasStatus3 = false;
        $hasStatus4 = false;
        $allStatus2 = true;

        foreach ($elements as $el) {
            $statusId = (int)($el['STATUS_ID'] ?? 0);
            if ($statusId === 0) {
                $hasStatus0 = true;
            }
            if ($statusId === 1) {
                $hasStatus1 = true;
            }
            if ($statusId === 3) {
                $hasStatus3 = true;
            }
            if ($statusId === 4) {
                $hasStatus4 = true;
            }
            if ($statusId !== 2) {
                $allStatus2 = false;
            }
        }

        if ($hasStatus1) {
            $newStatus = 1;
        } elseif ($hasStatus0) {
            $newStatus = 0;
        } elseif ($allStatus2) {
            $newStatus = 2;
        } elseif ($hasStatus3) {
            $newStatus = 3;
        } elseif ($hasStatus4) {
            $newStatus = 4;
        } else {
            $newStatus = 0;
        }

        ModalTasksTable::update($taskId, ['STATUS_ID' => $newStatus]);
    }

    /**
     * Gets the structure of columns and rows for the grid by tasks.
     * @param array $globalData Global data (elements, etc.)
     * @return array Data for grid building
     */
    public function getColumnsAction($globalData) 
    {
        $modelSelected = Option::get('mitup.ai', "MODEL_MODAL");

        if (empty($globalData['elements']) || !is_array($globalData['elements'])) { 
            return [ 'globalData' => $globalData, 'error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_NO_DATA'), 'modelSelected' => $modelSelected]; 
        } 

        $groupedByTask = []; 
        foreach ($globalData['elements'] as $element) { 
            $taskId = $element['ID_TASK']; 
            $groupedByTask[$taskId][] = $element; 
        } 

        $grids = []; 

        // Получаем информацию о задачах для проверки GENERATE_EMPTY_ONLY и HTML формата
        $taskIds = array_keys($groupedByTask);
        $tasksInfo = [];
        if (!empty($taskIds)) {
            $tasksRes = ModalTasksTable::getList([
                "select" => ["ID", "GENERATE_EMPTY_ONLY", "AUTO_SET", "AUTO_SET_FIELD", "HTML"],
                "filter" => ["ID" => $taskIds],
            ]);
            while ($row = $tasksRes->fetch()) {
                $tasksInfo[$row['ID']] = $row;
            }
        }
        
        foreach ($groupedByTask as $taskId => $elements) { 
            $columns = [ 
                ['id' => 'ID', 'name' => 'ID', 'default' => true], 
                ['id' => 'IBLOCK_PATH', 'name' => Loc::getMessage('MITUP_AI_MODAL_COL_IBLOCK_PATH'), 'default' => true], 
                ['id' => 'RESULT', 'name' => Loc::getMessage('MITUP_AI_MODAL_COL_RESULT_GENERATION'), 'default' => true, 'sort' => 'RESULT', 'first_order' => 'desc'],
                ['id' => 'ERROR', 'name' => Loc::getMessage('MITUP_AI_MODAL_COL_ERROR_GENERATION'), 'default' => true, 'sort' => 'ERROR', 'first_order' => 'desc'],
                ['id' => 'ACTIONS', 'name' => Loc::getMessage('MITUP_AI_MODAL_COL_ACTIONS'), 'default' => true], 
            ]; 

            $rows = []; 

            foreach ($elements as $element) { 
                if ($element["TYPE"] === "S"){ 
                    $idEl = $element["ID_ELEMENT"]; 
                    $type = "S"; 
                } else { 
                    $idEl = $element["ID_ELEMENT"]; 
                    $type = "E"; 
                } 

                $statusId = isset($element["STATUS_ID"]) && $element["STATUS_ID"] !== null ? (int)$element["STATUS_ID"] : 0;
                $statusButton = MitupHelper::renderStatusButton($statusId, $element["ID"]); 
                $setButton = MitupHelper::getSetButton($statusId, $element["ID"], $element["STATUS_SET"] ?? "0"); 
                $element["ACTIONS"] = '<div class="mitup-uniq-actions">' . $statusButton . ' ' . $setButton . '</div>';
                
                $idEl = isset($idEl) && $idEl !== null ? (int)$idEl : 0;
                // IBLOCK_PATH строится через CIBlockElement/Section::GetByID без
                // CHECK_PERMISSIONS, поэтому сначала проверяем право чтения элемента.
                if ($idEl > 0 && $this->resolveIblockObjectWithReadAccess($type, $idEl) !== null) {
                    $element["IBLOCK_PATH"] = MitupHelper::getIblockPathWithLinks($idEl, $type, $element);
                } else {
                    // нет права чтения элемента — строку не отдаём (path не раскрываем)
                    continue;
                } 

                if ($element['STATUS_ID'] == "0" || $element['STATUS_ID'] == "1") {
                    $element['RESULT'] = '<svg style="width:24px;height:24px;" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><circle cx="4" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle><circle cx="12" cy="12" r="3"><animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/></circle><circle cx="20" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle></svg>';
                } elseif ($element['STATUS_ID'] == "2" || $element['STATUS_ID'] == "3") {
                    $taskId = (int)($element['ID_TASK'] ?? 0);
                    $element['RESULT'] = MitupHelper::formatGenerationResultForGrid(
                        (string)($element['RESULT'] ?? ''),
                        $taskId,
                        $tasksInfo,
                        (int)($element['ID'] ?? 0)
                    );
                } elseif ($element['STATUS_ID'] == "4") {
                    $element['RESULT'] = '';
                }

                $data = [ 
                    'ID' => $element['ID'], 
                    'IBLOCK_PATH' => $element['IBLOCK_PATH'], 
                    'RESULT' => $element['RESULT'],
                    'RESULT_TYPE' => $element['RESULT_TYPE'] ?? '',
                    'ERROR' => htmlspecialcharsbx((string)($element['ERROR'] ?? '')),
                    'ACTIONS' => $element['ACTIONS'], 
                ];
                
                $actions = [
                    [
                        'text' => Loc::getMessage('MITUP_AI_MODAL_ACTION_DELETE'),
                        'onclick' => "deleteObject([" . $element['ID'] . "]);",
                        'className' => 'main-grid-action-button-disabled',
                    ],
                ];

                $rows[] = ['data' => $data, 'actions' => $actions]; 
            } 

            $grids[] = [ 
                'taskId' => $taskId, 
                'columns' => $columns, 
                'rows' => $rows,
            ]; 
        } 

        return [ 
            "globalData" => $globalData,
            "grids" => $grids,  
        ]; 
    }

    /**
     * Returns the grid component for a task.
     * @param array|string|null $grid Grid data (taskId, columns, rows), JSON string or null
     * @return AjaxComponent Grid component
     */
    public function getGridAction($grid){
        // Get parameters from both GET and POST
        $request = $this->getRequest();
        $queryParams = $request->getQueryList()->toArray();
        $postParams = $request->getPostList()->toArray();
        
        // Get data from POST (for AJAX requests with sorting/pagination)
        if (!empty($postParams['grid'])) {
            if (is_array($postParams['grid'])) {
                $grid = $postParams['grid'];
            } elseif (is_string($postParams['grid'])) {
                $decoded = json_decode($postParams['grid'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $grid = $decoded;
                }
            }
        }
        
        // Handle case when $grid is passed as string (JSON)
        if (is_string($grid) && !empty($grid)) {
            $decoded = json_decode($grid, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $grid = $decoded;
            } else {
                $grid = null;
            }
        }
        
        // Get grid_id from request to determine taskId
        $gridId = $request->getQuery('grid_id') ?: $request->getPost('grid_id');
        $taskId = "0";
        
        // Determine taskId from grid_id or from passed data
        if ($gridId && preg_match('/^TASK_GRID_(\d+)$/', $gridId, $matches)) {
            $taskId = $matches[1];
        } elseif (!empty($grid) && is_array($grid) && !empty($grid[0]) && is_array($grid[0]) && !empty($grid[0]['taskId'])) {
            $taskId = $grid[0]['taskId'];
        }
        
        // Check if we need to get current data from DB
        $gridAction = $queryParams['grid_action'] ?? $postParams['grid_action'] ?? '';
        $hasSortParam = isset($queryParams['by']) || isset($postParams['by']);
        
        $shouldFetchFromDb = false;
        if (empty($grid) || !is_array($grid) || empty($grid[0]) || empty($grid[0]['rows'])) {
            // Grid is empty or invalid - must get from DB
            $shouldFetchFromDb = true;
        } elseif (!empty($taskId) && $taskId !== "0" && (empty($gridAction) || ($gridAction !== 'sort' && !$hasSortParam))) {
            $shouldFetchFromDb = true;
        } elseif (!empty($gridAction) && !$hasSortParam) {
            // This is an AJAX request (pagination, update), but not sorting - get current data
            $shouldFetchFromDb = true;
        }
        
        // Get current data from DB if needed
        if ($shouldFetchFromDb && !empty($taskId) && $taskId !== "0") {
            $idTask = (int)$taskId;
            $elements = $this->getInfoByTaskAction($idTask);
            if (!empty($elements) && is_array($elements)) {
                $globalData = ['elements' => $elements];
                $columnsResponse = $this->getColumnsAction($globalData);
                if (!empty($columnsResponse['grids']) && is_array($columnsResponse['grids'])) {
                    foreach ($columnsResponse['grids'] as $g) {
                        if (isset($g['taskId']) && (string)$g['taskId'] === (string)$taskId) {
                            $grid = [$g];
                            break;
                        }
                    }
                }
            }
        }
        
        // If grid is still not obtained, try to get taskId from it
        if (empty($taskId) || $taskId === "0") {
            $taskId = !empty($grid) && is_array($grid) && !empty($grid[0]) && is_array($grid[0]) && !empty($grid[0]['taskId']) 
                ? $grid[0]['taskId'] 
                : "0";
        }
        
        // Merge parameters (POST has priority)
        $params = array_merge($queryParams, $postParams);
        
        // Extract sort parameters
        $sortBy = $params['by'] ?? null;
        $sortOrder = strtolower($params['order'] ?? 'asc');

        // Ensure grid[0] is an array before accessing
        if (empty($grid) || !is_array($grid) || empty($grid[0]) || !is_array($grid[0])) {
            $emptyNav = new PageNavigation('TASK_GRID_' . $taskId);
            $emptyNav->allowAllRecords(false);
            $emptyNav->setPageSize(20);
            $emptyNav->setRecordCount(0);
            $emptyNav->setCurrentPage(1);
            
            return new AjaxComponent(
                'bitrix:main.ui.grid',
                '',
                [
                    'GRID_ID' => 'TASK_GRID_' . $taskId,
                    'COLUMNS' => [],
                    'ROWS' => [],
                    'TOTAL_ROWS_COUNT' => 0,
                    'PAGE_SIZES' => [
                        ['NAME' => 20, 'VALUE' => 20],
                        ['NAME' => 50, 'VALUE' => 50],
                        ['NAME' => 100, 'VALUE' => 100],
                        ['NAME' => 200, 'VALUE' => 200],
                        ['NAME' => 500, 'VALUE' => 500],
                        ['NAME' => 1000, 'VALUE' => 1000],
                        ['NAME' => 2000, 'VALUE' => 2000],
                        ['NAME' => 5000, 'VALUE' => 5000],
                        ['NAME' => 10000, 'VALUE' => 10000],
                    ],
                    'DEFAULT_PAGE_SIZE' => 20,
                    'SHOW_PAGESIZE' => true,
                    'SHOW_ROW_CHECKBOXES' => true,
                    'SHOW_GRID_SETTINGS_MENU' => true,
                    'SHOW_ROW_ACTIONS_MENU' => true,
                    'SHOW_NAVIGATION_PANEL' => true,
                    'SHOW_PAGINATION' => false,
                    'SHOW_SELECTED_COUNTER' => true,
                    'ALLOW_COLUMNS_SORT' => true,
                    'NAV_OBJECT' => $emptyNav,
                    'AJAX_MODE' => 'Y',
                    'AJAX_ID' => \CAjax::getComponentID('bitrix:main.ui.grid', '.default', ''),
                    'AJAX_OPTION_JUMP' => 'N',
                    'AJAX_OPTION_STYLE' => 'Y',
                    'AJAX_OPTION_HISTORY' => 'N',
                ],
                [
                    'BACKEND_URL' => $this->getRequest()->getRequestUri(),
                ]
            );
        }
        
        $columns = $grid[0]['columns'] ?? [];
        $rows = &$grid[0]['rows']; // Get reference to the original array
        
        // Ensure rows is an array
        if (!is_array($rows)) {
            $rows = [];
        }

        $allRows = $rows;

        // Apply sorting for ERROR and RESULT columns
        if (in_array($sortBy, ['ERROR', 'RESULT']) && in_array($sortOrder, ['asc', 'desc'])) {
            usort($allRows, function($a, $b) use ($sortBy, $sortOrder) {
                $aValue = trim(strip_tags($a['data'][$sortBy] ?? ''));
                $bValue = trim(strip_tags($b['data'][$sortBy] ?? ''));
                
                if ($sortBy === 'ERROR') {
                    // Handle empty values based on sort order for ERROR
                    $aEmpty = $aValue === '';
                    $bEmpty = $bValue === '';
                    
                    if ($aEmpty && !$bEmpty) return $sortOrder === 'asc' ? -1 : 1;
                    if (!$aEmpty && $bEmpty) return $sortOrder === 'asc' ? 1 : -1;
                    if ($aEmpty && $bEmpty) return 0;
                    
                    $result = strcmp($aValue, $bValue);
                    return $sortOrder === 'asc' ? $result : -$result;
                } else {
                    // Special handling for RESULT column
                    $errorText = Loc::getMessage('MITUP_AI_MODAL_ERROR_IMAGE_TEXT');
                    $aType = $a['data']['RESULT_TYPE'] ?? null; // 'image' | 'text' | null
                    $bType = $b['data']['RESULT_TYPE'] ?? null;

                    // Detect special error for image generations
                    $aIsImageError = ($aType === 'image') && (strpos($aValue, $errorText) !== false);
                    $bIsImageError = ($bType === 'image') && (strpos($bValue, $errorText) !== false);

                    if ($aIsImageError && !$bIsImageError) return $sortOrder === 'asc' ? -1 : 1;
                    if (!$aIsImageError && $bIsImageError) return $sortOrder === 'asc' ? 1 : -1;
                    if ($aIsImageError && $bIsImageError) return 0;

                    // Handle empty values
                    $aEmpty = $aValue === '';
                    $bEmpty = $bValue === '';
                    if ($aEmpty && !$bEmpty) return $sortOrder === 'asc' ? -1 : 1;
                    if (!$aEmpty && $bEmpty) return $sortOrder === 'asc' ? 1 : -1;
                    if ($aEmpty && $bEmpty) return 0;
                    
                    // Regular text sorting
                    $result = strcmp($aValue, $bValue);
                    return $sortOrder === 'asc' ? $result : -$result;
                }
            });
        }

        // Используем полный массив для подсчета TOTAL_ROWS_COUNT
        $totalRowsCount = count($allRows);
        
        // GetNavParams() automatically processes standard Bitrix Grid parameters (GRID_{GRID_ID}_PAGEN, GRID_{GRID_ID}_PAGESIZE)
        // But we need to handle the special format {GRID_ID}=page-{N} used in pagination URLs
        $gridId = 'TASK_GRID_' . $taskId;
        $gridOptions = new Options($gridId);
        
        $requestPage = null;
        if (isset($_REQUEST[$gridId])) {
            $pageValue = $_REQUEST[$gridId];
            if (preg_match('/^page-(\d+)$/i', $pageValue, $matches)) {
                $requestPage = max(1, (int)$matches[1]);
            }
        }
        
        $navParams = $gridOptions->GetNavParams();
        
        $perPage = (isset($navParams['nPageSize']) && $navParams['nPageSize'] > 0 
            ? (int)$navParams['nPageSize'] 
            : 20);
        $page = $requestPage ?: (isset($navParams['iNumPage']) && $navParams['iNumPage'] > 0 
            ? (int)$navParams['iNumPage'] 
            : 1);
        
        $allowedPageSizes = [20, 50, 100, 200, 500, 1000, 2000, 5000, 10000];
        if (!in_array($perPage, $allowedPageSizes)) {
            $perPage = 20;
        }
        
        $offset = ($page - 1) * $perPage;
        $rows = array_slice($allRows, $offset, $perPage);
        
        // Create PageNavigation object for proper pagination display
        $nav = new PageNavigation($gridId);
        $nav->allowAllRecords(false);
        $nav->setPageSize($perPage);
        $nav->setRecordCount($totalRowsCount);
        $nav->setCurrentPage($page);

        // Скрываем пагинацию, если всего одна страница
        $showPagination = $totalRowsCount > $perPage;

        return new AjaxComponent(
            'bitrix:main.ui.grid',
            '',
            [
                'GRID_ID' => 'TASK_GRID_' . $taskId,
                'COLUMNS' => $columns,
                'ROWS' => $rows,
                'TOTAL_ROWS_COUNT' => $totalRowsCount,
                'PAGE_SIZES' => [
                    ['NAME' => 20, 'VALUE' => 20],
                    ['NAME' => 50, 'VALUE' => 50],
                    ['NAME' => 100, 'VALUE' => 100],
                    ['NAME' => 200, 'VALUE' => 200],
                    ['NAME' => 500, 'VALUE' => 500],
                    ['NAME' => 1000, 'VALUE' => 1000],
                    ['NAME' => 2000, 'VALUE' => 2000],
                    ['NAME' => 5000, 'VALUE' => 5000],
                    ['NAME' => 10000, 'VALUE' => 10000],
                ],
                'DEFAULT_PAGE_SIZE' => $perPage,
                'SHOW_PAGESIZE' => true,
                'SHOW_ROW_CHECKBOXES' => true,
                'SHOW_GRID_SETTINGS_MENU' => true,
                'SHOW_ROW_ACTIONS_MENU' => true,
                'SHOW_NAVIGATION_PANEL' => true,
                'SHOW_PAGINATION' => $showPagination,
                'SHOW_SELECTED_COUNTER' => true,
                'ALLOW_COLUMNS_SORT' => true,
                'NAV_OBJECT' => $nav,
                'ACTION_PANEL' => [
                    'GROUPS' => [
                        'TYPE' => [
                            'ITEMS' => [
                                [
                                    'TYPE' => 'BUTTON',
                                    'ID' => 'task_grid_approve',
                                    'NAME' => 'task_grid_approve',
                                    'TEXT' => Loc::getMessage('MITUP_AI_MODAL_ACTION_SET_VALUES'),
                                    'CLASS' => 'ui-btn ui-btn-light-border',
                                    'ONCHANGE' => [
                                        [
                                            'ACTION' => 'CALLBACK',
                                            'DATA' => [
                                                ['JS' => 'Mitup.UI.handleMassSetValue(BX.Main.gridManager.getInstanceById("TASK_GRID_' . $taskId . '"))']
                                            ]
                                        ]
                                    ]
                                ],
                                [
                                    'TYPE' => 'BUTTON',
                                    'ID' => 'task_grid_generate',
                                    'NAME' => 'task_grid_generate',
                                    'TEXT' => Loc::getMessage('MITUP_AI_MODAL_ACTION_GENERATE'),
                                    'CLASS' => 'ui-btn ui-btn-light-border',
                                    'ONCHANGE' => [
                                        [
                                            'ACTION' => 'CALLBACK',
                                            'DATA' => [
                                                ['JS' => 'Mitup.UI.handleMassRegeneration(BX.Main.gridManager.getInstanceById("TASK_GRID_' . $taskId . '"))']
                                            ]
                                        ]
                                    ]
                                ],
                                [
                                    'TYPE' => 'BUTTON',
                                    'ID' => 'task_grid_stop',
                                    'NAME' => 'task_grid_stop',
                                    'TEXT' => Loc::getMessage('MITUP_AI_MODAL_ACTION_STOP'),
                                    'CLASS' => 'ui-btn ui-btn-light-border',
                                    'ONCHANGE' => [
                                        [
                                            'ACTION' => 'CALLBACK',
                                            'DATA' => [
                                                ['JS' => 'Mitup.UI.handleMassStop(BX.Main.gridManager.getInstanceById("TASK_GRID_' . $taskId . '"))']
                                            ]
                                        ]
                                    ]
                                ],
                                [
                                    'TYPE' => 'BUTTON',
                                    'ID' => 'task_grid_delete',
                                    'NAME' => 'task_grid_delete',
                                    'TEXT' => Loc::getMessage('MITUP_AI_MODAL_ACTION_DELETE'),
                                    'CLASS' => 'ui-btn ui-btn-light-border',
                                    'ONCHANGE' => [
                                        [
                                            'ACTION' => 'CALLBACK',
                                            'DATA' => [
                                                ['JS' => 'Mitup.UI.handleMassDelete(BX.Main.gridManager.getInstanceById("TASK_GRID_' . $taskId . '"))']
                                            ]
                                        ]
                                    ]
                                ],
                            ]
                        ]
                    ]
                ],
                'AJAX_MODE' => 'Y',
                'AJAX_ID' => \CAjax::getComponentID('bitrix:main.ui.grid', '.default', ''),
                'AJAX_OPTION_JUMP' => 'N',
                'AJAX_OPTION_STYLE' => 'Y',
                'AJAX_OPTION_HISTORY' => 'N',
            ],
            [
                'BACKEND_URL' => $this->getRequest()->getRequestUri(),
            ]
        );
    }

    /**
     * Gets the text for generation based on the selected field and template.
     * @param string $source Field code
     * @param mixed $id Element or section ID
     * @param string $type Type (E/S)
     * @param string $iblockId IBlock ID
     * @param string $selectedType Result type
     * @param string $prompt Template
     * @return string|array Generated text or array with error
     * @throws \Exception If the field is empty
     */
    public function getResponseAction($source, $id, string $type, string $iblockId, string $selectedType, $prompt)
    {
        if (empty($id) || !in_array($type, ['E', 'S']))
        {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_PARAMS')];
        }

        if (is_string($id)) {
            $ids = [(int)$id];
        } elseif (is_array($id)) {
            $first = reset($id); 
            $num = preg_replace('/^[ES]/', '', $first);
            $ids = [(int)$num];
        } else {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_ID_FORMAT')];
        }
        if (!empty($source)) {
            $sources = is_array($source) ? $source : [$source];
        } else {
            $sources = [];
        }
        
        $sourceResults = [];
        
        // Use SourceDataProcessor to get source values
        if (!empty($sources)) {
            if ($type === 'E') {
                $result = SourceDataProcessor::getElementSources((int)$ids[0], (int)$iblockId, $sources, true);
                if ($result['element'] === null) {
                    return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_NOT_FOUND')];
                }
                $sourceResults = $result['sourceResults'];

                // Check for empty fields
                if (!empty($result['hasEmptyFields'])) {
                    $emptyField = $result['hasEmptyFields'][0];
                    return [
                        'status' => 'error',
                        'code' => 'EMPTY_FIELD',
                        'field' => $emptyField,
                        'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_EMPTY_FIELD')
                    ];
                }
            } elseif ($type === 'S') {
                $result = SourceDataProcessor::getSectionSources((int)$ids[0], $sources, true);
                if ($result['section'] === null) {
                    return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_NOT_FOUND')];
                }
                $sourceResults = $result['sourceResults'];

                // Check for empty fields
                if (!empty($result['hasEmptyFields'])) {
                    $emptyField = $result['hasEmptyFields'][0];
                    return [
                        'status' => 'error',
                        'code' => 'EMPTY_FIELD',
                        'field' => $emptyField,
                        'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_EMPTY_FIELD')
                    ];
                }
            }
        }

        $label = $prompt;
        
        if (empty($source)) {
            return $label;
        }

        foreach ($sourceResults as $sourceField => $sourceValue) {
            // Новый формат тегов: {{FIELD_CODE}}
            $label = str_replace('{{' . $sourceField . '}}', (string)$sourceValue, $label);
        }

        return $label;
    }

    /**
     * Starts generation for selected elements/sections.
     * @param string $source Field code
     * @param mixed $id Element/section ID(s)
     * @param string $type Type (E/S)
     * @param string $iblockId IBlock ID
     * @param string $selectedType Result type
     * @param string $autoSet Auto set flag
     * @param string $prompt Template
     * @param string|bool $generateEmptyOnly Generate only for empty values flag
     * @return array Status and error/success message
     * @throws \Exception If API key is not set
     */
    public function startGenerationAction($source, $id, $model, string $type, string $iblockId, string $selectedType, string $autoSet, $prompt, $resultFormat = 'text', $generateEmptyOnly = false, $fillAltTitle = false, $thinking = null, $webSearch = null)
    {
        global $USER;

        // Block generation if demo period expired
        $includeResult = \Bitrix\Main\Loader::includeSharewareModule('mitup.ai');
        if ($includeResult === MODULE_DEMO_EXPIRED) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_DEMO_EXPIRED')];
        }

        $config = MitupHelper::getMitupConfig();

        if (!$config['key']) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_KEY_EMPTY')];
        }

        if (empty($id) || !in_array($type, ['E', 'S'], true)) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_PARAMS')];
        }

        $normalizedIblockId = $this->normalizeIblockId($iblockId);
        if ($normalizedIblockId === null) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_PARAMS')];
        }

        $ids = is_array($id)
            ? array_map(fn($item) => (int)preg_replace('/^[ES]/', '', $item), $id)
            : [(int)preg_replace('/^[ES]/', '', $id)];

        $massLimitEnabled = Option::get('mitup.ai', 'MASS_LIMIT_ENABLED', 'Y');
        if ($massLimitEnabled === 'Y' && count($ids) > 10000) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_MASS_LIMIT')];
        }

        // До создания задачи: только элементы/разделы, на которые у пользователя есть право W.
        // Иначе агент с AUTO_SET сможет записать результат без контекста прав инициатора.
        $allowedIds = [];
        foreach ($ids as $itemId) {
            $itemId = (int)$itemId;

            if ($itemId <= 0) {
                return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_PARAMS')];
            }
            $access = $this->resolveIblockObjectWithWriteAccess($type, $itemId);

            if ($access === null || (int)$access['iblockId'] !== $normalizedIblockId) {
                return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED')];
            }
            $allowedIds[] = $itemId;
        }

        if (empty($allowedIds)) {
            return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_PARAMS')];
        }

        $date = new DateTime;

        $sourceField = empty($source) ? "" : (is_array($source) ? implode(', ', $source) : $source);

        // AUTO_SET_FIELD приходит из запроса (#target_select), поэтому до записи в БД сверяем
        // код с белым списком полей инфоблока. Иначе произвольная строка сохраняется в
        // mitup_ai_modal_tasks и позже попадает в $arSelect Bitrix API (regeneration/агент).
        $autoSetField = '';
        if (!empty($autoSet)) {
            $autoSetField = (string)$autoSet;
            if (!SourceFieldHelper::isAllowedSourceCode($autoSetField, $type, $normalizedIblockId)) {
                return ['error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_PARAMS')];
            }
        }

        $htmlValue = ($resultFormat === 'html' || $resultFormat === 'true' || $resultFormat === true || $resultFormat === '1') ? '1' : '0';

        $aiUserOptions = [];
        if ($thinking !== null && $thinking !== '') {
            $aiUserOptions['thinking'] = filter_var($thinking, FILTER_VALIDATE_BOOLEAN);
        }
        if ($webSearch !== null && $webSearch !== '') {
            $aiUserOptions['web_search'] = filter_var($webSearch, FILTER_VALIDATE_BOOLEAN);
        }
        $serializedAiOptions = MitupHelper::serializeAiUserOptionsForTask((string)$model, $aiUserOptions);

        $arTaskFields = [
            "MODEL" => $model,
            "SOURCE" => $sourceField,
            "PROMPT" => $prompt,
            "HTML" => $htmlValue,
            "AUTO_SET" => $autoSet ? 1 : 0,
            "AUTO_SET_FIELD" => $autoSetField,
            "GENERATE_EMPTY_ONLY" => ($generateEmptyOnly === true || $generateEmptyOnly === 'true' || $generateEmptyOnly === '1') ? 1 : 0,
            "FILL_ALT_TITLE" => ($fillAltTitle === true || $fillAltTitle === 'true' || $fillAltTitle === '1') ? 1 : 0,
            "THINKING" => $serializedAiOptions['THINKING'],
            "WEB_SEARCH" => $serializedAiOptions['WEB_SEARCH'],
            "STATUS_ID" => 0,
            "DATE_CREATED" => $date,
            "USER_CREATED" => $USER->GetID(),
        ];

        $resultTasksTable = ModalTasksTable::add($arTaskFields);
        if (!$resultTasksTable->isSuccess()) {
            return ['error' => implode('<br>', $resultTasksTable->getErrorMessages())];
        }

        $idTask = $resultTasksTable->getId();

        // Persist RESULT_TYPE from selectedType ('text'|'image'). Do not change it later
        $normalizedType = ($selectedType === 'image') ? 'image' : 'text';

        foreach ($allowedIds as $itemId) {
            $arFields = [
                "ID_TASK" => $idTask,
                "ID_IBLOCK" => $normalizedIblockId,
                "ID_ELEMENT" => $itemId,
                "TYPE" => $type === "E" ? "E" : "S",
                "RESULT" => "",
                "RESULT_TYPE" => $normalizedType,
                "STATUS_ID" => 0,
                "DATE_CREATED" => $date,
                "USER_CREATED" => $USER->GetID(),
            ];

            $addResult = ModalTasksElementTable::add($arFields);
            if (!$addResult->isSuccess()) {
                return ['error' => implode('<br>', $addResult->getErrorMessages())];
            }
        }

        return [
            'status' => 'success',
            'message' => Loc::getMessage('MITUP_AI_MODAL_SUCCESS_GENERATION'),
        ];
    }

    /**
     * Restarts generation for selected elements.
     * @param array $data Array of data for regeneration
     * @return array Status and error/success message
     * @throws \Exception If input data format is invalid
     */
    public function regenerationAction($data)
    {
        global $USER;

        $config = MitupHelper::getMitupConfig();

        if (!$config['key']) {
            return ['status' => 'error', 'message' => Loc::getMessage('MITUP_AI_MODAL_ERROR_KEY_EMPTY')];
        }

        if (isset($data[0]) && is_array($data)) {
            $items = $data;
        } elseif (is_array($data)) {
            $items = [$data];
        } else {
            throw new \Exception(Loc::getMessage('MITUP_AI_MODAL_ERROR_INVALID_INPUT_FORMAT'));
        }

        $errors = [];

        foreach ($items as $item) {
            $filter = [];
            if (!empty($item['elementId'])) {
                $filter['ID_ELEMENT'] = $item['elementId'];
            }
            if (!empty($item['id'])) {
                $filter['ID'] = $item['id'];
            }
        
            $element = ModalTasksElementTable::getList(['filter' => $filter])->fetch();
            if (!$element) {
                $errors[] = Loc::getMessage('MITUP_AI_MODAL_ERROR_NOT_FOUND');
                continue;
            }

            if (!$this->isOwnedByCurrentUser($element)) {
                $errors[] = Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED');
                continue;
            }

            $access = $this->resolveIblockObjectWithWriteAccess((string)$element['TYPE'], (int)$element['ID_ELEMENT']);
            if ($access === null) {
                $errors[] = Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED');
                continue;
            }

            // Получаем информацию о задаче для проверки GENERATE_EMPTY_ONLY
            $taskId = !empty($item['idTask']) ? (int)$item['idTask'] : (int)$element['ID_TASK'];
            if ($taskId <= 0 || $taskId !== (int)$element['ID_TASK']) {
                $errors[] = Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED');
                continue;
            }

            $taskInfo = ModalTasksTable::getById($taskId)->fetch();
            if ($taskInfo && !$this->isOwnedByCurrentUser($taskInfo)) {
                $errors[] = Loc::getMessage('MITUP_AI_MODAL_ERROR_ACCESS_DENIED');
                continue;
            }
            
            // Проверяем пустоту поля перед перегенерацией, если включена опция GENERATE_EMPTY_ONLY
            $shouldSkip = false;
            if ($taskInfo
                && (int)$taskInfo['GENERATE_EMPTY_ONLY'] === 1
                && (int)$taskInfo['AUTO_SET'] === 1
                && !empty($taskInfo['AUTO_SET_FIELD'])
                // Код поля мог быть сохранён до валидации: не пускаем произвольную строку в $arSelect.
                && SourceFieldHelper::isAllowedSourceCode(
                    trim((string)$taskInfo['AUTO_SET_FIELD']),
                    $element['TYPE'] === 'S' ? 'S' : 'E',
                    (int)$element['ID_IBLOCK']
                )
            ) {
                $targetField = trim($taskInfo['AUTO_SET_FIELD']);
                $fieldValue = '';
                $type = $element['TYPE'];
                $iblockId = $element['ID_IBLOCK'];
                $elementId = (int)$element['ID_ELEMENT'];
                
                if ($type === 'E') {
                    $propertyCodes = [];
                    $propsCheck = \CIBlockProperty::GetList([], ['IBLOCK_ID' => (int)$iblockId]);
                    while ($prop = $propsCheck->Fetch()) {
                        $propertyCodes[] = $prop['CODE'];
                    }
                    
                    $selectFields = ['ID', 'IBLOCK_ID'];
                    if (!in_array($targetField, ['ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION']) && !in_array($targetField, $propertyCodes)) {
                        $selectFields[] = $targetField;
                    }

                    // UF-поля возвращаются ядром только при наличии 'UF_*' в выборке
                    $selectFields = SourceFieldHelper::withUserFieldsSelect($selectFields, [$targetField]);

                    $res = \CIBlockElement::GetList([], [
                        'IBLOCK_ID' => (int)$iblockId,
                        'ID' => $elementId,
                        'SHOW_NEW' => 'Y',
                        'CHECK_PERMISSIONS' => 'N'
                    ], false, false, $selectFields);
                    
                    if ($el = $res->GetNextElement()) {
                        $fields = $el->GetFields();
                        $props = $el->GetProperties();
                        
                        if (array_key_exists($targetField, $fields)) {
                            $fieldValue = (string)($fields[$targetField] ?? '');
                        } elseif (strpos($targetField, 'UF_') === 0) {
                            $ufValue = SourceFieldHelper::getUserFieldValue('E', (int)$iblockId, $elementId, $targetField);
                            $fieldValue = is_array($ufValue) ? (string)(reset($ufValue) ?: '') : (string)($ufValue ?? '');
                        } elseif (isset($props[$targetField])) {
                            $propValue = $props[$targetField]['VALUE'] ?? '';
                            if (is_array($propValue)) {
                                $fieldValue = (string)(reset($propValue) ?? '');
                            } else {
                                $fieldValue = (string)$propValue;
                            }
                        } elseif (in_array($targetField, ['ELEMENT_META_TITLE', 'ELEMENT_META_DESCRIPTION'])) {
                            $ipropValues = new \Bitrix\Iblock\InheritedProperty\ElementValues((int)$iblockId, $elementId);
                            $seo = $ipropValues->getValues();
                            $fieldValue = (string)($seo[$targetField] ?? '');
                        }
                    }
                } else {
                    $selectFields = ['ID', 'IBLOCK_ID'];
                    if (!in_array($targetField, ['SECTION_META_TITLE', 'SECTION_META_DESCRIPTION'])) {
                        $selectFields[] = $targetField;
                    }

                    // UF-поля возвращаются ядром только при наличии 'UF_*' в выборке
                    $selectFields = SourceFieldHelper::withUserFieldsSelect($selectFields, [$targetField]);
                    
                    $res = \CIBlockSection::GetList([], ['ID' => $elementId], false, $selectFields);
                    
                    if ($sec = $res->GetNext()) {
                        if (array_key_exists($targetField, $sec)) {
                            $fieldValue = (string)($sec[$targetField] ?? '');
                        } elseif (strpos($targetField, 'UF_') === 0) {
                            $ufValue = SourceFieldHelper::getUserFieldValue('S', (int)$sec['IBLOCK_ID'], $elementId, $targetField);
                            $fieldValue = is_array($ufValue) ? (string)(reset($ufValue) ?: '') : (string)($ufValue ?? '');
                        } elseif (in_array($targetField, ['SECTION_META_TITLE', 'SECTION_META_DESCRIPTION'])) {
                            $ipropValues = new \Bitrix\Iblock\InheritedProperty\SectionValues($sec['IBLOCK_ID'], $elementId);
                            $seo = $ipropValues->getValues();
                            $fieldValue = (string)($seo[$targetField] ?? '');
                        }
                    }
                }
                
                // Проверяем, не пустое ли поле (учитываем HTML теги и изображения)
                $fieldValueStripped = trim(strip_tags($fieldValue));
                if ($fieldValueStripped !== '' || ($fieldValue !== '' && $fieldValueStripped === '' && preg_match('/\/bitrix\/modules\/mitup\.ai\/uploads\//', $fieldValue))) {
                    // Поле заполнено - пропускаем перегенерацию
                    $shouldSkip = true;
                    $errorMessage = Loc::getMessage('MITUP_AI_MODAL_FIELD_ALREADY_FILLED');
                    $updateFields = [
                        "STATUS_ID" => 3,
                        "ERROR" => $errorMessage,
                        "USER_CREATED" => $USER->GetID(),
                        "DATE_CREATED" => new \Bitrix\Main\Type\DateTime(),
                    ];
                    ModalTasksElementTable::update($element['ID'], $updateFields);
                }
            }
        
            if (!$shouldSkip) {
                $updateFields = [
                    "STATUS_ID" => 0,
                    "RESULT" => "",
                    "ERROR" => "",
                    "USER_CREATED" => $USER->GetID(),
                    "DATE_CREATED" => new \Bitrix\Main\Type\DateTime(),
                ];
            
                $result = ModalTasksElementTable::update($element['ID'], $updateFields);
            
                if (!$result->isSuccess()) {
                    $errors[] = implode('<br>', $result->getErrorMessages());
                } else {
                    if (!empty($taskId)) {
                        $taskUpdateFields = ['STATUS_ID' => 1];
                        if (!empty($item['model'])) {
                            $taskUpdateFields['MODEL'] = $item['model'];
                        }
                        ModalTasksTable::update($taskId, $taskUpdateFields);
                    }
                }
            }
        }

        if (!empty($errors)) {
            return ['status' => 'error', 'message' => implode('<br>', $errors)];
        }

        return [
            'status' => 'success',
            'message' => Loc::getMessage('MITUP_AI_MODAL_SUCCESS_REGENERATION'),
        ];
    }

    /**
     * Saves a new prompt template.
     * @param string $template Template content
     * @return array Status and template name or error message
     */
    public function saveTemplateAction(string $template, string $model = '', ?string $templateId = null)
    {
        global $USER;
        
        if (empty(trim($template))) {
            return ['success' => false, 'error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_TEMPLATE_EMPTY')];
        }
        if ($model === '') {
            return ['success' => false, 'error' => Loc::getMessage('MITUP_AI_MODAL_ERROR_MODEL_EMPTY')];
        }

        $fields = [
            'TEMPLATE' => trim($template),
            'MODEL' => $model,
            'ACTIVE' => 'Y',
            'USER_CREATED' => $USER->GetID(),
            'DATE_CREATED' => new \Bitrix\Main\Type\DateTime()
        ];

        if ($templateId === null) {
            $lastTemplate = PromptTemplatesTable::getList([
                'select' => ['ID'],
                'order' => ['ID' => 'DESC'],
                'limit' => 1
            ])->fetch();
            $nextNumber = $lastTemplate ? ((int)$lastTemplate['ID'] + 1) : 1;
            $fields['NAME'] = Loc::getMessage('MITUP_AI_MODAL_TEMPLATE_NAME_GENERATION') . $nextNumber;
            $result = PromptTemplatesTable::add($fields);
            $action = 'created';
        } else {
            // Update existing template
            $result = PromptTemplatesTable::update($templateId, $fields);
            $action = 'updated';
        }
        
        if ($result->isSuccess()) {
            $newId = $action === 'created' ? $result->getId() : $templateId;
            $templateData = PromptTemplatesTable::getById($newId)->fetch();
            return [
                'success' => true,
                'templateName' => $templateData['NAME'],
                'templateId' => $newId,
                'action' => $action
            ];
        } else {
            $errors = $result->getErrorMessages();
            return [
                'success' => false,
                'error' => Loc::getMessage($action === 'created' ? 'MITUP_AI_MODAL_ERROR_CREATE' : 'MITUP_AI_MODAL_ERROR_UPDATE') . implode(', ', $errors)
            ];
        }
    }

    /**
     * Возвращает данные для тулбара.
     *
     * Если allSelected = true, то по gridId и контексту admin‑страницы
     * достаём ВСЕ элементы/разделы через инфоблоки (по текущему разделу).
     * Если allSelected = false — просто оборачиваем переданные selectedIds.
     *
     * @param string $gridId      ID грида Bitrix
     * @param bool   $allSelected Устаревший флаг (не использовать для полной выборки)
     * @param array  $selectedIds ID, которые вернул фронт (текущая страница)
     * @param bool   $forAllRecords true только если отмечен чекбокс «для всех» в панели грида
     * @param string $iblockId    ID инфоблока (передаём из JS)
     * @param string $sectionId   ID раздела (передаём из JS)
     * @param string $type        Тип списка (E/S) или тип инфоблока (из JS)
     * @return array { ids:[], rows:[] }
     */
    public function getSelectionAction(
        string $gridId,
        bool $allSelected = false,
        array $selectedIds = [],
        string $iblockId = '',
        string $sectionId = '',
        string $type = '',
        bool $forAllRecords = false
    ): array
    {
        // Полная выборка из инфоблока — только по чекбоксу «для всех» (.main-grid-for-all-checkbox).
        // Чекбокс в шапке (isAllSelected / allSelected) выбирает лишь текущую страницу.
        if (!$forAllRecords) {
            $ids  = [];
            $rows = [];

            foreach ($selectedIds as $rawId) {
                $id = (string)$rawId;
                if ($id === '') {
                    continue;
                }
                $ids[] = $id;

                $rows[] = [
                    'id'   => $id,
                    'info' => [
                        'section_id' => $sectionId,
                        'iblock_id'  => $iblockId,
                        'type'       => $type,
                        'full_url'   => '',
                    ],
                ];
            }

            return [
                'ids'  => $ids,
                'rows' => $rows,
            ];
        }

        // "Выбрать всё" — нужна полная выборка через инфоблоки
        if ($iblockId === '') {
            return [
                'ids'  => [],
                'rows' => [],
            ];
        }

        $ids  = [];
        $rows = [];

        $hasSectionIds = false;
        foreach ($selectedIds as $rawIdSample) {
            $rawIdSample = (string)$rawIdSample;
            if ($rawIdSample !== '' && $rawIdSample[0] === 'S') {
                $hasSectionIds = true;
                break;
            }
        }

        $isSectionGrid = $hasSectionIds || (stripos($gridId, 'section') !== false);

        if ($isSectionGrid) {
            // Список разделов
            $sectionFilter = [
                'IBLOCK_ID'         => (int)$iblockId,
                'CHECK_PERMISSIONS' => 'Y',
            ];

            // Если открыт какой‑то родительский раздел, ограничиваемся им
            if ($sectionId !== '' && $sectionId !== '-1') {
                $sectionFilter['SECTION_ID'] = (int)$sectionId;
            }

            $res = \CIBlockSection::GetList(
                [],
                $sectionFilter,
                false,
                ['ID']
            );

            while ($row = $res->Fetch()) {
                $rawId = (string)$row['ID'];
                // Для разделов используем префикс S, как в исходном гриде
                $id = 'S' . $rawId;
                $ids[] = $id;

                $query = http_build_query([
                    'IBLOCK_ID'  => $iblockId,
                    'type'       => $type,
                    'ID'         => $rawId,
                    'lang'       => LANGUAGE_ID,
                ]);

                $fullUrl = '/bitrix/admin/iblock_section_edit.php?' . $query;

                $rows[] = [
                    'id'   => $id,
                    'info' => [
                        'section_id' => $sectionId,
                        'iblock_id'  => $iblockId,
                        'type'       => $type,
                        'full_url'   => $fullUrl,
                    ],
                ];
            }
        } else {
            // Список элементов
            $elementFilter = [
                'IBLOCK_ID'         => (int)$iblockId,
                'CHECK_PERMISSIONS' => 'Y',
            ];

            if ($sectionId !== '' && $sectionId !== '-1') {
                $elementFilter['SECTION_ID'] = (int)$sectionId;
                $elementFilter['INCLUDE_SUBSECTIONS'] = 'Y';
            }

            $res = \CIBlockElement::GetList(
                [],
                $elementFilter,
                false,
                false,
                ['ID']
            );

            while ($row = $res->Fetch()) {
                $rawId = (string)$row['ID'];
                // Для элементов используем префикс E, как в исходном гриде
                $id = 'E' . $rawId;
                $ids[] = $id;

                $query = http_build_query([
                    'IBLOCK_ID'            => $iblockId,
                    'type'                 => $type,
                    'ID'                   => $rawId,
                    'lang'                 => LANGUAGE_ID,
                    'find_section_section' => $sectionId,
                    'SECTION_ID'           => $sectionId,
                ]);

                $fullUrl = '/bitrix/admin/iblock_element_edit.php?' . $query;

                $rows[] = [
                    'id'   => $id,
                    'info' => [
                        'section_id' => $sectionId,
                        'iblock_id'  => $iblockId,
                        'type'       => $type,
                        'full_url'   => $fullUrl,
                    ],
                ];
            }
        }

        return [
            'ids'  => $ids,
            'rows' => $rows,
        ];
    }

    /**
     * ID текущего авторизованного пользователя (0 если нет сессии).
     */
    private function getCurrentUserId(): int
    {
        global $USER;
        if (!is_object($USER) || !$USER->IsAuthorized()) {
            return 0;
        }

        return (int)$USER->GetID();
    }

    /**
     * Проверяет, что запись задачи создана текущим пользователем.
     *
     * @param array<string, mixed> $row
     */
    private function isOwnedByCurrentUser(array $row): bool
    {
        $userId = $this->getCurrentUserId();
        if ($userId <= 0) {
            return false;
        }

        return (int)($row['USER_CREATED'] ?? 0) === $userId;
    }

    /**
     * Проверяет, что iblockId — положительное целое число.
     */
    private function normalizeIblockId($iblockId): ?int
    {
        $iblockId = trim((string)$iblockId);
        if ($iblockId === '' || !ctype_digit($iblockId)) {
            return null;
        }

        $id = (int)$iblockId;

        return $id > 0 ? $id : null;
    }

    /**
     * Проверяет право чтения на элемент/раздел и возвращает IBLOCK_ID из объекта.
     *
     * @return array{iblockId: int}|null
     */
    private function resolveIblockObjectWithReadAccess(string $type, int $elementId): ?array
    {
        if ($elementId <= 0 || !in_array($type, ['E', 'S'], true)) {
            return null;
        }

        if ($type === 'E') {
            $res = \CIBlockElement::GetList(
                [],
                [
                    'ID' => $elementId,
                    'CHECK_PERMISSIONS' => 'Y',
                    'MIN_PERMISSION' => 'R',
                    'SHOW_NEW' => 'Y',
                ],
                false,
                false,
                ['ID', 'IBLOCK_ID']
            );
            if ($row = $res->Fetch()) {
                return ['iblockId' => (int)$row['IBLOCK_ID']];
            }
        } else {
            $res = \CIBlockSection::GetList(
                [],
                [
                    'ID' => $elementId,
                    'CHECK_PERMISSIONS' => 'Y',
                    'MIN_PERMISSION' => 'R',
                ],
                false,
                ['ID', 'IBLOCK_ID']
            );
            if ($row = $res->Fetch()) {
                return ['iblockId' => (int)$row['IBLOCK_ID']];
            }
        }

        return null;
    }

    /**
     * @param array<int, array<string, mixed>> $elementMap ID_TASK => element row
     */
    private function filterModalTasksByElementReadAccess(array $tasks, array $elementMap): array
    {
        $filtered = [];
        foreach ($tasks as $task) {
            $taskId = (int)($task['ID'] ?? 0);
            $el = $elementMap[$taskId] ?? null;
            if (!$el) {
                continue;
            }
            $type = (string)($el['TYPE'] ?? 'E');
            $elementId = (int)($el['ID_ELEMENT'] ?? 0);
            if ($elementId > 0 && $this->resolveIblockObjectWithReadAccess($type, $elementId) !== null) {
                $filtered[] = $task;
            }
        }

        return $filtered;
    }

    /**
     * @param array<int, array<string, mixed>> $elements
     * @return array<int, array<string, mixed>>
     */
    private function filterTaskElementsByReadAccess(array $elements): array
    {
        $filtered = [];
        foreach ($elements as $element) {
            $type = (string)($element['TYPE'] ?? 'E');
            $elementId = (int)($element['ID_ELEMENT'] ?? 0);
            if ($elementId > 0 && $this->resolveIblockObjectWithReadAccess($type, $elementId) !== null) {
                $filtered[] = $element;
            }
        }

        return $filtered;
    }

    /**
     * Проверяет право записи на элемент/раздел и возвращает IBLOCK_ID из объекта.
     *
     * @return array{iblockId: int}|null
     */
    private function resolveIblockObjectWithWriteAccess(string $type, int $elementId): ?array
    {
        if ($elementId <= 0 || !in_array($type, ['E', 'S'], true)) {
            return null;
        }

        if ($type === 'E') {
            $res = \CIBlockElement::GetList(
                [],
                [
                    'ID' => $elementId,
                    'CHECK_PERMISSIONS' => 'Y',
                    'MIN_PERMISSION' => 'W',
                    'SHOW_NEW' => 'Y',
                ],
                false,
                false,
                ['ID', 'IBLOCK_ID']
            );
            if ($row = $res->Fetch()) {
                return ['iblockId' => (int)$row['IBLOCK_ID']];
            }
        } else {
            $res = \CIBlockSection::GetList(
                [],
                [
                    'ID' => $elementId,
                    'CHECK_PERMISSIONS' => 'Y',
                    'MIN_PERMISSION' => 'W',
                ],
                false,
                ['ID', 'IBLOCK_ID']
            );
            if ($row = $res->Fetch()) {
                return ['iblockId' => (int)$row['IBLOCK_ID']];
            }
        }

        return null;
    }

    /**
     * Формат результата для UI: в БД хранится в HTML ('0'/'1'), фронт ожидает RESULT_FORMAT.
     *
     * @param array<string, mixed> $task
     */
    private static function setTaskResultFormat(array &$task): void
    {
        $htmlFlag = (string)($task['HTML'] ?? '0');
        $task['RESULT_FORMAT'] = ($htmlFlag === '1' || $htmlFlag === 'true') ? 'html' : 'text';
    }
}
