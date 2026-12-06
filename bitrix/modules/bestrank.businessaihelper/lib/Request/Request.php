<?php

namespace Bestrank\BusinessAiHelper\Request;

use Bestrank\BusinessAiHelper\Helpers;
use Bestrank\BusinessAiHelper\Model\HistoryTable;
use Bestrank\BusinessAiHelper\Model\ModelProfileTable;
use Bestrank\BusinessAiHelper\V2\Request as V2Request;
use Bestrank\BusinessAiHelper\V2\Provider\Registry as V2ProviderRegistry;
use Bitrix\Main\Application;
use Bitrix\Main\Event;
use Bitrix\Main\Web\Http;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\Json;

class Request
{
    /**
     * Строка выражения для поля b_agent.NAME / возврата из send():
     * пустой возврат удаляет агента, непустой обновляет NAME и NEXT_EXEC (см. CAgent::ExecuteAgents).
     *
     * @see \CAgent::ExecuteAgents()
     */
    public static function getAgentFunctionName(int $historyId): string
    {
        return self::class . '::send(' . $historyId . ');';
    }

    public static function addToSend(int $id): void
    {
        \CAgent::AddAgent(
            self::getAgentFunctionName($id),
            "bestrank.businessaihelper",
            "N",
            60,
        );

        $protocol = self::getApiProtocol($id);
        if ($protocol === 'responses') {
            Application::getInstance()->addBackgroundJob(
                [self::class, 'send'],
                [$id],
                Application::JOB_PRIORITY_NORMAL,
            );
        }
    }

    public static function removeToSend(int $id): void
    {
        \CAgent::RemoveAgent(
            self::getAgentFunctionName($id),
            "bestrank.businessaihelper",
        );
    }

    /**
     * @return string Пустая строка — агент удалится; иначе — имя результирующего выражения агента (перезапуск).
     */
    public static function send(int $historyId): string
    {
        $protocol = self::getApiProtocol($historyId);

        if ($protocol === 'responses') {
            return V2Request::process($historyId);
        }

        self::sendLegacy($historyId);

        return '';
    }

    private static function getApiProtocol(int $historyId): string
    {
        $historyRow = HistoryTable::query()
            ->where('ID', $historyId)
            ->setSelect(['MODEL_ID'])
            ->fetch();

        if (empty($historyRow['MODEL_ID'])) {
            return 'custom';
        }

        $modelProfile = ModelProfileTable::query()
            ->where('ID', (int)$historyRow['MODEL_ID'])
            ->setSelect(['API_PROTOCOL', 'PROVIDER'])
            ->fetch();

        if (!$modelProfile) {
            return 'custom';
        }

        $requestedProtocol = !empty($modelProfile['API_PROTOCOL'])
            ? (string)$modelProfile['API_PROTOCOL']
            : (
                V2ProviderRegistry::isSupportedProvider((string)$modelProfile['PROVIDER'])
            ? 'responses'
            : 'custom'
            );

        $providerClass = "\\Bestrank\\BusinessAiHelper\\Connector\\" . (string)$modelProfile['PROVIDER'];
        if (class_exists($providerClass) && is_subclass_of($providerClass, \Bestrank\BusinessAiHelper\Connector\Connector::class)) {
            return $providerClass::resolveApiProtocol($requestedProtocol, $modelProfile);
        }

        return $requestedProtocol;
    }

    /**
     * Старый путь: Completions API через Connector.
     */
    private static function sendLegacy(int $historyId): void
    {
        $parameters = [
            Helpers\Options::getModuleId(),
            "OnAfterRequest",
            0,
            'id' => $historyId,
            'status' => false,
            'result' => "",
            'additionalResultText' => [],
        ];

        $parsedAnswer = [
            'fields' => [
                'RESULT_TEXT' => null,
            ],
            'success' => false,
        ];

        try {
            $historyRow = HistoryTable::query()
                ->where('ID', $historyId)
                ->setSelect(['*'])
                ->fetch();

            if (!$historyRow) {
                throw new \RuntimeException('History row not found: ' . $historyId);
            }

            $modelId = (int)$historyRow['MODEL_ID'];
            $promptId = (int)$historyRow['PROMPT_ID'];
            $connector = \Bestrank\BusinessAiHelper\Connector\Connector::getConnector(
                $modelId,
                $promptId
            );

            $postData = Json::decode($historyRow['REQUEST_TEXT']);
            $apiProtocol = self::getApiProtocol($historyId);

            //region Вырезаем доп.параметры, не относящиеся к данному коннектору
            $additionalSettingsNames = $connector->getAdditionalSettingsNames();
            if ($apiProtocol !== 'chat_completion' && !empty($additionalSettingsNames)) {
                $allowedKeys = ['messages', 'model', 'modelUri', 'folder_id', 'site', 'url', 'host'];
                $allowedKeys = array_merge($allowedKeys, $additionalSettingsNames);
                $postData = array_filter($postData, static function ($key) use ($allowedKeys) {
                    return in_array($key, $allowedKeys, true);
                }, ARRAY_FILTER_USE_KEY);
            }
            //endregion Вырезаем доп.параметры, не относящиеся к данному коннектору

            $postData = Json::encode($postData);
            $httpClient = new HttpClient([
                'headers' => $connector->getHeaders(),
            ]);

            $startTime = microtime(true);
            $httpClient->query(
                Http\Method::POST,
                $connector->getURL(),
                $postData
            );
            $executionTime = microtime(true) - $startTime;
            $result = $httpClient->getResult();
            $parsedAnswer = $connector->parseAnswer($result, $httpClient->getStatus());
            $parameters['status'] = $parsedAnswer['success'];
            if (!$parsedAnswer['success']) {
                $parameters['result'] = $parsedAnswer['error'];
            } else {
                $parameters['result'] = $parsedAnswer['fields']['RESULT_TEXT'];
                if (!empty($parsedAnswer['fields']['ERROR'])) {
                    $parsedAnswer['fields']['ADDITIONAL_RESULT_TEXT']['ExecuteError'] = $parsedAnswer['fields']['ERROR'];
                }
                if (!empty($parsedAnswer['fields']['ADDITIONAL_RESULT_TEXT'])) {
                    foreach ($parsedAnswer['fields']['ADDITIONAL_RESULT_TEXT'] as $key => $value) {
                        $parameters['additionalResultText'][$key] = $value;
                    }
                    $parsedAnswer['fields']['ADDITIONAL_RESULT_TEXT'] = Json::encode($parsedAnswer['fields']['ADDITIONAL_RESULT_TEXT']);
                }
            }
            $parsedAnswer['fields']['EXECUTION_TIME'] = $executionTime;
        } catch (\Exception|\Error $e) {
            $parameters['status'] = false;
            $parameters['result'] = $e->getMessage();
            $parsedAnswer['fields']['RESULT_TEXT'] = $e->getMessage() . PHP_EOL . $e->getTraceAsString();
        }

        HistoryTable::update($historyId, $parsedAnswer['fields']);
        $event = new Event(Helpers\Options::getModuleId(), "OnAfterRequest", $parameters);
        $event->send();
    }
}