<?php

namespace Bestrank\BusinessAiHelper\OCR;

use Bitrix\Main\Web\HttpClient;
use \Bitrix\Main\Web\Json;
use Bitrix\Main\Application;
use Bitrix\Main\SystemException;

use Bitrix\Main\Localization\Loc;
use Bestrank\BusinessAiHelper\Helpers;
use Bestrank\BusinessAiHelper\Service\CloudConfig;
use Bestrank\BusinessAiHelper\Service\CloudRequest;
use Bestrank\BusinessAiHelper\Service\ClientIdentity;
use Bestrank\BusinessAiHelper\Service\FileSourceResolver;
use Bestrank\BusinessAiHelper\Connector\Connector;

class OCR
{
    public const SOURCE_TYPE_FILE = 'file';
    public const SOURCE_TYPE_LINK = 'link';
    public const SOURCE_TYPE_DISK = 'disk';



    protected const EVENT_TYPE = 'OnAfterOCRRequest';

    /** Ответ облака «результат ещё не готов» — признак того, что опрос надо продолжить. */
    protected const CLOUD_UNPROCESSED_RESPONSE = 'OCR result not ready yet.';

    public static function addOCRJob(
        string $workflowInstanceActivity,
        string $language,
        string $sourceType,
        array  $sources,
    )
    {
        $filesInfo = [];
        switch ($sourceType) {
            case self::SOURCE_TYPE_DISK:
            case self::SOURCE_TYPE_FILE:
                $filesInfo = self::getFilesInfo($sources, $sourceType);
                break;
            default:
                throw new SystemException(Loc::getMessage('BR_BAH_OCR_ERROR_EMPTY_SOURCE'));
        }

        if (empty($filesInfo)) {
            throw new SystemException(Loc::getMessage('BR_BAH_OCR_ERROR_EMPTY_SOURCE'));
        }

        $source = '';
        foreach ($filesInfo as $fileInfo) {
            $source = self::getRequestFileBody($fileInfo);
        }
        if ($source === '') {
            throw new SystemException(Loc::getMessage('BR_BAH_OCR_ERROR_EMPTY_SOURCE'));
        }

        Application::getInstance()->addBackgroundJob(
            [self::class, "cloudOCRJob"],
            [
                $workflowInstanceActivity,
                $language,
                $source
            ]
        );
    }

    //region Cloud OCR


    protected static function getRequestFileBody(array $sourceFile): string
    {

        $boundary = 'WebAppBoundary';
        $body = "--{$boundary}\r\n";
        $body .= 'Content-Disposition: form-data; name="uploaded_file"; filename="' . basename($sourceFile['name']) . '"' . "\r\n";
        $body .= "Content-Type: " .$sourceFile['mimeType']. "\r\n\r\n";
        $body .= $sourceFile['file'] . "\r\n";
        $body .= "--{$boundary}--\r\n";

        return $body;
    }

    public static function cloudOCRJob(
        string $workflowInstanceActivity,
        string $language,
        string $source
    ): void
    {
        $cloudPath = self::getCloudPath($language);

        $headers['Content-Type'] = 'multipart/form-data; boundary=WebAppBoundary';

        $sendData = $source;

        $parameters = [
            "bestrank.businessaihelper",
            "OnAfterOCRRequest",
            0,
            'id' => $workflowInstanceActivity,
            'status' => true,
            'result' => "",
        ];

        $result = self::makeExternalRequest(
            $cloudPath,
            $headers,
            HttpClient::HTTP_POST,
            $sendData,
            self::getJobRequestId($workflowInstanceActivity),
        );

        if ($result['status'] !== 200) {
            $parameters['status'] = false;
            $parameters['result'] = $result['response'];
        } else {
            try {
                $response = Json::decode($result['response']);
                $requestId = (int)$response['id'];
                if (!$requestId) {
                    throw new \Exception(Loc::getMessage('BR_BAH_OCR_ERROR_QUEUE'));
                }
                \CAgent::AddAgent(
                    self::getCloudOCRResultCheckAgentName($workflowInstanceActivity, $requestId),
                    Helpers\Options::getModuleId(),
                    "Y",
                    "120",
                    "",
                    'Y',
                    (new \Bitrix\Main\Type\DateTime())->add('+2 minute')->format('d.m.Y H:i:00'),
                );
                return;

            } catch (\Exception|\Error $error) {
                $parameters['status'] = false;
                $parameters['result'] = trim((string)$error->getMessage()) !== ''
                    ? $error->getMessage()
                    : (string)($result['response'] ?? '');
            }
        }

        if ($parameters['status'] === false && trim((string)$parameters['result']) === '') {
            $parameters['result'] = Loc::getMessage('BR_BAH_OCR_ERROR_QUEUE');
        }

        $event = new \Bitrix\Main\Event(
            Helpers\Options::getModuleId(),
            self::EVENT_TYPE,
            $parameters,
        );
        $event->send();
    }


    public static function cloudOCRResultCheck(
        string $workflowInstanceActivity,
        int    $requestId,
        int    $requestCount = 0,
    ): string
    {
        $result = self::makeExternalRequest(
            self::getCloudResultPath($requestId),
            [],
            HttpClient::HTTP_GET,
            null,
            self::getJobRequestId($workflowInstanceActivity),
        );

        $parameters = [
            "bestrank.businessaihelper",
            "OnAfterOCRRequest",
            0,
            'id' => $workflowInstanceActivity,
            'status' => true,
            'result' => "",
        ];
        if ($result['status'] !== 200) {
            $parameters['status'] = false;
            try {
                $response = Json::decode($result['response']);
                $parameters['result'] = $response['error'] ?? $result['response'];
            } catch (\Exception|\Error $error) {
                $parameters['result'] = $result['response'];
            }
            // Языковые файлы модуля есть только для ru, поэтому сверяемся и с литералом,
            // который облако отдаёт независимо от языка портала.
            $isUnprocessed = in_array(
                $parameters['result'],
                array_filter([self::CLOUD_UNPROCESSED_RESPONSE, Loc::getMessage('BR_BAH_OCR_CLOUD_UNPROCESSED_RESPONSE')]),
                true,
            );
            // Результат ещё не готов либо облако временно недоступно — в обоих случаях
            // продолжаем опрашивать, а не завершаем задание ошибкой.
            if ($isUnprocessed || !empty($result['isRetryable'])) {
                $agentName = self::getRepeatAgent($workflowInstanceActivity, $requestId, $requestCount);
                if (!empty($agentName)) {
                    return $agentName;
                }
            }
        } else {
            try {
                $response = Json::decode($result['response']);
                $parameters['result'] = $response['text'];
            } catch (\Exception|\Error $error) {
                $parameters['result'] = $result['response'];
            }
        }

        if ($parameters['status'] === false && trim((string)$parameters['result']) === '') {
            $parameters['result'] = Loc::getMessage('BR_BAH_OCR_ERROR_QUEUE');
        }

        $event = new \Bitrix\Main\Event(
            Helpers\Options::getModuleId(),
            self::EVENT_TYPE,
            $parameters,
        );
        $event->send();

        return "";
    }


    protected static function getCloudBasePath(): string
    {
        return CloudConfig::getBaseUrl();
    }

    protected static function getCloudRepeatRequestLimit(): int
    {
        return CloudConfig::getAttemptAmountLimit();
    }

    protected static function getCloudPath($language): string
    {
        return self::getCloudBasePath() . "/ocr/convert-async?languages=$language";
    }

    protected static function getCloudResultPath(int $requestId): string
    {
        return self::getCloudBasePath() . "/ocr/result/?task_id=$requestId";
    }

    protected static function getCloudAttemptPath(int $requestId): string
    {
        return self::getCloudBasePath() . "/async/attempt?id=$requestId";
    }

    protected static function getCloudOCRResultCheckAgentName(
        string $workflowInstanceActivity,
        int    $requestId,
        int    $requestCount = 0,
    ): string
    {
        return __CLASS__ . '::cloudOCRResultCheck("' . $workflowInstanceActivity . '", ' . $requestId . ', ' . $requestCount . ');';
    }

    protected static function getRepeatAgent(string $workflowInstanceActivity, int $requestId, int $requestCount): string
    {
        $requestCount++;
        if ($requestCount > self::getCloudRepeatRequestLimit()) {
            $result = self::makeExternalRequest(
                self::getCloudAttemptPath($requestId),
                [],
                HttpClient::HTTP_GET,
                null,
                self::getJobRequestId($workflowInstanceActivity),
            );
            //todo проверки всякие перезапроса

            $requestCount = 0;
        }
        return self::getCloudOCRResultCheckAgentName($workflowInstanceActivity, $requestId, $requestCount);
    }


    /**
     * Ключ идемпотентности задания: одинаков для всех попыток одного задания,
     * чтобы повторы не тарифицировались облаком как отдельные распознавания.
     */
    protected static function getJobRequestId(string $workflowInstanceActivity): string
    {
        return ClientIdentity::buildRequestId(self::class, $workflowInstanceActivity);
    }

    /**
     * Запрос в облако: идентификация портала и повторы при временных сбоях
     * выполняются в CloudRequest.
     *
     * Задание OCR исполняется в фоновой задаче хита, а тело файла существует только
     * в памяти, поэтому отложенного переноса задания на агента здесь нет — доступны
     * только быстрые повторы внутри запроса.
     *
     * @return array{response: mixed, status: int, attempts: int, isRetryable: bool}
     */
    protected static function makeExternalRequest(
        string  $url,
        array   $headers = [],
        string  $method = HttpClient::HTTP_GET,
                $data = null,
        ?string $requestId = null,
    ): array
    {
        return CloudRequest::send($url, $headers, $method, $data, ['requestId' => $requestId]);
    }
    //endregion Cloud OCR

    protected static function getFilesInfo(array $sources, string $sourceType): array
    {
        $result = [];
        foreach ($sources as $fileId) {
            $fileInfo = self::resolveSourceFileInfo($fileId, $sourceType);

            if (!self::isSupportedImageFile($fileInfo, $error)) {
                throw new SystemException($error ?: Loc::getMessage('BR_BAH_OCR_ERROR_EMPTY_SOURCE'));
            }

            $fileContent = file_get_contents($fileInfo['path']);
            if ($fileContent === false) {
                throw new SystemException(
                    FileSourceResolver::buildOcrNotFoundMessage($fileId, $sourceType, $fileInfo['name'] ?? null)
                );
            }

            $result[] = [
                'file' => $fileContent,
                'name' => $fileInfo['name'],
                'mimeType' => $fileInfo['file_type'],
            ];
        }

        return $result;
    }

    protected static function resolveSourceFileInfo(int|string $fileId, string $sourceType): array
    {
        return FileSourceResolver::resolveForOcr($fileId, $sourceType);
    }

    private static function getSupportedFileExtentions(): array
    {
        return CloudConfig::getOcrAllFormats();
    }

    public static function isSupportedImageFile(array $fileInfo, &$error = ''): bool
    {
        if (!Connector::validateImageFileNotEmpty($fileInfo, $error)) {
            return false;
        }

        $supportedExt = self::getSupportedFileExtentions();
        if (!in_array($fileInfo['ext'], $supportedExt, true)) {
            $error = Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_EXTENSION_ERROR', [
                '#EXT#' => $fileInfo['ext'],
                '#FORMATS#' => CloudConfig::formatListForMessage($supportedExt),
            ]);
            return false;
        }
        if ($fileInfo['size'] > CloudConfig::getMaxSize()) {
            $error = Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_SIZE_ERROR', [
                '#SIZE#' => round($fileInfo['size'] / 1024 / 1024, 2),
                '#LIMIT_MB#' => CloudConfig::getMaxSizeMb(),
            ]);
            return false;
        }
        if ($fileInfo['height'] * $fileInfo['width'] > 20000000) {
            $error = Loc::getMessage('BR_BAH_UI_MODEL_PROFILE_DIMENSION_ERROR', ['#HEIGHT#' => $fileInfo['height'], '#WIDTH#' => $fileInfo['width']]);
            return false;
        }
        return true;
    }

}