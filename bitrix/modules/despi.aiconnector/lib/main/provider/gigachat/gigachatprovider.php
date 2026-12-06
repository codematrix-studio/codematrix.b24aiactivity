<?php


namespace Despi\Aiconnector\Main\Provider\Gigachat;

use Bitrix\Main\Web\HttpClient;
use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ChatOptions;
use Despi\Aiconnector\Main\Dto\ImageInput;
use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\ProviderConfig;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\TokenUsage;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredSubmitResult;
use Despi\Aiconnector\Main\Provider\Image\ImageModerationRefusal;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageRawSanitizer;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;
use Despi\Aiconnector\Main\Provider\Image\NoImageParamsInterface;
use Despi\Aiconnector\Main\Provider\Image\ProviderFileSourceInterface;
use Despi\Aiconnector\Main\Provider\Openai\OpenaiProvider;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\ProviderTransportException;
use Despi\Aiconnector\Main\Services\HttpClientFactory;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\SettingsUtils;

class GigachatProvider extends OpenaiProvider implements NoImageParamsInterface, ProviderFileSourceInterface
{
    




    private const API_BASE_URL = 'https://api.giga.chat/v1';

    private const OAUTH_URL = 'https://ngw.devices.sberbank.ru:9443/api/v2/oauth';

    
    private const TOKEN_LIFETIME_FALLBACK = 1800;

    





    private const VISION_MODEL_PATTERN = '/^GigaChat-(?:(?:2-)?(?:Pro|Max)|3-(?:Pro|Ultra))(?:-preview)?$/i';

    
    private const MAX_INPUT_IMAGES = 10;

    
    private const INPUT_IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/tiff', 'image/bmp'];

    
    private const FILE_PURPOSE = 'general';

    




    private const DOWNLOAD_RETRY_PAUSES = [1, 2];

    private string $scope;
    private GigachatTokenCache $tokenCache;

    





    private array $attachmentIds = [];

    




    private HttpClientFactory $oauthHttpFactory;

    
    private bool $tokenFromCache = false;

    



    public function __construct(
        ProviderConfig $config,
        ?string $scope = null,
        ?bool $sslVerify = null,
        ?GigachatTokenCache $tokenCache = null,
    ) {
        parent::__construct($config->withSslVerify($sslVerify ?? SettingsUtils::resolveGigachatSslVerify()));

        $this->scope = $scope ?? SettingsUtils::resolveGigachatScope();
        $this->tokenCache = $tokenCache ?? new GigachatTokenCache();
        $this->oauthHttpFactory = new HttpClientFactory();
    }

    protected function getDefaultEndpoint(): string
    {
        return self::API_BASE_URL . '/chat/completions';
    }

    protected function getModelsEndpoint(): string
    {
        return self::API_BASE_URL . '/models';
    }

    







    protected function buildChatBody(array $messages, ChatOptions $options): array
    {
        return parent::buildChatBody(GigachatAttachments::splitByImage($messages), $options);
    }

    







    public function chatMessages(array $messages, ?ChatOptions $options = null): ProviderResponse
    {
        $options ??= new ChatOptions();
        $this->assertImageInputAccepted($messages, $options->modelOverride);

        
        $uploaded = [];
        try {
            foreach (GigachatAttachments::images($messages) as $key => $image) {
                $uploaded[$key] = $this->withFreshTokenRetry(fn(): string => $this->uploadFile($image));
            }
            $this->attachmentIds = $uploaded;

            try {
                return parent::chatMessages($messages, $options);
            } catch (ProviderException $e) {
                $this->dropRejectedToken($e);
                return parent::chatMessages($messages, $options);
            }
        } finally {
            $this->attachmentIds = [];
            foreach ($uploaded as $fileId) {
                $this->deleteFileQuietly($fileId, 'GIGACHAT_PROVIDER_FILE_DELETE_WARNING');
            }
        }
    }

    






    protected function serializeMessage(ChatMessage $m): array
    {
        if (!$m->hasImages()) {
            return parent::serializeMessage($m);
        }

        return GigachatAttachments::serializeMessage($m, $this->attachmentIds);
    }

    







    protected function uploadFile(ImageInput $image): string
    {
        $file = GigachatAttachments::uploadPart($image);

        $http = $this->createFileClient();
        $started = microtime(true);
        $result = $http->post(GigachatImageClient::FILES_URL, [
            'file' => $file,
            'purpose' => self::FILE_PURPOSE,
        ], true);
        $status = $this->assertFileResponse($http, $result, microtime(true) - $started, 'GIGACHAT_PROVIDER_FILE_UPLOAD_FAILED');

        
        $fileId = GigachatAttachments::uploadedId($result);
        if ($fileId === '') {
            throw new ProviderException(
                $status,
                LangMsg::get('GIGACHAT_PROVIDER_FILE_UPLOAD_NO_ID', ['#STATUS#' => $status]),
                ProviderErrorScope::Retryable,
            );
        }

        return $fileId;
    }

    




    public static function modelAcceptsImages(string $model): bool
    {
        return preg_match(self::VISION_MODEL_PATTERN, trim($model)) === 1;
    }

    protected function modelAcceptsImageInput(string $model): bool
    {
        return self::modelAcceptsImages($model);
    }

    


    protected function supportsJsonMode(string $model): bool
    {
        unset($model);
        return false;
    }

    



    public static function supportsImageInput(): bool
    {
        return true;
    }

    




    public static function inputImageMimes(): array
    {
        return self::INPUT_IMAGE_MIMES;
    }

    



    public static function maxInputImages(): int
    {
        return self::MAX_INPUT_IMAGES;
    }

    






    protected function buildChatHeaders(ChatOptions $options): array
    {
        $headers = parent::buildChatHeaders($options);

        $sessionId = trim((string)preg_replace('/[[:cntrl:]]/', '', $options->sessionId));
        if ($sessionId !== '') {
            $headers['X-Session-ID'] = $sessionId;
        }

        return $headers;
    }

    
    public function listModels(): array
    {
        try {
            return parent::listModels();
        } catch (ProviderException $e) {
            $this->dropRejectedToken($e);
            return parent::listModels();
        }
    }

    



    public function supportsImageGeneration(string $modelOverride = ''): bool
    {
        return GigachatImageClient::modelGeneratesImages($this->resolveModel($modelOverride));
    }

    






    public function describeImageParams(string $modelOverride = ''): array
    {
        unset($modelOverride);
        return [];
    }

    














    public function generateImages(ImageRequest $request): ProviderResponse
    {
        if ($request->hasInputImages()) {
            throw new ProviderException(0, LangMsg::get('GIGACHAT_PROVIDER_IMAGE_INPUT_UNSUPPORTED'), ProviderErrorScope::StepFatal);
        }

        $model = $this->resolveModel($request->model);
        $body = GigachatImageClient::buildRequestBody($request, $model);
        $response = $this->withFreshTokenRetry(
            fn(): array => $this->httpPost(GigachatImageClient::ENDPOINT, $body, $this->getAuthHeaders()),
        );

        $parsed = GigachatImageClient::parseResponse($response);
        
        
        
        $paidRaw = ImageRawSanitizer::sanitize($response);
        $paid = new ProviderResponse(
            content: $parsed['text'],
            tokenUsage: GigachatImageClient::extractTokenUsage($response),
            model: is_string($response['model'] ?? null) && $response['model'] !== '' ? $response['model'] : $model,
            raw: $paidRaw,
            generationId: is_string($response['id'] ?? null) ? $response['id'] : '',
            finishReason: $parsed['finish_reason'],
        );

        if (GigachatImageClient::isRefusal($parsed)) {
            try {
                throw ImageModerationRefusal::exception($parsed['text'])->withPaidResponse($paid);
            } finally {
                
                foreach ($parsed['files'] as $generated) {
                    $this->deleteFileQuietly($generated['id'], 'GIGACHAT_PROVIDER_IMAGE_DELETE_WARNING');
                }
            }
        }
        if ($parsed['files'] === []) {
            
            
            return $paid;
        }

        $file = $parsed['files'][0];
        foreach (array_slice($parsed['files'], 1) as $extra) {
            
            $this->deleteFileQuietly($extra['id'], 'GIGACHAT_PROVIDER_IMAGE_DELETE_WARNING');
        }

        $raw = $paidRaw;
        $raw['provider_files'] = [['id' => $file['id'], 'mime' => $file['mime']]];

        return new ProviderResponse(
            content: $parsed['text'],
            tokenUsage: $paid->tokenUsage,
            model: $paid->model,
            raw: $raw,
            generationId: $paid->generationId,
            outputMedia: [[
                'kind' => 'image',
                'mime' => $file['mime'] !== '' ? $file['mime'] : GigachatImageClient::FALLBACK_MIME,
                ProviderFileSourceInterface::MEDIA_KEY => $file['id'],
            ]],
            finishReason: $parsed['finish_reason'],
        );
    }

    







    public function fetchProviderFile(string $ref): array
    {
        $download = $this->downloadWithRetry($ref);

        return ['body' => $download['body'], 'mime' => GigachatImageClient::detectMime($download['body'], $download['contentType'])];
    }

    



    public function deleteProviderFile(string $ref): void
    {
        $this->deleteFileQuietly($ref, 'GIGACHAT_PROVIDER_IMAGE_DELETE_WARNING');
    }

    




    public function submitImages(ImageRequest $request): DeferredSubmitResult
    {
        unset($request);
        throw new ProviderException(0, LangMsg::get('GIGACHAT_PROVIDER_IMAGE_DEFERRED_UNSUPPORTED'), ProviderErrorScope::StepFatal);
    }

    








    private function downloadWithRetry(string $fileId): array
    {
        foreach (self::DOWNLOAD_RETRY_PAUSES as $pause) {
            try {
                return $this->withFreshTokenRetry(fn(): array => $this->downloadFile($fileId));
            } catch (ProviderException $e) {
                if ($e->scope !== ProviderErrorScope::Retryable) {
                    throw $e;
                }
            }
            $this->pauseBeforeDownloadRetry($pause);
        }

        return $this->withFreshTokenRetry(fn(): array => $this->downloadFile($fileId));
    }

    


    protected function pauseBeforeDownloadRetry(int $seconds): void
    {
        sleep($seconds);
    }

    







    protected function downloadFile(string $fileId): array
    {
        $http = $this->createFileClient();
        $http->setHeader('Accept', GigachatImageClient::DOWNLOAD_ACCEPT);

        $started = microtime(true);
        $result = $http->get(GigachatImageClient::downloadUrl($fileId));
        $status = $this->assertFileResponse($http, $result, microtime(true) - $started, 'GIGACHAT_PROVIDER_IMAGE_DOWNLOAD_FAILED');

        
        if ($result === '') {
            throw new ProviderException(
                $status,
                LangMsg::get('GIGACHAT_PROVIDER_IMAGE_DOWNLOAD_EMPTY', ['#ID#' => $fileId]),
                ProviderErrorScope::Retryable,
            );
        }

        $contentType = $http->getHeaders()->get('Content-Type');

        return ['body' => $result, 'contentType' => is_string($contentType) ? $contentType : ''];
    }

    





    protected function deleteFile(string $fileId): void
    {
        $http = $this->createFileClient();

        $started = microtime(true);
        $result = $http->post(GigachatImageClient::deleteUrl($fileId));
        $this->assertFileResponse($http, $result, microtime(true) - $started, 'GIGACHAT_PROVIDER_IMAGE_DELETE_FAILED');
    }

    




    private function deleteFileQuietly(string $fileId, string $warningPhrase): void
    {
        try {
            $this->withFreshTokenRetry(function () use ($fileId): bool {
                $this->deleteFile($fileId);
                return true;
            });
        } catch (\Throwable $e) {
            $this->logImageWarning(LangMsg::get($warningPhrase, [
                '#ID#' => $fileId,
                '#ERROR#' => $e->getMessage(),
            ]));
        }
    }

    


    protected function logImageWarning(string $message): void
    {
        try {
            $logger = new Loger();
            $logger->addWarningMessage($message);
            $logger->exportLog(LangMsg::get('GIGACHAT_PROVIDER_LOG_HEAD'));
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    



    private function createFileClient(): HttpClient
    {
        $http = $this->oauthHttpFactory->createForProvider($this->config, $this->requestTimeout);
        foreach ($this->getAuthHeaders() as $key => $value) {
            $http->setHeader($key, $value);
        }

        return $http;
    }

    







    private function assertFileResponse(HttpClient $http, string|bool $result, float $elapsed, string $failedPhrase): int
    {
        if (!is_string($result)) {
            $errors = $http->getError();
            throw $this->createTransportException(implode('; ', $errors), $this->isTransportTimeout($errors, $elapsed));
        }

        $status = $http->getStatus();
        if ($status >= 200 && $status < 300) {
            return $status;
        }

        
        $decoded = json_decode($result, true);
        $message = is_array($decoded) && $decoded !== []
            ? $this->extractErrorMessage($decoded)
            : LangMsg::get('GIGACHAT_PROVIDER_IMAGE_HTTP_STATUS', ['#STATUS#' => $status]);

        throw new ProviderException($status, LangMsg::get($failedPhrase, ['#ERROR#' => $message]), $this->classifyError($status));
    }

    







    private function withFreshTokenRetry(callable $call): mixed
    {
        try {
            return $call();
        } catch (ProviderException $e) {
            $this->dropRejectedToken($e);
            return $call();
        }
    }

    




    private function dropRejectedToken(ProviderException $e): void
    {
        if ($e->httpStatus !== 401 || !$this->tokenFromCache) {
            throw $e;
        }

        $this->tokenCache->forget($this->tokenCacheKey());
    }

    


    protected function getAuthHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->getAccessToken(),
            'Accept' => 'application/json',
        ];
    }

    







    protected function applyRequestBodyExtensions(array $body): array
    {
        $body = parent::applyRequestBodyExtensions($body);
        $body['stream'] = false;

        return $body;
    }

    











    protected function parseModelsResponse(array $response): array
    {
        $models = [];
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        foreach ($data as $item) {
            $model = is_array($item) ? self::catalogModel($item) : null;
            if ($model !== null) {
                $models[] = $model;
            }
        }

        usort($models, static fn(ModelInfo $a, ModelInfo $b): int => strcmp($a->id, $b->id));

        return $models;
    }

    






    private static function catalogModel(array $item): ?ModelInfo
    {
        $id = $item['id'] ?? null;
        if (!is_string($id) || $id === '' || (is_string($item['type'] ?? null) && $item['type'] !== 'chat')) {
            return null;
        }

        $draws = GigachatImageClient::modelGeneratesImages($id);

        return new ModelInfo(
            id: $id,
            name: $id,
            ownedBy: is_string($item['owned_by'] ?? null) ? $item['owned_by'] : '',
            inputModalities: self::modelAcceptsImages($id)
                ? [ModelInfo::MODALITY_TEXT, ModelInfo::MODALITY_IMAGE]
                : [ModelInfo::MODALITY_TEXT],
            outputModalities: $draws ? [ModelInfo::MODALITY_TEXT, ModelInfo::MODALITY_IMAGE] : [ModelInfo::MODALITY_TEXT],
            imageParams: $draws ? ImageParamDescriptor::singleOutputNoInputs() : [],
        );
    }

    







    protected function extractTokenUsage(array $response): TokenUsage
    {
        $usage = parent::extractTokenUsage($response);

        $raw = $response['usage'] ?? null;
        if (is_array($raw) && is_numeric($raw['precached_prompt_tokens'] ?? null)) {
            $precached = max(0, (int)$raw['precached_prompt_tokens']);

            return new TokenUsage(
                $usage->promptTokens + $precached,
                $usage->completionTokens,
                $precached,
                $usage->reasoningTokens,
            );
        }

        return $usage;
    }

    




    protected function extractErrorMessage(array $response): string
    {
        if (is_string($response['message'] ?? null) && $response['message'] !== '') {
            return $response['message'];
        }

        return parent::extractErrorMessage($response);
    }

    



    protected function createTransportException(string $errorMsg, bool $timeout = false): ProviderTransportException
    {
        return new ProviderTransportException(
            LangMsg::get('GIGACHAT_PROVIDER_CONNECTION_FAILED', ['#ERROR#' => $errorMsg]),
            $timeout,
        );
    }

    


    private function getAccessToken(): string
    {
        $key = $this->tokenCacheKey();

        $cached = $this->tokenCache->get($key);
        if ($cached !== null) {
            $this->tokenFromCache = true;
            return $cached;
        }

        $this->tokenFromCache = false;
        $issued = $this->requestAccessToken();
        $this->tokenCache->set($key, $issued['token'], $issued['expiresAt']);

        return $issued['token'];
    }

    private function tokenCacheKey(): string
    {
        return GigachatTokenCache::buildKey($this->getAuthorizationKey(), $this->scope);
    }

    



    private function getAuthorizationKey(): string
    {
        $key = trim($this->config->apiKey);

        return preg_match('/^Basic\s+/i', $key) === 1 ? trim((string)preg_replace('/^Basic\s+/i', '', $key)) : $key;
    }

    






    private function requestAccessToken(): array
    {
        $http = $this->oauthHttpFactory->createForProvider($this->config, $this->requestTimeout);
        $http->setHeader('Content-Type', 'application/x-www-form-urlencoded');
        $http->setHeader('Accept', 'application/json');
        $http->setHeader('RqUID', self::uuid4());
        $http->setHeader('Authorization', 'Basic ' . $this->getAuthorizationKey());

        $started = microtime(true);
        $result = $http->post(self::OAUTH_URL, http_build_query(['scope' => $this->scope]));
        if (!is_string($result)) {
            $errors = $http->getError();
            throw $this->createTransportException(
                implode('; ', $errors),
                $this->isTransportTimeout($errors, microtime(true) - $started),
            );
        }

        $status = $http->getStatus();
        $decoded = json_decode($result, true);
        $decoded = is_array($decoded) ? $decoded : [];

        if ($status < 200 || $status >= 300) {
            $message = $decoded !== [] ? $this->extractErrorMessage($decoded) : mb_substr($result, 0, 500);
            throw new ProviderException(
                $status,
                LangMsg::get('GIGACHAT_PROVIDER_TOKEN_FAILED', ['#ERROR#' => $message]),
                self::classifyOauthError($status),
            );
        }

        $token = $decoded['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new ProviderException(
                $status,
                LangMsg::get('GIGACHAT_PROVIDER_TOKEN_INVALID_RESPONSE', ['#STATUS#' => $status]),
                ProviderErrorScope::StepFatal,
            );
        }

        return ['token' => $token, 'expiresAt' => self::normalizeExpiresAt($decoded['expires_at'] ?? null)];
    }

    



    private static function classifyOauthError(int $httpStatus): ProviderErrorScope
    {
        return match ($httpStatus) {
            400, 401, 403 => ProviderErrorScope::QueueFatal,
            408, 429, 500, 502, 503, 504 => ProviderErrorScope::Retryable,
            default => ProviderErrorScope::StepFatal,
        };
    }

    



    private static function normalizeExpiresAt(mixed $value): int
    {
        if (!is_numeric($value) || (int)$value <= 0) {
            return time() + self::TOKEN_LIFETIME_FALLBACK;
        }

        $expiresAt = (int)$value;

        return $expiresAt > 100_000_000_000 ? intdiv($expiresAt, 1000) : $expiresAt;
    }

    


    private static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
