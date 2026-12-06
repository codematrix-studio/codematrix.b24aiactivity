<?php


namespace Despi\Aiconnector\Main\Provider\Yandex;

use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ChatOptions;
use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\ProviderConfig;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredSubmitResult;
use Despi\Aiconnector\Main\Provider\Image\ImageGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Image\ImageModerationRefusal;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;
use Despi\Aiconnector\Main\Provider\Openai\OpenaiProvider;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningAwareInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningConfigInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningSettingsResolver;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningState;
use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchConfigInterface;
use Despi\Aiconnector\Main\Provider\Yandex\Reasoning\YandexReasoningConfig;
use Despi\Aiconnector\Main\Provider\Yandex\WebSearch\YandexPreSearch;
use Despi\Aiconnector\Main\Provider\Yandex\WebSearch\YandexWebSearchConfig;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\SettingsUtils;

class YandexProvider extends OpenaiProvider implements ReasoningAwareInterface, ImageGenerationAwareInterface
{
    use ReasoningState;

    
    public const BASE_URL = 'https://ai.api.cloud.yandex.net/v1';

    
    public const MODEL_URI_SCHEME = 'gpt://';

    





    public const REASONING_MODEL_PREFIXES = ['gpt-oss', 'qwen', 'deepseek'];

    
    public const REASONING_PARAMETERS = ['reasoning', 'reasoning_effort'];

    




    public const KNOWN_MODELS = [
        'aliceai-llm',
        'aliceai-llm-flash',
        'yandexgpt-5.1',
        'yandexgpt-5-pro',
        'yandexgpt-5-lite',
        'deepseek-v4.1-flash',
        'qwen3.6-35b-a3b',
        'gpt-oss-120b',
        'gpt-oss-20b',
    ];

    
    private const VISION_MODEL_PATTERN = '/^qwen3\.6(?![0-9])/i';

    private const HTTP_BAD_REQUEST = 400;

    
    private const MODELS_UNSUPPORTED_CODES = [400, 404, 405, 501];

    
    private const IMAGE_ACCESS_CODES = [401, 403];


    private string $folderId;

    





    private array $lastErrorBody = [];

    


    public function __construct(ProviderConfig $config, ?string $folderId = null)
    {
        parent::__construct($config);

        $this->folderId = trim($folderId ?? SettingsUtils::resolveYandexFolderId());
    }

    protected function getDefaultEndpoint(): string
    {
        return self::BASE_URL . '/chat/completions';
    }

    



    protected function getChatEndpoint(): string
    {
        return $this->getDefaultEndpoint();
    }

    protected function getModelsEndpoint(): string
    {
        return self::BASE_URL . '/models';
    }

    






    public function chatMessages(array $messages, ?ChatOptions $options = null): ProviderResponse
    {
        $this->requireFolderId();
        if (!$this->isWebSearchEnabled() || $messages === []) {
            return parent::chatMessages($messages, $options);
        }

        
        $this->assertImageInputAccepted($messages, $options->modelOverride ?? '');
        $config = $this->webSearchConfig instanceof YandexWebSearchConfig
            ? $this->webSearchConfig
            : new YandexWebSearchConfig();

        return $this->chatWithWebSearch($messages, $options ?? new ChatOptions(), $config);
    }

    





    public function buildWebSearchConfig(array $raw): ?WebSearchConfigInterface
    {
        return YandexWebSearchConfig::fromArray($raw);
    }

    




    private function chatWithWebSearch(array $messages, ChatOptions $options, YandexWebSearchConfig $config): ProviderResponse
    {
        $headers = [
            'Authorization' => 'Api-Key ' . $this->resolveApiKey(),
            'Accept' => 'application/json',
        ];
        $preSearch = new YandexPreSearch(
            complete: fn(array $dialog): ProviderResponse => $this->requestQueryCompletion($dialog, $options),
            generate: fn(array $dialog): ProviderResponse => parent::chatMessages($dialog, $options),
            search: fn(array $body): array => $this->transportPost(YandexPreSearch::SEARCH_ENDPOINT, $body, $headers),
            log: fn(string $message) => $this->logWebSearchWarning($message),
            cost: fn(): string => $this->currentSearchRequestCost(),
        );

        return $preSearch->run($messages, $config, $this->requireFolderId());
    }

    







    private function requestQueryCompletion(array $dialog, ChatOptions $options): ProviderResponse
    {
        $body = $this->buildChatBody($dialog, new ChatOptions(modelOverride: $options->modelOverride));
        unset($body['reasoning_effort']);
        $model = is_string($body['model'] ?? null) ? $body['model'] : '';
        $body = array_merge($body, YandexPreSearch::queryFields(self::supportsReasoningModel($model)));

        return $this->parseChatResponse($this->httpPost($this->getChatEndpoint(), $body, $this->buildChatHeaders($options)));
    }

    


    protected function currentSearchRequestCost(): string
    {
        return YandexPreSearch::searchRequestCost(new \DateTimeImmutable());
    }

    


    protected function logWebSearchWarning(string $message): void
    {
        try {
            $logger = new Loger();
            $logger->addWarningMessage($message);
            $logger->exportLog(LangMsg::get('YANDEX_PROVIDER_LOG_HEAD'));
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    








    public function listModels(): array
    {
        $this->requireFolderId();

        try {
            $models = $this->parseModelsResponse($this->httpGet($this->getModelsEndpoint(), $this->getAuthHeaders()));
        } catch (ProviderException $e) {
            if (!in_array($e->httpStatus, self::MODELS_UNSUPPORTED_CODES, true)) {
                throw $e;
            }

            return self::knownModels();
        }

        return self::hasTextModel($models) ? $models : self::mergeModels(self::knownModels(), $models);
    }

    





    public static function knownModels(): array
    {
        $models = array_merge(
            array_map(static fn(string $id): ModelInfo => self::buildModelInfo($id), self::KNOWN_MODELS),
            array_map(static fn(string $id): ModelInfo => YandexImageClient::buildModelInfo($id), YandexImageClient::KNOWN_MODELS),
        );
        usort($models, static fn(ModelInfo $a, ModelInfo $b): int => strcmp($a->id, $b->id));

        return $models;
    }

    



    public function supportsImageGeneration(string $modelOverride = ''): bool
    {
        return $this->isImageModel($this->resolveModel($modelOverride));
    }

    





    public function describeImageParams(string $modelOverride = ''): array
    {
        return $this->isImageModel($this->resolveModel($modelOverride)) ? YandexImageClient::describeParams() : [];
    }

    








    public function generateImages(ImageRequest $request): ProviderResponse
    {
        $folderId = $this->requireFolderId();
        $model = trim($this->resolveModel($request->model));
        if (!$this->isImageModel($model)) {
            throw new ProviderException(
                0,
                LangMsg::get('YANDEX_PROVIDER_IMAGE_MODEL_UNSUPPORTED', ['#MODEL#' => $model]),
                ProviderErrorScope::StepFatal,
            );
        }

        $body = YandexImageClient::buildRequestBody($request, YandexImageClient::modelUri($folderId, $model));
        $headers = $this->getAuthHeaders();

        $this->lastErrorBody = [];
        try {
            $response = $this->httpPost(self::BASE_URL . YandexImageClient::ENDPOINT_PATH, $body, $headers);
        } catch (ProviderException $e) {
            throw $this->imageRequestError($e);
        }

        return YandexImageClient::parseResponse($response, $model);
    }

    




    public function submitImages(ImageRequest $request): DeferredSubmitResult
    {
        unset($request);
        throw new ProviderException(0, LangMsg::get('YANDEX_PROVIDER_IMAGE_ASYNC_UNSUPPORTED'), ProviderErrorScope::StepFatal);
    }

    





    private function imageRequestError(ProviderException $e): ProviderException
    {
        $previous = $e->getPrevious();
        $original = $previous instanceof ProviderException ? $previous : $e;

        if ($original->httpStatus === self::HTTP_BAD_REQUEST) {
            $reason = YandexImageClient::moderationReason($this->lastErrorBody);
            if ($reason !== null) {
                return ImageModerationRefusal::exception($reason, $original->httpStatus);
            }
        }

        if (in_array($original->httpStatus, self::IMAGE_ACCESS_CODES, true)) {
            $message = rtrim(trim($original->providerMessage), '. ');
            $hint = LangMsg::get('YANDEX_PROVIDER_IMAGE_ACCESS_HINT', ['#MESSAGE#' => $message]);
            if ($message === '') {
                
                $hint = ltrim($hint, '. ');
            }

            return new ProviderException($original->httpStatus, $hint, ProviderErrorScope::StepFatal, $e);
        }

        return $e;
    }

    





    private function isImageModel(string $model): bool
    {
        $model = trim($model);
        if ($model === '' || str_starts_with($model, self::MODEL_URI_SCHEME)) {
            return false;
        }
        if (YandexImageClient::isKnownImageModel($model)) {
            return true;
        }

        return $this->folderId !== '' && ($this->catalogModelInfo($model)?->outputsImage() ?? false);
    }

    


    private static function hasTextModel(array $models): bool
    {
        foreach ($models as $model) {
            if (in_array(ModelInfo::MODALITY_TEXT, $model->outputModalities, true)) {
                return true;
            }
        }

        return false;
    }

    






    private static function mergeModels(array $first, array $second): array
    {
        $byId = [];
        foreach (array_merge($first, $second) as $model) {
            $byId[$model->id] ??= $model;
        }

        $models = array_values($byId);
        usort($models, static fn(ModelInfo $a, ModelInfo $b): int => strcmp($a->id, $b->id));

        return $models;
    }

    




    public static function catalogModelKey(string $model): string
    {
        $model = trim($model);
        if (str_starts_with($model, YandexImageClient::MODEL_URI_SCHEME)) {
            return YandexImageClient::baseName(YandexImageClient::shortModelId($model));
        }
        $short = self::shortModelId($model);

        return YandexImageClient::isKnownImageModel($short) ? YandexImageClient::baseName($short) : $short;
    }

    






    public static function staticImageModelParams(string $model): array
    {
        return YandexImageClient::isKnownImageModel($model) ? YandexImageClient::catalogParams() : [];
    }

    




    public static function shortModelId(string $model): string
    {
        return YandexImageClient::shortModelId($model, self::MODEL_URI_SCHEME);
    }

    


    public static function supportsReasoningModel(string $model): bool
    {
        $id = strtolower(self::shortModelId($model));
        foreach (self::REASONING_MODEL_PREFIXES as $prefix) {
            if (str_starts_with($id, $prefix)) {
                return true;
            }
        }

        return false;
    }

    



    public function buildModelUri(string $model): string
    {
        $model = trim($model);
        if (str_starts_with($model, self::MODEL_URI_SCHEME)) {
            return $model;
        }

        return self::MODEL_URI_SCHEME . $this->requireFolderId() . '/' . ltrim($model, '/');
    }

    





    protected function getAuthHeaders(): array
    {
        return [
            'Authorization' => 'Api-Key ' . $this->resolveApiKey(),
            'OpenAI-Project' => $this->requireFolderId(),
            'Accept' => 'application/json',
        ];
    }

    



    protected function supportsJsonMode(string $model): bool
    {
        unset($model);
        return true;
    }

    





    public static function supportsImageInput(): bool
    {
        return true;
    }

    





    public static function modelAcceptsImages(string $model): bool
    {
        return preg_match(self::VISION_MODEL_PATTERN, self::shortModelId($model)) === 1;
    }

    protected function modelAcceptsImageInput(string $model): bool
    {
        return self::modelAcceptsImages($model);
    }

    






    protected function buildChatBody(array $messages, ChatOptions $options): array
    {
        $body = parent::buildChatBody($messages, $options);
        $body['model'] = $this->buildModelUri(is_string($body['model'] ?? null) ? $body['model'] : '');

        return $body;
    }

    






    protected function applyRequestBodyExtensions(array $body): array
    {
        $body = parent::applyRequestBodyExtensions($body);
        $body['stream'] = false;

        $model = is_string($body['model'] ?? null) ? $body['model'] : '';
        if ($this->isReasoningEnabled()
            && $this->reasoningConfig instanceof YandexReasoningConfig
            && self::supportsReasoningModel($model)
        ) {
            $body = array_merge($body, $this->reasoningConfig->toRequestFields());
        }

        return $body;
    }

    


    public function buildReasoningConfig(array $raw): ?ReasoningConfigInterface
    {
        return YandexReasoningConfig::fromNormalized(ReasoningSettingsResolver::normalize($raw));
    }

    





    public function classifyError(int $httpStatus): ProviderErrorScope
    {
        return match ($httpStatus) {
            401, 403 => ProviderErrorScope::QueueFatal,
            408, 429, 500, 502, 503, 504 => ProviderErrorScope::Retryable,
            default => ProviderErrorScope::StepFatal,
        };
    }

    





    protected function extractErrorMessage(array $response): string
    {
        $error = $response['error'] ?? null;
        $hasErrorMessage = is_array($error) && is_string($error['message'] ?? null) && trim($error['message']) !== '';

        if (!$hasErrorMessage && is_string($response['message'] ?? null) && trim($response['message']) !== '') {
            return $response['message'];
        }

        return parent::extractErrorMessage($response);
    }

    





    protected function parseChatResponse(array $response): ProviderResponse
    {
        $parsed = parent::parseChatResponse($response);
        if (!str_starts_with($parsed->model, self::MODEL_URI_SCHEME)) {
            return $parsed;
        }

        $short = self::shortModelId($parsed->model);

        return $short !== '' ? $parsed->withModel($short) : $parsed;
    }

    









    protected function parseModelsResponse(array $response): array
    {
        $models = [];
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        foreach ($data as $item) {
            $info = is_array($item) ? self::catalogItem($item) : null;
            if ($info !== null && !isset($models[$info->id])) {
                $models[$info->id] = $info;
            }
        }

        foreach (YandexImageClient::KNOWN_MODELS as $known) {
            if (!self::hasImageModel($models, $known)) {
                $models[$known] = YandexImageClient::buildModelInfo($known);
            }
        }

        $models = array_values($models);
        usort($models, static fn(ModelInfo $a, ModelInfo $b): int => strcmp($a->id, $b->id));

        return $models;
    }

    





    private static function catalogItem(array $item): ?ModelInfo
    {
        if (!is_string($item['id'] ?? null)) {
            return null;
        }

        $uri = trim($item['id']);
        $ownedBy = is_string($item['owned_by'] ?? null) ? $item['owned_by'] : '';
        if (str_starts_with($uri, self::MODEL_URI_SCHEME)) {
            $id = self::shortModelId($uri);
            return $id !== '' ? self::buildModelInfo($id, $ownedBy) : null;
        }
        if (str_starts_with($uri, YandexImageClient::MODEL_URI_SCHEME)) {
            $id = YandexImageClient::shortModelId($uri);
            return $id !== '' ? YandexImageClient::buildModelInfo($id, $ownedBy) : null;
        }

        return null;
    }

    




    private static function hasImageModel(array $models, string $name): bool
    {
        foreach ($models as $id => $model) {
            if ($model->outputsImage() && YandexImageClient::baseName((string)$id) === $name) {
                return true;
            }
        }

        return false;
    }

    





    protected function classifyErrorResponse(int $httpStatus, array $response): ProviderErrorScope
    {
        $this->lastErrorBody = $response;

        return parent::classifyErrorResponse($httpStatus, $response);
    }

    







    protected function httpPost(string $url, array $body, array $headers = []): array
    {
        try {
            return $this->transportPost($url, $body, $headers);
        } catch (ProviderException $e) {
            if ($e->httpStatus !== self::HTTP_BAD_REQUEST) {
                throw $e;
            }

            $message = rtrim(trim($e->providerMessage), '. ');
            $hint = LangMsg::get('YANDEX_PROVIDER_BAD_REQUEST_HINT', ['#MESSAGE#' => $message]);
            if ($message === '') {
                
                $hint = ltrim($hint, '. ');
            }

            throw new ProviderException($e->httpStatus, $hint, $e->scope, $e);
        }
    }

    



    protected function httpGet(string $url, array $headers = []): array
    {
        return $this->transportGet($url, $headers);
    }

    







    protected function transportPost(string $url, array $body, array $headers): array
    {
        return parent::httpPost($url, $body, $headers);
    }

    





    protected function transportGet(string $url, array $headers): array
    {
        return parent::httpGet($url, $headers);
    }

    




    private function requireFolderId(): string
    {
        if ($this->folderId === '') {
            throw new ProviderException(0, LangMsg::get('YANDEX_PROVIDER_FOLDER_MISSING'), ProviderErrorScope::QueueFatal);
        }

        return $this->folderId;
    }

    


    private function resolveApiKey(): string
    {
        $key = trim($this->config->apiKey);

        return trim((string)preg_replace('/^(?:Api-Key|Bearer)\s+/i', '', $key));
    }

    private static function buildModelInfo(string $id, string $ownedBy = ''): ModelInfo
    {
        $reasoning = self::supportsReasoningModel($id);

        return new ModelInfo(
            id: $id,
            name: $id,
            ownedBy: $ownedBy,
            supportedParameters: $reasoning ? self::REASONING_PARAMETERS : [],
            supportsReasoning: $reasoning,
            reasoningControls: $reasoning ? [ModelInfo::CONTROL_EFFORT] : [],
            inputModalities: self::modelAcceptsImages($id)
                ? [ModelInfo::MODALITY_TEXT, ModelInfo::MODALITY_IMAGE]
                : [ModelInfo::MODALITY_TEXT],
            outputModalities: [ModelInfo::MODALITY_TEXT],
        );
    }
}
