<?
/**
 * Class AgentModalTask
 * Handles scheduled (agent) tasks for MitupAI modal generation.
 * @package Mitup\Ai\Controller
 */
namespace Mitup\Ai\Controller;

use \Bitrix\Main\Loader;
use Mitup\Ai\Helper\LogHelper;
use Mitup\Ai\Orm\ModalTasksElementTable;
use \Mitup\Ai\Orm\ModalTasksTable;
use \Mitup\Ai\Service\ModalGenerations;
use Mitup\Ai\Service\ApiLimitsService;
use Bitrix\Main\Localization\Loc;
use Mitup\Ai\Service\TaskProcessor\SourceDataProcessor;
use Mitup\Ai\Service\TaskProcessor\GenerationStarter;
use Mitup\Ai\Service\TaskProcessor\EmptyFieldChecker;
use Mitup\Ai\Service\TaskProcessor\ResultProcessor;
use Mitup\Ai\Service\TaskProcessor\AutoSetHandler;
use Mitup\Ai\Helper\EmojiParser\Emoji as UnicodeEmojiParser;

Loader::IncludeModule('mitup.ai');
\Bitrix\Main\Loader::includeModule("iblock");
Loc::loadMessages(__FILE__);
/**
 * Class AgentModalTask
 * Handles scheduled (agent) tasks for MitupAI modal generation.
 */
class AgentModalTask
{
    /**
     * Start time of the agent execution (for logging).
     * @var int
     */
    private static $startTime;

    /**
     * Main handler for the agent. Processes tasks in progress.
     * @return string Agent call string for Bitrix scheduler
     */
    public static function handlerTask(): string
    {
        try {
            // Block agent work if demo period expired
            $includeResult = \Bitrix\Main\Loader::includeSharewareModule('mitup.ai');
            if ($includeResult === MODULE_DEMO_EXPIRED) {
                // Mark all pending tasks as failed due to expired demo
                $pending = ModalTasksElementTable::getList([
                    'select' => ['ID'],
                    'filter' => ['STATUS_ID' => 0],
                    'order' => ['ID' => 'ASC'],
                ])->fetchAll();
                foreach ($pending as $row) {
                    ModalTasksElementTable::update((int)$row['ID'], [
                        'STATUS_ID' => 3,
                        'ERROR' => Loc::getMessage('MITUP_AI_MODAL_ERROR_DEMO_EXPIRED')
                    ]);
                }
                return "\\Mitup\\Ai\\Controller\\AgentModalTask::handlerTask();";
            }

            $queue = self::getQueueState();
            if (self::isQueueIdle($queue)) {
                return "\\Mitup\\Ai\\Controller\\AgentModalTask::handlerTask();";
            }

            $taskInProgressIDs = self::fetchPendingTasksForStart($queue);

            if ($taskInProgressIDs) {
                $ids = array_column($taskInProgressIDs, 'ID');

                $elements = [];
                $elementsRes = ModalTasksElementTable::getList([
                    "select" => ["ID", "ID_IBLOCK", "ID_ELEMENT", "TYPE", "ID_TASK", "RESULT_TYPE"],
                    "filter" => ["ID" => $ids],
                ]);
                while ($row = $elementsRes->fetch()) {
                    $elements[$row['ID']] = $row;
                }

                $taskIds = array_unique(array_column($elements, 'ID_TASK'));
                $tasksInfo = [];
                $tasksRes = ModalTasksTable::getList([
                    "select" => ["ID", "MODEL", "SOURCE", "HTML", "PROMPT", "AUTO_SET", "AUTO_SET_FIELD", "GENERATE_EMPTY_ONLY", "FILL_ALT_TITLE", "THINKING", "WEB_SEARCH"],
                    "filter" => ["ID" => $taskIds],
                ]);
                while ($row = $tasksRes->fetch()) {
                    $tasksInfo[$row['ID']] = $row;
                }

                foreach($taskInProgressIDs as $task){
                    $elementRow = $elements[$task['ID']];
                    $taskInfo = $tasksInfo[$elementRow["ID_TASK"]];

                    $sourcesRaw = trim((string)$taskInfo["SOURCE"]);
                    $sources = $sourcesRaw === ''
                        ? []
                        : array_values(array_filter(array_map('trim', explode(',', $sourcesRaw)), static function($v){ return $v !== ''; }));
                    $sourceResults = [];
                    $hasEmptyFields = [];
                    $el = null;
                    $sec = null;

                    if (empty($sources)) {
                        $label = $taskInfo["PROMPT"];
                        $genType = $elementRow['RESULT_TYPE'];
                        $respFmt = ($genType === 'image') ? 'b64_json' : 'out_text';
                        $genType = ($genType === 'image') ? 'out_image' : 'out_text';
                        $aiUserOptions = \Mitup\Ai\Helper\MitupHelper::buildAiUserOptionsFromTask($taskInfo);
                        LogHelper::writeLog("[MitupAI.handlerTask] Starting generation without sources for task ID={$task['ID']}, element ID={$elementRow['ID_ELEMENT']}, type={$elementRow['TYPE']}, model={$taskInfo['MODEL']}, genType={$genType}");
                        $taskId = ModalGenerations::startGenerationTask($taskInfo['MODEL'], $label, $genType, $respFmt, $aiUserOptions);
						if ($taskId) {
							LogHelper::writeLog("[MitupAI.handlerTask] Successfully created API_TASK_ID={$taskId} for task ID={$task['ID']} (no sources)");
							self::updateElementIfQueued((int)$task['ID'], ["STATUS_ID" => 1, "API_TASK_ID" => $taskId]);
						} else {
							$errors = \Mitup\Ai\Service\ModalGenerations::getErrors();
							$errorText = !empty($errors) ? (is_array($errors) ? reset($errors) : (string)$errors) : Loc::getMessage('MITUP_AI_MODAL_ERROR_API_ERROR');
							LogHelper::writeLog("[MitupAI.handlerTask] Failed to create API_TASK_ID for task ID={$task['ID']} (no sources), model={$taskInfo['MODEL']}, error: " . $errorText);
							self::updateElementIfQueued((int)$task['ID'], ["STATUS_ID" => 3, "ERROR" => $errorText]);
						}
                        continue;
                    }

                    if ($elementRow["TYPE"] === 'E') {
                        $result = SourceDataProcessor::getElementSources(
                            (int)$elementRow["ID_ELEMENT"],
                            (int)$elementRow["ID_IBLOCK"],
                            $sources
                        );
                        $sourceResults = $result['sourceResults'];
                        $hasEmptyFields = $result['hasEmptyFields'];
                        $el = $result['element'];
                    } else {
                        $result = SourceDataProcessor::getSectionSources(
                            (int)$elementRow["ID_ELEMENT"],
                            $sources
                        );
                        $sourceResults = $result['sourceResults'];
                        $hasEmptyFields = $result['hasEmptyFields'];
                        $sec = $result['section'];
                    }

                    // Check if element/section is found
                    $elementNotFound = false;
                    if ($elementRow["TYPE"] === 'E') {
                        if (!$el) {
                            $elementNotFound = true;
                            LogHelper::writeLog("[MitupAI.handlerTask] Element not found: ID={$elementRow['ID_ELEMENT']}, IBLOCK_ID={$elementRow['ID_IBLOCK']}, Task ID={$task['ID']}");
                        }
                    } else {
                        if (!$sec) {
                            $elementNotFound = true;
                            LogHelper::writeLog("[MitupAI.handlerTask] Section not found: ID={$elementRow['ID_ELEMENT']}, IBLOCK_ID={$elementRow['ID_IBLOCK']}, Task ID={$task['ID']}");
                        }
                    }
                    
                    if ($elementNotFound) {
                        $errorMessage = Loc::getMessage('MITUP_AI_MODAL_ERROR_NOT_FOUND');
                        LogHelper::writeLog("[MitupAI.handlerTask] Setting STATUS_ID=3 for task ID={$task['ID']}: Element/Section not found");
                        self::updateElementIfQueued((int)$task['ID'], ["STATUS_ID" => 3, "ERROR" => $errorMessage]);
                    } elseif (!empty($hasEmptyFields)){
                        $errorMessage = SourceDataProcessor::getEmptyFieldsErrorMessage(
                            $hasEmptyFields,
                            $elementRow["TYPE"],
                            (int)$elementRow["ID_ELEMENT"]
                        );
                        LogHelper::writeLog("[MitupAI.handlerTask] Setting STATUS_ID=3 for task ID={$task['ID']}: Empty source fields - " . $errorMessage);
                        self::updateElementIfQueued((int)$task['ID'], ["STATUS_ID" => 3, "ERROR" => $errorMessage]);
                    } else {
                        // Check if AUTO_SET_FIELD is empty, if GENERATE_EMPTY_ONLY option is enabled
                        $shouldSkip = false;
                        if ((int)$taskInfo['GENERATE_EMPTY_ONLY'] === 1 && (int)$taskInfo['AUTO_SET'] === 1 && !empty($taskInfo['AUTO_SET_FIELD'])) {
                            $targetField = trim($taskInfo['AUTO_SET_FIELD']);
                            
                            if ($elementRow["TYPE"] === 'E') {
                                $checkResult = EmptyFieldChecker::checkElementField(
                                    (int)$elementRow["ID_ELEMENT"],
                                    (int)$elementRow["ID_IBLOCK"],
                                    $targetField
                                );
                            } else {
                                $checkResult = EmptyFieldChecker::checkSectionField(
                                    (int)$elementRow["ID_ELEMENT"],
                                    (int)$elementRow["ID_IBLOCK"],
                                    $targetField,
                                );
                            }
                            
                            if (!$checkResult['isEmpty']) {
                                $shouldSkip = true;
                                $errorMessage = Loc::getMessage('MITUP_AI_MODAL_FIELD_ALREADY_FILLED');
                                LogHelper::writeLog("[MitupAI.handlerTask] Setting STATUS_ID=3 for task ID={$task['ID']}, element ID={$elementRow['ID_ELEMENT']}, type={$elementRow['TYPE']}: Field '{$targetField}' is already filled (GENERATE_EMPTY_ONLY enabled)");
                                self::updateElementIfQueued((int)$task['ID'], ["STATUS_ID" => 3, "ERROR" => $errorMessage]);
                            }
                        }
                        
                        if (!$shouldSkip) {
                            $aiUserOptions = \Mitup\Ai\Helper\MitupHelper::buildAiUserOptionsFromTask($taskInfo);
                            $result = GenerationStarter::startGeneration(
                                $taskInfo['MODEL'],
                                $taskInfo["PROMPT"],
                                $sourceResults,
                                $elementRow['RESULT_TYPE'],
                                $task['ID'],
                                (int)$elementRow['ID_ELEMENT'],
                                $elementRow["TYPE"],
                                $aiUserOptions
                            );
                            
                            if (!$result['success']) {
                                LogHelper::writeLog("[MitupAI.handlerTask] Failed to start generation for task ID={$task['ID']}: " . $result['error']);
                            }
                        }
                    } 
                }
                
                if (!empty($taskInProgressIDs)) {
                    $processedTaskIds = [];
                    foreach ($taskInProgressIDs as $task) {
                        if (isset($elements[$task['ID']]['ID_TASK'])) {
                            $processedTaskIds[] = $elements[$task['ID']]['ID_TASK'];
                        }
                    }
                    $processedTaskIds = array_unique($processedTaskIds);
                    foreach ($processedTaskIds as $taskId) {
                        self::updateRowModalTaskTable($taskId);
                    }
                }
            }

            $tasksIds = ModalTasksElementTable::getList([
                'select' => ['*'],
                'filter' => ['STATUS_ID' => 1, '!API_TASK_ID' => false]
            ])->fetchAll();

            if (!$tasksIds) {
                return "\Mitup\Ai\Controller\AgentModalTask::handlerTask();";
            }

            self::$startTime = time();
            $i = 0;

            if (!empty($tasksIds)) {
                LogHelper::writeLog("========================START GENERATION===========================");

                $processedTaskIds = [];
                foreach ($tasksIds as $task) {
                    LogHelper::writeLog("Gen run. Row #" . $task["ID"] . " / index:" . ($i + 1));

                    $executeResult = self::executeTask($task);

                    self::updateModalTasksElementTable($task["ID"], $executeResult);
                    
                    if (isset($task['ID_TASK'])) {
                        $processedTaskIds[] = $task['ID_TASK'];
                    }

                    $i++;
                    $durationTime = time() - self::$startTime;

                    LogHelper::writeLog("Gen end. Row #" . $task["ID"] . " / Execute time: " . $durationTime . " sec. / index:" . $i);
                }

                // Update statuses of all processed tasks
                $processedTaskIds = array_unique($processedTaskIds);
                foreach ($processedTaskIds as $taskId) {
                    self::updateRowModalTaskTable($taskId);
                }

                LogHelper::writeLog("========================END GENERATION=============================");
            }
        } catch (\Throwable $e) {
            LogHelper::writeLog("[MitupAI.handlerTask]: " . $e->getMessage());
        }

        return "\Mitup\Ai\Controller\AgentModalTask::handlerTask();";
    }


    /**
     * Executes a single generation task: calls generation, strips markdown, sets values.
     * @param array $task Task data from ModalTasksElementTable
     * @return array Fields to update in ModalTasksElementTable
     */
    public static function executeTask(array $task): array
    {
        try{
            $currentRow = ModalTasksElementTable::getById((int)$task['ID'])->fetch();
            if (!$currentRow || (int)($currentRow['STATUS_ID'] ?? 0) !== 1) {
                // Запись уже не в процессе (например, остановлена пользователем) — пропускаем.
                return [];
            }
    
            $result = ModalGenerations::CallGenerate($task["ID"], $task['API_TASK_ID']);

            $currentRow = ModalTasksElementTable::getById((int)$task['ID'])->fetch();
            if (!$currentRow || (int)($currentRow['STATUS_ID'] ?? 0) !== 1) {
                return [];
            }
            
            $taskInfo = ModalTasksTable::getList([
                'select' => ['AUTO_SET', 'AUTO_SET_FIELD', 'HTML', 'MODEL', 'FILL_ALT_TITLE'],
                'filter' => ['ID' => $task['ID_TASK']]
            ])->fetch();
    
            $arFields = array();
    
            $errors = ModalGenerations::getErrors();
            
            if (!empty($errors)) {
                foreach ($errors as $error) {
                    LogHelper::writeLog("[MitupAI.executeTask] Error: " . $error);
                    ModalGenerations::clearErrors();
                    $arFields["ERROR"] = $error;
                }
                $arFields["STATUS_ID"] = 3;
            } else {
                $hasText = !empty($result["text"]);
                
                if ($task['RESULT_TYPE'] === 'image' && $hasText) {
                    $arFields["RESULT"] = Loc::getMessage('MITUP_AI_MODAL_ERROR_IMAGE_MODEL_TEXT_RESULT');
                    $arFields["STATUS_ID"] = 2;
                } else {
                    $textResult = '';
                    if (!empty($result["text"])) {
                        $isHtml = ($taskInfo['HTML'] == '1' || $taskInfo['HTML'] == 'true');
                        $textResult = ResultProcessor::processTextResult((string)($result["text"] ?? ''), $isHtml);
                        
                        if (trim($textResult) !== '') {
                            $arFields["RESULT"] = $textResult;
                            $arFields["STATUS_ID"] = 2;
                        
                            $fieldCode = $taskInfo['AUTO_SET'] == '0' ? '' : $taskInfo['AUTO_SET_FIELD'];
            
                            if ($fieldCode !== '') {
                                $iblockId = (int)$task['ID_IBLOCK'];
                                $elementId = ($task['TYPE'] === "E") ? (int)$task['ID_ELEMENT'] : 0;
                                $sectionId = ($task['TYPE'] === "S") ? (int)$task['ID_ELEMENT'] : 0;
                                
                                $success = AutoSetHandler::setTextValue(
                                    $textResult,
                                    $fieldCode,
                                    $iblockId,
                                    $elementId,
                                    $sectionId,
                                    $isHtml,
                                    $task['ID']
                                );
                                
                                if ($success) {
                                    $arFields['STATUS_SET'] = 1;
                                }
                            }
                        } else {
                            LogHelper::writeLog("[MitupAI.executeTask] Warning: Text result is empty after processing for task ID={$task['ID']}, original text length=" . strlen((string)($result["text"] ?? '')));
                        }
                    }
                }

                if (!empty($result['files']) && is_array($result['files'])) {
                    $savedPaths = ResultProcessor::processImageResult($result['files'], $task['ID']);
                    
                    if (!empty($savedPaths)) {
                        $imageResult = implode(',', $savedPaths);
                        
                        // If we already have text result, combine them
                        if (!empty($arFields["RESULT"]) && $task['RESULT_TYPE'] !== 'image') {
                            $arFields["RESULT"] = $arFields["RESULT"] . "\n" . $imageResult;
                        } else {
                            $arFields["RESULT"] = $imageResult;
                        }
                        
                        $arFields["STATUS_ID"] = 2;

                        $installValue = ($taskInfo['AUTO_SET'] == '1') ? (string)$taskInfo['AUTO_SET_FIELD'] : '';
                        if ($installValue !== '') {
                            $iblockId = (int)$task['ID_IBLOCK'];
                            $isSection = ($task['TYPE'] === 'S');
                            $elementId = $isSection ? 0 : (int)$task['ID_ELEMENT'];
                            $sectionId = $isSection ? (int)$task['ID_ELEMENT'] : 0;

                            $elementName = '';
                            if ((int)$taskInfo['FILL_ALT_TITLE'] === 1) {
                                $elementName = AutoSetHandler::getElementName($elementId, $sectionId, $isSection);
                            }
                            
                            $success = AutoSetHandler::setImageValue(
                                $savedPaths,
                                $installValue,
                                $iblockId,
                                $elementId,
                                $sectionId,
                                $elementName,
                                $task['ID']
                            );
                            
                            if ($success) {
                                $arFields['STATUS_SET'] = 1;
                            }
                        }
                    } else {
                        // Only set error if we don't have text result
                        if (empty($arFields["RESULT"])) {
                            $arFields["STATUS_ID"] = 3;
                            $arFields["ERROR"] = Loc::getMessage('MITUP_AI_MODAL_ERROR_SAVE_IMAGES_FAILED');
                        } else {
                            LogHelper::writeLog("[MitupAI.executeTask] Warning: Failed to save images for task ID={$task['ID']}, but text result exists");
                        }
                    }
                }
            }
    
            return $arFields;
            
        } catch(\Throwable $e){
            LogHelper::writeLog("[MitupAI.executeTask] Exception: " . $e->getMessage());
            return ['STATUS_ID' => 3, 'ERROR' => $e->getMessage()];
        }
    }

    /**
     * Состояние очереди элементов задач: ожидают запуска (0) или опрашиваются по API (1).
     * @return array{pending: bool, running: bool}
     */
    private static function getQueueState(): array
    {
        $pending = (bool) ModalTasksElementTable::getList([
            'select' => ['ID'],
            'filter' => ['STATUS_ID' => 0],
            'limit' => 1,
        ])->fetch();

        $running = (bool) ModalTasksElementTable::getList([
            'select' => ['ID'],
            'filter' => ['STATUS_ID' => 1, '!API_TASK_ID' => false],
            'limit' => 1,
        ])->fetch();

        return ['pending' => $pending, 'running' => $running];
    }

    /**
     * @param array{pending: bool, running: bool} $queue
     */
    private static function isQueueIdle(array $queue): bool
    {
        return !$queue['pending'] && !$queue['running'];
    }

    /**
     * Новые задачи для старта генерации. Лимиты API запрашиваются только если есть pending.
     * @param array{pending: bool, running: bool} $queue
     * @return array
     */
    private static function fetchPendingTasksForStart(array $queue): array
    {
        if (!$queue['pending']) {
            return [];
        }

        return self::getProgressIDs();
    }

    /**
     * Выбирает задачи модального окна для старта (STATUS_ID = 0) с учётом лимитов API.
     *
     * Метод не только ограничивает размер пачки на запуск, но и централизованно
     * обрабатывает аварийные ситуации лимитов:
     * - ошибка чтения лимитов -> завершаем pending-задачи ошибкой API;
     * - дневной лимит исчерпан -> завершаем pending-задачи профильной ошибкой;
     * - минутный лимит исчерпан -> просто откладываем запуск до следующего тика.
     *
     * @return array
     */
    private static function getProgressIDs(): array
    {
        $allowance = ApiLimitsService::resolveStartAllowance();

        if ($allowance['reason'] === ApiLimitsService::REASON_API_ERROR) {
            LogHelper::writeLog("[AgentModalTask.getProgressIDs] API limits error after retries: " . $allowance['error']);
            self::failAllPendingTasks(Loc::getMessage('MITUP_AI_MODAL_ERROR_API_ERROR'));

            return [];
        }

        if ($allowance['reason'] === ApiLimitsService::REASON_DAY_EXHAUSTED) {
            LogHelper::writeLog("[AgentModalTask.getProgressIDs] Daily API limit exhausted (day={$allowance['day']})");
            self::failAllPendingTasks(Loc::getMessage('MITUP_AI_MODAL_ERROR_DAY_LIMIT_EXCEEDED'));

            return [];
        }

        if (!$allowance['allowed']) {
            return [];
        }

        return ModalTasksElementTable::getList([
            'select' => ['ID', 'ID_IBLOCK', 'TYPE', 'ID_ELEMENT'],
            'filter' => ['STATUS_ID' => 0],
            'order' => ['ID' => 'ASC'],
            'limit' => (int)$allowance['startLimit'],
        ])->fetchAll();
    }

    /**
     * Помечает все ожидающие элементы (STATUS_ID = 0) ошибкой и обновляет статусы родительских задач.
     */
    private static function failAllPendingTasks(string $errorMessage): void
    {
        $pending = ModalTasksElementTable::getList([
            'select' => ['ID', 'ID_TASK'],
            'filter' => ['STATUS_ID' => 0],
            'order' => ['ID' => 'ASC'],
        ])->fetchAll();

        if (empty($pending)) {
            return;
        }

        $parentTaskIds = [];
        foreach ($pending as $row) {
            ModalTasksElementTable::update((int)$row['ID'], [
                'STATUS_ID' => 3,
                'ERROR' => $errorMessage,
            ]);
            if (!empty($row['ID_TASK'])) {
                $parentTaskIds[(int)$row['ID_TASK']] = true;
            }
        }

        foreach (array_keys($parentTaskIds) as $taskId) {
            self::updateRowModalTaskTable($taskId);
        }
    }

    /**
     * Updates the status of a task in ModalTasksTable to completed (STATUS_ID = 2).
     * @param int $taskInProgressID ID of the task to update
     * @return void
     */
    private static function updateRowModalTaskTable(int $taskInProgressID)
    {
        $elements = ModalTasksElementTable::getList([
            'select' => ['STATUS_ID'],
            'filter' => ['ID_TASK' => $taskInProgressID],
        ])->fetchAll();

        $hasStatus0 = false;
        $hasStatus1 = false;
        $hasStatus3 = false;
        $hasStatus4 = false;
        $allStatus2 = true;

        foreach ($elements as $el) {
            $statusId = (int)$el['STATUS_ID'];
            if ($statusId == 0) {
                $hasStatus0 = true;
            }
            if ($statusId == 1) {
                $hasStatus1 = true;
            }
            if ($statusId == 3) {
                $hasStatus3 = true;
            }
            if ($statusId == 4) {
                $hasStatus4 = true;
            }
            if ($statusId != 2) {
                $allStatus2 = false;
            }
        }

        if ($hasStatus1) {
            $newStatus = 1;
        } elseif ($hasStatus0) {
            $newStatus = 0;
        } elseif ($hasStatus3) {
            $newStatus = 3;
        } elseif ($hasStatus4) {
            $newStatus = 4;
        } elseif ($allStatus2) {
            $newStatus = 2;
        } else {
            $newStatus = 0;
        }

        $resultTasksTable = ModalTasksTable::update($taskInProgressID, array("STATUS_ID" => $newStatus));
        if (!$resultTasksTable->isSuccess()) {
            LogHelper::writeLog("[" . date('d.m.Y H:m:s') . "] Error update task in ModalTasksTable: " . implode(', ', $resultTasksTable->getErrorMessages()));
        }
    }

    /**
     * Updates a row in ModalTasksElementTable with the provided fields.
     * @param int $id ID of the ModalTasksElementTable row
     * @param array $arFields Fields to update
     * @return void
     */
    /**
     * Обновляет элемент только если он ещё в очереди (STATUS_ID=0).
     */
    private static function updateElementIfQueued(int $elementId, array $fields): bool
    {
        $row = ModalTasksElementTable::getById($elementId)->fetch();
        if (!$row || (int)($row['STATUS_ID'] ?? -1) !== 0) {
            return false;
        }

        $result = ModalTasksElementTable::update($elementId, $fields);

        return $result->isSuccess();
    }

    private static function updateModalTasksElementTable(int $id, array $arFields)
    {
        if (empty($arFields)) {
            return;
        }

        $current = ModalTasksElementTable::getById($id)->fetch();
        if (!$current || (int)($current['STATUS_ID'] ?? 0) === 4) {
            return;
        }

        // Конвертируем эмодзи в HTML-сущности перед записью в БД
        if (isset($arFields['RESULT']) && is_string($arFields['RESULT']) && $arFields['RESULT'] !== '') {
            $arFields['RESULT'] = UnicodeEmojiParser::encodeText($arFields['RESULT']);
        }
        $resultGenerations = ModalTasksElementTable::update($id, $arFields);
        if(!$resultGenerations->isSuccess()) {
            $errors = implode('<br>', $resultGenerations->getErrorMessages());
            LogHelper::writeLog("[AgentModalTask.updateModalTasksElementTable] Error updating task ID={$id}: " . $errors);
        }
    }

}