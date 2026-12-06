<?
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

namespace Mitup\Ai\Service;

use \Bitrix\Main\Loader;
use \Mitup\Ai\Helper\MitupHelper;
use \Bitrix\Main\Localization\Loc;
use Mitup\Ai\Helper\LogHelper;

Loader::includeModule("iblock");
Loc::loadMessages(__FILE__);

class ModalUniqueness
{
    private static $module_id = "mitup.ai";
    private static $errors = [];

    public static function getErrors() {
        return self::$errors;
    }

    /**
     * Starts uniqueness check task at MitupAI API
     * @param string $text Text to check for uniqueness
     * @return string|false UUID of the task or false on error
     */
    public static function startUniquenessTask($text)
    {
        if (empty($text)) {
            self::$errors[] = "[MitupAI.startUniquenessTask]: " . Loc::getMessage('MITUP_AI_MODAL_ERROR_TEXT_EMPTY');
            return false;
        }

        $apiUrl = "https://ai.mitup.ru/api/v2/uniq";
        $config = MitupHelper::getMitupConfig();
        if (!$config) return false;

        $httpClient = new \Bitrix\Main\Web\HttpClient();
        
        $httpClient->setTimeout(60);
        $httpClient->setHeader('Content-Type', 'application/json', true);
        $httpClient->setHeader('Authorization', 'Bearer ' . $config['key'], true);

        $params = [
            "text" => $text
        ];

        $response = $httpClient->post($apiUrl, json_encode($params, JSON_UNESCAPED_UNICODE));
        $statusCode = $httpClient->getStatus();
        
        if ($statusCode === 400) {
            $decoded = json_decode($response, true);
            $apiError = is_array($decoded) ? (string)($decoded['error'] ?? '') : '';
            if ($apiError !== '' && mb_stripos($apiError, Loc::getMessage('MITUP_AI_UNIQUENESS_MIN_LEN_100')) !== false) {
                self::$errors[] = "[MitupAI.startUniquenessTask]: " . $apiError;
            } else {
                self::$errors[] = "[MitupAI.startUniquenessTask]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_BAD_REQUEST");
            }
            return false;
        } elseif ($statusCode === 429) {
            self::$errors[] = "[MitupAI.startUniquenessTask]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_TOO_MANY_REQUESTS");
            return false;
        } elseif ($statusCode === 500) {
            self::$errors[] = "[MitupAI.startUniquenessTask]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_INTERNAL_ERROR");
            return false;
        }

        $result = json_decode($response, true);

        if (!isset($result['uuid']) && isset($result['error'])) {
            self::$errors[] = "[MitupAI.startUniquenessTask]: " . $result['error'];
            return false;
        }

        if (!isset($result['uuid'])) {
            self::$errors[] = "[MitupAI.startUniquenessTask]: " . Loc::getMessage("MITUP_AI_UNIQUENESS_NO_UUID");
            return false;
        }

        return $result['uuid'];
    }

    /**
     * Checks uniqueness result by UUID
     * @param string $uuid UUID of the uniqueness check task
     * @return array|false Result data or false on error
     */
    public static function checkUniquenessResult($uuid)
    {
        if (empty($uuid)) {
            self::$errors[] = "[MitupAI.checkUniquenessResult]: " . Loc::getMessage("MITUP_AI_UNIQUENESS_NO_UUID");
            return false;
        }

        $apiUrl = "https://ai.mitup.ru/api/v2/uniq/status/" . $uuid;
        $config = MitupHelper::getMitupConfig();
        if (!$config) return false;

        $httpClient = new \Bitrix\Main\Web\HttpClient();
        
        $httpClient->setTimeout(60);
        $httpClient->setHeader('Content-Type', 'application/json', true);
        $httpClient->setHeader('Authorization', 'Bearer ' . $config['key'], true);

        $response = $httpClient->get($apiUrl);
        $statusCode = $httpClient->getStatus();

        if ($statusCode === 400) {
            self::$errors[] = "[MitupAI.checkUniquenessResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_BAD_REQUEST");
            return false;
        } elseif ($statusCode === 429) {
            self::$errors[] = "[MitupAI.checkUniquenessResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_TOO_MANY_REQUESTS");
            return false;
        } elseif ($statusCode === 500) {
            self::$errors[] = "[MitupAI.checkUniquenessResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_INTERNAL_ERROR");
            return false;
        }

        $result = json_decode($response, true);

        if (isset($result['error']) && !empty($result['error'])) {
            self::$errors[] = "[MitupAI.checkUniquenessResult]: " . $result['error'];
            return false;
        }

        return $result;
    }

    /**
     * Waits for uniqueness check result with polling
     * @param \Bitrix\Main\Web\HttpClient $httpClient HTTP client instance
     * @param string $statusUrl URL to check status
     * @param int $maxAttempts Maximum number of polling attempts
     * @param int $maxZeroStatusTries Maximum number of attempts when status is 0
     * @return array|false Result data or false on error
     */
    public static function waitForUniquenessResult($httpClient, $statusUrl, $maxZeroStatusTries = 5)
    {
        try {
            $zeroStatusCount = 0;

            while (true) {

                $statusResponse = $httpClient->get($statusUrl);
                $statusCode = $httpClient->getStatus();

                if ($statusCode === 400) {
                    self::$errors[] = "[MitupAI.waitForUniquenessResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_BAD_REQUEST");
                    return false;
                } elseif ($statusCode === 429) {
                    self::$errors[] = "[MitupAI.waitForUniquenessResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_TOO_MANY_REQUESTS");
                    return false;
                } elseif ($statusCode === 500) {
                    self::$errors[] = "[MitupAI.waitForUniquenessResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_INTERNAL_ERROR");
                    return false;
                }

                $statusData = json_decode($statusResponse, true);
                $status = $statusData['status'] ?? null;

                if (!empty($statusData['error']) && $status === 3) {
                    self::$errors[] = "[MitupAI.waitForUniquenessResult]: " . $statusData['error'];
                    return false;
                } elseif ($status === 0 || $status === 1) {
                    // Status 0 or 1 means still in progress
                    $zeroStatusCount++;
                    if ($zeroStatusCount >= $maxZeroStatusTries && $status === 0) {
                        self::$errors[] = "[MitupAI.waitForUniquenessResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_INTERNAL_ERROR");
                        return false;
                    }
                } elseif ($status === 2) {
                    // Task completed successfully
                    return $statusData;
                } else {
                    $zeroStatusCount = 0;
                }

                \Bitrix\Main\Application::getConnection()->disconnect();
                sleep(10);
            }
        }
        catch (\Throwable $e) {
            LogHelper::writeLog("[MitupAI.waitForUniquenessResult] " . $e->getMessage());
            self::$errors[] = "[MitupAI.waitForUniquenessResult]: " . Loc::getMessage("MITUP_AI_WAITFORRESULT_UNHANDLED", ["#ERROR#" => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Performs uniqueness check using MitupAI based on a record from ModalUniquenessTable
     * @param int $itemId ID of the record in ModalUniquenessTable
     * @param string $apiUuid UUID of the API task
     * @return array|false Result data or false on error
     */
    public static function CallCheckUniqueness($itemId, $apiUuid)
    {
        $elementRow = \Mitup\Ai\Orm\ModalUniquenessTable::getList([
            "select" => ["ID_IBLOCK", "ID_ELEMENT", "TYPE", "TEXT", "API_UUID"],
            "filter" => ["ID" => $itemId],
        ])->fetch();

        if (!$elementRow) {
            self::$errors[] = "[MitupAI.CallCheckUniqueness]: " . Loc::getMessage("MITUP_AI_UNIQUENESS_ELEMENT_NOT_FOUND");
            return false;
        }

        $apiUrl = "https://ai.mitup.ru/api/v2/uniq/status/" . $apiUuid;
        $config = MitupHelper::getMitupConfig();
        if (!$config) return false;

        $httpClient = new \Bitrix\Main\Web\HttpClient();
        
        $httpClient->setTimeout(60);
        $httpClient->setHeader('Content-Type', 'application/json', true);
        $httpClient->setHeader('Authorization', 'Bearer ' . $config['key'], true);

        \Bitrix\Main\Application::getConnection()->disconnect();
        return self::waitForUniquenessResult($httpClient, $apiUrl);
    }

    public static function clearErrors(): void
    {
        self::$errors = [];
    }
}

