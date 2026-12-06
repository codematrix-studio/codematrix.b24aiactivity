<?php


namespace Despi\Aiconnector\Main\Provider\Openrouter;

use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Enum\ReasoningEffort;
use Despi\Aiconnector\Main\Provider\Balance\BalanceAwareInterface;
use Despi\Aiconnector\Main\Provider\Balance\ProviderBalance;
use Despi\Aiconnector\Main\Provider\Catalog\CatalogModalities;
use Despi\Aiconnector\Main\Provider\Catalog\ImageCatalogMerge;
use Despi\Aiconnector\Main\Provider\Catalog\ModelCatalogCache;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredSubmitResult;
use Despi\Aiconnector\Main\Provider\Image\ImageGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;
use Despi\Aiconnector\Main\Provider\Image\ImageSupportStateInterface;
use Despi\Aiconnector\Main\Provider\Openai\OpenaiProvider;
use Despi\Aiconnector\Main\Provider\Openrouter\Reasoning\OpenrouterReasoningConfig;
use Despi\Aiconnector\Main\Provider\Openrouter\WebSearch\OpenrouterWebSearchConfig;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningAwareInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningConfigInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningSettingsResolver;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningState;
use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchConfigInterface;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class OpenrouterProvider extends OpenaiProvider implements
    BalanceAwareInterface,
    ReasoningAwareInterface,
    ImageGenerationAwareInterface,
    ImageSupportStateInterface
{
    use ReasoningState;

    
    private const PARAM_REASONING = 'reasoning';

    





    private array $lastErrorBody = [];

    


    protected function classifyErrorResponse(int $httpStatus, array $response): ProviderErrorScope
    {
        $this->lastErrorBody = $response;

        return parent::classifyErrorResponse($httpStatus, $response);
    }

    




    public static function imageInputCeiling(): ?int
    {
        return OpenrouterImageClient::MAX_INPUT_REFERENCES;
    }

    protected function getDefaultEndpoint(): string
    {
        return 'https://openrouter.ai/api/v1/chat/completions';
    }

    protected function getModelsEndpoint(): string
    {
        return 'https://openrouter.ai/api/v1/models';
    }

    



    protected function supportsJsonMode(string $model): bool
    {
        return $this->modelSupportsParameter($model, self::PARAM_RESPONSE_FORMAT);
    }

    









    public function classifyError(int $httpStatus): ProviderErrorScope
    {
        return match ($httpStatus) {
            401, 402 => ProviderErrorScope::QueueFatal,
            408, 429, 500, 502, 503, 524, 529 => ProviderErrorScope::Retryable,
            400, 403, 404, 413 => ProviderErrorScope::StepFatal,
            default => ProviderErrorScope::StepFatal,
        };
    }

    



    public function getBalance(): ProviderBalance
    {
        $response = $this->httpGet(
            'https://openrouter.ai/api/v1/credits',
            $this->getAuthHeaders(),
        );

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $totalCredits = is_numeric($data['total_credits'] ?? null) ? (float)$data['total_credits'] : 0.0;
        $totalUsage = is_numeric($data['total_usage'] ?? null) ? (float)$data['total_usage'] : 0.0;

        return new ProviderBalance(
            available: $totalCredits - $totalUsage,
            currency: 'CREDITS',
            raw: $response,
        );
    }

    


    protected function getAuthHeaders(): array
    {
        return [
            'Authorization' => "Bearer {$this->config->apiKey}",
            'HTTP-Referer' => 'https://despi.ru',
            'X-Title' => 'despi.aiconnector',
        ];
    }

    









    public function listModels(): array
    {
        $chat = $this->parseOpenrouterModelsResponse($this->httpGet($this->getModelsEndpoint(), $this->getAuthHeaders()));

        try {
            $image = OpenrouterImageCatalog::parse($this->httpGet(OpenrouterImageClient::MODELS_ENDPOINT, $this->getAuthHeaders()));
            if ($image === []) {
                
                throw new \RuntimeException(LangMsg::get('OPENROUTER_PROVIDER_IMAGE_CATALOG_EMPTY'));
            }
        } catch (\RuntimeException $e) {
            
            $this->logCatalogWarning(LangMsg::get('OPENROUTER_PROVIDER_IMAGE_CATALOG_FAILED', ['#ERROR#' => $e->getMessage()]));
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
            $logger->exportLog(LangMsg::get('OPENROUTER_PROVIDER_LOG_HEAD'));
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    



    public function supportsImageGeneration(string $modelOverride = ''): bool
    {
        return $this->catalogModelInfo($this->resolveModel($modelOverride))?->outputsImage() ?? false;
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
        $model = OpenrouterImageClient::requireModel($this->resolveModel($request->model));
        $body = OpenrouterImageClient::buildRequestBody($request, $model, $this->catalogImageParams($model));
        $this->lastErrorBody = [];
        try {
            $response = $this->httpPost(OpenrouterImageClient::ENDPOINT, $body, $this->getAuthHeaders());
        } catch (ProviderException $e) {
            throw OpenrouterImageResponse::httpError($e, $this->lastErrorBody);
        }

        $media = OpenrouterImageResponse::extractImages($response);
        $cost = $this->extractCost($response);
        $usage = $this->extractTokenUsage($response);
        try {
            OpenrouterImageResponse::assertNoBodyError($response, $media, $this->classifyError(...));
        } catch (ProviderException $e) {
            
            throw $e->withPaidResponse(OpenrouterImageResponse::toProviderResponse($response, $model, [], $cost, $usage));
        }

        return OpenrouterImageResponse::toProviderResponse($response, $model, $media, $cost, $usage);
    }

    




    public function submitImages(ImageRequest $request): DeferredSubmitResult
    {
        unset($request);
        throw new ProviderException(0, LangMsg::get('OPENROUTER_PROVIDER_IMAGE_DEFERRED_UNSUPPORTED'), ProviderErrorScope::StepFatal);
    }

    


    private function catalogImageParams(string $model): array
    {
        return $this->catalogModelInfo($model)->imageParams ?? [];
    }

    





































































    private function parseOpenrouterModelsResponse(array $response): array
    {
        $models = [];
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        foreach ($data as $item) {
            if (!is_array($item) || !is_string($item['id'] ?? null)) {
                continue;
            }

            [$inputModalities, $outputModalities] = CatalogModalities::fromArchitecture($item['architecture'] ?? null);
            if (!self::isCatalogModel($inputModalities, $outputModalities)) {
                continue;
            }

            $id = $item['id'];
            $name = is_string($item['name'] ?? null) ? $item['name'] : $id;

            $promptPrice = '';
            $completionPrice = '';
            if (is_array($item['pricing'] ?? null)) {
                $pricing = $item['pricing'];
                $promptPrice = self::perTokenToPerMillion(is_string($pricing['prompt'] ?? null) ? $pricing['prompt'] : '');
                $completionPrice = self::perTokenToPerMillion(is_string($pricing['completion'] ?? null) ? $pricing['completion'] : '');
            }

            
            
            $supportedParameters = self::normalizeSupportedParameters($item['supported_parameters'] ?? null);
            $supportsReasoning = in_array(self::PARAM_REASONING, $supportedParameters, true);

            $models[] = new ModelInfo(
                id: $id,
                name: $name,
                promptPrice: $promptPrice,
                completionPrice: $completionPrice,
                currency: 'USD',
                supportedParameters: $supportedParameters,
                supportsReasoning: $supportsReasoning,
                reasoningControls: $supportsReasoning
                    ? self::resolveReasoningControls($item['reasoning'] ?? null)
                    : [],
                inputModalities: $inputModalities,
                outputModalities: $outputModalities,
            );
        }

        usort($models, static fn(ModelInfo $a, ModelInfo $b): int => strcmp($a->id, $b->id));

        return $models;
    }

    
















    private static function resolveReasoningControls(mixed $reasoning): array
    {
        if (!is_array($reasoning)) {
            return ModelInfo::REASONING_CONTROLS_ORDER;
        }

        $controls = [];
        if (array_key_exists('supported_efforts', $reasoning)) {
            $controls[] = ModelInfo::CONTROL_EFFORT;
        }
        if (($reasoning['supports_max_tokens'] ?? null) === true) {
            $controls[] = ModelInfo::CONTROL_MAX_TOKENS;
        }
        $controls[] = ModelInfo::CONTROL_EXCLUDE;

        return $controls;
    }

    









    public function buildReasoningConfig(array $raw): ?ReasoningConfigInterface
    {
        $normalized = ReasoningSettingsResolver::normalize($raw);
        if ($normalized === []) {
            return null;
        }

        $effortRaw = $normalized['effort'] ?? null;
        $maxTokens = $normalized['maxTokens'] ?? null;
        $exclude = $normalized['exclude'] ?? null;
        $enabled = $normalized['enabled'] ?? null;

        $config = new OpenrouterReasoningConfig(
            enabled: is_bool($enabled) ? $enabled : null,
            effort: is_string($effortRaw) ? ReasoningEffort::tryFrom($effortRaw) : null,
            maxTokens: is_int($maxTokens) ? $maxTokens : null,
            exclude: is_bool($exclude) ? $exclude : null,
        );

        
        
        return $config->isEmpty() ? null : $config;
    }

    





    protected function extractCost(array $response): array
    {
        $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];

        $cost = '';
        if (isset($usage['cost'])) {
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
        if (isset($usage['is_byok'])) {
            $details['is_byok'] = (bool)$usage['is_byok'];
        }
        $providerName = $response['provider'] ?? null;
        if (is_string($providerName) && $providerName !== '') {
            $details['provider_name'] = $providerName;
        }

        return [
            'cost' => $cost,
            'currency' => $cost !== '' ? 'CREDITS' : '',
            'details' => $details,
        ];
    }

    






    protected function extractWebSearchRequests(array $response, array $annotations): int
    {
        $base = parent::extractWebSearchRequests($response, $annotations);
        if ($base > 0) {
            return $base;
        }

        $count = 0;
        foreach ($annotations as $annotation) {
            if (($annotation['type'] ?? null) === 'url_citation') {
                ++$count;
            }
        }

        return $count;
    }

    




    public function buildWebSearchConfig(array $raw): ?WebSearchConfigInterface
    {
        return OpenrouterWebSearchConfig::fromRaw($raw);
    }

    



    protected function applyRequestBodyExtensions(array $body): array
    {
        $body = parent::applyRequestBodyExtensions($body);

        if ($this->isReasoningEnabled()
            && $this->reasoningConfig instanceof OpenrouterReasoningConfig
            && !$this->reasoningConfig->isEmpty()
        ) {
            
            
            $body['reasoning'] = $this->reasoningConfig->toRequestValue();
        }

        if (!$this->isWebSearchEnabled()) {
            return $body;
        }

        $plugin = $this->webSearchConfig instanceof OpenrouterWebSearchConfig
            ? $this->webSearchConfig->toPluginConfig()
            : ['id' => 'web'];

        $plugins = is_array($body['plugins'] ?? null) ? $body['plugins'] : [];
        $plugins[] = $plugin;
        $body['plugins'] = $plugins;

        return $body;
    }

    








    private static function isCatalogModel(array $inputModalities, array $outputModalities): bool
    {
        return in_array(ModelInfo::MODALITY_TEXT, $inputModalities, true)
            && (
                in_array(ModelInfo::MODALITY_TEXT, $outputModalities, true)
                || in_array(ModelInfo::MODALITY_IMAGE, $outputModalities, true)
            );
    }

    



    private static function perTokenToPerMillion(string $perToken): string
    {
        if ($perToken === '') {
            return '';
        }
        $value = (float)$perToken * 1_000_000;
        if ($value === 0.0) {
            return '0';
        }
        $formatted = number_format($value, 8, '.', '');
        return rtrim(rtrim($formatted, '0'), '.');
    }
}
