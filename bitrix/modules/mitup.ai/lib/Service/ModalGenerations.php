<?
/**
 * Created by @just_kiryushka
 * mitup.ru
 */

namespace Mitup\Ai\Service;

use \Bitrix\Main\Loader;
use \Bitrix\Main\SystemException;
use \Mitup\Ai\Orm\ModalTasksElementTable;
use \Mitup\Ai\Helper\MitupHelper;
use \Bitrix\Main\Localization\Loc;
use Mitup\Ai\Orm\ModalTasksTable;
use Mitup\Ai\Helper\LogHelper;

Loader::includeModule("iblock");
Loc::loadMessages(__FILE__);

class ModalGenerations
{
    private static $module_id = "mitup.ai";
    private static $errors = [];

    public static function getErrors() {
        return self::$errors;
    }

    /**
    * Performs content generation using MitupAI based on an element from the Mitup table.
    *
    * @param int $ItemId is the ID of the entry in the user's ModalTasksElementTable table.
    * 
    * Data used: ID_EL: ID of the linked element of the information block
    */
    public static function CallGenerate($itemID, $apiTaskId)
    {
        $elementRow = ModalTasksElementTable::getList([
            "select" => ["ID_IBLOCK", "ID_ELEMENT", "TYPE", "ID_TASK"],
            "filter" => ["ID" => $itemID],
        ])->fetch();

        if (!$elementRow) {
            self::$errors[] = "[MitupAI.CallGenerate]: " . Loc::getMessage("MITUP_AI_CALLGENERATE_ELEMENT_NOT_FOUND");
            return false;
        }

        $taskInfo = ModalTasksTable::getList([
            "select" => ["MODEL", "SOURCE", "PROMPT"],
            "filter" => ["ID" => $elementRow["ID_TASK"]],
        ])->fetch();

        if (Loader::includeModule('iblock')) {
            if (!empty($elementRow["ID_ELEMENT"]) && $elementRow["ID_ELEMENT"] > 0 && $elementRow["TYPE"] === "E") {
                $elementIBlock = \CIBlockElement::GetByID($elementRow["ID_ELEMENT"])->getNext();
                $name = $elementIBlock['NAME'] ?? null;
            } elseif ($elementRow["TYPE"] === "S") {
                $section = \CIBlockSection::GetByID($elementRow["ID_ELEMENT"])->getNext();
                $name = $section['NAME'] ?? null;
            } else {
                self::$errors[] = "[MitupAI.CallGenerate]: " . Loc::getMessage("MITUP_AI_CALLGENERATE_NO_ELEMENT_OR_SECTION");
                return false;
            }
        } else {
            self::$errors[] = "[MitupAI.CallGenerate]: " . Loc::getMessage("MITUP_AI_CALLGENERATE_NO_IBLOCK");
            return false;
        }

        $REQUEST_AI = [
            "ID_ELEMENT" => $elementRow['ID_ELEMENT'],
            "TYPE" => $elementRow['TYPE'],
            "MODEL" => $taskInfo['MODEL'],
            "NAME_EL" => $name,
            "API_TASK_ID" => $apiTaskId
        ];

        if (empty($REQUEST_AI['NAME_EL'])) {
            self::$errors[] = "[MitupAI.CallGenerate]: " . Loc::getMessage("MITUP_AI_CALLGENERATE_NO_NAME");
            return false;
        }

        return self::DoGenerateMitupAI($REQUEST_AI);
    }

    /** Generate by MitupAI */
    private static function DoGenerateMitupAI($REQUEST_AI)
    {
        try {
            $apiUrl = "https://ai.mitup.ru/api/v2";
            $config = MitupHelper::getMitupConfig();
            if (!$config) return false;

            $httpClient = new \Bitrix\Main\Web\HttpClient();
            
            $httpClient->setTimeout(60);
            $httpClient->setHeader('Content-Type', 'application/json', true);
            $httpClient->setHeader('Authorization', 'Bearer ' . $config['key'], true);

            \Bitrix\Main\Application::getConnection()->disconnect();
            sleep(10);
            return self::waitForResult($httpClient, $apiUrl . '/status/' . $REQUEST_AI['API_TASK_ID']);

        } catch (SystemException $e) {
            LogHelper::writeLog("[MitupAI.DoGenerateMitupAI] " . $e->getMessage());
            self::$errors[] = "[MitupAI.DoGenerateMitupAI]: " . $e->getMessage();
            return;
        }
    }

    /**
     * Starts generation task at MitupAI
     * @param string $model
     * @param string $prompt
     * @param string $type 'text' | 'image'
     * @param string $responseFormat 'text' | 'b64_json'
     */
    public static function startGenerationTask($model, $prompt, $type = 'out_text', $responseFormat = 'text', array $aiUserOptions = [])
    {
        if (empty($model)) {
            self::$errors[] = "[MitupAI.startGenerationTask]: " . Loc::getMessage('MITUP_AI_MODAL_ERROR_MODEL_NOT_SELECTED');
            return false;
        }
        if (empty($prompt)) {
            self::$errors[] = "[MitupAI.startGenerationTask]: " . Loc::getMessage('MITUP_AI_MODAL_ERROR_PROMPT_EMPTY');
            return false;
        }

        $apiUrl = "https://ai.mitup.ru/api/v2";
        $config = MitupHelper::getMitupConfig();
        if (!$config) return false;

        $temperature = 0.9;
        $topP = 0.9;

        $httpClient = new \Bitrix\Main\Web\HttpClient();
        
        $httpClient->setTimeout(60);
        $httpClient->setHeader('Content-Type', 'application/json', true);
        $httpClient->setHeader('Authorization', 'Bearer ' . $config['key'], true);

        $params = [
            "ai" => array_merge([
                "model" => $model,
                "temperature" => $temperature,
                "top_p" => $topP
            ], MitupHelper::buildModelAiOptions($model, $aiUserOptions)),
            "content" => [
                [
                    "type" => "input_text",
                    "text" => $prompt,
                ],
            ],
        ];

        // If type is image, set response format to b64_json
        $params['type'] = $type;
        if ($type == 'out_image') {
            $params['response_format'] = 'b64_json';
        }

        $response = $httpClient->post($apiUrl, json_encode($params, JSON_UNESCAPED_UNICODE));
        $statusCode = $httpClient->getStatus();
        if ($statusCode === 400) {
            self::$errors[] = "[MitupAI.startGenerationTask]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_BAD_REQUEST");
            return false;
        } elseif ($statusCode === 429) {
            self::$errors[] = "[MitupAI.startGenerationTask]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_TOO_MANY_REQUESTS");
            return false;
        } elseif ($statusCode === 500) {
            self::$errors[] = "[MitupAI.startGenerationTask]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_INTERNAL_ERROR");
            return false;
        }

        $result = json_decode($response, true);

        if (!isset($result['task_id']) && $result['error']) {
            self::$errors[] = "[MitupAI.startGenerationTask]: " . $result['error'];
            return false;
        }

        return $result['task_id'];
    }

    /** Generate results after response by MitupAI */
    private static function waitForResult($httpClient, $statusUrl, $maxZeroStatusTries = 5)
    {
        try {
            $zeroStatusCount = 0;

            while (true) {

                $statusResponse = $httpClient->get($statusUrl);
                $statusCode = $httpClient->getStatus();

                if ($statusCode === 400) {
                    self::$errors[] = "[MitupAI.waitForResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_BAD_REQUEST");
                    return false;
                } elseif ($statusCode === 429) {
                    self::$errors[] = "[MitupAI.waitForResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_TOO_MANY_REQUESTS");
                    return false;
                } elseif ($statusCode === 500) {
                    self::$errors[] = "[MitupAI.waitForResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_INTERNAL_ERROR");
                    return false;
                }

                $statusData = json_decode($statusResponse, true);
                $contents   = is_array($statusData['contents'] ?? null) ? $statusData['contents'] : [];
                $status     = $contents['status'] ?? null;

                if (!empty($statusData['error']) && $status === 3) {
                    self::$errors[] = "[MitupAI.waitForResult]: " . $statusData['error'];
                    return false;
                } elseif ($status === 0) {
                    $zeroStatusCount++;
                    if ($zeroStatusCount >= $maxZeroStatusTries) {
                        self::$errors[] = "[MitupAI.waitForResult]: " . Loc::getMessage("MITUP_AI_DOGENERATEAI_INTERNAL_ERROR");
                        return false;
                    }
                } elseif (!empty($statusData['contents']['text']) || !empty($statusData['contents']['files'])) {
                    return $statusData['contents'];
                } else {
                    $zeroStatusCount = 0;
                }

                \Bitrix\Main\Application::getConnection()->disconnect();
                sleep(10);
            }
        }
        catch (\Throwable $e) {
            LogHelper::writeLog("[MitupAI.waitForResult] " . $e->getMessage());
            self::$errors[] = "[MitupAI.waitForResult]: " . Loc::getMessage("MITUP_AI_WAITFORRESULT_UNHANDLED", ["#ERROR#" => $e->getMessage()]);
            return false;
        }
    }

    public static function clearErrors(): void
    {
        self::$errors = [];
    }
}