<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Web\HttpClient;
use CIBlockElement;
use Hardcode\AiContentGenerator\Config\Options;
use Hardcode\AiContentGenerator\Exception\SeoPaymentRequiredException;
use Hardcode\AiContentGenerator\Helper\OutboundUrlGuard;

class SeoExternalService
{
    public const PIPELINE = 'product_description';
    public const PIPELINE_VERSION = 6;
    public const MAX_RETRIES = 3;
    public const POLL_INTERVAL_SEC = 10;
    public const POLL_TIMEOUT_SEC = 900;
    public const CHECKS_TIMEOUT_SEC = 120;

    private static ?int $resolvedPipelineVersion = null;

    public static function isConfigured(): bool
    {
        return self::getBaseUrl() !== '' && Options::get('seo_api_key') !== '';
    }

    public static function getBaseUrl(): string
    {
        return rtrim(Options::get('seo_api_base_url', 'https://api.bot-gena.ru'), '/');
    }

    public static function getResolvedPipelineVersion(): int
    {
        if (self::$resolvedPipelineVersion !== null) {
            return self::$resolvedPipelineVersion;
        }

        if (!self::isConfigured()) {
            self::$resolvedPipelineVersion = self::PIPELINE_VERSION;

            return self::$resolvedPipelineVersion;
        }

        try {
            $catalog = SeoBillingService::getGenerationProducts();
            $defaultCode = SeoBillingService::getDefaultPipelineCode($catalog);
            self::$resolvedPipelineVersion = SeoBillingService::resolveActiveVersion($catalog, $defaultCode);

            return self::$resolvedPipelineVersion;
        } catch (\Throwable) {
            /* fallback */
        }

        self::$resolvedPipelineVersion = self::PIPELINE_VERSION;

        return self::$resolvedPipelineVersion;
    }

    public static function validateKey(?string $apiKey = null): bool
    {
        $key = $apiKey ?? Options::get('seo_api_key');
        if ($key === '') {
            throw new \RuntimeException('SEO API key не задан');
        }

        self::requestApi('GET', '/api/external/generations/00000000-0000-0000-0000-000000000000', null, $key);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function buildProductPayload(
        int $iblockId,
        int $elementId,
        string $brief,
        int $maxWords,
        bool $autoStart,
        ?string $pipelineCode = null,
        ?int $pipelineVersion = null
    ): array {
        $fields = self::collectProductFields($iblockId, $elementId, $brief, $maxWords);

        $pipelineCode = $pipelineCode !== null && $pipelineCode !== ''
            ? $pipelineCode
            : self::PIPELINE;
        $pipelineVersion = $pipelineVersion !== null && $pipelineVersion > 0
            ? $pipelineVersion
            : self::getResolvedPipelineVersion();

        return array_merge($fields, [
            'auto_start' => $autoStart,
            'pipeline' => $pipelineCode,
            'pipeline_version' => $pipelineVersion,
        ]);
    }

    /**
     * Позиция batch: client_ref + input (kebab-case), как в External API §7.5.
     *
     * @return array<string, mixed>
     */
    public static function buildBatchItemPayload(
        int $iblockId,
        int $elementId,
        string $brief,
        int $maxWords
    ): array {
        $fields = self::collectProductFields($iblockId, $elementId, $brief, $maxWords);

        return [
            'client_ref' => (string)$elementId,
            'input' => self::productFieldsToKebabInput($fields),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function collectProductFields(
        int $iblockId,
        int $elementId,
        string $brief,
        int $maxWords
    ): array {
        IblockCatalogService::ensureIblock();
        $element = CIBlockElement::GetList(
            [],
            ['ID' => $elementId, 'IBLOCK_ID' => $iblockId],
            false,
            false,
            ['ID', 'NAME']
        )->Fetch();

        if (!$element) {
            throw new \RuntimeException('Товар #' . $elementId . ' не найден');
        }

        $productName = PropertyMapService::buildProductName($iblockId, $elementId);
        $specifications = PropertyMapService::buildSpecificationsText($iblockId, $elementId, true);
        $productUrl = IblockCatalogService::getElementPublicUrl($iblockId, $elementId);

        if ($specifications === '' && $productUrl === '') {
            throw new \RuntimeException(
                'Для SEO PRO сопоставьте характеристики товара, либо убедитесь, что у товара есть публичный URL'
            );
        }

        if ($productName === '') {
            throw new \RuntimeException('Для SEO PRO укажите название товара в сопоставлении свойств или заполните поле NAME');
        }

        $payload = [
            'product_name' => $productName,
            'language' => 'ru',
            'max_words' => max(50, min(5000, $maxWords)),
        ];

        if ($specifications !== '') {
            $payload['specifications'] = $specifications;
        }
        if ($productUrl !== '') {
            $payload['product_url'] = $productUrl;
        }
        if (trim($brief) !== '') {
            $payload['brief'] = trim($brief);
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function productFieldsToKebabInput(array $fields): array
    {
        $map = [
            'product_name' => 'product-name',
            'product_url' => 'our_product',
            'max_words' => 'max-words',
        ];

        $input = [];
        foreach ($fields as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $inputKey = $map[$key] ?? $key;
            $input[$inputKey] = $value;
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function wrapPayloadAsKebabInput(array $payload): array
    {
        $rootKeys = ['auto_start', 'pipeline', 'pipeline_version'];
        $fields = array_diff_key($payload, array_flip($rootKeys));

        $wrapped = [];
        foreach ($rootKeys as $key) {
            if (array_key_exists($key, $payload)) {
                $wrapped[$key] = $payload[$key];
            }
        }
        $wrapped['input'] = self::productFieldsToKebabInput($fields);

        return $wrapped;
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    public static function extractMessages(array $data): array
    {
        $messages = [];

        $presale = $data['presale'] ?? null;
        if (is_array($presale)) {
            foreach ((array)($presale['messages'] ?? []) as $message) {
                $message = trim((string)$message);
                if ($message !== '') {
                    $messages[] = $message;
                }
            }
        }

        $validationText = self::formatValidationError($data);
        if ($validationText !== '' && $validationText !== 'Ошибка SEO-сервиса') {
            $messages[] = $validationText;
        }

        $failureText = SeoApiCatalogService::formatFailure(is_array($data['failure'] ?? null) ? $data['failure'] : null);
        if ($failureText !== '') {
            $messages[] = $failureText;
        }

        if ($messages === []) {
            $statusDescription = trim((string)($data['status_description'] ?? ''));
            if ($statusDescription !== '') {
                $messages[] = $statusDescription;
            }
        }

        return array_values(array_unique($messages));
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function isChecksReady(array $data): bool
    {
        $checks = $data['checks'] ?? null;
        if (!is_array($checks)) {
            return false;
        }

        return !empty($checks['ready_to_start']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function startGeneration(string $key): array
    {
        $response = self::requestApi('POST', '/api/external/generations/' . rawurlencode($key) . '/start');

        return (array)($response['data'] ?? $response);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<string, mixed>
     */
    public static function createBatch(array $items, bool $autoStart = true, ?string $pipelineCode = null, ?int $pipelineVersion = null): array
    {
        $pipelineCode = $pipelineCode !== null && $pipelineCode !== ''
            ? $pipelineCode
            : self::PIPELINE;
        $pipelineVersion = $pipelineVersion !== null && $pipelineVersion > 0
            ? $pipelineVersion
            : self::getResolvedPipelineVersion();

        $response = self::requestApi('POST', '/api/external/generations/batch', [
            'pipeline' => $pipelineCode,
            'pipeline_version' => $pipelineVersion,
            'auto_start' => $autoStart,
            'items' => $items,
        ]);

        return (array)($response['data'] ?? $response);
    }

    public static function startBatch(string $batchKey): array
    {
        $response = self::requestApi(
            'POST',
            '/api/external/generations/batch/' . rawurlencode($batchKey) . '/start'
        );

        return (array)($response['data'] ?? $response);
    }

    /**
     * @return array<string, mixed>
     */
    public static function getBatch(string $batchKey): array
    {
        $response = self::requestApi('GET', '/api/external/generations/batch/' . rawurlencode($batchKey));

        return (array)($response['data'] ?? $response);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function createGeneration(array $payload): array
    {
        $response = self::requestApi(
            'POST',
            '/api/external/generations',
            self::wrapPayloadAsKebabInput($payload)
        );

        return (array)($response['data'] ?? $response);
    }

    /**
     * @return array<string, mixed>
     */
    public static function getGeneration(string $key): array
    {
        $response = self::requestApi('GET', '/api/external/generations/' . rawurlencode($key));

        return (array)($response['data'] ?? $response);
    }

    /**
     * Ожидание завершения проверки входных данных (presale / checks).
     *
     * @return array<string, mixed>
     */
    public static function pollUntilChecksReady(string $key, ?int $timeoutSec = null): array
    {
        $deadline = time() + ($timeoutSec ?? self::CHECKS_TIMEOUT_SEC);

        while (time() < $deadline) {
            $data = self::getGeneration($key);
            $status = (string)($data['status'] ?? '');

            if ($status === 'failed') {
                return $data;
            }

            if (self::isChecksReady($data)) {
                return $data;
            }

            if (!in_array($status, ['presale', ''], true)) {
                return $data;
            }

            sleep(self::POLL_INTERVAL_SEC);
        }

        throw new \RuntimeException('Таймаут ожидания проверки входных данных SEO-сервиса');
    }

    /**
     * @return array<string, mixed>
     */
    public static function pollUntilComplete(string $key, ?int $timeoutSec = null, ?int $intervalSec = null): array
    {
        $deadline = time() + ($timeoutSec ?? self::POLL_TIMEOUT_SEC);
        $interval = max(1, $intervalSec ?? self::POLL_INTERVAL_SEC);

        while (time() < $deadline) {
            $data = self::getGeneration($key);
            $status = (string)($data['status'] ?? '');

            if ($status === 'completed') {
                return $data;
            }

            if (in_array($status, ['failed', 'cancelled'], true)) {
                throw new \RuntimeException(SeoApiCatalogService::formatJobError($data));
            }

            sleep($interval);
        }

        throw new \RuntimeException('Таймаут ожидания генерации SEO PRO');
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function formatJobError(array $data): string
    {
        return SeoApiCatalogService::formatJobError($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function formatValidationError(array $data): string
    {
        $validation = $data['validation'] ?? null;
        if (is_array($validation)) {
            return SeoApiCatalogService::formatValidation($validation);
        }

        $failure = SeoApiCatalogService::formatFailure(is_array($data['failure'] ?? null) ? $data['failure'] : null);
        if ($failure !== '') {
            return $failure;
        }

        return (string)($data['status_description'] ?? 'Ошибка SEO-сервиса');
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    public static function requestPublicApi(string $method, string $path, ?array $payload = null): array
    {
        // Публичные эндпоинты (register, add-shop, registration-policy) не принимают X-Api-Key.
        return self::request($method, $path, $payload, '', false);
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    public static function requestApi(string $method, string $path, ?array $payload = null, ?string $apiKey = null): array
    {
        return self::request($method, $path, $payload, $apiKey);
    }

    /**
     * @return array{body: string, contentType: string, filename: string}
     */
    public static function requestApiBinary(string $method, string $path): array
    {
        $baseUrl = self::getBaseUrl();
        if ($baseUrl === '') {
            throw new \RuntimeException('SEO API base URL не задан');
        }

        $apiKey = Options::get('seo_api_key');
        if ($apiKey === '') {
            throw new \RuntimeException('SEO API key не задан');
        }

        $client = new HttpClient([
            'socketTimeout' => max(180, Options::getInt('openrouter_timeout', 45)),
            'streamTimeout' => max(180, Options::getInt('openrouter_timeout', 45)),
        ]);
        $client->setHeader('Accept', '*/*');
        $client->setHeader('Accept-Language', SeoApiCatalogService::getLocale());
        $client->setHeader('X-Api-Key', $apiKey);
        SeoModuleVerificationService::applyVerificationHeaders($client);

        $url = $baseUrl . $path;
        $result = $method === 'POST' ? $client->post($url) : $client->get($url);
        $status = (int)$client->getStatus();
        $body = (string)($result === false ? '' : $result);

        if ($status === 402) {
            $decoded = json_decode($body, true);
            throw SeoPaymentRequiredException::fromApiResponse(is_array($decoded) ? $decoded : []);
        }

        if ($status === 403) {
            throw new \RuntimeException('Доступ запрещен, обратитесь в техническую поддержку.');
        }

        if ($status >= 400 || $body === '') {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                throw new \RuntimeException('SEO-сервис: ' . self::formatApiErrorMessage($decoded, $status));
            }

            throw new \RuntimeException('SEO-сервис: ошибка загрузки документа (HTTP ' . $status . ')');
        }

        $contentType = self::extractResponseHeader($client->getHeaders(), 'Content-Type');
        if ($contentType === '') {
            $contentType = 'application/octet-stream';
        }

        $disposition = self::extractResponseHeader($client->getHeaders(), 'Content-Disposition');
        $filename = 'document';
        if (preg_match('/filename\\*=(?:UTF-8\'\')?([^;]+)/i', $disposition, $m)) {
            $filename = rawurldecode(trim($m[1], '"'));
        } elseif (preg_match('/filename="?([^";]+)"?/i', $disposition, $m)) {
            $filename = $m[1];
        }

        return [
            'body' => $body,
            'contentType' => $contentType,
            'filename' => $filename,
        ];
    }

    /**
     * @param mixed $headers
     */
    private static function extractResponseHeader($headers, string $name): string
    {
        if ($headers === null) {
            return '';
        }

        if (is_object($headers) && method_exists($headers, 'get')) {
            $value = $headers->get($name);

            return is_array($value) ? (string)($value[0] ?? '') : (string)($value ?? '');
        }

        if (is_array($headers)) {
            foreach ($headers as $headerName => $value) {
                if (strcasecmp((string)$headerName, $name) !== 0) {
                    continue;
                }

                return is_array($value) ? (string)($value[0] ?? '') : (string)$value;
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private static function request(
        string $method,
        string $path,
        ?array $payload = null,
        ?string $apiKey = null,
        bool $requireApiKey = true
    ): array {
        $baseUrl = self::getBaseUrl();
        if ($baseUrl === '') {
            throw new \RuntimeException('SEO API base URL не задан');
        }

        OutboundUrlGuard::assertUrlAllowed($baseUrl, false);

        $apiKey = $apiKey ?? Options::get('seo_api_key');
        if ($requireApiKey && $apiKey === '') {
            throw new \RuntimeException('SEO API key не задан');
        }

        $client = new HttpClient([
            'socketTimeout' => max(180, Options::getInt('openrouter_timeout', 45)),
            'streamTimeout' => max(180, Options::getInt('openrouter_timeout', 45)),
        ]);
        $client->setHeader('Accept', 'application/json');
        $client->setHeader('Content-Type', 'application/json');
        $client->setHeader('Accept-Language', SeoApiCatalogService::getLocale());
        if ($apiKey !== null && $apiKey !== '') {
            $client->setHeader('X-Api-Key', $apiKey);
            SeoModuleVerificationService::applyVerificationHeaders($client);
        }

        $url = $baseUrl . $path;
        $body = $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null;
        $method = strtoupper($method);

        if ($method === 'GET') {
            $result = $client->get($url);
        } elseif ($method === 'POST') {
            $result = $client->post($url, $body ?? '');
        } else {
            if (!$client->query($method, $url, $body)) {
                throw new \RuntimeException('SEO-сервис: ошибка HTTP-запроса');
            }
            $result = $client->getResult();
        }

        $status = (int)$client->getStatus();
        if ($result === false) {
            throw new \RuntimeException('SEO-сервис: ошибка HTTP-запроса');
        }

        $result = trim((string)$result);
        if ($result === '' && $status >= 200 && $status < 300) {
            return ['data' => []];
        }

        $decoded = json_decode($result, true);
        if (!is_array($decoded)) {
            if ($method === 'GET' && $status === 404 && str_contains($path, '/generations/00000000')) {
                return ['data' => ['status' => 'not_found']];
            }

            throw new \RuntimeException(
                'SEO-сервис: некорректный ответ API (HTTP ' . $status . ')'
            );
        }

        if ($status === 401) {
            throw new \RuntimeException('SEO-сервис: неверный API key');
        }

        if ($status === 403) {
            throw new \RuntimeException('Доступ запрещен, обратитесь в техническую поддержку.');
        }

        if ($status === 402) {
            $apiMessage = (string)($decoded['message'] ?? '');
            throw SeoPaymentRequiredException::fromApiResponse(
                is_array($decoded) ? $decoded : ['message' => $apiMessage]
            );
        }

        if ($status >= 400 && $status !== 404) {
            throw new \RuntimeException('SEO-сервис: ' . SeoApiCatalogService::formatHttpError($decoded, $status));
        }

        return $decoded;
    }
}
