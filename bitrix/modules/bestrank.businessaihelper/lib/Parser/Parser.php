<?php

namespace Bestrank\BusinessAiHelper\Parser;

use Bitrix\Main\Web\HttpClient;
use \Bitrix\Main\Web\Json;
use Bitrix\Main\SystemException;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIOFactory;
use Smalot\PdfParser;
use Bitrix\Main\Localization\Loc;
use Bestrank\BusinessAiHelper\Helpers;
use Bestrank\BusinessAiHelper\Service\CloudConfig;
use Bestrank\BusinessAiHelper\Service\CloudRequest;
use Bestrank\BusinessAiHelper\Service\ClientIdentity;
use Bestrank\BusinessAiHelper\Service\FileSourceResolver;
use Bestrank\BusinessAiHelper\Parser\PropertiesException;
use League\HTMLToMarkdown\HtmlConverter;
use League\HTMLToMarkdown\Converter\TableConverter;

class Parser
{
    public const EXECUTION_TYPE_SYNC = 'sync';
    public const EXECUTION_TYPE_ASYNC = 'async';

    public const SOURCE_TYPE_FILE = 'file';
    public const SOURCE_TYPE_LINK = 'link';
    public const SOURCE_TYPE_TEXT = 'text';

    public const RESULT_FORMAT_MD = 'md';
    public const RESULT_FORMAT_TEXT = 'text';
    public const RESULT_FORMAT_HTML = 'html';
    public const RESULT_FORMAT_DOCTAGS = 'doctags';

    protected const EVENT_TYPE = 'OnAfterFileConvert';

    public static function addConvertJob(
        string $workflowInstanceActivity,
        bool $useCloudConverter,
        string $sourceType,
        bool $parseTablesFromLink = false,
        string $requestExecutionType = null,
        string $resultFormat = null,
        string $sourceLink = null,
        string $sourceText = null,
        int $sourceFile = null,
        string $sourceFileType = null,
    ) {
        //region Verification of parameters
        $errors = [];

        $requiredFields = [
            'file' => ['sourceFile' => 'SOURCE_FILE', 'sourceFileType' => 'SOURCE_FILE_TYPE'],
            'link' => ['sourceLink' => 'sourceLink'],
            'text' => ['sourceText' => 'sourceText'],
        ];

        if ($useCloudConverter) {
            if (!isset($requiredFields[$sourceType])) {
                $errors[] = 'sourceType';
            } else {
                foreach ($requiredFields[$sourceType] as $field => $errorCode) {
                    if (empty($$field)) {
                        $errors[] = $errorCode;
                    }
                }
            }
        } else {
            foreach ($requiredFields['file'] as $field => $errorCode) {
                if (empty($$field)) {
                    $errors[] = $errorCode;
                }
            }
        }

        if (!empty($errors)) {
            throw new PropertiesException(implode('|', $errors));
        }
        //endregion Verification of parameters

        if ($useCloudConverter) {
            self::addCloudConverterJob(
                $workflowInstanceActivity,
                $sourceType,
                $parseTablesFromLink,
                $requestExecutionType,
                $resultFormat,
                $sourceLink,
                $sourceText,
                $sourceFile,
                $sourceFileType,
            );
        } else {
            self::addLocalConverterJob($workflowInstanceActivity, $sourceFile, $sourceFileType);
        }
    }

    public static function removeConvertJob(
        string $workflowInstanceActivity,
        bool $useCloudConverter,
        string $sourceType,
        bool $parseTablesFromLink = false,
        string $requestExecutionType = null,
        string $resultFormat = null,
        string $sourceLink = null,
        string $sourceText = null,
        int $sourceFile = null,
        string $sourceFileType = null,
    ){
        if ($useCloudConverter) {
            self::removeCloudConverterJob(
                $workflowInstanceActivity,
                $sourceType,
                $parseTablesFromLink,
                $requestExecutionType,
                $resultFormat,
                $sourceLink,
                $sourceText,
                $sourceFile,
                $sourceFileType,
            );
        } else {
            self::removeLocalConverterJob($workflowInstanceActivity, $sourceFile, $sourceFileType);
        }

    }

    protected static function getParamsForCloudConverterAgent(
        string $workflowInstanceActivity,
        string $sourceType,
        bool   $parseTablesFromLink = false,
        string $requestExecutionType = null,
        string $resultFormat = null,
        string $sourceLink = null,
        string $sourceText = null,
        int    $sourceFile = null,
        string $sourceFileType = null,
    ): string
    {
        switch ($sourceType) {
            case 'file':
                $source = implode(',', [$sourceFile, $sourceFileType]);
                break;
            case 'text':
                $source = trim($sourceText);
                break;
            case 'link':
                $source = trim($sourceLink);
                break;
        }

        if (empty($source)) {
            throw new \Exception(Loc::getMessage('BR_BAH_PARSER_ERROR_EMPTY_SOURCE'));
        }

        $params = var_export($workflowInstanceActivity, true) . ', ';
        $params .= var_export($source, true) . ', ';
        $params .= var_export($sourceType, true) . ', ';
        $params .= var_export($parseTablesFromLink, true) . ', ';
        $params .= var_export($requestExecutionType, true) . ', ';
        $params .= var_export($resultFormat, true) . ', ';

        $paramsString = Json::encode([
            'workflowInstanceActivity' => $workflowInstanceActivity,
            'source' => $source,
            'sourceType' => $sourceType,
            'parseTablesFromLink' => $parseTablesFromLink,
            'requestExecutionType' => $requestExecutionType,
            'resultFormat' => $resultFormat
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);

        $rows = \Bestrank\BusinessAiHelper\Model\JobParamsTable::query()
            ->where('PARAMS', $paramsString)
            ->setSelect(['ID'])
            ->fetch();

        $paramsId = $rows['ID'] ?? null;

        if (empty($paramsId)) {
            $result = \Bestrank\BusinessAiHelper\Model\JobParamsTable::add([
                "fields" => ["PARAMS" => $paramsString]
            ]);

            if (!$result->isSuccess()) {
                throw new \Exception(Loc::getMessage('BR_BAH_PARSER_ERROR_SAVE_PARAMS'));
            }
            $paramsId = $result->getId();
        }

        return $paramsId;
    }

    //region Cloud file converter
    protected static function addCloudConverterJob(
        string $workflowInstanceActivity,
        string $sourceType,
        bool $parseTablesFromLink = false,
        string $requestExecutionType = null,
        string $resultFormat = null,
        string $sourceLink = null,
        string $sourceText = null,
        int $sourceFile = null,
        string $sourceFileType = null,
    ) {
        $paramsId = self::getParamsForCloudConverterAgent(
            $workflowInstanceActivity,
            $sourceType,
            $parseTablesFromLink,
            $requestExecutionType,
            $resultFormat,
            $sourceLink,
            $sourceText,
            $sourceFile,
            $sourceFileType
        );

        \CAgent::AddAgent(
            self::getCloudConverterJobAgentName($paramsId),
            "bestrank.businessaihelper",
            "N",
            60,
        );
    }
    protected static function removeCloudConverterJob(
        string $workflowInstanceActivity,
        string $sourceType,
        bool $parseTablesFromLink = false,
        string $requestExecutionType = null,
        string $resultFormat = null,
        string $sourceLink = null,
        string $sourceText = null,
        int $sourceFile = null,
        string $sourceFileType = null,
    ): void
    {
        $paramsId = self::getParamsForCloudConverterAgent(
            $workflowInstanceActivity,
            $sourceType,
            $parseTablesFromLink,
            $requestExecutionType,
            $resultFormat,
            $sourceLink,
            $sourceText,
            $sourceFile,
            $sourceFileType
        );

        // Снимаем и исходный агент, и агенты отложенных повторных попыток этого же задания.
        for ($attempt = 0; $attempt <= CloudConfig::MAX_AGENT_RETRY_ATTEMPTS; $attempt++) {
            \CAgent::RemoveAgent(
                self::getCloudConverterJobAgentName($paramsId, $attempt),
                "bestrank.businessaihelper",
            );
        }

        self::removeJobParamsById($paramsId);
    }

    protected static function getRequestFileBody(int $sourceFile, string $sourceFileType): string
    {
        $fileInfo = self::getFileInfo($sourceFile, $sourceFileType);
        self::validateCloudConverterFile($fileInfo);
        $originFilePath = $fileInfo['filePath'];
        $origFile = new \Bitrix\Main\IO\File($originFilePath);

        $fileName = basename($originFilePath);
        if (pathinfo($fileName, PATHINFO_EXTENSION) === "") {
            $fileName = $fileInfo['originalName'];
        }
        if (pathinfo($fileName, PATHINFO_EXTENSION) === "" && !empty($fileInfo['fileDiskName'])) {
            $fileName = $fileInfo['fileDiskName'];
        }
        if (pathinfo($fileName, PATHINFO_EXTENSION) === "" && !empty($fileInfo['fileDiskName'])) {
            throw new \Exception(Loc::getMessage('BR_BAH_PARSER_ERROR_FILE_NAME', ['#FILE_NAME#' => $originFilePath]));
        }

        if (!$origFile->isExists()) {
            throw new \Exception(Loc::getMessage('BR_BAH_PARSER_ERROR_FILE_NOT_FOUND', ['#FILE#' => $originFilePath]));
        }

        $boundary = 'WebAppBoundary';
        $fileContent = file_get_contents($originFilePath);
        $body = "--{$boundary}\r\n";
        $body .= 'Content-Disposition: form-data; name="uploaded_file"; filename="' . $fileName . '"' . "\r\n\r\n";
        $body .= $fileContent . "\r\n";
        $body .= "--{$boundary}--\r\n";

        return $body;
    }

    /**
     * @param int|null $paramsId идентификатор строки с параметрами задания
     * @param int $attempt номер отложенной повторной попытки (0 — первый запуск задания)
     */
    public static function cloudConverterJob($paramsId = null, $attempt = 0): void
    {
        try {
            $paramsId = (int) $paramsId;
            $attempt = (int) $attempt;
            if ($paramsId === null || $paramsId <= 0) {
                return;
            }
            $row = \Bestrank\BusinessAiHelper\Model\JobParamsTable::query()
                ->where('ID', $paramsId)
                ->setSelect(['ID', 'PARAMS'])
                ->fetch();

            if (!$row || empty($row['PARAMS'])) {
                return;
            }
            $jobParams = Json::decode($row['PARAMS']);
        } catch (\Throwable $e) {
            return;
        }

        try {
            $parameters = [
                "bestrank.businessaihelper",
                "OnAfterFileConvert",
                0,
                'id' => $jobParams['workflowInstanceActivity'],
                'status' => true,
                'result' => "",
            ];

            $cloudPath = self::getCloudPath(
                $jobParams['sourceType'],
                $jobParams['parseTablesFromLink'],
                $jobParams['requestExecutionType'],
            );

            $headers = [
                'Content-Type' => 'application/json',
            ];
            if ($jobParams['sourceType'] === self::SOURCE_TYPE_FILE) {
                $headers['Content-Type'] = 'multipart/form-data; boundary=WebAppBoundary';
            }

            $sendData = [
                "return_format" => "print",
                "target_format" => $jobParams['resultFormat'] ?? self::RESULT_FORMAT_MD,
                "text_format" => "md",
            ];
            switch ($jobParams['sourceType']) {
                case self::SOURCE_TYPE_TEXT:
                    $sendData["text"] = $jobParams['source'];
                    $sendData = Json::encode($sendData);
                    break;
                case self::SOURCE_TYPE_LINK:
                    $sendData["link"] = $jobParams['source'];
                    $sendData = Json::encode($sendData);
                    break;
                case self::SOURCE_TYPE_FILE:
                    [$sourceFile, $sourceFileType] = explode(',', $jobParams['source']);
                    $sendData = self::getRequestFileBody((int)$sourceFile, $sourceFileType);
                    break;
            }

            $result = self::makeExternalRequest(
                $cloudPath,
                $headers,
                HttpClient::HTTP_POST,
                $sendData,
                self::getJobRequestId($jobParams['workflowInstanceActivity'], $paramsId),
            );

            if ($result['status'] !== 200) {
                // Временный сбой облака не должен ронять бизнес-процесс:
                // задание переносится на агента и повторяется позже.
                if (self::scheduleJobRetry($paramsId, $attempt, $result)) {
                    return;
                }

                $parameters['status'] = false;
                $parameters['result'] = self::getCloudResponseError($result['response']);
            } elseif ($jobParams['requestExecutionType'] === self::EXECUTION_TYPE_ASYNC) {
                $response = self::decodeCloudResponse($result['response']);
                if ($response === null) {
                    throw new \Exception((string)$result['response']);
                }

                $requestId = (int)($response['id'] ?? 0);
                if (!$requestId) {
                    throw new \Exception(Loc::getMessage('BR_BAH_PARSER_ERROR_QUEUE'));
                }
                \CAgent::AddAgent(
                    self::getCloudConverterResultCheckAgentName($jobParams['workflowInstanceActivity'], $requestId),
                    Helpers\Options::getModuleId(),
                    "Y",
                    "120",
                    "",
                    'Y',
                    (new \Bitrix\Main\Type\DateTime())->add('+2 minute')->format('d.m.Y H:i:00'),
                );
                return;
            } else {
                // Синхронный запрос возвращает результат конвертации простым текстом, а не json
                $parameters['result'] = self::getCloudResponseText($result['response']);
            }
        } catch (\Throwable $e) {
            $parameters['status'] = false;
            $parameters['result'] = $e->getMessage();
        }

        $event = new \Bitrix\Main\Event(
            Helpers\Options::getModuleId(),
            self::EVENT_TYPE,
            $parameters,
        );
        $event->send();
        self::removeJobParamsById($paramsId);
    }


    public static function cloudConverterResultCheck(
        string $workflowInstanceActivity,
        int $requestId,
        int $requestCount = 0,
    ): string {
        $result = self::makeExternalRequest(
            self::getCloudResultPath($requestId),
            [],
            HttpClient::HTTP_GET,
            null,
            self::getJobRequestId($workflowInstanceActivity, $requestId),
        );

        $parameters = [
            "bestrank.businessaihelper",
            "OnAfterFileConvert",
            0,
            'id' => $workflowInstanceActivity,
            'status' => true,
            'result' => "",
        ];
        if ($result['status'] !== 200) {
            $parameters['status'] = false;
            $parameters['result'] = self::getCloudResponseError($result['response']);
            $isUnprocessed = $parameters['result'] === Loc::getMessage('BR_BAH_PARSER_CLOUD_UNPROCESSED_RESPONSE');
            // Результат ещё не готов либо облако временно недоступно — в обоих случаях
            // продолжаем опрашивать, а не завершаем задание ошибкой.
            if ($isUnprocessed || !empty($result['isRetryable'])) {
                $agentName = self::getRepeatAgent($workflowInstanceActivity, $requestId, $requestCount);
                if (!empty($agentName)) {
                    return $agentName;
                }
            }
        } else {
            $parameters['result'] = self::getCloudResponseText($result['response']);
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

    protected static function getCloudPath(
        string $sourceType,
        bool $parseTablesFromLink,
        string $requestExecutionType,
    ): string {
        $executionPaths = [
            self::EXECUTION_TYPE_SYNC => '/convert',
            self::EXECUTION_TYPE_ASYNC => '/async',
        ];

        $sourcePaths = [
            self::SOURCE_TYPE_TEXT => '/text',
            self::SOURCE_TYPE_LINK => '/link',
            self::SOURCE_TYPE_FILE => '/file',
        ];

        if (!isset($executionPaths[$requestExecutionType])) {
            throw new \InvalidArgumentException(Loc::getMessage('BR_BAH_PARSER_ERROR_INVALID_EXECUTION_TYPE'));
        }

        if (!isset($sourcePaths[$sourceType])) {
            throw new \InvalidArgumentException(Loc::getMessage('BR_BAH_PARSER_ERROR_INVALID_SOURCE_TYPE'));
        }

        $parsingPath = $sourceType === 'text' ? '/full' : ($parseTablesFromLink ? '/tables' : '/full');

        return self::getCloudBasePath() . $executionPaths[$requestExecutionType] . $sourcePaths[$sourceType] . $parsingPath;
    }

    protected static function getCloudResultPath(int $requestId): string
    {
        return self::getCloudBasePath()."/async/get?id=$requestId";
    }

    protected static function getCloudAttemptPath(int $requestId): string
    {
        return self::getCloudBasePath()."/async/attempt?id=$requestId";
    }

    protected static function getCloudConverterJobAgentName(int $paramsId, int $attempt = 0): string
    {
        // Имя первой попытки остаётся прежним — агенты, созданные до появления
        // повторных попыток, продолжают работать без изменений.
        return $attempt > 0
            ? self::class . "::cloudConverterJob($paramsId, $attempt);"
            : self::class . "::cloudConverterJob($paramsId);";
    }

    /**
     * Ключ идемпотентности задания: одинаков для всех попыток одного и того же задания,
     * чтобы повторы не тарифицировались облаком как отдельные конвертации.
     */
    protected static function getJobRequestId(string $workflowInstanceActivity, int $id): string
    {
        return ClientIdentity::buildRequestId(self::class, $workflowInstanceActivity, (string)$id);
    }

    /**
     * Переносит задание на агента для повторной попытки, если ошибка облака временная
     * и лимит переносов не исчерпан.
     *
     * @param array $result результат CloudRequest::send()
     * @return bool true — повтор запланирован, задание завершать не нужно
     */
    protected static function scheduleJobRetry(int $paramsId, int $attempt, array $result): bool
    {
        if (empty($result['isRetryable'])) {
            return false;
        }

        $nextAttempt = $attempt + 1;
        if ($nextAttempt > CloudConfig::getAgentRetryAttempts()) {
            return false;
        }

        $delay = CloudConfig::getAgentRetryDelay();

        \CAgent::AddAgent(
            self::getCloudConverterJobAgentName($paramsId, $nextAttempt),
            Helpers\Options::getModuleId(),
            "N",
            $delay,
            "",
            'Y',
            ConvertTimeStamp(time() + $delay, "FULL"),
        );

        return true;
    }

    protected static function getCloudConverterResultCheckAgentName(
        string $workflowInstanceActivity,
        int $requestId,
        int $requestCount = 0,
    ): string {
        return __CLASS__ . '::cloudConverterResultCheck("' . $workflowInstanceActivity . '", ' . $requestId . ', ' . $requestCount . ');';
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
                self::getJobRequestId($workflowInstanceActivity, $requestId),
            );
            //todo проверки всякие перезапроса

            $requestCount = 0;
        }
        return self::getCloudConverterResultCheckAgentName($workflowInstanceActivity, $requestId, $requestCount);
    }


    /**
     * Ответ облачного конвертера приходит либо в json (асинхронные запросы, ошибки),
     * либо простым текстом (результат синхронного запроса).
     *
     * @param mixed $response
     * @return array|null массив с данными json либо null, если ответ не является json-объектом
     */
    protected static function decodeCloudResponse($response): ?array
    {
        if (!is_string($response) || trim($response) === '') {
            return null;
        }

        try {
            $decoded = Json::decode($response);
        } catch (\Exception | \Error $error) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Возвращает текст конвертации: из поля text json-ответа либо ответ целиком, если это простой текст.
     *
     * @param mixed $response
     */
    protected static function getCloudResponseText($response): string
    {
        $decoded = self::decodeCloudResponse($response);
        if ($decoded !== null && isset($decoded['text'])) {
            return (string)$decoded['text'];
        }

        return is_string($response) ? $response : '';
    }

    /**
     * Возвращает описание ошибки: из поля error json-ответа либо ответ целиком, если это простой текст.
     *
     * @param mixed $response
     */
    protected static function getCloudResponseError($response): string
    {
        $decoded = self::decodeCloudResponse($response);
        if ($decoded !== null && isset($decoded['error']) && is_scalar($decoded['error'])) {
            return (string)$decoded['error'];
        }

        return is_string($response) ? $response : '';
    }

    /**
     * Запрос в облако: идентификация портала и быстрые повторы при временных сбоях
     * выполняются в CloudRequest.
     *
     * @return array{response: mixed, status: int, attempts: int, isRetryable: bool}
     */
    protected static function makeExternalRequest(
        string $url,
        array $headers = [],
        string $method = HttpClient::HTTP_GET,
        $data = null,
        ?string $requestId = null,
    ): array {
        return CloudRequest::send($url, $headers, $method, $data, ['requestId' => $requestId]);
    }
    //endregion Cloud file converter


    //region Local file converter
    protected static function getParamsForLocalConverterAgent(
        string $workflowInstanceActivity,
        int $sourceFile,
        string $sourceFileType,
    ): int
    {
        $fileInfo = self::getFileInfo($sourceFile, $sourceFileType);

        $paramsString = Json::encode([
            'workflowInstanceActivity' => $workflowInstanceActivity,
            'fileInfo' => $fileInfo,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES
        );

        $rows = \Bestrank\BusinessAiHelper\Model\JobParamsTable::query()
            ->where('PARAMS', $paramsString)
            ->setSelect(['ID'])
            ->fetch();

        $paramsId = $rows['ID'] ?? null;

        if (empty($paramsId)) {
            $result = \Bestrank\BusinessAiHelper\Model\JobParamsTable::add([
                "fields" => ["PARAMS" => $paramsString]
            ]);

            if (!$result->isSuccess()) {
                throw new \Exception(Loc::getMessage('BR_BAH_PARSER_ERROR_SAVE_PARAMS'));
            }
            $paramsId = $result->getId();
        }

        return $paramsId;
    }

    protected static function addLocalConverterJob(
        string $workflowInstanceActivity,
        int $sourceFile,
        string $sourceFileType,
    ): void
    {
        $paramsId = self::getParamsForLocalConverterAgent($workflowInstanceActivity, $sourceFile, $sourceFileType);
        \CAgent::AddAgent(
            self::class . "::localConverterJob($paramsId);",
            "bestrank.businessaihelper",
            "N",
            60,
        );
    }
    protected static function removeLocalConverterJob(
        string $workflowInstanceActivity,
        int $sourceFile,
        string $sourceFileType,
    ): void
    {
        $paramsId = self::getParamsForLocalConverterAgent($workflowInstanceActivity, $sourceFile, $sourceFileType);
        \CAgent::RemoveAgent(
            self::class . "::localConverterJob($paramsId);",
            "bestrank.businessaihelper",
        );
        self::removeJobParamsById($paramsId);
    }

    public static function localConverterJob(int $paramsId = null): void
    {
        if ($paramsId === null || $paramsId <= 0) {
            return;
        }
        $row = \Bestrank\BusinessAiHelper\Model\JobParamsTable::query()
            ->where('ID', $paramsId)
            ->setSelect(['ID', 'PARAMS'])
            ->fetch();

        if (!$row || empty($row['PARAMS'])) {
            return;
        }

        try {
            $jobParams = Json::decode($row['PARAMS']);
        } catch (\Throwable $e) {
            return;
        }

        if (!isset($jobParams['workflowInstanceActivity']) || !isset($jobParams['fileInfo'])) {
            return;
        }

        $parameters = [
            "bestrank.businessaihelper",
            "OnAfterFileConvert",
            0,
            'id' => $jobParams['workflowInstanceActivity'],
            'status' => true,
            'result' => "",
        ];
        try {
            $parameters['result'] = self::fileTextParser($jobParams['fileInfo']);
        } catch (\Throwable $e) {
            $parameters['status'] = false;
            $parameters['result'] = $e->getMessage();
        }

        $event = new \Bitrix\Main\Event(
            Helpers\Options::getModuleId(),
            self::EVENT_TYPE,
            $parameters,
        );
        $event->send();
        self::removeJobParamsById($paramsId);
    }

    public static function fileTextParser(array $fileInfo): string
    {
        $plantText = "";
        $path = $fileInfo['filePath'];
        $extension = mb_strtolower(pathinfo($fileInfo['originalName'], PATHINFO_EXTENSION));
        require_once __DIR__ . '/../vendor/autoload.php';

        switch ($extension) {
            case 'pdf':
                $plantText = self::convertPdfToText($path);
                break;
            case 'odt':
                $plantText = self::convertDocxToHtml($path, 'ODText');
                break;
            case 'docx':
                $plantText = self::convertDocxToHtml($path, 'Word2007');
                break;
            case 'xls':
            case 'xlsx':
                $plantText = self::convertExcelToText($path);
                break;
            default:
                throw new SystemException(
                    Loc::getMessage('BR_BAH_PARSER_ERROR_TYPE_FILE_NOT_SUPPORTED', ['#EXTENSION#' => $extension]),
                );
        }

        return $plantText;
    }

    public static function convertDocxToHtml($docxFile, $readerName = 'Word2007')
    {
        try {
            if (!file_exists($docxFile)) {
                throw new SystemException(
                    Loc::getMessage('BR_BAH_PARSER_ERROR_FILE_NOT_FOUND', ['#FILE#' => $docxFile]),
                );
            }

            if (version_compare(phpversion(), '8.2.0', '<')) {
                throw new SystemException(
                    Loc::getMessage('BR_BAH_PARSER_ERROR_PHP_VERSION', ['#PHP_VERSION#' => phpversion()]),
                );
            }

            $phpWord = IOFactory::load($docxFile, $readerName);
            foreach ($phpWord->getSections() as $section) {
                foreach ($section->getElements() as $element) {
                    if ($element instanceof TextRun) {
                        $paragraph = '<p>';
                        foreach ($element->getElements() as $textElement) {
                            if ($textElement instanceof Text) {
                                $text = htmlspecialchars($textElement->getText());
                                if ($textElement->getFontStyle()) {
                                    $style = $textElement->getFontStyle();
                                    if ($style->isBold()) {
                                        $text = "<strong>{$text}</strong>";
                                    }
                                    if ($style->isItalic()) {
                                        $text = "<em>{$text}</em>";
                                    }
                                    if ($style->getUnderline() !== 'none') {
                                        $text = "<u>{$text}</u>";
                                    }
                                }
                                $paragraph .= $text;
                            }
                        }
                        $html .= $paragraph . '</p>';
                    }elseif ($element instanceof Text) {
                        $text = htmlspecialchars($element->getText());
                        if ($element->getFontStyle()) {
                            $style = $element->getFontStyle();
                            if ($style->isBold()) {
                                $text = "<strong>{$text}</strong>";
                            }
                            if ($style->isItalic()) {
                                $text = "<em>{$text}</em>";
                            }
                            if ($style->getUnderline() !== 'none') {
                                $text = "<u>{$text}</u>";
                            }
                        }
                        $html .= $text;
                    } elseif (method_exists($element, 'getRows')) {
                        $html .= '<table border="1" cellpadding="5">';
                        foreach ($element->getRows() as $row) {
                            $html .= '<tr>';
                            foreach ($row->getCells() as $cell) {
                                $html .= '<td>';
                                foreach ($cell->getElements() as $cellElement) {
                                    if ($cellElement instanceof TextRun) {
                                        foreach ($cellElement->getElements() as $textElement) {
                                            if ($textElement instanceof Text) {
                                                $html .= htmlspecialchars($textElement->getText());
                                            }
                                        }
                                    }
                                }
                                $html .= '</td>';
                            }
                            $html .= '</tr>';
                        }
                        $html .= '</table>';
                    }
                }
            }

            $converter = new HtmlConverter();
            $converter->getEnvironment()->addConverter(new TableConverter());
            $html = $converter->convert($html);
            return $html;
        } catch (SystemException $e) {
            return Loc::getMessage(
                'BR_BAH_PARSER_ERROR_DURING_CONVERSION',
                ['#ERROR#' => $e->getMessage()],
            );
        }
    }

    public static function convertDocxToText($docxFile)
    {
        try {
            if (!file_exists($docxFile)) {
                throw new SystemException(
                    Loc::getMessage('BR_BAH_PARSER_ERROR_FILE_NOT_FOUND', ['#FILE#' => $docxFile]),
                );
            }

            $phpWord = IOFactory::load($docxFile);
            $text = '';

            foreach ($phpWord->getSections() as $section) {
                foreach ($section->getElements() as $element) {
                    if ($element instanceof TextRun) {
                        $text .= extractTextFromElement($element) . "\n";
                    } elseif (method_exists($element, 'getRows')) {
                        foreach ($element->getRows() as $row) {
                            foreach ($row->getCells() as $cell) {
                                foreach ($cell->getElements() as $cellElement) {
                                    if ($cellElement instanceof TextRun) {
                                        $text .= extractTextFromElement($cellElement) . "\t";
                                    }
                                }
                            }
                            $text .= "\n";
                        }
                    }
                }
            }

            return trim($text);
        } catch (SystemException $e) {
            return Loc::getMessage(
                'BR_BAH_PARSER_ERROR_DURING_CONVERSION',
                ['#ERROR#' => $e->getMessage()],
            );
        }
    }

    public static function convertPdfToText($file)
    {
        $pdfFile = $file;
        $parser = new PdfParser\Parser();
        return $parser->parseFile($pdfFile)->getText();
    }

    public static function convertExcelToText($inputFile)
    {
        if (version_compare(phpversion(), '8.2.0', '<')) {
            throw new SystemException(
                Loc::getMessage('BR_BAH_PARSER_ERROR_PHP_VERSION', ['#PHP_VERSION#' => phpversion()]),
            );
        }
        $spreadsheet = SpreadsheetIOFactory::load($inputFile);
        $worksheet = $spreadsheet->getActiveSheet();

        $markdown = '';
        $rowIterator = $worksheet->getRowIterator();

        $maxColumn = $worksheet->getHighestDataColumn();
        $maxColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($maxColumn);
        $headerRow = true;

        foreach ($rowIterator as $row) {
            $cellIterator = $row->getCellIterator('A', $maxColumn);
            $cellIterator->setIterateOnlyExistingCells(false);

            $rowData = [];
            foreach ($cellIterator as $cell) {
                $value = $cell->getCalculatedValue() ?? '';
                $value = str_replace(["\r\n", "\n", "\r"], "<br>", $value);
                $value = str_replace('|', '\|', $value);

                $rowData[] = $value;
            }

            if (!empty(array_filter($rowData))) {
                $markdown .= '| ' . implode(' | ', $rowData) . ' |' . PHP_EOL;

                if ($headerRow) {
                    $markdown .= '| ' . implode(' | ', array_fill(0, $maxColumnIndex, '---')) . ' |' . PHP_EOL;
                    $headerRow = false;
                }
            }
        }

        return $markdown;
    }

    //endregion Local file converter


    protected static function getFileInfo(int $sourceFile, string $sourceFileType): array
    {
        return FileSourceResolver::resolveForParser($sourceFile, $sourceFileType);
    }

    protected static function validateCloudConverterFile(array $fileInfo): void
    {
        $extension = mb_strtolower(pathinfo((string)$fileInfo['originalName'], PATHINFO_EXTENSION));
        if ($extension === '' && !empty($fileInfo['fileDiskName'])) {
            $extension = mb_strtolower(pathinfo((string)$fileInfo['fileDiskName'], PATHINFO_EXTENSION));
        }

        if (!CloudConfig::isConverterExtensionSupported($extension)) {
            throw new SystemException(
                Loc::getMessage('BR_BAH_PARSER_CLOUD_EXTENSION_ERROR', [
                    '#EXTENSION#' => $extension,
                    '#FORMATS#' => CloudConfig::formatListForMessage(CloudConfig::getAllFormats()),
                ]),
            );
        }

        $fileSize = (int)($fileInfo['fileSize'] ?? 0);
        if ($fileSize <= 0 && !empty($fileInfo['filePath']) && is_file($fileInfo['filePath'])) {
            $actualSize = filesize($fileInfo['filePath']);
            if ($actualSize !== false) {
                $fileSize = (int)$actualSize;
            }
        }

        if ($fileSize > CloudConfig::getMaxSize()) {
            throw new SystemException(
                Loc::getMessage('BR_BAH_PARSER_CLOUD_SIZE_ERROR', [
                    '#SIZE#' => round($fileSize / 1024 / 1024, 2),
                    '#LIMIT_MB#' => CloudConfig::getMaxSizeMb(),
                ]),
            );
        }
    }

    protected static function removeJobParamsById(int $paramsId = null): void
    {
        \Bestrank\BusinessAiHelper\Model\JobParamsTable::delete($paramsId);
    }
}