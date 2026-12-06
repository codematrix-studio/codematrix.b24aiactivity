<?
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

require_once($_SERVER['DOCUMENT_ROOT']."/bitrix/modules/main/include/prolog_admin_before.php");

use \Bitrix\Main\Loader;
use \Bitrix\Main\Localization\Loc;
use \Mitup\Ai\CMitupAi;
use \Mitup\Ai\Helper\MitupHelper;
use \Mitup\Ai\Helper\LogHelper;
use \Mitup\Ai\Service\CustomQueryService;
use \Mitup\Ai\Orm\CustomQueryTable;
use Mitup\Ai\Helper\EmojiParser\Emoji as UnicodeEmojiParser;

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

$APPLICATION->SetTitle(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_TITLE"));

/**
 * @return never
 */
function mitupCustomQueryJsonError(string $message): void
{
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * @return never
 */
function mitupCustomQueryRequireSessid(): void
{
    if (!check_bitrix_sessid()) {
        mitupCustomQueryJsonError(Loc::getMessage('MITUP_AI_CUSTOM_QUERY_SESSID_ERROR'));
    }
}

/**
 * Логирует исключение и возвращает безопасный текст ошибки для ответа.
 *
 * Текст исключения может содержать SQL, пути и внутренние детали — в ответ он не попадает.
 *
 * @param \Throwable $e Исключение или ошибка
 * @param string $context Метка места вызова для лога
 * @return string Текст ошибки для пользователя
 */
function mitupCustomQuerySafeError(\Throwable $e, string $context): string
{
    LogHelper::writeLog('[CustomQuery.' . $context . '] ' . $e->getMessage());

    return Loc::getMessage('MITUP_AI_CUSTOM_QUERY_SYSTEM_ERROR');
}

/**
 * Читает целочисленный параметр из POST, не полагаясь на приведение типов.
 *
 * (int) от массива даёт не 0, а 1, поэтому запрос вида query_id[]=x иначе
 * позволил бы обратиться к чужой записи с ID=1.
 *
 * @param string $key Имя параметра
 * @return int Значение либо 0, если параметр не является числом
 */
function mitupCustomQueryPostInt(string $key): int
{
    $value = $_POST[$key] ?? null;

    if (is_int($value)) {
        return $value;
    }

    if (is_string($value) && preg_match('/^\d+$/', trim($value))) {
        return (int)$value;
    }

    return 0;
}

/**
 * @param array<string, mixed> $statusResult
 * @return array<string, mixed>
 */
function mitupCustomQueryBuildStatusResponse(int $queryId, array $statusResult, array $queryData): array
{
    $response = [
        'query_id' => $queryId,
        'status' => $statusResult['status'],
        'model' => $queryData['MODEL'],
        'query_text' => $queryData['QUERY_TEXT'],
    ];

    if ((int)$statusResult['status'] === 2) {
        if (!empty($statusResult['result'])) {
            $response['result'] = $statusResult['result'];
        } else {
            $resultText = $queryData['RESULT_TEXT'] ?? '';
            $taskData = json_decode((string)$resultText, true);
            if (!(is_array($taskData) && isset($taskData['task_id']))) {
                $response['result'] = UnicodeEmojiParser::decodeText((string)$resultText);
            }
        }
    }

    if (isset($statusResult['error'])) {
        $response['error'] = $statusResult['error'];
    }

    return $response;
}

// AJAX: Get queries history - must be before prolog_admin_after.php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action']) && $_POST['action'] === 'get_history') {
    mitupCustomQueryRequireSessid();

    while (ob_get_level()) {
        ob_end_clean();
    }

    try {
        $queriesHistory = CustomQueryService::getQueriesHistory(10);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($queriesHistory, JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => mitupCustomQuerySafeError($e, 'get_history')], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// AJAX: Check query status (POST only, без старта очереди по умолчанию)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'check_status') {
    mitupCustomQueryRequireSessid();

    if (ob_get_level()) {
        ob_end_clean();
    }
    ob_start();

    $queryId = mitupCustomQueryPostInt('query_id');
    $tryStart = ($_POST['try_start'] ?? '') === '1';

    try {
        if ($queryId <= 0) {
            throw new \Exception(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_QUERY_NOT_FOUND"));
        }

        $statusResult = null;
        if ($tryStart) {
            $startResult = CustomQueryService::tryStartQueuedQuery($queryId);
            if ($startResult === false) {
                $statusResult = false;
            } elseif (is_array($startResult)) {
                $statusResult = $startResult;
            }
        }

        if ($statusResult === null) {
            $statusResult = CustomQueryService::pollQueryStatus($queryId);
        }

        if ($statusResult === false) {
            $queryData = CustomQueryService::getOwnedQueryRow($queryId);
            if ($queryData) {
                ob_clean();
                header('Content-Type: application/json; charset=utf-8');

                $resultText = $queryData['RESULT_TEXT'] ?? '';
                $taskData = json_decode((string)$resultText, true);
                if (is_array($taskData) && isset($taskData['task_id'])) {
                    $resultText = '';
                } else {
                    $resultText = UnicodeEmojiParser::decodeText((string)$resultText);
                }

                echo json_encode([
                    'query_id' => $queryId,
                    'status' => $queryData['STATUS_ID'],
                    'result' => $resultText,
                    'model' => $queryData['MODEL'],
                    'query_text' => $queryData['QUERY_TEXT'],
                ], JSON_UNESCAPED_UNICODE);
                ob_end_flush();
                die();
            }

            throw new \Exception(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_QUERY_NOT_FOUND"));
        }

        $queryData = CustomQueryService::getOwnedQueryRow($queryId);
        if (!$queryData) {
            throw new \Exception(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_QUERY_NOT_FOUND"));
        }

        ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            mitupCustomQueryBuildStatusResponse($queryId, $statusResult, $queryData),
            JSON_UNESCAPED_UNICODE
        );
        ob_end_flush();
        die();
    } catch (\Throwable $e) {
        ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => mitupCustomQuerySafeError($e, 'check_status')], JSON_UNESCAPED_UNICODE);
        ob_end_flush();
        die();
    }
}

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");

\Bitrix\Main\UI\Extension::load("ui.buttons");
\Bitrix\Main\UI\Extension::load("ui.forms");
\Bitrix\Main\UI\Extension::load("ui.hint");

// Getting available models
$models = [];
$modelsList = MitupHelper::getModelList();
if (is_array($modelsList) && !isset($modelsList['error'])) {
    $models = $modelsList;
} else {
    // Stub on error
    $models = [];
}

$allModels = MitupHelper::getAllModelsDictionary();
if (!is_array($allModels) || isset($allModels['error'])) {
    $allModels = [];
}

// Get last query data
$lastQuery = CustomQueryService::getLastQuery();
$lastQueryJs = null;
if (is_array($lastQuery) && !empty($lastQuery['id'])) {
    $lastQueryJs = [
        'id' => (int)$lastQuery['id'],
        'model' => (string)($lastQuery['model'] ?? ''),
        'query_text' => (string)($lastQuery['query_text'] ?? ''),
        'result_text' => (string)($lastQuery['result_text'] ?? ''),
        'status_id' => (int)($lastQuery['status_id'] ?? 0),
    ];
}

// Get queries history for tabs
$queriesHistory = CustomQueryService::getQueriesHistory();

$pendingQueryId = null;
$pendingQueryStatus = null;


// AJAX: Delete query
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action']) && $_POST['action'] === 'delete_query') {
    mitupCustomQueryRequireSessid();

    while (ob_get_level()) {
        ob_end_clean();
    }
    ob_start();
    
    try {
        $queryId = mitupCustomQueryPostInt('query_id');
        
        ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        
        if (!$queryId) {
            echo json_encode(['error' => 'Invalid query ID'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $success = CustomQueryService::deleteQuery($queryId);
        if ($success) {
            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        } else {
            $errors = CustomQueryService::getErrors();
            echo json_encode(['error' => implode('; ', $errors)], JSON_UNESCAPED_UNICODE);
        }
    } catch (\Throwable $e) {
        ob_clean();
        echo json_encode(['error' => mitupCustomQuerySafeError($e, 'delete_query')], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// AJAX: Stop query
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action']) && $_POST['action'] === 'stop_query') {
    mitupCustomQueryRequireSessid();

    while (ob_get_level()) {
        ob_end_clean();
    }
    ob_start();

    try {
        $queryId = mitupCustomQueryPostInt('query_id');

        ob_clean();
        header('Content-Type: application/json; charset=utf-8');

        if (!$queryId) {
            echo json_encode(['error' => 'Invalid query ID'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $success = CustomQueryService::stopQuery($queryId);
        if ($success) {
            echo json_encode(['success' => true, 'status' => 4], JSON_UNESCAPED_UNICODE);
        } else {
            $errors = CustomQueryService::getErrors();
            echo json_encode(['error' => implode('; ', $errors)], JSON_UNESCAPED_UNICODE);
        }
    } catch (\Throwable $e) {
        ob_clean();
        echo json_encode(['error' => mitupCustomQuerySafeError($e, 'stop_query')], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Processing AJAX request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action']) && $_POST['action'] === 'submit_query') {
    mitupCustomQueryRequireSessid();

    while (ob_get_level()) {
        ob_end_clean();
    }
    ob_start();
    
    try {
        // Параметры могут прийти массивом, поэтому проверяем типы до использования.
        $modelKey = is_string($_POST['model'] ?? null) ? (string)$_POST['model'] : '';
        $queryText = is_string($_POST['query'] ?? null) ? trim((string)$_POST['query']) : '';

        ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        
        if (empty($modelKey) || empty($queryText)) {
            ob_clean();
            echo json_encode(['error' => Loc::getMessage("MITUP_AI_CUSTOM_QUERY_VALIDATION_ERROR")], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // Check if the model exists in our models list
        if (!in_array($modelKey, $models, true)) {
            ob_clean();
            echo json_encode([
                'error' => Loc::getMessage("MITUP_AI_CUSTOM_QUERY_MODEL_NOT_FOUND")
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // Use model name directly (it's already the model name, not ID)
        $modelName = $modelKey;

        $aiUserOptions = [];
        if (isset($_POST['thinking']) && is_scalar($_POST['thinking']) && $_POST['thinking'] !== '') {
            $aiUserOptions['thinking'] = filter_var($_POST['thinking'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($_POST['web_search']) && is_scalar($_POST['web_search']) && $_POST['web_search'] !== '') {
            $aiUserOptions['web_search'] = filter_var($_POST['web_search'], FILTER_VALIDATE_BOOLEAN);
        }
        
        $queryId = CustomQueryService::createCustomQuery($modelName, $queryText, $aiUserOptions);
        if (!$queryId) {
            $errors = CustomQueryService::getErrors();
            ob_clean();
            echo json_encode(['error' => implode('; ', $errors)], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // Always return query_id for successful creation
        $responseData = ['query_id' => $queryId];
        
        // Start task processing (only creates task, doesn't wait for result)
        try {
            $taskId = CustomQueryService::processCustomQuery($queryId);
            if ($taskId) {
                // Task started successfully, return query_id for polling
                ob_clean();
                echo json_encode(array_merge($responseData, [
                    'status' => 1, // in progress
                    'message' => Loc::getMessage("MITUP_AI_CUSTOM_QUERY_CREATE_TIME")
                ]), JSON_UNESCAPED_UNICODE);
            } else {
                // Неуспешный старт: различаем «временную очередь» и финальную ошибку.
                $queryRow = CustomQueryService::getOwnedQueryRow($queryId);
                $actualStatus = $queryRow !== null ? (int)($queryRow['STATUS_ID'] ?? 3) : 3;
                $errors = CustomQueryService::getErrors();
                ob_clean();

                if ($actualStatus === 0 || $actualStatus === 1) {
                    echo json_encode(array_merge($responseData, [
                        'status' => $actualStatus,
                        'message' => Loc::getMessage("MITUP_AI_CUSTOM_QUERY_CREATE_TIME")
                    ]), JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode(array_merge($responseData, [
                        'error' => implode('; ', $errors),
                        'status' => 3 // error
                    ]), JSON_UNESCAPED_UNICODE);
                }
            }
        } catch (\Throwable $e) {
            // Error starting task
            ob_clean();
            echo json_encode(array_merge($responseData, [
                'status' => 3, // error
                'error' => mitupCustomQuerySafeError($e, 'submit_query_start')
            ]), JSON_UNESCAPED_UNICODE);
        }
    } catch (\Throwable $e) {
        ob_clean();
        echo json_encode(['error' => mitupCustomQuerySafeError($e, 'submit_query')], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
if ($includeResult == MODULE_DEMO) {
    echo CMitupAi::GetMessage();
}
?>

<style>
.mitup-custom-query-wrapper {
    display: flex;
    justify-content: space-between;
    margin: 20px 0;
}

.mitup-custom-query-container {
    flex: 1;
    max-width: 800px;
}

.mitup-query-sidebar {
    width: 300px;
    border: 1px solid #e9ecef;
    border-radius: 8px;
    padding: 15px;
    height: fit-content;
    position: sticky;
    top: 20px;
}

.mitup-sidebar-header h3 {
    margin: 0 0 15px 0;
    font-size: 16px;
    color: #333;
    font-weight: 600;
}

.mitup-tabs-container {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.mitup-tab {
    background: white;
    border: 1px solid #e9ecef;
    border-radius: 6px;
    padding: 12px;
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.mitup-tab:hover {
    background: #e3f2fd;
    border-color: #2196f3;
    transform: translateX(2px);
}

.mitup-tab.active {
    background: #e3f2fd;
    border-color: #2196f3;
    box-shadow: 0 2px 8px rgba(33, 150, 243, 0.2);
}

.mitup-tab-create {
    background: #f0f8ff;
    border-color: #2196f3;
    font-weight: 600;
}

.mitup-tab-create:hover {
    background: #e3f2fd;
    transform: translateX(2px);
}

.mitup-tab-content {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.mitup-tab-actions {
    display: flex;
    align-items: center;
    align-self: center;
    gap: 8px;
    flex-shrink: 0;
    margin-left: 8px;
}

.mitup-tab-icon {
    font-size: 18px;
    font-weight: bold;
    color: #2196f3;
    margin-bottom: 4px;
}

.mitup-tab-text {
    font-size: 14px;
    color: #2196f3;
    font-weight: 600;
}

.mitup-tab-query {
    font-size: 13px;
    color: #333;
    font-weight: 500;
    margin-bottom: 4px;
    line-height: 1.3;
}

.mitup-tab-result {
    font-size: 12px;
    color: #666;
    line-height: 1.2;
    opacity: 0.8;
}

.mitup-tab-loading {
    display: flex;
    align-items: center;
    opacity: 1;
}

.mitup-tab-delete {
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: #ff4444;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: bold;
    line-height: 1;
    cursor: pointer;
    opacity: 0;
    transition: all 0.2s ease;
    flex-shrink: 0;
}

.mitup-tab-stop {
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: #ff9800;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 9px;
    line-height: 1;
    cursor: pointer;
    opacity: 0;
    transition: all 0.2s ease;
    flex-shrink: 0;
}

.mitup-tab:hover .mitup-tab-stop {
    opacity: 1;
}

.mitup-tab-stop.disabled {
    background: #ccc !important;
    cursor: not-allowed !important;
    pointer-events: none;
}

.mitup-tab:hover .mitup-tab-delete {
    opacity: 1;
}

.mitup-tab-delete:hover {
    background: #cc0000;
}

.mitup-tab-delete.disabled {
    background: #ccc !important;
    cursor: not-allowed !important;
    pointer-events: none;
}

.mitup-tab.processing-blocked {
    opacity: 0.6;
    cursor: not-allowed;
    pointer-events: none;
}

.mitup-tab.processing-blocked:hover {
    background: white;
    border-color: #e9ecef;
    transform: none;
}

.mitup-tab-create.processing-blocked {
    opacity: 0.6;
    cursor: not-allowed;
    pointer-events: none;
}

.mitup-tab-create.processing-blocked:hover {
    background: #f0f8ff;
    transform: none;
}

.ui-form-row {
    margin-bottom: 20px;
}

.mitup-ai-option-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}

.mitup-ai-option-row--interactive:not(.mitup-ai-option-row--disabled) {
    cursor: pointer;
}

.ui-form-row.mitup-ai-option-row.mitup-ai-option-row--interactive {
    margin-bottom: 12px;
}

.mitup-ai-option-row--disabled {
    cursor: not-allowed;
}

.mitup-ai-option-row--processing-locked {
    pointer-events: none;
    opacity: 0.75;
    cursor: not-allowed;
}

.mitup-ai-option-label-wrap {
    display: flex;
    align-items: center;
    gap: 4px;
    flex: 1;
    min-width: 0;
}

.mitup-ai-option-label {
    margin: 0;
    padding: 0;
}

.mitup-option-toggle {
    position: relative;
    display: inline-flex;
    align-items: center;
    width: 34px;
    height: 18px;
    flex-shrink: 0;
    cursor: pointer;
    user-select: none;
}

.mitup-option-toggle-input {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
    margin: 0;
}

.mitup-option-toggle-slider {
    position: absolute;
    inset: 0;
    background: #c5cdd8;
    border-radius: 18px;
    transition: background-color 0.2s ease;
}

.mitup-option-toggle-slider::before {
    content: "";
    position: absolute;
    width: 14px;
    height: 14px;
    left: 2px;
    top: 2px;
    background: #fff;
    border-radius: 50%;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
    transition: transform 0.2s ease;
}

.mitup-option-toggle-input:checked + .mitup-option-toggle-slider {
    background: #1976d2;
}

.mitup-option-toggle-input:checked + .mitup-option-toggle-slider::before {
    transform: translateX(16px);
}

.mitup-option-toggle--disabled {
    cursor: not-allowed;
}

.mitup-option-toggle--disabled .mitup-option-toggle-slider {
    opacity: 0.55;
}

.mitup-ai-option-row--disabled .mitup-ai-option-label {
    color: #828b95;
}

.mitup-result-container {
    margin-top: 30px;
    display: none;
}

.mitup-loading {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
    color: #767676;
    font-size: 14px;
}

.mitup-result-textarea {
    min-height: 200px !important;
    font-family: 'Courier New', monospace !important;
    background-color: #f8f9fa !important;
    position: relative;
}

.mitup-loading-spinner {
    display: inline-block;
}

.mitup-copy-button {
    position: absolute;
    top: 10px;
    right: 20px;
    background: #007bff;
    color: white;
    border: none;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
    cursor: pointer;
    z-index: 10;
    opacity: 0.8;
    transition: opacity 0.2s;
}

#result_text {
    opacity: 1;
}

.mitup-copy-button:hover {
    opacity: 1;
}

.mitup-copy-button.copied {
    background: #28a745;
}

.mitup-result-wrapper {
    position: relative;
}

.mitup-query-textarea {
    overflow: hidden;
    height: auto;
    min-height: auto;
    max-height: 265px;
}

#query_text {
    resize: vertical;
    min-height: 65px;
    overflow-y: auto;
    max-height: 265px;
}

#result_text {
    resize: vertical;
    padding-right: 100px;
    max-height: 490px;
}

.adm-workarea-page {
    height: -webkit-fill-available;
    overflow: auto;
}
</style>

<div class="mitup-custom-query-wrapper">
    <div class="mitup-custom-query-container">
        <form id="customQueryForm">
        <div class="ui-form-row">
            <div class="ui-form-label">
                <div class="ui-ctl-label-text"><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_MODEL")?></div>
            </div>
            <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-w100">
                <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                <select id="model_select" name="model" class="ui-ctl-element" required>
                    <option value=""><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SELECT_MODEL")?></option>
                    <?php foreach ($models as $key => $name): ?>
                        <option value="<?=htmlspecialchars((string)$name)?>"><?=htmlspecialchars((string)$name)?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <label class="ui-form-row mitup-ai-option-row mitup-ai-option-row--interactive" for="mitup_custom_thinking" id="mitup-custom-thinking-row">
            <span class="mitup-ai-option-label-wrap">
                <span class="ui-ctl-label-text mitup-ai-option-label"><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_THINKING")?></span>
                <span class="ui-hint" data-hint="<?=htmlspecialcharsbx(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_THINKING_HINT"))?>" data-hint-html></span>
            </span>
            <span class="mitup-option-toggle">
                <input type="checkbox" class="mitup-option-toggle-input" id="mitup_custom_thinking">
                <span class="mitup-option-toggle-slider" aria-hidden="true"></span>
            </span>
        </label>

        <label class="ui-form-row mitup-ai-option-row mitup-ai-option-row--interactive" for="mitup_custom_web_search" id="mitup-custom-web-search-row">
            <span class="mitup-ai-option-label-wrap">
                <span class="ui-ctl-label-text mitup-ai-option-label"><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_WEB_SEARCH")?></span>
                <span class="ui-hint" data-hint="<?=htmlspecialcharsbx(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_WEB_SEARCH_HINT"))?>" data-hint-html></span>
            </span>
            <span class="mitup-option-toggle">
                <input type="checkbox" class="mitup-option-toggle-input" id="mitup_custom_web_search">
                <span class="mitup-option-toggle-slider" aria-hidden="true"></span>
            </span>
        </label>

        <div class="ui-form-row">
            <div class="ui-form-label">
                <div class="ui-ctl-label-text"><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_TEXT")?></div>
            </div>
            <div class="ui-ctl ui-ctl-textarea ui-ctl-w100 mitup-query-textarea">
                <textarea id="query_text" name="query" class="ui-ctl-element" placeholder="<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_PLACEHOLDER")?>" required></textarea>
            </div>
        </div>

        <div class="ui-form-row">
            <button type="submit" id="submitButton" class="ui-btn ui-btn-primary">
                <?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SUBMIT")?>
            </button>
            <div class="adm-info-message-wrap">
                <div class="adm-info-message adm-info-message-mitup-ai">При нажатии кнопки "отправить запрос" будет выполнено обращение к API с запросом на единичную генерацию</a>
                </div>
            </div>
            <div id="formLoadingIndicator" class="mitup-loading" style="display: none; margin-top: 10px;">
                <div class="mitup-loading-spinner">
                    <svg style="width:20px;height:20px;" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="4" cy="12" r="1.5">
                            <animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/>
                        </circle>
                        <circle cx="12" cy="12" r="3">
                            <animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/>
                        </circle>
                        <circle cx="20" cy="12" r="1.5">
                            <animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/>
                        </circle>
                    </svg>
                </div>
                <span><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_CREATE_TIME")?></span>
            </div>
        </div>
    </form>

    <div id="resultContainer" class="mitup-result-container">
        <div id="loadingIndicator" class="mitup-loading" style="display: none;">
            <div class="mitup-loading-spinner">
                <svg style="width:24px;height:24px;" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="4" cy="12" r="1.5">
                        <animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/>
                    </circle>
                    <circle cx="12" cy="12" r="3">
                        <animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/>
                    </circle>
                    <circle cx="20" cy="12" r="1.5">
                        <animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/>
                    </circle>
                </svg>
            </div>
            <span><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_CREATE_TIME")?></span>
        </div>

        <div id="resultSection" style="display: none;">
            <div class="ui-form-row">
                <div class="ui-form-label">
                    <div class="ui-ctl-label-text"><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_RESULT")?></div>
                </div>
                <div class="ui-ctl ui-ctl-textarea ui-ctl-w100">
                    <div class="mitup-result-wrapper">
                        <textarea id="result_text" class="ui-ctl-element mitup-result-textarea" readonly></textarea>
                        <button type="button" id="copyButton" class="mitup-copy-button" style="display: none;"><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_COPY_BUTTON")?></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </div>
    
    <!-- Sidebar with query history tabs -->
    <div class="mitup-query-sidebar">
        <div class="mitup-sidebar-header">
            <h3><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_HISTORY_TITLE")?></h3>
        </div>
        <div class="mitup-tabs-container">
            <div class="mitup-tab mitup-tab-create" data-action="create">
                <div class="mitup-tab-content">
                    <div class="mitup-tab-icon">+</div>
                    <div class="mitup-tab-text"><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_CREATE_NEW")?></div>
                </div>
            </div>
            <div class="mitup-tabs-list" id="queriesTabsList">
                <?php foreach ($queriesHistory as $index => $query): ?>
                <div class="mitup-tab" data-query-id="<?= $query['id'] ?>" data-model="<?= htmlspecialchars((string)($query['model'] ?? '')) ?>" data-query-text="<?= htmlspecialchars((string)($query['query_text'] ?? '')) ?>" data-result-text="<?= htmlspecialchars((string)($query['result_text'] ?? '')) ?>" data-status="<?= $query['status_id'] ?>">
                    <div class="mitup-tab-content">
                        <div class="mitup-tab-query"><?= htmlspecialchars(mb_substr((string)($query['query_text'] ?? ''), 0, 50)) ?><?= mb_strlen((string)($query['query_text'] ?? '')) > 50 ? '...' : '' ?></div>
                        <?php if ((int)$query['status_id'] === 0 || (int)$query['status_id'] === 1): ?>
                        <div class="mitup-tab-result mitup-tab-loading">
                            <svg style="width:16px;height:16px;flex-shrink:0;" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <circle cx="4" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle>
                                <circle cx="12" cy="12" r="3"><animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/></circle>
                                <circle cx="20" cy="12" r="1.5"><animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/></circle>
                            </svg>
                            <span style="margin-left:8px;font-size:12px;color:#666;"><?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_CREATE_TIME")?></span>
                        </div>
                        <?php else: ?>
                        <div class="mitup-tab-result"><?= htmlspecialchars(mb_substr($query['result_text'] ?? '', 0, 30)) ?><?= mb_strlen($query['result_text'] ?? '') > 30 ? '...' : '' ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="mitup-tab-actions">
                        <div class="mitup-tab-stop" data-query-id="<?= $query['id'] ?>" title="<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_STOP_BUTTON")?>">■</div>
                        <div class="mitup-tab-delete" data-query-id="<?= $query['id'] ?>">×</div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
// LocalStorage keys
const STORAGE_KEY = 'mitup_ai_custom_query';
const PENDING_QUERY_KEY = 'mitup_ai_pending_query';

// Status constants
const STATUS_PROCESSING = 0;
const STATUS_IN_PROGRESS = 1;
const STATUS_COMPLETED = 2;
const STATUS_ERROR = 3;
const STATUS_STOPPED = 4;

const MITUP_CUSTOM_QUERY_SESSID = <?= \CUtil::PhpToJSObject(bitrix_sessid()) ?>;
const TAB_LOADING_LABEL = <?= \CUtil::PhpToJSObject(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_CREATE_TIME")) ?>;
const MSG_QUERY_FAILED = <?= \CUtil::PhpToJSObject(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_QUERY_FAILED")) ?>;
const MSG_STOPPED = <?= \CUtil::PhpToJSObject(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_STOPPED")) ?>;
const MSG_AI_OPTION_UNSUPPORTED = <?= \CUtil::PhpToJSObject(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_AI_OPTION_UNSUPPORTED")) ?>;
const lastQuery = <?= $lastQueryJs !== null ? \CUtil::PhpToJSObject($lastQueryJs) : 'null' ?>;
const mitupAllModels = <?= \CUtil::PhpToJSObject($allModels) ?>;

function normalizeModelCapability(value) {
    if (value === true || value === 'true' || value === 1 || value === '1') {
        return true;
    }
    if (value === false || value === 'false' || value === 0 || value === '0') {
        return false;
    }
    return null;
}

function syncModelAiOptionToggleUi(row, checkbox, capability) {
    const toggle = checkbox?.closest('.mitup-option-toggle');
    const capabilityState = normalizeModelCapability(capability);
    const isUnsupported = capabilityState === null;

    if (toggle) {
        toggle.classList.toggle('mitup-option-toggle--disabled', !!checkbox.disabled);
        if (checkbox.disabled && isUnsupported) {
            toggle.setAttribute('title', MSG_AI_OPTION_UNSUPPORTED);
        } else {
            toggle.removeAttribute('title');
        }
    }
    if (row) {
        row.classList.toggle('mitup-ai-option-row--disabled', !!checkbox.disabled);
    }
}

function applyModelAiOptionToggle(row, checkbox, capability, resetChecked) {
    if (!row || !checkbox) {
        return;
    }

    row.style.display = '';

    const state = normalizeModelCapability(capability);
    if (state === true) {
        checkbox.checked = true;
        checkbox.disabled = true;
        syncModelAiOptionToggleUi(row, checkbox, capability);
        return;
    }

    if (state === false) {
        if (resetChecked) {
            checkbox.checked = false;
        }
        checkbox.disabled = false;
        syncModelAiOptionToggleUi(row, checkbox, capability);
        return;
    }

    checkbox.checked = false;
    checkbox.disabled = true;
    syncModelAiOptionToggleUi(row, checkbox, capability);
}

let mitupCustomQueryLastModelForAiOptions = null;

function getCustomQuerySelectedModelData() {
    const modelSelect = document.getElementById('model_select');
    if (!modelSelect || !modelSelect.value) {
        return null;
    }

    if (!Array.isArray(mitupAllModels) || mitupAllModels.length === 0) {
        return { output_name: modelSelect.value };
    }

    return mitupAllModels.find(model => model.output_name === modelSelect.value) || { output_name: modelSelect.value };
}

function updateCustomQueryModelAiOptionsVisibility() {
    const thinkingRow = document.getElementById('mitup-custom-thinking-row');
    const webSearchRow = document.getElementById('mitup-custom-web-search-row');
    const thinkingCheckbox = document.getElementById('mitup_custom_thinking');
    const webSearchCheckbox = document.getElementById('mitup_custom_web_search');
    const modelSelect = document.getElementById('model_select');
    const modelData = getCustomQuerySelectedModelData();
    const currentModel = modelSelect?.value || '';
    const resetChecked = currentModel !== mitupCustomQueryLastModelForAiOptions;
    mitupCustomQueryLastModelForAiOptions = currentModel;

    if (!thinkingRow || !webSearchRow) {
        return;
    }

    const thinkingCapability = modelData && Object.prototype.hasOwnProperty.call(modelData, 'thinking')
        ? modelData.thinking
        : null;
    const webSearchCapability = modelData && Object.prototype.hasOwnProperty.call(modelData, 'web_search')
        ? modelData.web_search
        : null;

    applyModelAiOptionToggle(thinkingRow, thinkingCheckbox, thinkingCapability, resetChecked);
    applyModelAiOptionToggle(webSearchRow, webSearchCheckbox, webSearchCapability, resetChecked);

    if (typeof BX !== 'undefined' && BX.UI && BX.UI.Hint) {
        BX.UI.Hint.init();
    }
}

function resolveModelAiOptionValue(capability, checkbox) {
    const state = normalizeModelCapability(capability);
    if (state === null) {
        return undefined;
    }
    if (state === true) {
        return true;
    }
    return !!checkbox?.checked;
}

function getCustomQueryModelAiOptionsFromForm() {
    const modelSelect = document.getElementById('model_select');
    const modelData = getCustomQuerySelectedModelData();
    const result = {};

    if (!modelSelect?.value || !modelData) {
        return result;
    }

    const thinking = resolveModelAiOptionValue(
        modelData.thinking,
        document.getElementById('mitup_custom_thinking')
    );
    if (thinking !== undefined) {
        result.thinking = thinking;
    }

    const webSearch = resolveModelAiOptionValue(
        modelData.web_search,
        document.getElementById('mitup_custom_web_search')
    );
    if (webSearch !== undefined) {
        result.web_search = webSearch;
    }

    return result;
}

// Flag to prevent duplicate status requests
let isPollingInProgress = false;
let currentPollingQueryId = null;
let pollTimeoutId = null; // Store timeout ID to clear it if needed

// Centralized function to stop polling
function stopPolling() {
    isPollingInProgress = false;
    currentPollingQueryId = null;
    if (pollTimeoutId) {
        clearTimeout(pollTimeoutId);
        pollTimeoutId = null;
    }
}

// Centralized function to handle query completion (status 2 or 3)
function handleQueryComplete(queryId, result, status, errorMessage) {
    // Stop polling immediately
    stopPolling();
    clearPendingQuery();
    hideLoadingState();
    
    // Update tab with result
    updateTabWithResult(queryId, result || '', status);
    
    // Unblock form
    unblockForm();
    
    // Show result or error in UI if this is the active tab
    if (currentActiveTab == String(queryId)) {
        if (status === STATUS_COMPLETED && result) {
            showResult(result);
        } else if (status === STATUS_ERROR || status === STATUS_STOPPED) {
            showError(errorMessage || '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_QUERY_FAILED")?>');
        }
    }
}

// Centralized function to start polling for a query
function startPollingForQuery(queryId, model, queryText) {
    // Prevent duplicate polling
    if (isPollingInProgress && currentPollingQueryId === queryId) {
        return;
    }
    
    // If polling different query, stop it first
    if (isPollingInProgress && currentPollingQueryId !== queryId) {
        stopPolling();
    }
    
    // Block form and show loading
    blockForm();
    showLoadingState();
    processingTabId = queryId;
    updateTabsVisualState();
    
    // Save as pending
    savePendingQuery(queryId, model, queryText);
    
    // Start polling
    checkPendingQuery();
}

// Get user-friendly error message for HTTP status
function getHttpErrorMessage(statusCode) {
    switch(statusCode) {
        case 400:
            return '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_HTTP_400")?>';
        case 404:
            return '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_HTTP_404")?>';
        case 429:
            return '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_HTTP_429")?>';
        case 500:
            return '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_HTTP_500")?>';
        default:
            return '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_HTTP_UNKNOWN")?>'.replace('#CODE#', statusCode);
    }
}

function appendCustomQuerySessid(formData) {
    formData.append('sessid', MITUP_CUSTOM_QUERY_SESSID);
    return formData;
}

function fetchCustomQueryStatus(queryId, tryStart) {
    const formData = appendCustomQuerySessid(new FormData());
    formData.append('action', 'check_status');
    formData.append('query_id', String(queryId));
    if (tryStart) {
        formData.append('try_start', '1');
    }

    return fetch(window.location.href, {
        method: 'POST',
        body: formData
    }).then(response => {
        const contentType = response.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
            throw new Error('Expected JSON response, got: ' + contentType);
        }

        if (!response.ok) {
            const tab = document.querySelector(`[data-query-id="${queryId}"]`);
            const tabStatus = tab ? parseInt(tab.getAttribute('data-status'), 10) : null;
            if (response.status === 404 && (tabStatus === STATUS_PROCESSING || tabStatus === STATUS_IN_PROGRESS)) {
                return { status: STATUS_IN_PROGRESS };
            }
            throw new Error(getHttpErrorMessage(response.status));
        }

        return response.json();
    });
}

function truncateDisplayText(text, maxLen) {
    const value = String(text ?? '');
    return value.length > maxLen ? value.substring(0, maxLen) + '...' : value;
}

function appendTabLoadingResult(parent) {
    const resultDiv = document.createElement('div');
    resultDiv.className = 'mitup-tab-result mitup-tab-loading';
    resultDiv.innerHTML = `
        <svg style="width:16px;height:16px;flex-shrink: 0;" fill="#767676FF" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <circle cx="4" cy="12" r="1.5">
                <animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/>
            </circle>
            <circle cx="12" cy="12" r="3">
                <animate attributeName="r" dur="0.75s" values="3;1.5;3" repeatCount="indefinite"/>
            </circle>
            <circle cx="20" cy="12" r="1.5">
                <animate attributeName="r" dur="0.75s" values="1.5;3;1.5" repeatCount="indefinite"/>
            </circle>
        </svg>`;
    const span = document.createElement('span');
    span.style.marginLeft = '8px';
    span.style.fontSize = '12px';
    span.style.color = '#666';
    span.textContent = TAB_LOADING_LABEL;
    resultDiv.appendChild(span);
    parent.appendChild(resultDiv);
}

// Save form data to localStorage
function saveFormData() {
    const aiOptions = getCustomQueryModelAiOptionsFromForm();
    const formData = {
        model: document.getElementById('model_select').value,
        query: document.getElementById('query_text').value,
        thinking: aiOptions.thinking,
        web_search: aiOptions.web_search,
        timestamp: Date.now()
    };
    localStorage.setItem(STORAGE_KEY, JSON.stringify(formData));
}

// Load form data from localStorage
function loadFormData() {
    const saved = localStorage.getItem(STORAGE_KEY);
    if (saved) {
        try {
            const formData = JSON.parse(saved);
            document.getElementById('model_select').value = formData.model || '';
            updateCustomQueryModelAiOptionsVisibility();
            document.getElementById('query_text').value = formData.query || '';
            if (typeof formData.thinking === 'boolean') {
                const thinkingCheckbox = document.getElementById('mitup_custom_thinking');
                if (thinkingCheckbox && !thinkingCheckbox.disabled) {
                    thinkingCheckbox.checked = formData.thinking;
                }
            }
            if (typeof formData.web_search === 'boolean') {
                const webSearchCheckbox = document.getElementById('mitup_custom_web_search');
                if (webSearchCheckbox && !webSearchCheckbox.disabled) {
                    webSearchCheckbox.checked = formData.web_search;
                }
            }
        } catch (e) {
            console.error('Error loading form data:', e);
        }
    }
}

// Save pending query info
function savePendingQuery(queryId, model, queryText) {
    const pendingData = {
        query_id: queryId,
        model: model,
        query_text: queryText,
        timestamp: Date.now()
    };
    localStorage.setItem(PENDING_QUERY_KEY, JSON.stringify(pendingData));
}

// Clear pending query
function clearPendingQuery() {
    localStorage.removeItem(PENDING_QUERY_KEY);
}

// Check query status once (for queries that are processing but not in pending)
function checkQueryStatusOnce(queryId, model, queryText) {
    // Prevent duplicate requests
    if (isPollingInProgress && currentPollingQueryId === queryId) {
        return;
    }
    
    // Set flag temporarily
    const wasPolling = isPollingInProgress;
    const previousQueryId = currentPollingQueryId;
    isPollingInProgress = true;
    currentPollingQueryId = queryId;
    
    fetchCustomQueryStatus(queryId, true)
    .then(data => {
        if (data.error) {
            // Check if this is a temporary error (query not found right after creation)
            // We don't have timestamp here, but if status is still processing, it's likely temporary
            const tab = document.querySelector(`[data-query-id="${queryId}"]`);
            const tabStatus = tab ? parseInt(tab.getAttribute('data-status')) : null;
            const errorLower = (data.error || '').toLowerCase();
            const isTemporaryError = (errorLower.includes('не найден') || errorLower.includes('not found')) && 
                                     (tabStatus === STATUS_PROCESSING || tabStatus === STATUS_IN_PROGRESS);
            
            if (isTemporaryError) {
                // Temporary error, save as pending and continue polling
                savePendingQuery(queryId, model, queryText);
                checkPendingQuery();
                return;
            }
            
            // Final error, stop polling
            updateTabWithResult(queryId, '', STATUS_ERROR);
            if (currentActiveTab === queryId) {
                showError(data.error);
                unblockForm();
            }
            return;
        }
        
        if (data.status === STATUS_COMPLETED) {
            // updateTabWithResult will reset processingTabId and unblock form
            updateTabWithResult(queryId, data.result, STATUS_COMPLETED);
            if (currentActiveTab === queryId) {
                if (data.result) {
                    showResult(data.result);
                }
            }
        } else if (data.status === STATUS_ERROR) {
            // updateTabWithResult will reset processingTabId and unblock form
            updateTabWithResult(queryId, '', STATUS_ERROR);
            if (currentActiveTab === queryId) {
                showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_QUERY_FAILED")?>');
            }
        } else if (data.status === STATUS_STOPPED) {
            updateTabWithResult(queryId, MSG_STOPPED, STATUS_STOPPED);
            if (currentActiveTab === queryId) {
                showError(MSG_STOPPED);
                unblockForm();
            }
        } else {
            // Still processing, save as pending and start polling
            // Reset flag before starting new polling
            isPollingInProgress = wasPolling;
            currentPollingQueryId = previousQueryId;
            savePendingQuery(queryId, model, queryText);
            // DO NOT hide loading state - query is still processing
            checkPendingQuery();
        }
    })
    .catch(error => {
        console.error('Error checking query status:', error);
        // Reset flag
        isPollingInProgress = wasPolling;
        currentPollingQueryId = previousQueryId;
        // Don't clear loading state on network error, might be temporary
    });
}

// Check pending query status (used when returning to page)
function checkPendingQuery() {
    const pending = localStorage.getItem(PENDING_QUERY_KEY);
    if (!pending) {
        return;
    }
    
    try {
        const pendingData = JSON.parse(pending);
        const queryId = pendingData.query_id;
        const tabStatus = getTabStatusByQueryId(queryId);

        if (tabStatus === STATUS_COMPLETED) {
            const tab = document.querySelector(`[data-query-id="${queryId}"]`);
            handleQueryComplete(queryId, tab?.getAttribute('data-result-text') || '', STATUS_COMPLETED);
            return;
        }

        if (tabStatus === STATUS_ERROR || tabStatus === STATUS_STOPPED) {
            stopPolling();
            clearPendingQuery();
            unblockForm();
            return;
        }
        
        // If already polling this exact query, don't start another
        if (isPollingInProgress && currentPollingQueryId === queryId) {
            return;
        }
        
        // If polling different query, reset flags to start new polling
        if (isPollingInProgress && currentPollingQueryId !== queryId) {
            isPollingInProgress = false;
            currentPollingQueryId = null;
        }
        
        // Check if timeout exceeded (5 minutes)
        if (Date.now() - pendingData.timestamp > 5 * 60 * 1000) {
            clearPendingQuery();
            unblockForm();
            // Update tab with timeout error if exists
            const tab = document.querySelector(`[data-query-id="${queryId}"]`);
            if (tab) {
                updateTabWithResult(queryId, '', STATUS_ERROR);
            }
            if (currentActiveTab === queryId) {
                showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_TIMEOUT_ERROR")?>');
            }
            return;
        }
        
        // Always show loading state and block form when starting to check pending query
        showLoadingState();
        blockForm();
        
        // Set as processing tab
        processingTabId = queryId;
        updateTabsVisualState();
        
        // Set polling flag AFTER all setup is done
        isPollingInProgress = true;
        currentPollingQueryId = queryId;
        
        const tryStart = !pendingData.try_start_done;
        fetchCustomQueryStatus(queryId, tryStart)
        .then(data => {
            if (tryStart) {
                pendingData.try_start_done = true;
                localStorage.setItem(PENDING_QUERY_KEY, JSON.stringify(pendingData));
            }
            if (data.error) {
                // Check if this is a temporary error (query not found right after creation)
                const timeSinceCreation = Date.now() - pendingData.timestamp;
                const errorLower = (data.error || '').toLowerCase();
                const isTemporaryError = (errorLower.includes('не найден') || errorLower.includes('not found')) && timeSinceCreation < 30000;
                
                if (isTemporaryError) {
                    // Temporary error, continue polling
                    // Reset flag before next attempt
                    isPollingInProgress = false;
                    pollTimeoutId = setTimeout(checkPendingQuery, 10000);
                    return;
                }
                
                // Final error - use centralized handler
                handleQueryComplete(queryId, '', STATUS_ERROR, data.error);
                return;
            }
            
            if (data.status === STATUS_COMPLETED) {
                // Query completed - use centralized handler
                handleQueryComplete(data.query_id, data.result, STATUS_COMPLETED);
                return; // Stop polling
            } else if (data.status === STATUS_ERROR) {
                // Query failed - use centralized handler
                handleQueryComplete(data.query_id, '', STATUS_ERROR, '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_QUERY_FAILED")?>');
                return; // Stop polling
            } else if (data.status === STATUS_STOPPED) {
                handleQueryComplete(data.query_id, MSG_STOPPED, STATUS_STOPPED, MSG_STOPPED);
                return; // Stop polling
            } else if (data.status === STATUS_IN_PROGRESS || data.status === STATUS_PROCESSING) {
                // Still processing, continue polling every 10 seconds
                // DO NOT hide loading state - query is still processing
                // Reset flag before next attempt
                isPollingInProgress = false;
                pollTimeoutId = setTimeout(checkPendingQuery, 10000);
            } else {
                // Unknown status, but keep polling if timeout not exceeded
                // DO NOT hide loading state - might still be processing
                // Reset flag before next attempt
                isPollingInProgress = false;
                const timeSinceCreation = Date.now() - pendingData.timestamp;
                if (timeSinceCreation <= 5 * 60 * 1000) {
                    pollTimeoutId = setTimeout(checkPendingQuery, 10000);
                } else {
                    // Timeout exceeded - use centralized handler
                    handleQueryComplete(queryId, '', STATUS_ERROR, '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_TIMEOUT_ERROR")?>');
                }
            }
        })
        .catch(error => {
            console.error('Error checking pending query:', error);
            // Continue polling on network error (might be temporary)
            // But check timeout first
            if (Date.now() - pendingData.timestamp > 5 * 60 * 1000) {
                // Timeout exceeded - use centralized handler
                handleQueryComplete(queryId, '', STATUS_ERROR, '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_TIMEOUT_ERROR")?>');
            } else {
                // DO NOT hide loading state - network error might be temporary
                // Reset flag before next attempt
                isPollingInProgress = false;
                pollTimeoutId = setTimeout(checkPendingQuery, 10000);
            }
        });
    } catch (e) {
        console.error('Error parsing pending query data:', e);
        clearPendingQuery();
        // Only hide loading if we're sure there's no active processing query
        const processingTabs = document.querySelectorAll('[data-status="0"], [data-status="1"]');
        if (processingTabs.length === 0) {
            // No processing queries, hide result section
            hideResult();
            unblockForm();
        }
    }
}

function getTabStatusByQueryId(queryId) {
    const tab = document.querySelector(`[data-query-id="${queryId}"]`);
    if (!tab) {
        return null;
    }
    return parseInt(tab.getAttribute('data-status'), 10);
}

function isTerminalQueryStatus(status) {
    return status === STATUS_COMPLETED || status === STATUS_ERROR || status === STATUS_STOPPED;
}

function shouldResumePendingPolling(queryId) {
    const pending = localStorage.getItem(PENDING_QUERY_KEY);
    if (!pending) {
        return false;
    }

    try {
        const pendingData = JSON.parse(pending);
        if (String(pendingData.query_id) !== String(queryId)) {
            return false;
        }
    } catch (e) {
        return false;
    }

    const tabStatus = getTabStatusByQueryId(queryId);
    if (tabStatus === null) {
        return true;
    }

    return tabStatus === STATUS_PROCESSING || tabStatus === STATUS_IN_PROGRESS;
}

// Show loading state
function showLoadingState() {
    const resultContainer = document.getElementById('resultContainer');
    const loadingIndicator = document.getElementById('loadingIndicator');
    const formLoadingIndicator = document.getElementById('formLoadingIndicator');
    const resultSection = document.getElementById('resultSection');
    
    if (!resultContainer || !loadingIndicator) {
        console.error('Loading elements not found');
        return;
    }

    if (currentActiveTab) {
        const activeStatus = getTabStatusByQueryId(currentActiveTab);
        if (isTerminalQueryStatus(activeStatus)) {
            return;
        }
    }
    
    resultContainer.style.display = 'block';
    loadingIndicator.style.display = 'flex';
    if (formLoadingIndicator) formLoadingIndicator.style.display = 'none';
    if (resultSection) resultSection.style.display = 'none';
}

// Hide loading state
function hideLoadingState() {
    const loadingIndicator = document.getElementById('loadingIndicator');
    const formLoadingIndicator = document.getElementById('formLoadingIndicator');
    loadingIndicator.style.display = 'none';
    formLoadingIndicator.style.display = 'none';
}

// Show result
function showResult(result) {
    const resultContainer = document.getElementById('resultContainer');
    const resultSection = document.getElementById('resultSection');
    const resultText = document.getElementById('result_text');
    const copyButton = document.getElementById('copyButton');
    const loadingIndicator = document.getElementById('loadingIndicator');
    const formLoadingIndicator = document.getElementById('formLoadingIndicator');
    
    if (!resultContainer || !resultSection || !resultText) {
        console.error('Result elements not found');
        return;
    }
    
    // Hide loading indicators
    if (loadingIndicator) loadingIndicator.style.display = 'none';
    if (formLoadingIndicator) formLoadingIndicator.style.display = 'none';
    
    // Show result container and section
    resultContainer.style.display = 'block';
    resultSection.style.display = 'block';
    
    // Set result text
    if (result) {
        resultText.value = result;
    }
    
    // Show copy button
    if (copyButton) {
        copyButton.style.display = 'block';
    }
}

// Show error
function showError(error) {
    const resultContainer = document.getElementById('resultContainer');
    const resultSection = document.getElementById('resultSection');
    const resultText = document.getElementById('result_text');
    const copyButton = document.getElementById('copyButton');
    const loadingIndicator = document.getElementById('loadingIndicator');
    const formLoadingIndicator = document.getElementById('formLoadingIndicator');
    
    loadingIndicator.style.display = 'none';
    formLoadingIndicator.style.display = 'none';
    
    resultContainer.style.display = 'block';
    resultSection.style.display = 'block';
    resultText.value = error;
    copyButton.style.display = 'block';
}

function setCustomQueryAiOptionsLocked(locked) {
    const pairs = [
        ['mitup_custom_thinking', 'mitup-custom-thinking-row'],
        ['mitup_custom_web_search', 'mitup-custom-web-search-row']
    ];

    pairs.forEach(([, rowId]) => {
        const row = document.getElementById(rowId);
        if (!row) {
            return;
        }

        row.classList.toggle('mitup-ai-option-row--processing-locked', locked);
        if (locked) {
            row.classList.remove('mitup-ai-option-row--interactive');
        } else {
            row.classList.add('mitup-ai-option-row--interactive');
        }
    });

    if (!locked) {
        updateCustomQueryModelAiOptionsVisibility();
    }
}

// Block form
function blockForm() {
    const submitButton = document.getElementById('submitButton');
    const modelSelect = document.getElementById('model_select');
    const queryTextarea = document.getElementById('query_text');
    
    submitButton.disabled = true;
    submitButton.classList.add('ui-btn-disabled');
    modelSelect.disabled = true;
    queryTextarea.disabled = true;
    setCustomQueryAiOptionsLocked(true);
    
    // Block all delete buttons
    document.querySelectorAll('.mitup-tab-delete').forEach(btn => {
        btn.classList.add('disabled');
    });
}

// Unblock form
function unblockForm() {
    const submitButton = document.getElementById('submitButton');
    const modelSelect = document.getElementById('model_select');
    const queryTextarea = document.getElementById('query_text');
    
    submitButton.disabled = false;
    submitButton.classList.remove('ui-btn-disabled');
    modelSelect.disabled = false;
    queryTextarea.disabled = false;
    setCustomQueryAiOptionsLocked(false);
    
    // Unblock all delete buttons
    document.querySelectorAll('.mitup-tab-delete').forEach(btn => {
        btn.classList.remove('disabled');
    });
    document.querySelectorAll('.mitup-tab-stop').forEach(btn => {
        const tab = btn.closest('.mitup-tab');
        const status = tab ? parseInt(tab.getAttribute('data-status') || '-1', 10) : -1;
        if (status === STATUS_PROCESSING || status === STATUS_IN_PROGRESS) {
            btn.classList.remove('disabled');
        } else {
            btn.classList.add('disabled');
        }
    });
}

window.addEventListener('load', function() {
    // Initialize tabs functionality
    const createTab = document.querySelector('.mitup-tab-create');
    if (createTab) {
        createTab.addEventListener('click', createNewQuery);
    }
    
    // Add event delegation for dynamically created tabs
    const tabsList = document.getElementById('queriesTabsList');
    if (tabsList) {
        
        tabsList.addEventListener('click', function(e) {
            const tab = e.target.closest('.mitup-tab');
            if (tab && !e.target.classList.contains('mitup-tab-delete') && !e.target.classList.contains('mitup-tab-stop')) {
                const queryId = tab.getAttribute('data-query-id');
                const model = tab.getAttribute('data-model');
                const queryText = tab.getAttribute('data-query-text');
                const resultText = tab.getAttribute('data-result-text');
                const status = tab.getAttribute('data-status');
                
                if (queryId) {
                    const query = {
                        id: queryId,
                        model: model,
                        query_text: queryText,
                        result_text: resultText,
                        status_id: parseInt(status)
                    };
                    
                    selectTab(query);
                }
            }
        });
        
        // Add event delegation for delete buttons
        tabsList.addEventListener('click', function(e) {
            if (e.target.classList.contains('mitup-tab-delete')) {
                e.stopPropagation();
                
                // Check if button is disabled
                if (e.target.classList.contains('disabled')) {
                    return;
                }
                
                const queryId = e.target.getAttribute('data-query-id');
                
                if (processingTabId && processingTabId === queryId) {
                    return;
                }
                
                if (queryId) {
                    deleteQuery(parseInt(queryId));
                }
            }
        });

        tabsList.addEventListener('click', function(e) {
            if (e.target.classList.contains('mitup-tab-stop')) {
                e.stopPropagation();
                if (e.target.classList.contains('disabled')) {
                    return;
                }
                const queryId = e.target.getAttribute('data-query-id');
                if (queryId) {
                    stopQuery(parseInt(queryId));
                }
            }
        });
    }
    
    if (lastQuery) {
        document.getElementById('model_select').value = lastQuery.model || '';
        updateCustomQueryModelAiOptionsVisibility();
        document.getElementById('query_text').value = lastQuery.query_text || '';
        const lastQueryTab = document.querySelector(`[data-query-id="${lastQuery.id}"]`);
        if (lastQueryTab) {
            selectTab({
                id: String(lastQuery.id),
                model: lastQuery.model,
                query_text: lastQuery.query_text,
                result_text: lastQuery.result_text,
                status_id: parseInt(lastQuery.status_id, 10)
            });
            if (parseInt(lastQuery.status_id, 10) === STATUS_COMPLETED && lastQuery.result_text) {
                // Result is ready, show it
                // Use setTimeout to ensure DOM is ready
                setTimeout(() => {
                    showResult(lastQuery.result_text);
                }, 100);
            } else if (parseInt(lastQuery.status_id, 10) === STATUS_ERROR) {
                showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_PREVIOUS_FAILED")?>');
            } else if (parseInt(lastQuery.status_id, 10) === STATUS_STOPPED) {
                showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_STOPPED")?>');
            } else if (parseInt(lastQuery.status_id, 10) === STATUS_PROCESSING || parseInt(lastQuery.status_id, 10) === STATUS_IN_PROGRESS) {
                // Query is still processing - use centralized function to start polling
                startPollingForQuery(String(lastQuery.id), lastQuery.model, lastQuery.query_text);
            }
        }
    }
    else {
    (function activateFirstServerTab() {
        const firstTab = document.querySelector('#queriesTabsList .mitup-tab');
        if (firstTab) {
            const query = {
                id: firstTab.getAttribute('data-query-id'),
                model: firstTab.getAttribute('data-model'),
                query_text: firstTab.getAttribute('data-query-text'),
                result_text: firstTab.getAttribute('data-result-text') || '',
                status_id: parseInt(firstTab.getAttribute('data-status'), 10)
            };
            selectTab(query);
            if (query.status_id === STATUS_COMPLETED && query.result_text) {
                // Result is ready, show it
                // Use setTimeout to ensure DOM is ready
                setTimeout(() => {
                    showResult(query.result_text);
                }, 100);
            } else if (query.status_id === STATUS_ERROR) {
                showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_PREVIOUS_FAILED")?>');
            } else if (query.status_id === STATUS_STOPPED) {
                showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_STOPPED")?>');
            } else if (query.status_id === STATUS_PROCESSING || query.status_id === STATUS_IN_PROGRESS) {
                // Query is still processing - block form and start polling
                blockForm();
                showLoadingState();
                processingTabId = query.id;
                updateTabsVisualState();
                
                // Reset polling flags to ensure fresh start
                isPollingInProgress = false;
                currentPollingQueryId = null;
                
                // Save as pending if not already there
                const pending = localStorage.getItem(PENDING_QUERY_KEY);
                let needToSavePending = true;
                if (pending) {
                    try {
                        const pendingData = JSON.parse(pending);
                        if (pendingData.query_id == query.id) {
                            needToSavePending = false;
                        }
                    } catch (e) {
                        // Ignore parsing errors
                    }
                }
                if (needToSavePending) {
                    savePendingQuery(query.id, query.model, query.query_text);
                }
                
                // Start polling immediately
                checkPendingQuery();
            }
        } else {
            loadFormData();
        }
    })();
    }
    
    // Check for pending queries on page load
    // This will handle cases where query is still processing but not in localStorage
    setTimeout(() => {
        // First, check if any tab is in processing state (status 0 or 1)
        const processingTabs = Array.from(document.querySelectorAll('#queriesTabsList .mitup-tab[data-status="0"], #queriesTabsList .mitup-tab[data-status="1"]'));
        if (processingTabs.length > 0) {
            // Found processing tabs - block form and start polling
            blockForm();
            showLoadingState();
            
            // Use the first processing tab (or the one from pending if exists)
            const pending = localStorage.getItem(PENDING_QUERY_KEY);
            let queryId, model, queryText;
            
            if (pending) {
                try {
                    const pendingData = JSON.parse(pending);
                    const pendingTab = document.querySelector(`[data-query-id="${pendingData.query_id}"]`);
                    if (pendingTab) {
                        const tabStatus = parseInt(pendingTab.getAttribute('data-status'));
                        // If status is still processing, use this query
                        if (tabStatus === STATUS_PROCESSING || tabStatus === STATUS_IN_PROGRESS) {
                            queryId = pendingData.query_id;
                            model = pendingData.model;
                            queryText = pendingData.query_text;
                        } else if (tabStatus === STATUS_COMPLETED) {
                            // Query completed, clear pending and show result
                            clearPendingQuery();
                            unblockForm();
                            const resultText = pendingTab.getAttribute('data-result-text');
                            if (resultText && currentActiveTab === pendingData.query_id) {
                                showResult(resultText);
                            }
                            return;
                        } else if (tabStatus === STATUS_STOPPED) {
                            clearPendingQuery();
                            unblockForm();
                            return;
                        }
                    }
                } catch (e) {
                    console.error('Error parsing pending query on load:', e);
                    clearPendingQuery();
                }
            }
            
            // If no pending query or it's not valid, use first processing tab
            if (!queryId) {
                const firstProcessingTab = processingTabs[0];
                queryId = firstProcessingTab.getAttribute('data-query-id');
                model = firstProcessingTab.getAttribute('data-model');
                queryText = firstProcessingTab.getAttribute('data-query-text');
            }
            
            if (queryId && model && queryText && shouldResumePendingPolling(queryId)) {
                // Set as processing tab
                processingTabId = queryId;
                updateTabsVisualState();
                
                // Reset polling flags to ensure fresh start
                isPollingInProgress = false;
                currentPollingQueryId = null;
                
                // Save as pending and start polling
                savePendingQuery(queryId, model, queryText);
                
                // Start polling immediately
                checkPendingQuery();
            }
        } else {
            // No processing tabs, check if there's old pending query to clean up
            const pending = localStorage.getItem(PENDING_QUERY_KEY);
            if (pending) {
                try {
                    const pendingData = JSON.parse(pending);
                    const pendingTab = document.querySelector(`[data-query-id="${pendingData.query_id}"]`);
                    if (!pendingTab) {
                        // Tab not found, might be old pending query, clear it
                        clearPendingQuery();
                    } else {
                        const tabStatus = parseInt(pendingTab.getAttribute('data-status'));
                        if (tabStatus === STATUS_COMPLETED) {
                            // Query completed, clear pending
                            clearPendingQuery();
                            const resultText = pendingTab.getAttribute('data-result-text');
                            if (resultText && currentActiveTab === pendingData.query_id) {
                                showResult(resultText);
                            }
                        } else if (tabStatus === STATUS_ERROR || tabStatus === STATUS_STOPPED) {
                            // Query failed, clear pending
                            clearPendingQuery();
                        }
                    }
                } catch (e) {
                    console.error('Error parsing pending query on load:', e);
                    clearPendingQuery();
                }
            }
        }
    }, 200);
    
    // Resume polling when page becomes visible again (user returns to tab)
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
            const pending = localStorage.getItem(PENDING_QUERY_KEY);
            if (pending) {
                try {
                    const pendingData = JSON.parse(pending);
                    if (!shouldResumePendingPolling(pendingData.query_id)) {
                        if (isTerminalQueryStatus(getTabStatusByQueryId(pendingData.query_id))) {
                            clearPendingQuery();
                            unblockForm();
                        }
                        return;
                    }
                    // Check if timeout not exceeded
                    if (Date.now() - pendingData.timestamp <= 5 * 60 * 1000) {
                        checkPendingQuery();
                    } else {
                        // Timeout exceeded, clear pending query
                        clearPendingQuery();
                        unblockForm();
                        // Check if this is the active tab and show error
                        const tab = document.querySelector(`[data-query-id="${pendingData.query_id}"]`);
                        if (tab && currentActiveTab === pendingData.query_id) {
                            showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_TIMEOUT_ERROR")?>');
                        }
                    }
                } catch (e) {
                    console.error('Error parsing pending query on visibility change:', e);
                }
            }
        }
    });
    
    // Also check on window focus (when user switches back to tab)
    window.addEventListener('focus', function() {
        const pending = localStorage.getItem(PENDING_QUERY_KEY);
        if (pending) {
            try {
                const pendingData = JSON.parse(pending);
                if (!shouldResumePendingPolling(pendingData.query_id)) {
                    if (isTerminalQueryStatus(getTabStatusByQueryId(pendingData.query_id))) {
                        clearPendingQuery();
                        unblockForm();
                    }
                    return;
                }
                // Check if timeout not exceeded
                if (Date.now() - pendingData.timestamp <= 5 * 60 * 1000) {
                    checkPendingQuery();
                } else {
                    // Timeout exceeded, clear pending query
                    clearPendingQuery();
                    unblockForm();
                    // Check if this is the active tab and show error
                    const tab = document.querySelector(`[data-query-id="${pendingData.query_id}"]`);
                    if (tab && currentActiveTab === pendingData.query_id) {
                        showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_TIMEOUT_ERROR")?>');
                    }
                }
            } catch (e) {
                console.error('Error parsing pending query on focus:', e);
            }
        }
    });
    
    document.getElementById('model_select').addEventListener('change', function() {
        updateCustomQueryModelAiOptionsVisibility();
        saveFormData();
    });
    document.getElementById('query_text').addEventListener('input', saveFormData);
    const customThinkingCheckbox = document.getElementById('mitup_custom_thinking');
    const customWebSearchCheckbox = document.getElementById('mitup_custom_web_search');
    if (customThinkingCheckbox) {
        customThinkingCheckbox.addEventListener('change', saveFormData);
    }
    if (customWebSearchCheckbox) {
        customWebSearchCheckbox.addEventListener('change', saveFormData);
    }
    updateCustomQueryModelAiOptionsVisibility();
    if (typeof BX !== 'undefined' && BX.UI && BX.UI.Hint) {
        BX.UI.Hint.init();
    }
});

document.getElementById('customQueryForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const model = document.getElementById('model_select').value;
    const query = document.getElementById('query_text').value;
    
    if (!model || !query.trim()) {
        alert('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_VALIDATION_ERROR")?>');
        return;
    }
    
    saveFormData();

    const modelAiOptions = getCustomQueryModelAiOptionsFromForm();

    blockForm();
    const formLoadingIndicator = document.getElementById('formLoadingIndicator');
    formLoadingIndicator.style.display = 'flex';
    
    // Generate temporary query ID for immediate tab creation
    const tempQueryId = 'temp_' + Date.now();
    
    // Add new tab immediately with temporary ID
    addNewQueryTab(tempQueryId, model, query);
    
    const formData = new FormData();
    appendCustomQuerySessid(formData);
    formData.append('action', 'submit_query');
    formData.append('model', model);
    formData.append('query', query);
    if (typeof modelAiOptions.thinking === 'boolean') {
        formData.append('thinking', modelAiOptions.thinking ? '1' : '0');
    }
    if (typeof modelAiOptions.web_search === 'boolean') {
        formData.append('web_search', modelAiOptions.web_search ? '1' : '0');
    }
    
    // Initial request to create query
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(getHttpErrorMessage(response.status));
        }
        return response.json();
    })
    .then(data => {
        if (data.query_id) {
            savePendingQuery(data.query_id, model, query);
            
            // Update the temporary tab with real query ID
            updateTabWithRealId(tempQueryId, data.query_id);
        }
        
        if (data.success) {
            stopPolling();
            clearPendingQuery();
            
            // Update tab with result first (this will reset processingTabId and unblock form)
            if (data.query_id) {
                updateTabWithResult(data.query_id, data.result, STATUS_COMPLETED);
            }
            
            // Show result if this is the active tab
            if (currentActiveTab === data.query_id) {
                showResult(data.result);
            }
        } else if (data.status === STATUS_PROCESSING || data.status === STATUS_IN_PROGRESS) {
            if (data.query_id) {
                startPollingForQuery(data.query_id, model, query);
            }
        } else {
            // Query failed immediately
            clearPendingQuery();
            
            // Update tab with error first (this will reset processingTabId and unblock form)
            if (data.query_id) {
                updateTabWithResult(data.query_id, '', STATUS_ERROR);
            }
            
            // Show error if this is the active tab
            if (currentActiveTab === data.query_id) {
                showError(data.error || '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_UNKNOWN_ERROR")?>');
            }
        }
    })
    .catch(error => {
        console.error('Error:', error);
        clearPendingQuery();
        showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_NETWORK_ERROR")?>: ' + error.message);
        unblockForm();
        
        // Remove temporary tab on error
        const tempTab = document.querySelector(`[data-query-id="${tempQueryId}"]`);
        if (tempTab) {
            tempTab.remove();
        }
    });
});

// Tab functionality
let currentActiveTab = null;
let processingTabId = null;

// Update visual state of tabs based on processing status
function updateTabsVisualState() {
    const allTabs = document.querySelectorAll('.mitup-tab:not(.mitup-tab-create)');
    
    const currentProcessingId = processingTabId ? String(processingTabId) : null;
    
    allTabs.forEach(tab => {
        const tabId = String(tab.getAttribute('data-query-id'));
        const deleteBtn = tab.querySelector('.mitup-tab-delete');
        const stopBtn = tab.querySelector('.mitup-tab-stop');
        
        // Явно разблокируем или блокируем вкладку
        if (currentProcessingId && currentProcessingId !== tabId) {
            // Блокируем все вкладки кроме обрабатываемой
            tab.classList.add('processing-blocked');
        } else {
            // Разблокируем вкладки (когда нет processingTabId или это текущая вкладка)
            tab.classList.remove('processing-blocked');
        }
        
        // Управление кнопкой удаления
        if (deleteBtn) {
            if (currentProcessingId && currentProcessingId === tabId) {
                // Блокируем кнопку удаления для обрабатываемой вкладки
                deleteBtn.classList.add('disabled');
            } else {
                // Разблокируем кнопку удаления для всех остальных
                deleteBtn.classList.remove('disabled');
            }
        }

        if (stopBtn) {
            const status = parseInt(tab.getAttribute('data-status') || '-1', 10);
            const canStop = (status === STATUS_PROCESSING || status === STATUS_IN_PROGRESS);
            if (canStop) {
                stopBtn.classList.remove('disabled');
            } else {
                stopBtn.classList.add('disabled');
            }
        }
    });
    
    // Управление вкладкой создания
    const createTab = document.querySelector('.mitup-tab-create');
    if (createTab) {
        if (currentProcessingId) {
            createTab.classList.add('processing-blocked');
        } else {
            createTab.classList.remove('processing-blocked');
        }
    }
}

// Add new tab immediately when query is submitted
function addNewQueryTab(queryId, model, queryText) {
    const newQuery = {
        id: queryId,
        model: model,
        query_text: queryText,
        result_text: '',
        status_id: STATUS_PROCESSING
    };
    
    processingTabId = queryId;
    updateTabsVisualState();
    
    // Create new tab
    const newTab = createTabElement(newQuery);
    
    // Add to the beginning of tabs list
    const tabsList = document.getElementById('queriesTabsList');
    
    if (tabsList) {
        tabsList.insertBefore(newTab, tabsList.firstChild);
        
        // Make it active
        selectTab(newQuery);
        
        // Remove oldest tab if we have more than 10
        const allTabs = tabsList.querySelectorAll('.mitup-tab');
        if (allTabs.length > 10) {
            allTabs[allTabs.length - 1].remove();
        }
    } else {
        console.error('Tabs list element not found!');
    }
}

// Update tab with real query ID (replace temporary ID)
function updateTabWithRealId(tempQueryId, realQueryId) {
    const tab = document.querySelector(`[data-query-id="${tempQueryId}"]`);
    if (!tab) return;
    
    // Update data attributes
    tab.setAttribute('data-query-id', realQueryId);
    const stopBtn = tab.querySelector('.mitup-tab-stop');
    const deleteBtn = tab.querySelector('.mitup-tab-delete');
    if (stopBtn) {
        stopBtn.setAttribute('data-query-id', realQueryId);
    }
    if (deleteBtn) {
        deleteBtn.setAttribute('data-query-id', realQueryId);
    }
    
    // Update processing tab ID
    if (processingTabId === tempQueryId) {
        processingTabId = realQueryId;
    }
    
    // Update current active tab ID
    if (currentActiveTab === tempQueryId) {
        currentActiveTab = realQueryId;
    }
}

// Update tab when result is received
function updateTabWithResult(queryId, resultText, status) {
    const tab = document.querySelector(`[data-query-id="${queryId}"]`);
    if (!tab) return;
    
    // Update data attributes
    tab.setAttribute('data-result-text', resultText || '');
    tab.setAttribute('data-status', status);
    
    // Update the result content
    const resultDiv = tab.querySelector('.mitup-tab-result');
    if (resultDiv) {
        if (status === STATUS_COMPLETED && resultText) {
            resultDiv.textContent = truncateDisplayText(resultText, 30);
            resultDiv.classList.remove('mitup-tab-loading');
        } else if (status === STATUS_ERROR) {
            resultDiv.textContent = MSG_QUERY_FAILED;
            resultDiv.classList.remove('mitup-tab-loading');
        } else if (status === STATUS_STOPPED) {
            resultDiv.textContent = MSG_STOPPED;
            resultDiv.classList.remove('mitup-tab-loading');
        }
    }
    
    // Если запрос завершился (статус 2 или 3), сбрасываем processingTabId
    // Используем приведение к строке для корректного сравнения
    const queryIdStr = String(queryId);
    const processingIdStr = processingTabId ? String(processingTabId) : null;
    
    // Если это завершенный запрос (статус 2 или 3), всегда сбрасываем processingTabId
    if (status === STATUS_COMPLETED || status === STATUS_ERROR || status === STATUS_STOPPED) {
        // Проверяем, нужно ли сбросить processingTabId
        // Сбрасываем, если он совпадает с queryId, или если это текущая активная вкладка
        const shouldResetProcessing = processingIdStr === queryIdStr || 
                                      (currentActiveTab && String(currentActiveTab) === queryIdStr);
        
        if (shouldResetProcessing && processingIdStr) {
            processingTabId = null;
            updateTabsVisualState();
            
            // Unblock form after result is received
            unblockForm();
        } else if (processingIdStr) {
            // Если processingTabId установлен, но не совпадает с queryId,
            // все равно обновляем визуальное состояние на всякий случай
            updateTabsVisualState();
        } else {
            unblockForm();
        }
        
        if (currentActiveTab == queryIdStr && status === STATUS_COMPLETED && resultText) {
            showResult(resultText);
        } else if (currentActiveTab == queryIdStr && status === STATUS_ERROR) {
            showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_QUERY_FAILED")?>');
        } else if (currentActiveTab == queryIdStr && status === STATUS_STOPPED) {
            showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_STOPPED")?>');
        }
    }
}

// Load queries history
function loadQueriesHistory() {
    const formData = appendCustomQuerySessid(new FormData());
    formData.append('action', 'get_history');
    
    return fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(getHttpErrorMessage(response.status));
        }
        return response.json();
    })
    .then(queries => {
        updateTabsList(queries);
        return queries;
    })
    .catch(error => {
        console.error('Error loading queries history:', error);
        return [];
    });
}

// Update tabs list
function updateTabsList(queries) {
    const tabsList = document.getElementById('queriesTabsList');
    tabsList.innerHTML = '';
    
    queries.forEach(query => {
        const tab = createTabElement(query);
        tabsList.appendChild(tab);
    });
}

// Create tab element
function createTabElement(query) {
    const tab = document.createElement('div');
    tab.className = 'mitup-tab';
    tab.setAttribute('data-query-id', query.id);
    tab.setAttribute('data-model', query.model);
    tab.setAttribute('data-query-text', query.query_text);
    tab.setAttribute('data-result-text', query.result_text || '');
    tab.setAttribute('data-status', query.status_id);

    const content = document.createElement('div');
    content.className = 'mitup-tab-content';

    const queryDiv = document.createElement('div');
    queryDiv.className = 'mitup-tab-query';
    queryDiv.textContent = truncateDisplayText(query.query_text, 50);
    content.appendChild(queryDiv);

    if (query.status_id === STATUS_PROCESSING || query.status_id === STATUS_IN_PROGRESS) {
        appendTabLoadingResult(content);
    } else {
        const resultDiv = document.createElement('div');
        resultDiv.className = 'mitup-tab-result';
        resultDiv.textContent = truncateDisplayText(query.result_text || '', 30);
        content.appendChild(resultDiv);
    }

    tab.appendChild(content);

    const actions = document.createElement('div');
    actions.className = 'mitup-tab-actions';

    const stopBtn = document.createElement('div');
    stopBtn.className = 'mitup-tab-stop disabled';
    stopBtn.setAttribute('data-query-id', query.id);
    stopBtn.setAttribute('title', <?= \CUtil::PhpToJSObject(Loc::getMessage("MITUP_AI_CUSTOM_QUERY_STOP_BUTTON")) ?>);
    stopBtn.textContent = '■';
    actions.appendChild(stopBtn);

    const deleteBtn = document.createElement('div');
    deleteBtn.className = 'mitup-tab-delete disabled';
    deleteBtn.setAttribute('data-query-id', query.id);
    deleteBtn.textContent = '×';
    actions.appendChild(deleteBtn);

    tab.appendChild(actions);

    return tab;
}

// Select tab
function selectTab(query) {
    if (processingTabId && processingTabId !== query.id) {
        return;
    }
    
    // Remove active class from all tabs
    document.querySelectorAll('.mitup-tab').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Add active class to selected tab
    const selectedTab = document.querySelector(`[data-query-id="${query.id}"]`);
    if (selectedTab) {
        selectedTab.classList.add('active');
    }
    
    // Update form with query data
    document.getElementById('model_select').value = query.model;
    updateCustomQueryModelAiOptionsVisibility();
    document.getElementById('query_text').value = query.query_text;
    
    if (query.status_id === STATUS_PROCESSING || query.status_id === STATUS_IN_PROGRESS) {
        // Always show loading state for processing queries and block form
        blockForm();
        showLoadingState();
        processingTabId = query.id;
        updateTabsVisualState();
        
        // Не запускаем поллинг для временных ID (temp_...),
        // поллинг с реальным ID запустится из обработчика submit после получения ответа сервера
        const isTempId = String(query.id).startsWith('temp_');
        if (!isTempId) {
            // Check if this query is pending and resume polling
            const pending = localStorage.getItem(PENDING_QUERY_KEY);
            if (pending) {
                try {
                    const pendingData = JSON.parse(pending);
                    if (pendingData.query_id == query.id) {
                        // This is the pending query, resume polling
                        checkPendingQuery();
                    } else {
                        // Different query is pending, but this one is also processing
                        // Save this one as pending and start polling
                        savePendingQuery(query.id, query.model, query.query_text);
                        checkQueryStatusOnce(query.id, query.model, query.query_text);
                    }
                } catch (e) {
                    console.error('Error parsing pending query in selectTab:', e);
                    // Still check status for this query
                    savePendingQuery(query.id, query.model, query.query_text);
                    checkQueryStatusOnce(query.id, query.model, query.query_text);
                }
            } else {
                // No pending query, but this one is processing - save as pending and start polling
                savePendingQuery(query.id, query.model, query.query_text);
                checkQueryStatusOnce(query.id, query.model, query.query_text);
            }
        }
    } else {
        // Query is completed or has error - hide loading only for final statuses
        if (query.status_id === STATUS_COMPLETED || query.status_id === STATUS_ERROR || query.status_id === STATUS_STOPPED) {
            if (!processingTabId) {
                unblockForm();
            }
            
            // Show result if exists
            if (query.result_text && query.status_id === STATUS_COMPLETED) {
                // Result is ready, show it (this will hide loading indicator)
                showResult(query.result_text);
            } else if (query.status_id === STATUS_ERROR) {
                showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_QUERY_FAILED")?>');
            } else if (query.status_id === STATUS_STOPPED) {
                showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_STOPPED")?>');
            } else {
                hideResult();
            }
        } else {
            // Unknown status, but don't hide loading
            if (!processingTabId) {
                unblockForm();
            }
            hideResult();
        }
    }
    
    currentActiveTab = query.id;
    saveFormData();
}

// Create new query
function createNewQuery() {
    if (processingTabId) {
        return;
    }
    
    // Remove active class from all tabs
    document.querySelectorAll('.mitup-tab').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Clear form
    document.getElementById('model_select').value = '';
    document.getElementById('query_text').value = '';
    updateCustomQueryModelAiOptionsVisibility();
    hideResult();
    
    if (!processingTabId) {
        unblockForm();
    }
    
    currentActiveTab = null;
    saveFormData();
}

// Delete query
function deleteQuery(queryId) {
    
    if (typeof BX !== 'undefined' && BX.popupWindow) {
        BX.popupWindow('delete_query_' + queryId, {
            content: '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_DELETE_CONFIRM")?>',
            title: '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_DELETE_TITLE")?>',
            buttons: [
                {
                    text: '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_DELETE_CANCEL")?>',
                    className: 'ui-btn ui-btn-light',
                    events: {
                        click: function() {
                            this.close();
                        }
                    }
                },
                {
                    text: '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_DELETE_CONFIRM_BUTTON")?>',
                    className: 'ui-btn ui-btn-danger',
                    events: {
                        click: function() {
                            this.close();
                            performDeleteQuery(queryId);
                        }
                    }
                }
            ]
        });
    } else {
        // Fallback to confirm dialog
        if (confirm('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_DELETE_CONFIRM")?>')) {
            performDeleteQuery(queryId);
        }
    }
}

function stopQuery(queryId) {
    if (!confirm('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_STOP_CONFIRM")?>')) {
        return;
    }
    performStopQuery(queryId);
}

function performStopQuery(queryId) {
    const formData = appendCustomQuerySessid(new FormData());
    formData.append('action', 'stop_query');
    formData.append('query_id', queryId);

    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const tab = document.querySelector(`[data-query-id="${queryId}"]`);
            if (tab) {
                tab.setAttribute('data-status', STATUS_STOPPED);
                tab.setAttribute('data-result-text', MSG_STOPPED);
                const resultDiv = tab.querySelector('.mitup-tab-result');
                if (resultDiv) {
                    resultDiv.textContent = MSG_STOPPED;
                    resultDiv.classList.remove('mitup-tab-loading');
                }
            }
            if (currentActiveTab == queryId) {
                showError('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_STOPPED")?>');
            }
            stopPolling();
            clearPendingQuery();
            processingTabId = null;
            updateTabsVisualState();
            unblockForm();
        } else {
            alert('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SYSTEM_ERROR")?>: ' + (data.error || ''));
        }
    })
    .catch(error => {
        console.error('Error stopping query:', error);
        alert('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SYSTEM_ERROR")?>: ' + error.message);
    });
}

// Perform delete query
function performDeleteQuery(queryId) {
    const formData = appendCustomQuerySessid(new FormData());
    formData.append('action', 'delete_query');
    formData.append('query_id', queryId);
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Remove tab from UI
            const tab = document.querySelector(`[data-query-id="${queryId}"]`);
            if (tab) {
                tab.remove();
            }
            
            // If this was the active tab, clear form
            if (currentActiveTab == queryId) {
                createNewQuery();
            }
            
            // Reload history to ensure we have latest 10
            loadQueriesHistory();
        } else {
            alert('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_DELETE_ERROR")?>: ' + (data.error || '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_DELETE_UNKNOWN_ERROR")?>'));
        }
    })
    .catch(error => {
        console.error('Error deleting query:', error);
        alert('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_DELETE_ERROR")?>: ' + error.message);
    });
}

// Hide result
function hideResult() {
    const resultContainer = document.getElementById('resultContainer');
    const resultSection = document.getElementById('resultSection');
    const copyButton = document.getElementById('copyButton');
    
    resultContainer.style.display = 'none';
    resultSection.style.display = 'none';
    copyButton.style.display = 'none';
}

// Copy button handler
document.getElementById('copyButton').addEventListener('click', function() {
    const resultText = document.getElementById('result_text');
    const copyButton = this;
    
    resultText.select();
    resultText.setSelectionRange(0, 99999);
    
    try {
        // Copy to clipboard
        document.execCommand('copy');
        
        copyButton.textContent = '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_COPIED")?>';
        copyButton.classList.add('copied');

        setTimeout(() => {
            copyButton.textContent = '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_COPY_BUTTON")?>';
            copyButton.classList.remove('copied');
        }, 2000);
        
    } catch (err) {
        // Fallback for modern browsers
        if (navigator.clipboard) {
            navigator.clipboard.writeText(resultText.value).then(() => {
                copyButton.textContent = '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_COPIED")?>';
                copyButton.classList.add('copied');
                
                setTimeout(() => {
                    copyButton.textContent = '<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_COPY_BUTTON")?>';
                    copyButton.classList.remove('copied');
                }, 2000);
            }).catch(() => {
                alert('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_COPY_ERROR")?>');
            });
        } else {
            alert('<?=Loc::getMessage("MITUP_AI_CUSTOM_QUERY_COPY_NOT_SUPPORTED")?>');
        }
    }
});
</script>

<?require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");?>


