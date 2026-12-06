<?php


namespace Despi\Aiconnector\Main\Provider\Polza;

use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Dto\TokenUsage;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\ReasoningEffort;
use Despi\Aiconnector\Main\Provider\Balance\BalanceAwareInterface;
use Despi\Aiconnector\Main\Provider\Balance\ProviderBalance;
use Despi\Aiconnector\Main\Provider\Catalog\CatalogModalities;
use Despi\Aiconnector\Main\Provider\Catalog\ImageCatalogMerge;
use Despi\Aiconnector\Main\Provider\Catalog\ModelCatalogCache;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredOperation;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredPollResult;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredSubmitResult;
use Despi\Aiconnector\Main\Provider\Image\ImageGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Image\ImageModerationRefusal;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageRawSanitizer;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;
use Despi\Aiconnector\Main\Provider\Image\ImageSupportStateInterface;
use Despi\Aiconnector\Main\Provider\Openai\OpenaiProvider;
use Despi\Aiconnector\Main\Provider\Polza\Reasoning\PolzaReasoningConfig;
use Despi\Aiconnector\Main\Provider\Polza\WebSearch\PolzaWebSearchConfig;
use Despi\Aiconnector\Main\Provider\Polza\WebSearch\PolzaWebSearchEngine;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\ProviderInvalidResponseException;
use Despi\Aiconnector\Main\Provider\ProviderNonJsonErrorException;
use Despi\Aiconnector\Main\Provider\ProviderTransportException;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningAwareInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningConfigInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningSettingsResolver;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningState;
use Despi\Aiconnector\Main\Provider\ResponseLimit\ResponseLimitAwareInterface;
use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchConfigInterface;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class PolzaProvider extends OpenaiProvider implements
    BalanceAwareInterface,
    ReasoningAwareInterface,
    ResponseLimitAwareInterface,
    DeferredGenerationAwareInterface,
    ImageGenerationAwareInterface,
    ImageSupportStateInterface
{
    use ReasoningState;

    
    private const PARAM_REASONING = 'reasoning';

    
    private const PARAM_REASONING_EFFORT = 'reasoning_effort';

    
    private const PARAM_INCLUDE_REASONING = 'include_reasoning';

    



    private const LIMIT_MARKERS = ["\u{43B}\u{438}\u{43C}\u{438}\u{442}", 'limit'];

    





    private const MEDIA_TRANSIENT_CODES = ['REQUEST_TIMEOUT', 'BAD_GATEWAY', 'SERVICE_UNAVAILABLE', 'INTERNAL_ERROR', 'TOO_MANY_REQUESTS'];

    
    private bool $balanceProbeInProgress = false;

    
    private ?int $responseMaxTokens = null;

    public function setResponseMaxTokens(?int $maxTokens): void
    {
        $this->responseMaxTokens = $maxTokens === null || $maxTokens <= 0
            ? null
            : max(StepConfig::RESPONSE_MAX_TOKENS_MIN, min(StepConfig::RESPONSE_MAX_TOKENS_MAX, $maxTokens));
    }

    public function getResponseMaxTokens(): ?int
    {
        return $this->responseMaxTokens;
    }

    protected function getDefaultEndpoint(): string
    {
        return 'https://polza.ai/api/v1/chat/completions';
    }

    protected function getModelsEndpoint(): string
    {
        return 'https://polza.ai/api/v1/models';
    }

    



    protected function supportsJsonMode(string $model): bool
    {
        return $this->modelSupportsParameter($model, self::PARAM_RESPONSE_FORMAT);
    }

    








    public function classifyError(int $httpStatus): ProviderErrorScope
    {
        return match ($httpStatus) {
            401, 402 => ProviderErrorScope::QueueFatal,
            408, 429, 500, 502, 503 => ProviderErrorScope::Retryable,
            400, 403, 404 => ProviderErrorScope::StepFatal,
            default => ProviderErrorScope::StepFatal,
        };
    }

    











    protected function classifyErrorResponse(int $httpStatus, array $response): ProviderErrorScope
    {
        if ($httpStatus !== 402) {
            return $this->classifyError($httpStatus);
        }

        
        if ($this->balanceProbeInProgress || self::mentionsLimit($response)) {
            return ProviderErrorScope::QueueFatal;
        }

        $this->balanceProbeInProgress = true;
        try {
            $reserved = $this->getBalance()->reserved;
        } catch (\Throwable) {
            return ProviderErrorScope::QueueFatal;
        } finally {
            $this->balanceProbeInProgress = false;
        }

        return $reserved !== null && $reserved > 0.0
            ? ProviderErrorScope::Retryable
            : ProviderErrorScope::QueueFatal;
    }

    




    private static function mentionsLimit(array $response): bool
    {
        $error = $response['error'] ?? null;
        $texts = [];
        if (is_string($error)) {
            $texts[] = $error;
        } elseif (is_array($error)) {
            foreach (['message', 'details'] as $field) {
                $value = $error[$field] ?? null;
                if (is_string($value)) {
                    $texts[] = $value;
                } elseif (is_array($value)) {
                    $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);
                    if (is_string($encoded)) {
                        $texts[] = $encoded;
                    }
                }
            }
        }

        foreach ($texts as $text) {
            foreach (self::LIMIT_MARKERS as $marker) {
                if (mb_stripos($text, $marker, 0, 'UTF-8') !== false) {
                    return true;
                }
            }
        }

        return false;
    }

    


    public function getBalance(): ProviderBalance
    {
        $response = $this->httpGet(
            'https://polza.ai/api/v2/balance',
            $this->getAuthHeaders(),
        );

        return self::parseBalanceResponse($response);
    }

    








    private static function parseBalanceResponse(array $response): ProviderBalance
    {
        $total = self::toNullableFloat($response['amount'] ?? null);
        $available = self::toNullableFloat($response['available'] ?? null) ?? $total ?? 0.0;

        return new ProviderBalance(
            available: $available,
            currency: 'RUB',
            raw: $response,
            total: $total,
            reserved: self::toNullableFloat($response['reservedAmount'] ?? null),
        );
    }

    


    private static function toNullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float)$value : null;
    }

    






    public function isDeferredCall(string $modelOverride = '', bool $forImageStep = false): bool
    {
        return $forImageStep && $this->isImageModel($this->resolveModel($modelOverride));
    }

    


    public function submitChat(string $prompt, string $systemPrompt = '', string $modelOverride = ''): DeferredSubmitResult
    {
        return DeferredSubmitResult::ready($this->chat($prompt, $systemPrompt, $modelOverride));
    }

    


    public function supportsCancel(): bool
    {
        return false;
    }

    public function cancelOperation(DeferredOperation $operation): bool
    {
        unset($operation);
        return false;
    }

    


    public function supportsImageGeneration(string $modelOverride = ''): bool
    {
        return $this->isImageModel($this->resolveModel($modelOverride));
    }

    





    public function imageSupportUnknown(string $modelOverride = ''): bool
    {
        unset($modelOverride);

        return !$this->catalogComplete();
    }

    





    public function describeImageParams(string $modelOverride = ''): array
    {
        return ImageParamDescriptor::describeStepParams($this->catalogImageParams($this->resolveModel($modelOverride)));
    }

    




    public function generateImages(ImageRequest $request): ProviderResponse
    {
        unset($request);
        throw new ProviderException(0, LangMsg::get('POLZA_PROVIDER_IMAGE_SYNC_UNSUPPORTED'), ProviderErrorScope::StepFatal);
    }

    











    public function submitImages(ImageRequest $request): DeferredSubmitResult
    {
        $model = $this->resolveModel($request->model);
        $modelParams = $this->catalogImageParams($model);
        $body = PolzaMediaClient::buildRequestBody($request, $model, $modelParams);
        try {
            $response = $this->httpPost(PolzaMediaClient::ENDPOINT, $body, $this->getAuthHeaders());
        } catch (ProviderTransportException $e) {
            
            
            
            if (!$e->requestSent) {
                throw $e;
            }
            throw self::responseLost($e);
        } catch (ProviderInvalidResponseException $e) {
            if (!$e->isSuccessStatus()) {
                throw $e;
            }
            throw self::responseLost($e);
        }

        $payload = PolzaMediaClient::operationPayload($request, $modelParams);
        $result = $this->mediaResult($response, $model, $payload);
        if ($result->isReady()) {
            return DeferredSubmitResult::ready($result->response);
        }
        if ($result->isFailed()) {
            throw new ProviderException(0, $result->error, $result->scope);
        }

        $id = PolzaMediaClient::operationId($response);
        if ($id === '') {
            
            throw new ProviderException(0, LangMsg::get('POLZA_MEDIA_NO_OPERATION_ID'), ProviderErrorScope::StepFatal);
        }

        return DeferredSubmitResult::pending(new DeferredOperation(
            ProviderType::Polza,
            $model,
            $id,
            time(),
            $payload,
        ));
    }

    




    private static function responseLost(\RuntimeException $e): ProviderException
    {
        return new ProviderException(
            0,
            LangMsg::get('POLZA_MEDIA_SUBMIT_RESPONSE_LOST', ['#ERROR#' => $e->getMessage()]),
            ProviderErrorScope::StepFatal,
            $e,
        );
    }

    





    public function pollOperation(DeferredOperation $operation): DeferredPollResult
    {
        try {
            $response = $this->httpGet(
                PolzaMediaClient::ENDPOINT . '/' . rawurlencode($operation->externalId),
                $this->getAuthHeaders(),
            );

            return $this->mediaResult($response, $operation->model, $operation->payload);
        } catch (ProviderException $e) {
            return $this->pollFailure($e, $operation);
        } catch (\Throwable $e) {
            return DeferredPollResult::transientError(LangMsg::get('POLZA_MEDIA_POLL_FAILED', ['#ERROR#' => $e->getMessage()]));
        }
    }

    


    private function pollFailure(ProviderException $e, DeferredOperation $operation): DeferredPollResult
    {
        $status = $e->httpStatus;
        if ($status === 404) {
            return DeferredPollResult::failed(
                LangMsg::get('POLZA_MEDIA_NOT_FOUND', ['#ID#' => $operation->externalId]),
                ProviderErrorScope::StepFatal,
            );
        }
        
        
        if ($status === 408 || $status === 429 || $status >= 500 || $e->scope === ProviderErrorScope::Retryable
            || $e instanceof ProviderNonJsonErrorException
        ) {
            return DeferredPollResult::transientError(LangMsg::get('POLZA_MEDIA_POLL_FAILED', ['#ERROR#' => $e->getMessage()]));
        }

        return DeferredPollResult::failed(
            $e->getMessage(),
            $e->scope === ProviderErrorScope::QueueFatal ? ProviderErrorScope::QueueFatal : ProviderErrorScope::StepFatal,
        );
    }

    








    private function mediaResult(array $response, string $fallbackModel, array $payload = []): DeferredPollResult
    {
        $status = PolzaMediaClient::statusOf($response);

        return match ($status) {
            PolzaMediaClient::STATUS_PENDING, PolzaMediaClient::STATUS_PROCESSING
                => DeferredPollResult::pending(PolzaMediaClient::POLL_INTERVAL),
            PolzaMediaClient::STATUS_COMPLETED => $this->completedResult($response, $fallbackModel, $payload),
            PolzaMediaClient::STATUS_FAILED => $this->mediaFailure($response),
            PolzaMediaClient::STATUS_CANCELLED => DeferredPollResult::failed(LangMsg::get('POLZA_MEDIA_CANCELLED'), ProviderErrorScope::StepFatal),
            default => DeferredPollResult::transientError(LangMsg::get('POLZA_MEDIA_BAD_RESPONSE', ['#STATUS#' => $status])),
        };
    }

    









    private function completedResult(array $response, string $fallbackModel, array $payload): DeferredPollResult
    {
        $media = PolzaMediaClient::extractImages($response);

        $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];
        $cost = $this->extractCost($response);
        $details = $cost['details'];
        $imageDetails = [];
        if (is_numeric($usage['output_units'] ?? null)) {
            $imageDetails['output_units'] = (int)$usage['output_units'];
        }
        if (is_array($response['warnings'] ?? null) && $response['warnings'] !== []) {
            $imageDetails['warnings'] = array_values(array_filter($response['warnings'], 'is_string'));
        }
        $imageDetails = array_merge($imageDetails, PolzaMediaClient::inputsDetails($payload));
        if ($imageDetails !== []) {
            $details['image'] = $imageDetails;
        }

        
        $raw = ImageRawSanitizer::sanitize($response);

        return DeferredPollResult::ready(new ProviderResponse(
            content: is_string($response['content'] ?? null) ? $response['content'] : '',
            tokenUsage: new TokenUsage(
                is_numeric($usage['input_tokens'] ?? null) ? (int)$usage['input_tokens'] : 0,
                is_numeric($usage['output_tokens'] ?? null) ? (int)$usage['output_tokens'] : 0,
            ),
            model: is_string($response['model'] ?? null) && $response['model'] !== '' ? $response['model'] : $fallbackModel,
            raw: $raw,
            generationId: PolzaMediaClient::operationId($response),
            cost: $cost['cost'],
            costCurrency: $cost['currency'],
            costDetails: $details,
            outputMedia: $media,
        ));
    }

    







    private function mediaFailure(array $response): DeferredPollResult
    {
        $error = is_array($response['error'] ?? null) ? $response['error'] : [];
        $code = is_string($error['code'] ?? null) ? trim($error['code']) : '';
        $metadata = is_array($error['metadata'] ?? null) ? $error['metadata'] : [];
        $upstream = trim(implode(' ', array_filter(
            [$metadata['raw'] ?? null, $metadata['reason'] ?? null],
            static fn(mixed $value): bool => is_string($value) && trim($value) !== '',
        )));

        if (ImageModerationRefusal::isModerationCode($code) || ImageModerationRefusal::isModerationText($upstream)) {
            $message = is_string($error['message'] ?? null) ? trim($error['message']) : '';

            return DeferredPollResult::failed(
                ImageModerationRefusal::message($upstream !== '' ? $upstream : $message),
                ProviderErrorScope::StepFatal,
            );
        }

        return DeferredPollResult::failed(
            $this->mediaFailureMessage($response),
            in_array(strtoupper($code), self::MEDIA_TRANSIENT_CODES, true) ? ProviderErrorScope::Retryable : ProviderErrorScope::StepFatal,
        );
    }

    




    private function mediaFailureMessage(array $response): string
    {
        $error = $response['error'] ?? null;
        $detail = '';
        if (is_string($error)) {
            $detail = trim($error);
        } elseif (is_array($error) && (is_string($error['message'] ?? null) || is_array($error['metadata'] ?? null))) {
            $detail = trim($this->extractErrorMessage(['error' => $error]));
        }

        return $detail !== ''
            ? LangMsg::get('POLZA_MEDIA_FAILED', ['#ERROR#' => $detail])
            : LangMsg::get('POLZA_MEDIA_FAILED_NO_REASON');
    }

    





    private function isImageModel(string $model): bool
    {
        $info = $this->catalogModelInfo($model);

        return $info !== null && $info->outputsImage();
    }

    


    private function catalogImageParams(string $model): array
    {
        $info = $this->catalogModelInfo($model);

        return $info !== null ? $info->imageParams : [];
    }

    










    public function listModels(): array
    {
        $chat = $this->parsePolzaModelsResponse($this->httpGet(
            $this->getModelsEndpoint() . '?type=chat',
            $this->getAuthHeaders(),
        ));

        try {
            $image = $this->parsePolzaModelsResponse($this->httpGet(
                $this->getModelsEndpoint() . '?type=image',
                $this->getAuthHeaders(),
            ), true);
        } catch (\RuntimeException $e) {
            
            $this->logCatalogWarning(LangMsg::get('POLZA_PROVIDER_IMAGE_CATALOG_FAILED', ['#ERROR#' => $e->getMessage()]));
            ModelCatalogCache::reportIncompleteLoad();
            return ImageCatalogMerge::merge($chat, []);
        }

        return ImageCatalogMerge::merge($chat, $image);
    }

    


    protected function logCatalogWarning(string $message): void
    {
        try {
            $logger = new Loger();
            $logger->addWarningMessage($message);
            $logger->exportLog(LangMsg::get('POLZA_PROVIDER_LOG_HEAD'));
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    









    private function parsePolzaModelsResponse(array $response, bool $imageCatalog = false): array
    {
        $models = [];
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        foreach ($data as $item) {
            if (!is_array($item) || !is_string($item['id'] ?? null)) {
                continue;
            }

            $id = $item['id'];
            $name = is_string($item['name'] ?? null) ? $item['name'] : $id;

            $promptPrice = '';
            $completionPrice = '';
            $currency = 'RUB';
            $imagePrice = '';
            $supportedParameters = [];
            $topProvider = is_array($item['top_provider'] ?? null) ? $item['top_provider'] : [];
            if (is_array($topProvider['pricing'] ?? null)) {
                $pricing = $topProvider['pricing'];
                $promptPrice = self::normalizePrice(is_string($pricing['prompt_per_million'] ?? null) ? $pricing['prompt_per_million'] : '');
                $completionPrice = self::normalizePrice(is_string($pricing['completion_per_million'] ?? null) ? $pricing['completion_per_million'] : '');
                $imagePrice = self::normalizePrice(self::priceString($pricing['per_request'] ?? null));
                if (is_string($pricing['currency'] ?? null) && $pricing['currency'] !== '') {
                    $currency = $pricing['currency'];
                }
            }
            if (is_array($topProvider['supported_parameters'] ?? null)) {
                $supportedParameters = self::normalizeSupportedParameters($topProvider['supported_parameters']);
            }
            [$inputModalities, $outputModalities] = CatalogModalities::fromArchitecture($item['architecture'] ?? null);
            $imageParams = $imageCatalog
                ? PolzaMediaClient::normalizeCatalogParams($topProvider['parameters'] ?? $item['parameters'] ?? null)
                : [];

            $models[] = new ModelInfo(
                id: $id,
                name: $name,
                promptPrice: $promptPrice,
                completionPrice: $completionPrice,
                currency: $currency,
                supportedParameters: $supportedParameters,
                supportsReasoning: in_array(self::PARAM_REASONING, $supportedParameters, true),
                reasoningControls: self::resolveReasoningControls($supportedParameters),
                inputModalities: $inputModalities,
                outputModalities: $outputModalities,
                imagePrice: $imagePrice,
                imageParams: $imageParams,
            );
        }

        usort($models, static fn(ModelInfo $a, ModelInfo $b): int => strcmp($a->id, $b->id));

        return $models;
    }

    









    private static function resolveReasoningControls(array $supportedParameters): array
    {
        if (!in_array(self::PARAM_REASONING, $supportedParameters, true)) {
            return [];
        }

        $controls = [];
        if (in_array(self::PARAM_REASONING_EFFORT, $supportedParameters, true)) {
            $controls[] = ModelInfo::CONTROL_EFFORT;
        }
        
        $controls[] = ModelInfo::CONTROL_MAX_TOKENS;
        if (in_array(self::PARAM_INCLUDE_REASONING, $supportedParameters, true)) {
            $controls[] = ModelInfo::CONTROL_EXCLUDE;
        }

        return $controls;
    }

    





    protected function extractCost(array $response): array
    {
        $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];

        $cost = '';
        $rub = $usage['cost_rub'] ?? null;
        if (is_string($rub) && $rub !== '') {
            $cost = $rub;
        } elseif (is_numeric($rub)) {
            $cost = (string)$rub;
        } elseif (isset($usage['cost'])) {
            $raw = $usage['cost'];
            if (is_string($raw) && $raw !== '') {
                $cost = $raw;
            } elseif (is_numeric($raw)) {
                $cost = (string)$raw;
            }
        }

        $details = [];
        if (is_array($usage['cost_details'] ?? null)) {
            foreach ($usage['cost_details'] as $key => $value) {
                if (is_string($key)) {
                    $details[$key] = $value;
                }
            }
        }

        return [
            'cost' => $cost,
            'currency' => $cost !== '' ? 'RUB' : '',
            'details' => $details,
        ];
    }

    


    public function buildWebSearchConfig(array $raw): ?WebSearchConfigInterface
    {
        
        
        
        
        $engineRaw = $raw['engine'] ?? null;
        $engine = is_string($engineRaw) && $engineRaw !== ''
            ? (PolzaWebSearchEngine::tryFrom($engineRaw) ?? PolzaWebSearchEngine::Exa)
            : PolzaWebSearchEngine::Exa;

        $maxResults = is_numeric($raw['maxResults'] ?? null)
            ? (int)$raw['maxResults']
            : PolzaWebSearchConfig::DEFAULT_MAX_RESULTS;
        $searchPromptRaw = $raw['searchPrompt'] ?? null;
        $searchPrompt = is_string($searchPromptRaw) && $searchPromptRaw !== '' ? $searchPromptRaw : null;

        return new PolzaWebSearchConfig(
            engine: $engine,
            maxResults: $maxResults,
            searchPrompt: $searchPrompt,
        );
    }

    






    public function buildReasoningConfig(array $raw): ?ReasoningConfigInterface
    {
        $normalized = ReasoningSettingsResolver::normalize($raw);
        if ($normalized === []) {
            return null;
        }

        $effortRaw = $normalized['effort'] ?? null;
        $effortLevel = $normalized['effortLevel'] ?? null;
        $maxTokens = $normalized['maxTokens'] ?? null;
        $exclude = $normalized['exclude'] ?? null;
        $summary = $normalized['summary'] ?? null;
        $type = $normalized['type'] ?? null;
        $enabled = $normalized['enabled'] ?? null;

        return new PolzaReasoningConfig(
            enabled: is_bool($enabled) ? $enabled : null,
            effort: is_string($effortRaw) ? ReasoningEffort::tryFrom($effortRaw) : null,
            effortLevel: is_string($effortLevel) ? $effortLevel : null,
            maxTokens: is_int($maxTokens) ? $maxTokens : null,
            exclude: is_bool($exclude) ? $exclude : null,
            summary: is_string($summary) ? $summary : null,
            type: is_string($type) ? $type : null,
        );
    }

    



    protected function applyRequestBodyExtensions(array $body): array
    {
        $body = parent::applyRequestBodyExtensions($body);

        
        
        if ($this->responseMaxTokens !== null) {
            $body['max_tokens'] = $this->responseMaxTokens;
        }

        if ($this->isReasoningEnabled()
            && $this->reasoningConfig instanceof PolzaReasoningConfig
            && !$this->reasoningConfig->isEmpty()
        ) {
            
            
            
            
            $effortSupported = $this->reasoningConfig->needsEffortChoice()
                && is_string($body['model'] ?? null)
                && $this->modelSupportsParameter($body['model'], self::PARAM_REASONING_EFFORT);
            $body['reasoning'] = $this->reasoningConfig->toRequestValue($effortSupported);
        }

        if (!$this->isWebSearchEnabled()) {
            return $body;
        }

        $plugin = $this->webSearchConfig instanceof PolzaWebSearchConfig
            ? $this->webSearchConfig->toPluginConfig()
            : ['id' => 'web', 'engine' => PolzaWebSearchEngine::Exa->value];

        $body['plugins'] = [$plugin];

        return $body;
    }

    


    private static function priceString(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }
        if (is_int($value)) {
            return (string)$value;
        }
        if (is_float($value) && is_finite($value)) {
            return rtrim(rtrim(sprintf('%.8F', $value), '0'), '.');
        }

        return '';
    }

    



    private static function normalizePrice(string $price): string
    {
        if ($price === '' || !str_contains($price, '.')) {
            return $price;
        }
        $trimmed = rtrim(rtrim($price, '0'), '.');
        return $trimmed === '' ? '0' : $trimmed;
    }
}
