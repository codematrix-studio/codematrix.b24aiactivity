<?php


namespace Despi\Aiconnector\Main\Provider\Openai;

use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ChatOptions;
use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\TokenUsage;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Image\ImageInputGuard;
use Despi\Aiconnector\Main\Image\ImageInputPreparer;
use Despi\Aiconnector\Main\Provider\AbstractProvider;
use Despi\Aiconnector\Main\Provider\Catalog\ModelCatalogCache;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\SettingsUtils;

class OpenaiProvider extends AbstractProvider
{
    
    public const PARAM_RESPONSE_FORMAT = 'response_format';

    
    private const JSON_RESPONSE_FORMAT = ['type' => 'json_object'];

    private ?ModelCatalogCache $modelCatalogCache = null;

    protected function getDefaultEndpoint(): string
    {
        return 'https://api.openai.com/v1/chat/completions';
    }

    protected function getModelsEndpoint(): string
    {
        return 'https://api.openai.com/v1/models';
    }

    protected function getChatEndpoint(): string
    {
        $endpoint = $this->config->endpoint;
        return $endpoint !== '' ? $endpoint : $this->getDefaultEndpoint();
    }

    


    protected function getAuthHeaders(): array
    {
        return [
            'Authorization' => "Bearer {$this->config->apiKey}",
        ];
    }

    
    public function listModels(): array
    {
        $response = $this->httpGet(
            $this->getModelsEndpoint(),
            $this->getAuthHeaders(),
        );

        return $this->parseModelsResponse($response);
    }

    


    public function chatMessages(array $messages, ?ChatOptions $options = null): ProviderResponse
    {
        $options ??= new ChatOptions();

        
        $body = $this->buildChatBody($messages, $options);
        $endpoint = $this->getChatEndpoint();
        $headers = $this->buildChatHeaders($options);

        if (!$options->jsonMode || !$this->supportsJsonMode($this->resolveModel($options->modelOverride))) {
            return $this->parseChatResponse($this->httpPost($endpoint, $body, $headers));
        }

        $body['response_format'] = self::JSON_RESPONSE_FORMAT;
        try {
            $response = $this->httpPost($endpoint, $body, $headers);
        } catch (ProviderException $e) {
            if ($e->httpStatus !== 400) {
                throw $e;
            }
            
            unset($body['response_format']);

            return $this->parseChatResponse($this->httpPost($endpoint, $body, $headers));
        }

        return $this->parseChatResponse($response)->withJsonModeApplied(true);
    }

    




    protected function supportsJsonMode(string $model): bool
    {
        unset($model);
        return false;
    }

    




    protected function modelSupportsParameter(string $model, string $parameter): bool
    {
        return in_array($parameter, $this->catalogModelInfo($model)->supportedParameters ?? [], true);
    }

    


    protected function getModelCatalogCache(): ModelCatalogCache
    {
        return $this->modelCatalogCache ??= new ModelCatalogCache();
    }

    








    protected function buildChatBody(array $messages, ChatOptions $options): array
    {
        if ($messages === []) {
            throw new \InvalidArgumentException(LangMsg::get('OPENAI_PROVIDER_MESSAGES_EMPTY'));
        }

        $this->assertImageInputAccepted($messages, $options->modelOverride);

        $body = [
            'model' => $this->resolveModel($options->modelOverride),
            'messages' => array_map(fn(ChatMessage $message): array => $this->serializeMessage($message), $messages),
        ];

        return $this->applyRequestBodyExtensions($body);
    }

    







    protected function serializeMessage(ChatMessage $m): array
    {
        return $m->toArray();
    }

    






    public static function supportsImageInput(): bool
    {
        return true;
    }

    


    protected function acceptsImageInput(): bool
    {
        return static::supportsImageInput();
    }

    






    public static function inputImageMimes(): array
    {
        return ImageInputPreparer::ALLOWED_MIME;
    }

    




    public static function maxInputImages(): int
    {
        return 0;
    }

    




    protected function inputImagesLimit(): int
    {
        return static::maxInputImages();
    }

    






    protected function modelAcceptsImageInput(string $model): bool
    {
        $info = $this->catalogModelInfo($model);

        return $info === null
            || $info->inputModalities === []
            || in_array(ModelInfo::MODALITY_IMAGE, $info->inputModalities, true);
    }

    




    protected function catalogModelInfo(string $model): ?ModelInfo
    {
        $model = trim($model);
        if ($model === '') {
            return null;
        }

        $models = $this->getModelCatalogCache()->modelsOrNull($this->catalogCacheKey(), fn(): array => $this->listModels());
        foreach ($models ?? [] as $info) {
            if ($info->id === $model) {
                return $info;
            }
        }

        return null;
    }

    




    protected function catalogComplete(): bool
    {
        $cache = $this->getModelCatalogCache();
        $key = $this->catalogCacheKey();
        $cache->modelsOrNull($key, fn(): array => $this->listModels());

        return $cache->isComplete($key);
    }

    


    private function catalogCacheKey(): string
    {
        return ModelCatalogCache::buildModelsKey(
            $this->config->type->value,
            SettingsUtils::resolveCatalogScope($this->config->type, $this->config->endpoint),
            $this->config->apiKey,
        );
    }

    









    protected function assertImageInputAccepted(array $messages, string $modelOverride = ''): void
    {
        $images = ImageInputGuard::images($messages);
        if ($images === []) {
            return;
        }

        ImageInputGuard::assertProviderLimits($images, $this->acceptsImageInput(), $this->inputImagesLimit());

        $model = $this->resolveModel($modelOverride);
        if (!$this->modelAcceptsImageInput($model)) {
            throw ImageInputGuard::modelUnsupported($model);
        }

        ImageInputGuard::assertFormats($images, static::inputImageMimes());
    }

    





    protected function buildChatHeaders(ChatOptions $options): array
    {
        unset($options);
        return $this->getAuthHeaders();
    }

    



    protected function parseModelsResponse(array $response): array
    {
        $models = [];
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        foreach ($data as $item) {
            if (!is_array($item) || !is_string($item['id'] ?? null)) {
                continue;
            }

            $id = $item['id'];
            $ownedBy = is_string($item['owned_by'] ?? null) ? $item['owned_by'] : '';

            $name = is_string($item['name'] ?? null) ? $item['name'] : $id;
            [$inputModalities, $outputModalities] = $this->resolveCatalogModalities($id, $item);

            $models[] = new ModelInfo(
                id: $id,
                name: $name,
                ownedBy: $ownedBy,
                inputModalities: $inputModalities,
                outputModalities: $outputModalities,
            );
        }

        usort($models, static fn(ModelInfo $a, ModelInfo $b): int => strcmp($a->id, $b->id));

        return $models;
    }

    









    protected function resolveCatalogModalities(string $modelId, array $item = []): array
    {
        unset($item);
        $id = strtolower($modelId);
        if (str_starts_with($id, 'gpt-image')) {
            return [[ModelInfo::MODALITY_TEXT, ModelInfo::MODALITY_IMAGE], [ModelInfo::MODALITY_IMAGE]];
        }
        if (str_starts_with($id, 'dall-e')) {
            return [[ModelInfo::MODALITY_TEXT], [ModelInfo::MODALITY_IMAGE]];
        }
        if (
            str_starts_with($id, 'gpt-4o')
            || str_starts_with($id, 'gpt-4.1')
            || str_starts_with($id, 'gpt-5')
            || preg_match('/^o\d/', $id) === 1
        ) {
            return [[ModelInfo::MODALITY_TEXT, ModelInfo::MODALITY_IMAGE], [ModelInfo::MODALITY_TEXT]];
        }

        return [[], []];
    }

    


    protected function parseChatResponse(array $response): ProviderResponse
    {
        $content = '';
        $choices = is_array($response['choices'] ?? null) ? $response['choices'] : [];
        $firstChoice = is_array($choices[0] ?? null) ? $choices[0] : [];
        $finishReason = is_string($firstChoice['finish_reason'] ?? null) ? $firstChoice['finish_reason'] : '';
        $this->assertNoErrorInBody($response, $firstChoice, $finishReason);

        $message = is_array($firstChoice['message'] ?? null) ? $firstChoice['message'] : [];
        if (is_string($message['content'] ?? null)) {
            $content = $message['content'];
        }

        $annotations = [];
        if (is_array($message['annotations'] ?? null)) {
            foreach ($message['annotations'] as $annotation) {
                if (!is_array($annotation)) {
                    continue;
                }
                $normalized = [];
                foreach ($annotation as $key => $value) {
                    $normalized[(string)$key] = $value;
                }
                $annotations[] = $normalized;
            }
        }

        $tokenUsage = $this->extractTokenUsage($response);

        $webSearchRequests = $this->extractWebSearchRequests($response, $annotations);

        $model = is_string($response['model'] ?? null) ? $response['model'] : $this->config->model;

        $generationId = is_string($response['id'] ?? null) ? (string)$response['id'] : '';

        $costInfo = $this->extractCost($response);
        $outputMedia = $this->extractOutputMedia($message);

        return new ProviderResponse(
            content: $content,
            tokenUsage: $tokenUsage,
            model: $model,
            annotations: $annotations,
            webSearchRequests: $webSearchRequests,
            raw: $response,
            generationId: $generationId,
            cost: $costInfo['cost'],
            costCurrency: $costInfo['currency'],
            costDetails: $costInfo['details'],
            outputMedia: $outputMedia,
            finishReason: $finishReason,
        );
    }

    








    private function assertNoErrorInBody(array $response, array $firstChoice, string $finishReason): void
    {
        if (self::isErrorValue($response['error'] ?? null)) {
            throw new ProviderException(200, $this->extractErrorMessage($response), ProviderErrorScope::Retryable);
        }
        if (self::isErrorValue($firstChoice['error'] ?? null)) {
            throw new ProviderException(
                200,
                $this->extractErrorMessage(['error' => $firstChoice['error']]),
                ProviderErrorScope::Retryable,
            );
        }
        if ($finishReason === 'error') {
            throw new ProviderException(
                200,
                LangMsg::get('OPENAI_PROVIDER_GENERATION_INTERRUPTED'),
                ProviderErrorScope::Retryable,
            );
        }
    }

    



    private static function isErrorValue(mixed $error): bool
    {
        return (is_array($error) && $error !== []) || (is_string($error) && trim($error) !== '');
    }

    


    protected function extractTokenUsage(array $response): TokenUsage
    {
        if (!is_array($response['usage'] ?? null)) {
            return new TokenUsage(0, 0);
        }
        $usage = $response['usage'];

        $promptTokens = is_numeric($usage['prompt_tokens'] ?? null) ? (int)$usage['prompt_tokens'] : 0;
        $completionTokens = is_numeric($usage['completion_tokens'] ?? null) ? (int)$usage['completion_tokens'] : 0;

        $cachedTokens = 0;
        $promptDetails = $usage['prompt_tokens_details'] ?? null;
        if (is_array($promptDetails) && is_numeric($promptDetails['cached_tokens'] ?? null)) {
            $cachedTokens = (int)$promptDetails['cached_tokens'];
        }

        $reasoningTokens = 0;
        $completionDetails = $usage['completion_tokens_details'] ?? null;
        if (is_array($completionDetails) && is_numeric($completionDetails['reasoning_tokens'] ?? null)) {
            $reasoningTokens = (int)$completionDetails['reasoning_tokens'];
        }

        return new TokenUsage($promptTokens, $completionTokens, $cachedTokens, $reasoningTokens);
    }

    





    protected function extractCost(array $response): array
    {
        unset($response);
        return ['cost' => '', 'currency' => '', 'details' => []];
    }

    



    protected function extractOutputMedia(array $message): array
    {
        $images = $message['images'] ?? null;
        if (!is_array($images)) {
            return [];
        }
        $result = [];
        foreach ($images as $image) {
            if (!is_array($image)) {
                continue;
            }
            $url = is_string($image['url'] ?? null) ? $image['url'] : '';
            $imageUrlObj = is_array($image['image_url'] ?? null) ? $image['image_url'] : null;
            if ($url === '' && $imageUrlObj !== null && is_string($imageUrlObj['url'] ?? null)) {
                $url = $imageUrlObj['url'];
            }
            if ($url === '') {
                continue;
            }

            $entry = ['kind' => 'image'];
            if (str_starts_with($url, 'data:')) {
                $parsed = self::parseDataUrl($url);
                if ($parsed !== null) {
                    $entry['mime'] = $parsed['mime'];
                    $entry['base64'] = $parsed['base64'];
                } else {
                    $entry['url'] = $url;
                }
            } else {
                $entry['mime'] = '';
                $entry['url'] = $url;
            }

            if (is_string($image['revised_prompt'] ?? null) && $image['revised_prompt'] !== '') {
                $entry['revised_prompt'] = $image['revised_prompt'];
            }
            $result[] = $entry;
        }
        return $result;
    }

    




    private static function parseDataUrl(string $dataUrl): ?array
    {
        if (!preg_match('/^data:([^;,]+)(?:;([^,]+))?,(.+)$/s', $dataUrl, $matches)) {
            return null;
        }
        $mime = $matches[1];
        $params = $matches[2];
        $payload = $matches[3];
        if (!str_contains($params, 'base64')) {
            return null;
        }
        return ['mime' => $mime, 'base64' => $payload];
    }

    












    protected function extractWebSearchRequests(array $response, array $annotations): int
    {
        if (is_array($response['usage'] ?? null)) {
            $serverToolUse = $response['usage']['server_tool_use'] ?? null;
            if (is_array($serverToolUse) && is_numeric($serverToolUse['web_search_requests'] ?? null)) {
                return (int) $serverToolUse['web_search_requests'];
            }
        }

        $count = 0;
        foreach ($annotations as $annotation) {
            if (($annotation['type'] ?? null) === 'url_citation') {
                ++$count;
            }
        }

        return $count;
    }
}
