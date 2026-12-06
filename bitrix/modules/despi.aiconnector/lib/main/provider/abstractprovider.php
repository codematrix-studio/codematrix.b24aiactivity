<?php


namespace Despi\Aiconnector\Main\Provider;

use Bitrix\Main\Web\HttpClient;
use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ChatOptions;
use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\ProviderConfig;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchConfigInterface;
use Despi\Aiconnector\Main\Services\HttpClientFactory;

abstract class AbstractProvider implements ProviderInterface
{
    
    public const RAW_ERROR_MAX_LENGTH = 1000;

    
    public const TIMEOUT_SLACK = 1.0;

    
    private const TIMEOUT_ERROR_PATTERN = '/time[sd]?[\s_-]*out|too slow|\[(?:110|10060)\]/i';

    




    private const BEFORE_SEND_ERROR_PATTERN = '/^\[\d+\]|socket connection error|ssl connection|error sending|connect response/i';

    




    private const AFTER_SEND_ERROR_PATTERN = '/stream reading|empty response|error reading|response body stream|maximum content length/i';

    protected ProviderConfig $config;
    private HttpClientFactory $httpClientFactory;

    protected bool $webSearchEnabled = false;
    protected ?WebSearchConfigInterface $webSearchConfig = null;

    
    protected ?int $requestTimeout = null;

    public function __construct(ProviderConfig $config)
    {
        $this->config = $config;
        $this->httpClientFactory = new HttpClientFactory();
    }

    public function getConfig(): ProviderConfig
    {
        return $this->config;
    }

    



    public function setRequestTimeout(?int $seconds): void
    {
        $this->requestTimeout = $seconds !== null && $seconds > 0 ? $seconds : null;
    }

    



    public function chat(string $prompt, string $systemPrompt = '', string $modelOverride = ''): ProviderResponse
    {
        $messages = [];
        if ($systemPrompt !== '') {
            $messages[] = ChatMessage::system($systemPrompt);
        }
        $messages[] = ChatMessage::user($prompt);

        return $this->chatMessages($messages, new ChatOptions(modelOverride: $modelOverride));
    }

    


    abstract public function chatMessages(array $messages, ?ChatOptions $options = null): ProviderResponse;

    public function enableWebSearch(?WebSearchConfigInterface $config = null): void
    {
        $this->webSearchEnabled = true;
        $this->webSearchConfig = $config;
    }

    public function disableWebSearch(): void
    {
        $this->webSearchEnabled = false;
        $this->webSearchConfig = null;
    }

    public function isWebSearchEnabled(): bool
    {
        return $this->webSearchEnabled;
    }

    





    public function buildWebSearchConfig(array $raw): ?WebSearchConfigInterface
    {
        unset($raw);
        return null;
    }

    






    protected function applyRequestBodyExtensions(array $body): array
    {
        return $body;
    }

    


    protected function resolveModel(string $modelOverride): string
    {
        $trimmed = trim($modelOverride);
        return $trimmed !== '' ? $trimmed : $this->config->model;
    }

    
    public function listModels(): array
    {
        return [];
    }

    






    protected static function normalizeSupportedParameters(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $params = [];
        foreach ($raw as $param) {
            if (is_string($param) && $param !== '') {
                $params[] = $param;
            }
        }

        return $params;
    }

    




    protected function httpPost(string $url, array $body, array $headers = []): array
    {
        $http = $this->httpClientFactory->createForProvider($this->config, $this->requestTimeout);

        /* @ai-keep Reviewed and intentional (applies to httpGet below as well). These headers carry
           the credentials the administrator entered in the module settings, and they travel to the
           configured endpoint and to nothing else: the client comes from HttpClientFactory with
           redirect following turned off, and a 3xx answer is surfaced as a ProviderException right
           below. Keep it that way Ч leave redirect following off for these clients, and build the
           headers server-side only, never from data that came back over the wire. Rationale is
           tracked outside the distribution. */
        foreach ($headers as $key => $value) {
            $http->setHeader($key, $value);
        }

        $jsonBody = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $started = microtime(true);
        $result = $http->post($url, $jsonBody);

        return $this->processHttpResponse($http, $result, microtime(true) - $started);
    }

    /**
     * POST multipart/form-data (загрузка файлов Ч например, картинки в /images/edits).  лиент,
     * заголовки и разбор ответа Ч как у httpPost (тот же @ai-keep: только адрес из настроек, без
     * редиректов); Content-Type с границей ставит HttpClient поверх JSON-заголовка фабрики.
     *
     * @param array<string, string|array{content: string, filename: string, contentType: string}> $fields
     *        строка Ч обычное поле формы, массив Ч файл
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    protected function httpPostMultipart(string $url, array $fields, array $headers = []): array
    {
        $http = $this->httpClientFactory->createForProvider($this->config, $this->requestTimeout);

        foreach ($headers as $key => $value) {
            $http->setHeader($key, $value);
        }

        $started = microtime(true);
        $result = $http->post($url, $fields, true);

        return $this->processHttpResponse($http, $result, microtime(true) - $started);
    }

    



    protected function httpGet(string $url, array $headers = []): array
    {
        $http = $this->httpClientFactory->createForProvider($this->config, $this->requestTimeout);

        foreach ($headers as $key => $value) {
            $http->setHeader($key, $value);
        }

        $started = microtime(true);
        $result = $http->get($url);

        return $this->processHttpResponse($http, $result, microtime(true) - $started);
    }

    



    private function processHttpResponse(HttpClient $http, string|bool $result, float $elapsed): array
    {
        if (!is_string($result)) {
            $errors = $http->getError();
            $errorMsg = implode('; ', $errors);
            $timeout = $this->isTransportTimeout($errors, $elapsed);
            $exception = $this->createTransportException($errorMsg, $timeout);
            throw self::isRequestSent($errors, $timeout) ? $exception->withRequestSent() : $exception;
        }

        $httpCode = $http->getStatus();

        if ($httpCode >= 300 && $httpCode < 400) {
            throw new ProviderException(
                $httpCode,
                'Endpoint answered with a redirect to ' . $this->describeRedirectTarget($http)
                . '. Requests are sent only to the configured endpoint; check the provider URL in the module settings.',
                $this->classifyError($httpCode),
            );
        }

        return $this->decodeResponseBody($httpCode, $result);
    }

    









    protected function decodeResponseBody(int $httpCode, string $result): array
    {
        
        $decoded = json_decode($result, true);

        if (!is_array($decoded)) {
            if ($httpCode >= 400) {
                throw ProviderNonJsonErrorException::fromBody($httpCode, $result, $this->classifyErrorResponse($httpCode, []));
            }

            throw new ProviderInvalidResponseException(
                "Invalid JSON response (HTTP {$httpCode}): " . mb_substr($result, 0, 500),
                $httpCode,
            );
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $errorMessage = $this->extractErrorMessage($decoded);
            throw new ProviderException($httpCode, $errorMessage, $this->classifyErrorResponse($httpCode, $decoded));
        }

        return $decoded;
    }

    




    protected function createTransportException(string $errorMsg, bool $timeout = false): ProviderTransportException
    {
        return new ProviderTransportException("HTTP request failed: {$errorMsg}", $timeout);
    }

    












    protected function isTransportTimeout(array $errors, float $elapsed): bool
    {
        foreach ($errors as $key => $message) {
            $text = (is_string($key) ? $key . ' ' : '') . (is_scalar($message) ? (string)$message : '');
            if (preg_match(self::TIMEOUT_ERROR_PATTERN, $text) === 1) {
                return true;
            }
        }

        $timeout = $this->getEffectiveTimeout();

        return $timeout > 0 && $elapsed >= $timeout - self::TIMEOUT_SLACK;
    }

    








    protected static function isRequestSent(array $errors, bool $timeout): bool
    {
        $messages = [];
        foreach ($errors as $message) {
            if (is_scalar($message) && trim((string)$message) !== '') {
                $messages[] = trim((string)$message);
            }
        }

        foreach ($messages as $message) {
            if (preg_match(self::BEFORE_SEND_ERROR_PATTERN, $message) === 1) {
                return false;
            }
        }
        foreach ($messages as $message) {
            if (preg_match(self::AFTER_SEND_ERROR_PATTERN, $message) === 1) {
                return true;
            }
        }

        return $timeout;
    }

    



    protected function getEffectiveTimeout(): int
    {
        return $this->requestTimeout !== null && $this->requestTimeout > 0 ? $this->requestTimeout : $this->config->timeout;
    }

    



    private function describeRedirectTarget(HttpClient $http): string
    {
        $location = $http->getHeaders()->get('Location');

        return is_string($location) && $location !== '' ? $location : 'an unspecified location';
    }

    







    public function classifyError(int $httpStatus): ProviderErrorScope
    {
        return match ($httpStatus) {
            
            401, 402 => ProviderErrorScope::QueueFatal,
            
            408, 429, 500, 502, 503, 504 => ProviderErrorScope::Retryable,
            
            default => ProviderErrorScope::StepFatal,
        };
    }

    








    protected function classifyErrorResponse(int $httpStatus, array $response): ProviderErrorScope
    {
        return $this->classifyError($httpStatus);
    }

    







    protected function extractErrorMessage(array $response): string
    {
        $error = $response['error'] ?? null;
        if (is_array($error)) {
            $text = self::errorMessageWithRaw($error);
            $reasons = self::extractErrorReasons($error);
            if ($reasons !== '' && ($text === null || !str_contains($text, $reasons))) {
                return $text !== null && trim($text) !== '' ? trim($text) . ' (' . $reasons . ')' : $reasons;
            }
            if ($text !== null) {
                return $text;
            }
        }

        if (isset($response['error']) && is_string($response['error'])) {
            return $response['error'];
        }

        return json_encode($response, JSON_UNESCAPED_UNICODE) ?: 'Unknown error';
    }

    





    private static function errorMessageWithRaw(array $error): ?string
    {
        $message = is_string($error['message'] ?? null) ? $error['message'] : null;
        $raw = self::extractRawErrorDetail($error);
        if ($raw === '') {
            return $message;
        }

        $trimmed = $message !== null ? trim($message) : '';
        if ($trimmed === '') {
            return $raw;
        }

        return $raw === $trimmed ? $message : $trimmed . ': ' . $raw;
    }

    




    private static function extractErrorReasons(array $error): string
    {
        $metadata = $error['metadata'] ?? null;
        if (!is_array($metadata) || !is_array($metadata['reasons'] ?? null)) {
            return '';
        }

        $reasons = [];
        foreach ($metadata['reasons'] as $reason) {
            if (is_string($reason) && trim($reason) !== '') {
                $reasons[] = trim($reason);
            }
        }

        return mb_substr(implode(', ', $reasons), 0, self::RAW_ERROR_MAX_LENGTH);
    }

    





    private static function extractRawErrorDetail(array $error): string
    {
        $metadata = $error['metadata'] ?? null;
        if (!is_array($metadata) || !array_key_exists('raw', $metadata)) {
            return '';
        }

        $raw = $metadata['raw'];
        if ($raw === null || $raw === '' || $raw === []) {
            return '';
        }
        if (!is_string($raw)) {
            $raw = json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if (!is_string($raw)) {
                return '';
            }
        }

        return mb_substr(trim($raw), 0, self::RAW_ERROR_MAX_LENGTH);
    }
}
