<?
/**
 * Class AgentUniqueness
 * Handles scheduled (agent) tasks for MitupAI uniqueness checks.
 * @package Mitup\Ai\Controller
 */
namespace Mitup\Ai\Controller;

use \Bitrix\Main\Loader;
use Mitup\Ai\Helper\LogHelper;
use Mitup\Ai\Helper\MitupHelper;
use Mitup\Ai\Helper\Parsedown;
use Mitup\Ai\Orm\ModalUniquenessTable;
use \Mitup\Ai\Service\ModalUniqueness;
use Bitrix\Main\Localization\Loc;

Loader::IncludeModule('mitup.ai');
\Bitrix\Main\Loader::includeModule("iblock");
Loc::loadMessages(__FILE__);

/**
 * Class AgentUniqueness
 * Handles scheduled (agent) tasks for MitupAI uniqueness checks.
 */
class AgentUniqueness
{
    /**
     * Start time of the agent execution (for logging).
     * @var int
     */
    private static $startTime;

    /**
     * Main handler for the agent. Processes uniqueness checks in progress.
     * @return string Agent call string for Bitrix scheduler
     */
    public static function handlerUniqueness(): string
    {
        try {
            // Block agent work if demo period expired
            $includeResult = \Bitrix\Main\Loader::includeSharewareModule('mitup.ai');
            if ($includeResult === MODULE_DEMO_EXPIRED) {
                // Mark all pending uniqueness checks as failed due to expired demo
                $pending = ModalUniquenessTable::getList([
                    'select' => ['ID'],
                    'filter' => ['STATUS_ID' => 0],
                    'order' => ['ID' => 'ASC'],
                ])->fetchAll();
                foreach ($pending as $row) {
                    ModalUniquenessTable::update((int)$row['ID'], [
                        'STATUS_ID' => 3,
                        'ERROR' => Loc::getMessage('MITUP_AI_MODAL_ERROR_DEMO_EXPIRED')
                    ]);
                }
                return "\\Mitup\\Ai\\Controller\\AgentUniqueness::handlerUniqueness();";
            }

            $hasPendingNew = ModalUniquenessTable::getList([
                'select' => ['ID'],
                'filter' => ['STATUS_ID' => 0],
                'limit' => 1,
            ])->fetch();

            $hasInProgress = ModalUniquenessTable::getList([
                'select' => ['ID'],
                'filter' => ['STATUS_ID' => 1, '!API_UUID' => false],
                'limit' => 1,
            ])->fetch();

            if (!$hasPendingNew && !$hasInProgress) {
                return "\\Mitup\\Ai\\Controller\\AgentUniqueness::handlerUniqueness();";
            }

            // Лимиты API нужны только для запуска новых задач (STATUS_ID = 0)
            if ($hasPendingNew) {
                $apiLimits = MitupHelper::getApiLimits();

                if (!empty($apiLimits['error']) && isset($apiLimits['error'])) {
                    LogHelper::writeLog("[AgentUniqueness.handlerUniqueness] API limits error after retries: " . $apiLimits['error']);
                    $pending = ModalUniquenessTable::getList([
                        'select' => ['ID'],
                        'filter' => ['STATUS_ID' => 0],
                        'order' => ['ID' => 'ASC'],
                    ])->fetchAll();
                    foreach ($pending as $row) {
                        ModalUniquenessTable::update((int)$row['ID'], [
                            'STATUS_ID' => 3,
                            'ERROR' => Loc::getMessage('MITUP_AI_MODAL_ERROR_API_ERROR'),
                        ]);
                    }
                    return "\\Mitup\\Ai\\Controller\\AgentUniqueness::handlerUniqueness();";
                }

                $minuteLimit = (int)($apiLimits['minute'] ?? 0);
                $dayLimit = (int)($apiLimits['day'] ?? 0);

                $startQuota = 0;
                if ($dayLimit > 0) {
                    if ($minuteLimit > 0) {
                        $startQuota = min(3, $minuteLimit);
                    }
                }

                $newTasks = [];
                if ($startQuota > 0) {
                    $newTasks = ModalUniquenessTable::getList([
                        'select' => ['*'],
                        'filter' => ['STATUS_ID' => 0],
                        'order' => ['ID' => 'ASC'],
                        'limit' => $startQuota,
                    ])->fetchAll();
                }

                foreach ($newTasks as $newTask) {
                try {
                    LogHelper::writeLog("Starting uniqueness check for record #" . $newTask["ID"]);
                    
                    // Convert HTML to text
                    $Parsedown = new Parsedown();
                    $textToCheck = $Parsedown->htmlToText($newTask['TEXT']);
                    
                    // Start uniqueness check task
                    $uuid = ModalUniqueness::startUniquenessTask($textToCheck);
                    
                    if (!$uuid) {
                        $apiErrors = ModalUniqueness::getErrors();
                        $errorText = !empty($apiErrors) ? (is_array($apiErrors) ? reset($apiErrors) : (string)$apiErrors) : Loc::getMessage('MITUP_AI_UNIQUENESS_API_GENERIC_ERROR');
                        ModalUniquenessTable::update($newTask["ID"], [
                            "STATUS_ID" => 3,
                            "ERROR" => $errorText
                        ]);
                        LogHelper::writeLog("Failed to start uniqueness check for record #" . $newTask["ID"] . " - " . $errorText);
                        ModalUniqueness::clearErrors();
                        continue;
                    }

                    // Update record with API UUID and set status to 1 (in progress)
                    ModalUniquenessTable::update($newTask["ID"], [
                        "STATUS_ID" => 1,
                        "API_UUID" => $uuid
                    ]);
                    
                    LogHelper::writeLog("Uniqueness check started for record #" . $newTask["ID"] . " - UUID: " . $uuid);
                } catch (\Throwable $e) {
                    LogHelper::writeLog("[MitupAI.handlerUniqueness - start]: " . $e->getMessage());
                    ModalUniquenessTable::update($newTask["ID"], [
                        "STATUS_ID" => 3,
                        "ERROR" => $e->getMessage()
                    ]);
                }
                }
            }

            // Get uniqueness tasks in progress (STATUS_ID = 1, with API_UUID) - check results
            $uniquenessTasks = ModalUniquenessTable::getList([
                'select' => ['*'],
                'filter' => ['STATUS_ID' => 1, '!API_UUID' => false],
                'order' => ['ID' => 'ASC']
            ])->fetchAll();

            if (empty($uniquenessTasks)) {
                return "\\Mitup\\Ai\\Controller\\AgentUniqueness::handlerUniqueness();";
            }

            self::$startTime = time();
            $i = 0;

            LogHelper::writeLog("========================START UNIQUENESS CHECK===========================");

            foreach ($uniquenessTasks as $uniquenessTask) {
                LogHelper::writeLog("Uniqueness check run. Row #" . $uniquenessTask["ID"] . " / index:" . ($i + 1));

                try {
                    $result = ModalUniqueness::CallCheckUniqueness($uniquenessTask["ID"], $uniquenessTask['API_UUID']);
                    
                    $errors = ModalUniqueness::getErrors();
                    
                    if (!empty($errors)) {
                        foreach ($errors as $error) {
                            LogHelper::writeLog("[MitupAI.handlerUniqueness] " . $error);
                            ModalUniqueness::clearErrors();
                        }
                        ModalUniquenessTable::update($uniquenessTask["ID"], [
                            "STATUS_ID" => 3,
                            "ERROR" => implode("\n", $errors)
                        ]);
                    } else if ($result && isset($result['status'])) {
                        if ($result['status'] == 2) {
                            // Task completed successfully
                            // API may return percentage in different keys. Use array_key_exists to allow zero values.
                            if (is_array($result)) {
                                if (array_key_exists('value', $result)) {
                                    $uniquePercent = (float)$result['value'];
                                } elseif (array_key_exists('unique', $result)) {
                                    $uniquePercent = (float)$result['unique'];
                                } elseif (isset($result['json']) && is_array($result['json']) && array_key_exists('unique', $result['json'])) {
                                    $uniquePercent = (float)$result['json']['unique'];
                                } else {
                                    $uniquePercent = null;
                                }
                            } else {
                                $uniquePercent = null;
                            }

                            // Gather JSON data; fallback to top-level urls if JSON block is absent
                            $jsonResult = isset($result['json']) && is_array($result['json']) ? $result['json'] : [];
                            if (empty($jsonResult) && isset($result['urls']) && is_array($result['urls'])) {
                                $jsonResult['urls'] = $result['urls'];
                            }
                            
                            // Ensure urls array exists in json
                            if (!isset($jsonResult['urls'])) {
                                $jsonResult['urls'] = [];
                            }
                            
                            $existingJsonData = !empty($uniquenessTask['JSON_DATA']) ? json_decode($uniquenessTask['JSON_DATA'], true) : null;
                            if ($existingJsonData && isset($existingJsonData['sources']) && is_array($existingJsonData['sources'])) {
                                $jsonResult['sources'] = $existingJsonData['sources'];
                            }
                            
                            $jsonData = json_encode($jsonResult, JSON_UNESCAPED_UNICODE);

                            ModalUniquenessTable::update($uniquenessTask["ID"], [
                                "STATUS_ID" => 2,
                                "UNIQUE_PERCENT" => $uniquePercent,
                                "JSON_DATA" => $jsonData,
                                "ERROR" => ""
                            ]);

                            LogHelper::writeLog("Uniqueness check completed. Row #" . $uniquenessTask["ID"] . " - Unique: " . ($uniquePercent ?? 'N/A') . "%");
                        } else if ($result['status'] == 3) {
                            // Task failed
                            $errorMsg = isset($result['error']) ? $result['error'] : Loc::getMessage('MITUP_AI_UNIQUENESS_CHECK_FAILED');
                            ModalUniquenessTable::update($uniquenessTask["ID"], [
                                "STATUS_ID" => 3,
                                "ERROR" => $errorMsg
                            ]);

                            LogHelper::writeLog("Uniqueness check failed. Row #" . $uniquenessTask["ID"] . " - Error: " . $errorMsg);
                        }
                        // If status is 1 (in progress) or 0, leave it as is
                    }

                    $i++;
                    $durationTime = time() - self::$startTime;
                    LogHelper::writeLog("Uniqueness check end. Row #" . $uniquenessTask["ID"] . " / Execute time: " . $durationTime . " sec. / index:" . $i);

                } catch (\Throwable $e) {
                    LogHelper::writeLog("[MitupAI.handlerUniqueness]: " . $e->getMessage());
                    ModalUniquenessTable::update($uniquenessTask["ID"], [
                        "STATUS_ID" => 3,
                        "ERROR" => $e->getMessage()
                    ]);
                }
            }

            LogHelper::writeLog("========================END UNIQUENESS CHECK=============================");
        } catch (\Throwable $e) {
            LogHelper::writeLog("[MitupAI.handlerUniqueness]: " . $e->getMessage());
        }

        return "\\Mitup\\Ai\\Controller\\AgentUniqueness::handlerUniqueness();";
    }
}

