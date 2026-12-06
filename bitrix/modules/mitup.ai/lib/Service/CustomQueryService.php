<?php
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

namespace Mitup\Ai\Service;

use \Bitrix\Main\Type\DateTime;
use \Mitup\Ai\Orm\CustomQueryTable;
use \Mitup\Ai\Helper\MitupHelper;
use \Bitrix\Main\Localization\Loc;
use Mitup\Ai\Helper\LogHelper;
use Mitup\Ai\Helper\EmojiParser\Emoji as UnicodeEmojiParser;
use Mitup\Ai\Service\ApiLimitsService;

Loc::loadMessages(__FILE__);

class CustomQueryService
{
    private static $module_id = "mitup.ai";
    private static $errors = [];
    /**
     * Причина отказа последней попытки старта генерации.
     *
     * Нужна для точного различения сценариев:
     * - `minute_exhausted`: не переводим запись в ошибку, оставляем в очереди;
     * - `day_exhausted`/другие причины: переводим в ошибку.
     *
     * @var string|null
     */
    private static $lastStartBlockReason = null;

    private static bool $schemaEnsured = false;

    /** Лимит в минуту исчерпан, но задачу можно попробовать стартовать позже. */
    private const START_BLOCK_MINUTE = 'minute_exhausted';
    /** Дневной лимит исчерпан, новые старты в текущие сутки невозможны. */
    private const START_BLOCK_DAY = 'day_exhausted';
    /** Ошибка API лимитов или инфраструктурная ошибка. */
    private const START_BLOCK_ERROR = 'error';

    public static function getErrors(): array 
    {
        return self::$errors;
    }

    public static function clearErrors(): void
    {
        self::$errors = [];
        self::$lastStartBlockReason = null;
    }

    private static function getCurrentUserId(): int
    {
        global $USER;
        if (!is_object($USER) || !$USER->IsAuthorized()) {
            return 0;
        }

        return (int)$USER->GetID();
    }

    /**
     * @return array<string, mixed>
     */
    private static function getUserOwnershipFilter(): array
    {
        $userId = self::getCurrentUserId();
        if ($userId <= 0) {
            return ['=ID' => 0];
        }

        return ['=USER_CREATED' => $userId];
    }

    /**
     * @return array<string, mixed>|false
     */
    private static function getOwnedQueryById(int $queryId)
    {
        $userId = self::getCurrentUserId();
        if ($userId <= 0) {
            self::$errors[] = "[CustomQueryService]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_ACCESS_DENIED");
            return false;
        }

        $queryData = CustomQueryTable::getList([
            'filter' => [
                '=ID' => $queryId,
                '=USER_CREATED' => $userId,
            ],
            'limit' => 1,
        ])->fetch();

        if (!$queryData) {
            self::$errors[] = "[CustomQueryService]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_REQUEST_NOT_FOUND");
            return false;
        }

        return $queryData;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function getOwnedQueryRow(int $queryId): ?array
    {
        $row = self::getOwnedQueryById($queryId);

        return $row === false ? null : $row;
    }

    /**
     * Creates a new arbitrary request to AI or updates existing one
     * 
     * @param string $model AI model
     * @param string $queryText Query text
     * @return int|false ID of the created/updated record or false in case of an error
     */
    public static function createCustomQuery(string $model, string $queryText, array $aiUserOptions = [])
    {
        try {
            $userId = self::getCurrentUserId();
            if ($userId <= 0) {
                self::$errors[] = "[CustomQueryService.createCustomQuery]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_ACCESS_DENIED");
                return false;
            }

            // Store original trimmed text to preserve user input and avoid deduplication
            $storedQueryText = trim($queryText);

            // Always create a new record
            $serializedAiOptions = MitupHelper::serializeAiUserOptionsForTask($model, $aiUserOptions);
            $result = CustomQueryTable::add([
                'MODEL' => $model,
                'QUERY_TEXT' => $storedQueryText,
                'RESULT_TEXT' => '',
                'STATUS_ID' => 0, // 0 - in processing
                'DATE_CREATED' => new DateTime(),
                'USER_CREATED' => $userId,
                'THINKING' => $serializedAiOptions['THINKING'],
                'WEB_SEARCH' => $serializedAiOptions['WEB_SEARCH'],
            ]);

            if ($result->isSuccess()) {
                // Clean up old records if we have more than 50
                self::cleanupOldRecords();
                return $result->getId();
            } else {
                self::$errors = array_merge(self::$errors, $result->getErrorMessages());
                return false;
            }
        } catch (\Exception $e) {
            self::$errors[] = "[CustomQueryService.createCustomQuery]: " . $e->getMessage();
            return false;
        }
    }

    /**
     * Пытается стартовать генерацию для произвольного запроса.
     *
     * Поведение при ограничении минутного лимита:
     * - запись НЕ переводится в STATUS_ID=3;
     * - остаётся в STATUS_ID=0 (очередь);
     * - дальнейшие попытки старта выполняются на следующих тиках проверки статуса.
     *
     * Поведение при дневном лимите и прочих фатальных ошибках:
     * - запись переводится в STATUS_ID=3.
     *
     * @param int $queryId ID записи запроса в таблице
     * @return bool|string Возвращает task_id при успешном старте или false
     */
    public static function processCustomQuery(int $queryId)
    {
        self::$lastStartBlockReason = null;
        $queryData = self::getOwnedQueryById($queryId);
        if ($queryData === false) {
            return false;
        }

        // Start generation task
        $aiUserOptions = MitupHelper::buildAiUserOptionsFromTask($queryData);
        $taskId = self::startGenerationTask($queryData['MODEL'], $queryData['QUERY_TEXT'], $aiUserOptions);
        if (!$taskId) {
            if (self::$lastStartBlockReason === self::START_BLOCK_MINUTE) {
                // Минутная квота исчерпана временно: оставляем запись в очереди.
                CustomQueryTable::update($queryId, [
                    'STATUS_ID' => 0,
                    'DATE_UPDATED' => new DateTime()
                ]);
                return false;
            }

            CustomQueryTable::update($queryId, [
                'STATUS_ID' => 3, // 3 - error
                'DATE_UPDATED' => new DateTime()
            ]);
            return false;
        }

        // Save task_id in RESULT_TEXT as JSON (temporary storage until we have separate field)
        $taskData = json_encode([
            'task_id' => $taskId,
            'status' => 'processing'
        ]);

        // Update status to in processing and save task_id
        CustomQueryTable::update($queryId, [
            'STATUS_ID' => 1, // 1 - in processing
            'RESULT_TEXT' => $taskData, // Store task_id temporarily
            'DATE_UPDATED' => new DateTime()
        ]);

        return $taskId;
    }

    /**
     * Пытается стартовать запрос в очереди (STATUS_ID=0). Вызывать только из POST с проверкой sessid.
     *
     * @param int $queryId ID записи запроса
     * @return array|false|null Структура статуса после попытки старта, false или null
     */
    public static function tryStartQueuedQuery(int $queryId)
    {
        $queryData = self::getOwnedQueryById($queryId);
        if ($queryData === false) {
            return false;
        }

        if ((int)$queryData['STATUS_ID'] !== 0) {
            return null;
        }

        $restartTaskId = self::processCustomQuery($queryId);
        if (!$restartTaskId) {
            $freshData = self::getOwnedQueryById($queryId);
            if ($freshData === false) {
                self::$errors[] = "[CustomQueryService.tryStartQueuedQuery]: Task ID not found for query ID {$queryId}";
                return false;
            }

            $statusId = (int)$freshData['STATUS_ID'];
            if ($statusId === 3) {
                $errorText = !empty(self::$errors) ? (string)end(self::$errors) : Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_TASK_FAILED");
                return [
                    'status' => 3,
                    'error' => $errorText,
                    'in_progress' => false,
                ];
            }

            return [
                'status' => 0,
                'in_progress' => true,
            ];
        }

        return null;
    }

    /**
     * Опрашивает статус запроса по API без повторного старта (только чтение/обновление из ответа API).
     *
     * @param int $queryId ID записи запроса
     * @return array|false Структура статуса или false при ошибке чтения данных
     */
    public static function pollQueryStatus(int $queryId)
    {
        $queryData = self::getOwnedQueryById($queryId);
        if ($queryData === false) {
            return false;
        }

        if ((int)$queryData['STATUS_ID'] === 4) {
            return [
                'status' => 4,
                'in_progress' => false,
                'error' => Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_STATUS_STOPPED"),
            ];
        }

        if ((int)$queryData['STATUS_ID'] === 0) {
            return [
                'status' => 0,
                'in_progress' => true,
            ];
        }

        // Get task_id from RESULT_TEXT (temporary storage)
        $taskDataJson = $queryData['RESULT_TEXT'] ?? '';
        $taskData = json_decode($taskDataJson, true);
        
        if (!isset($taskData['task_id'])) {
            // If no task_id found, try to get it from the query
            // This might be an old record, try to extract from result_text if it's not JSON
            self::$errors[] = "[CustomQueryService.pollQueryStatus]: Task ID not found for query ID {$queryId}";
            return false;
        }

        $taskId = $taskData['task_id'];

        // Check task status via API
        $statusResult = self::getTaskStatusFromApi($taskId);
        
        if ($statusResult === false) {
            // API error, but don't update status yet (might be temporary)
            return [
                'status' => $queryData['STATUS_ID'],
                'in_progress' => true
            ];
        }

        // Check if task is completed
        if (isset($statusResult['text']) && !empty($statusResult['text'])) {
            // Task completed successfully
            $rawText   = (string)$statusResult['text'];
            $cleanText = self::sanitizeText($rawText);
            // Эмодзи кодируем в HTML‑сущности перед сохранением в БД
            $storedText = UnicodeEmojiParser::encodeText($cleanText);

            CustomQueryTable::update($queryId, [
                'RESULT_TEXT'   => $storedText,
                'STATUS_ID'     => 2, // 2 - completed
                'DATE_UPDATED'  => new DateTime()
            ]);
            
            return [
                'status'      => 2, // completed
                // Во внешнем API/интерфейсе возвращаем уже декодированный текст
                'result'      => UnicodeEmojiParser::decodeText($storedText),
                'in_progress' => false
            ];
        }

        // Check if task has error
        if (isset($statusResult['error']) || (isset($statusResult['status']) && $statusResult['status'] == 3)) {
            $errorMessage = $statusResult['error'] ?? Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_TASK_FAILED");
            CustomQueryTable::update($queryId, [
                'STATUS_ID' => 3, // 3 - error
                'RESULT_TEXT' => '',
                'DATE_UPDATED' => new DateTime()
            ]);
            
            self::$errors[] = "[CustomQueryService.pollQueryStatus]: " . $errorMessage;
            
            return [
                'status' => 3, // error
                'error' => $errorMessage,
                'in_progress' => false
            ];
        }

        // Task still in progress
        return [
            'status' => 1, // in progress
            'in_progress' => true
        ];
    }

    /**
     * Проверяет состояние запроса: сначала пробует старт очереди, затем опрос API.
     *
     * @param int $queryId ID записи запроса
     * @return array|false Структура статуса или false при ошибке чтения данных
     */
    public static function checkTaskStatus(int $queryId)
    {
        $startResult = self::tryStartQueuedQuery($queryId);
        if ($startResult !== null) {
            return $startResult;
        }

        return self::pollQueryStatus($queryId);
    }

    /**
     * Gets task status from API (single check, no waiting)
     * 
     * @param string $taskId Task ID from API
     * @return array|false Returns task data or false on error
     */
    private static function getTaskStatusFromApi(string $taskId)
    {
        try {
            $apiUrl = "https://ai.mitup.ru/api/v2";
            $config = MitupHelper::getMitupConfig();
            if (!$config) {
                self::$errors[] = "[CustomQueryService.getTaskStatusFromApi]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_API_CONFIG_NOT_FOUND");
                return false;
            }

            $httpClient = new \Bitrix\Main\Web\HttpClient();
            $httpClient->setTimeout(60); // 1 minute for status check
            $httpClient->setStreamTimeout(60);
            $httpClient->setHeader('Content-Type', 'application/json', true);
            $httpClient->setHeader('Authorization', 'Bearer ' . $config['key'], true);
            $httpClient->setHeader('User-Agent', 'mitupai-API-client');

            $statusUrl = $apiUrl . '/status/' . $taskId;
            $statusResponse = $httpClient->get($statusUrl);
            $statusCode = $httpClient->getStatus();

            if ($statusCode === 400) {
                self::$errors[] = "[CustomQueryService.getTaskStatusFromApi]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_BAD_REQUEST");
                return false;
            } elseif ($statusCode === 429) {
                self::$errors[] = "[CustomQueryService.getTaskStatusFromApi]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_TOO_MANY_REQUESTS");
                return false;
            } elseif ($statusCode === 500) {
                self::$errors[] = "[CustomQueryService.getTaskStatusFromApi]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_INTERNAL_ERROR");
                return false;
            }

            $statusData = json_decode($statusResponse, true);
            
            if (!empty($statusData['error'])) {
                return [
                    'error' => $statusData['error'],
                    'status' => $statusData['contents']['status'] ?? 3
                ];
            }

            return $statusData['contents'] ?? [];
        } catch (\Throwable $e) {
            LogHelper::writeLog("[CustomQueryService.getTaskStatusFromApi] " . $e->getMessage());
            self::$errors[] = "[CustomQueryService.getTaskStatusFromApi]: " . $e->getMessage();
            return false;
        }
    }

    /**
     * Gets the result of the request by ID
     * 
     * @param int $queryId ID of the request
     * @return array|false
     */
    public static function getQueryResult(int $queryId)
    {
        $queryData = self::getOwnedQueryById($queryId);
        if ($queryData === false) {
            return false;
        }

        $resultText = $queryData['RESULT_TEXT'] ?? '';
        
        // Check if RESULT_TEXT contains task_id JSON (temporary storage)
        $taskData = json_decode($resultText, true);
        if (is_array($taskData) && isset($taskData['task_id'])) {
            // This is task data, not result text yet
            $resultText = '';
        } else {
            // This is actual result text (храним с закодированными эмодзи, наружу отдаём декодированный)
            $decoded    = UnicodeEmojiParser::decodeText((string)$resultText);
            $resultText = self::sanitizeText($decoded);
        }

        return [
            'id' => $queryData['ID'],
            'model' => $queryData['MODEL'],
            'query_text' => $queryData['QUERY_TEXT'],
            'result_text' => $resultText,
            'status_id' => $queryData['STATUS_ID'],
            'date_created' => $queryData['DATE_CREATED'],
            'date_updated' => $queryData['DATE_UPDATED']
        ];
    }

    /**
     * Gets the last query for the user
     * 
     * @return array|false
     */
    public static function getLastQuery()
    {
        try {
            $queryData = CustomQueryTable::getList([
                'filter' => self::getUserOwnershipFilter(),
                'order' => ['DATE_CREATED' => 'DESC'],
                'limit' => 1,
            ])->fetch();
            
            if (!$queryData) {
                return false;
            }

            $resultText = $queryData['RESULT_TEXT'] ?? '';
            
            // Check if RESULT_TEXT contains task_id JSON (temporary storage)
            $taskData = json_decode($resultText, true);
            if (is_array($taskData) && isset($taskData['task_id'])) {
                // This is task data, not result text yet
                $resultText = '';
            } else {
                // This is actual result text (decode emojis for output)
                $decoded    = UnicodeEmojiParser::decodeText((string)$resultText);
                $resultText = self::sanitizeText($decoded);
            }

            return [
                'id' => $queryData['ID'],
                'model' => $queryData['MODEL'],
                'query_text' => $queryData['QUERY_TEXT'],
                'result_text' => $resultText,
                'status_id' => $queryData['STATUS_ID'],
                'date_created' => $queryData['DATE_CREATED'],
                'date_updated' => $queryData['DATE_UPDATED']
            ];
        } catch (\Exception $e) {
            self::$errors[] = "[CustomQueryService.getLastQuery]: " . $e->getMessage();
            return false;
        }
    }

    /**
     * Gets the last 10 queries for the user
     * 
     * @return array
     */
    public static function getQueriesHistory(int $limit = 10): array
    {
        try {
            $queries = CustomQueryTable::getList([
                'filter' => self::getUserOwnershipFilter(),
                'order' => ['DATE_CREATED' => 'DESC'],
                'limit' => $limit,
            ])->fetchAll();
            
            $result = [];
            foreach ($queries as $queryData) {
                $resultText = $queryData['RESULT_TEXT'] ?? '';
                
                // Check if RESULT_TEXT contains task_id JSON (temporary storage)
                $taskData = json_decode($resultText, true);
                if (is_array($taskData) && isset($taskData['task_id'])) {
                    // This is task data, not result text yet
                    $resultText = '';
                } else {
                    // This is actual result text (decode emojis for output)
                    $decoded    = UnicodeEmojiParser::decodeText((string)$resultText);
                    $resultText = self::sanitizeText($decoded);
                }
                
                $result[] = [
                    'id' => $queryData['ID'],
                    'model' => $queryData['MODEL'],
                    'query_text' => $queryData['QUERY_TEXT'],
                    'result_text' => $resultText,
                    'status_id' => $queryData['STATUS_ID'],
                    'date_created' => $queryData['DATE_CREATED'],
                    'date_updated' => $queryData['DATE_UPDATED']
                ];
            }
            
            return $result;
        } catch (\Exception $e) {
            self::$errors[] = "[CustomQueryService.getQueriesHistory]: " . $e->getMessage();
            return [];
        }
    }

    /**
     * Deletes a query by ID
     * 
     * @param int $queryId
     * @return bool
     */
    public static function deleteQuery(int $queryId): bool
    {
        try {
            if (self::getOwnedQueryById($queryId) === false) {
                return false;
            }

            $result = CustomQueryTable::delete($queryId);
            if ($result->isSuccess()) {
                return true;
            } else {
                self::$errors = array_merge(self::$errors, $result->getErrorMessages());
                return false;
            }
        } catch (\Exception $e) {
            self::$errors[] = "[CustomQueryService.deleteQuery]: " . $e->getMessage();
            return false;
        }
    }

    /**
     * Stops a queued/running arbitrary query by setting STATUS_ID=4.
     * The method is idempotent and safe to call multiple times.
     */
    public static function stopQuery(int $queryId): bool
    {
        try {
            $queryData = self::getOwnedQueryById($queryId);
            if ($queryData === false) {
                return false;
            }

            $statusId = (int)($queryData['STATUS_ID'] ?? 0);
            if (!in_array($statusId, [0, 1], true)) {
                return true;
            }

            $result = CustomQueryTable::update($queryId, [
                'STATUS_ID' => 4,
                'DATE_UPDATED' => new DateTime(),
            ]);
            if ($result->isSuccess()) {
                return true;
            }

            self::$errors = array_merge(self::$errors, $result->getErrorMessages());
            return false;
        } catch (\Throwable $e) {
            self::$errors[] = "[CustomQueryService.stopQuery]: " . $e->getMessage();
            return false;
        }
    }

    /**
     * Cleans up old records, keeping only the latest 50
     * 
     * @return bool
     */
    private static function cleanupOldRecords(): bool
    {
        try {
            $userFilter = self::getUserOwnershipFilter();

            // Get total count
            $totalCount = CustomQueryTable::getList([
                'filter' => $userFilter,
                'select' => ['ID'],
                'count_total' => true,
            ])->getCount();

            // If we have more than 50 records, delete the oldest ones
            if ($totalCount > 50) {
                $recordsToDelete = $totalCount - 50;
                
                // Get IDs of oldest records to delete
                $oldRecords = CustomQueryTable::getList([
                    'filter' => $userFilter,
                    'select' => ['ID'],
                    'order' => ['DATE_CREATED' => 'ASC'],
                    'limit' => $recordsToDelete,
                ])->fetchAll();

                // Delete old records
                foreach ($oldRecords as $record) {
                    CustomQueryTable::delete($record['ID']);
                }
            }

            return true;
        } catch (\Exception $e) {
            self::$errors[] = "[CustomQueryService.cleanupOldRecords]: " . $e->getMessage();
            return false;
        }
    }

    /**
     * Выполняет единичную попытку старта генерации для custom-запроса.
     *
     * Метод не проверяет активные modal-задачи и не блокирует параллельную работу потоков.
     * При отказе по лимитам записывает причину в `self::$lastStartBlockReason`, чтобы
     * вызывающий код мог отличить «временную паузу» (minute) от фатальных причин.
     *
     * @param string $model Модель генерации
     * @param string $prompt Текст произвольного запроса
     * @return string|false API task_id при успехе, иначе false
     */
    private static function startGenerationTask(string $model, string $prompt, array $aiUserOptions = [])
    {
        self::$lastStartBlockReason = null;
        $allowance = ApiLimitsService::resolveStartAllowance();
        if (!$allowance['allowed']) {
            if ($allowance['reason'] === ApiLimitsService::REASON_API_ERROR) {
                self::$lastStartBlockReason = self::START_BLOCK_ERROR;
                self::$errors[] = "[CustomQueryService.startGenerationTask]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_LIMITS_UNAVAILABLE");
                return false;
            }

            if ($allowance['reason'] === ApiLimitsService::REASON_MINUTE_EXHAUSTED) {
                self::$lastStartBlockReason = self::START_BLOCK_MINUTE;
            } elseif ($allowance['reason'] === ApiLimitsService::REASON_DAY_EXHAUSTED) {
                self::$lastStartBlockReason = self::START_BLOCK_DAY;
            } else {
                self::$lastStartBlockReason = self::START_BLOCK_ERROR;
            }

            self::$errors[] = "[CustomQueryService.startGenerationTask]: " . Loc::getMessage(
                "MITUP_AI_CUSTOM_QUERY_SERVICE_API_LIMITS_EXCEEDED",
                [
                    '#MINUTE#' => (string)$allowance['minute'],
                    '#DAY#' => (string)$allowance['day'],
                ]
            );
            return false;
        }

        $apiUrl = "https://ai.mitup.ru/api/v2";
        $config = MitupHelper::getMitupConfig();
        if (!$config) {
            self::$errors[] = "[CustomQueryService.startGenerationTask]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_API_CONFIG_NOT_FOUND");
            return false;
        }

        $temperature = 0.9;
        $topP = 0.9;

        $httpClient = new \Bitrix\Main\Web\HttpClient();
        
        $httpClient->setTimeout(300); // 5 minutes
        $httpClient->setStreamTimeout(300); // 5 minutes
        $httpClient->setHeader('Content-Type', 'application/json', true);
        $httpClient->setHeader('Authorization', 'Bearer ' . $config['key'], true);
        $httpClient->setHeader('User-Agent', 'mitupai-API-client');

        $params = [
            "ai" => array_merge([
                "model" => $model,
                "temperature" => $temperature,
                "top_p" => $topP,
            ], MitupHelper::buildModelAiOptions($model, $aiUserOptions)),
            "content" => [
                [
                    "type" => "input_text",
                    "text" => $prompt,
                ],
            ],
        ];

        $response = $httpClient->post($apiUrl, json_encode($params, JSON_UNESCAPED_UNICODE));
        $statusCode = $httpClient->getStatus();
        
        if ($statusCode === 400) {
            self::$errors[] = "[CustomQueryService.startGenerationTask]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_BAD_REQUEST");
            return false;
        } elseif ($statusCode === 429) {
            self::$errors[] = "[CustomQueryService.startGenerationTask]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_TOO_MANY_REQUESTS");
            return false;
        } elseif ($statusCode === 500) {
            self::$errors[] = "[CustomQueryService.startGenerationTask]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_INTERNAL_ERROR");
            return false;
        }

        $result = json_decode($response, true);

        if (!isset($result['task_id']) && isset($result['error'])) {
            self::$lastStartBlockReason = self::START_BLOCK_ERROR;
            self::$errors[] = "[CustomQueryService.startGenerationTask]: " . $result['error'];
            return false;
        }

        return $result['task_id'] ?? false;
    }

    /**
     * Waiting for result (copy from ModalGenerations)
     */
    private static function waitForResult(string $taskId, int $maxAttempts = 5, int $maxZeroStatusTries = 5)
    {
        try {
            $apiUrl = "https://ai.mitup.ru/api/v2";
            $config = MitupHelper::getMitupConfig();
            if (!$config) {
                self::$errors[] = "[CustomQueryService.waitForResult]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_API_CONFIG_NOT_FOUND");
                return false;
            }

            $httpClient = new \Bitrix\Main\Web\HttpClient();
            $httpClient->setTimeout(300); // 5 minutes
            $httpClient->setStreamTimeout(300); // 5 minutes
            $httpClient->setHeader('Content-Type', 'application/json', true);
            $httpClient->setHeader('Authorization', 'Bearer ' . $config['key'], true);
            $httpClient->setHeader('User-Agent', 'mitupai-API-client');

            $statusUrl = $apiUrl . '/status/' . $taskId;
            $attempt = 0;
            $zeroStatusCount = 0;

            while ($attempt < $maxAttempts) {
                $statusResponse = $httpClient->get($statusUrl);
                $statusCode = $httpClient->getStatus();

                if ($statusCode === 400) {
                    self::$errors[] = "[CustomQueryService.waitForResult]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_BAD_REQUEST");
                    return false;
                } elseif ($statusCode === 429) {
                    self::$errors[] = "[CustomQueryService.waitForResult]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_TOO_MANY_REQUESTS");
                    return false;
                } elseif ($statusCode === 500) {
                    self::$errors[] = "[CustomQueryService.waitForResult]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_INTERNAL_ERROR");
                    return false;
                }

                $statusData = json_decode($statusResponse, true);
                $status = $statusData['contents']['status'] ?? null;

                if (!empty($statusData['error']) && $status === 3) {
                    self::$errors[] = "[CustomQueryService.waitForResult]: " . $statusData['error'];
                    return false;
                } elseif ($status === 0) {
                    $zeroStatusCount++;
                    if ($zeroStatusCount >= $maxZeroStatusTries) {
                        self::$errors[] = "[CustomQueryService.waitForResult]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_MAX_ZERO_STATUS_TRIES");
                        return false;
                    }
                } elseif (!empty($statusData['contents']['text'])) {
                    return $statusData['contents'];
                } else {
                    $zeroStatusCount = 0;
                }

                $attempt++;

                \Bitrix\Main\Application::getConnection()->disconnect();
                sleep(30);
            }

            self::$errors[] = "[CustomQueryService.waitForResult]: " . Loc::getMessage("MITUP_AI_CUSTOM_QUERY_SERVICE_MAX_ATTEMPTS");
            return false;
        }
        catch (\Throwable $e) {
            LogHelper::writeLog("[CustomQueryService.waitForResult] " . $e->getMessage());
            self::$errors[] = "[CustomQueryService.waitForResult]: " . Loc::getMessage(
                "MITUP_AI_CUSTOM_QUERY_SERVICE_UNHANDLED_ERROR",
                ["#ERROR#" => $e->getMessage()]
            );
            return false;
        }
    }

    /**
     * Removes emojis, variation selectors, ZWJ and unsupported/control chars
     */
    private static function sanitizeText(string $text): string
    {
        // Drop invalid UTF-8 bytes
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
        if ($clean === false) {
            $clean = $text;
        }

        // Remove control chars except common whitespace (tab, newline, carriage return)
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean);

        // Remove common replacement/garbage sequences (оставляем эмодзи, они кодируются/декодируются отдельно)
        $clean = str_replace(["�"], '', $clean);

        return trim($clean);
    }
}
