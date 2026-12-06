<?php


namespace Despi\Aiconnector\Main\Provider\Deepseek;

use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ChatOptions;
use Despi\Aiconnector\Main\Dto\MessagePart;
use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\TokenUsage;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\Balance\BalanceAwareInterface;
use Despi\Aiconnector\Main\Provider\Balance\ProviderBalance;
use Despi\Aiconnector\Main\Provider\Deepseek\Reasoning\DeepseekReasoningConfig;
use Despi\Aiconnector\Main\Provider\Deepseek\WebSearch\DeepseekSearchResults;
use Despi\Aiconnector\Main\Provider\Deepseek\WebSearch\DeepseekWebSearchConfig;
use Despi\Aiconnector\Main\Provider\Openai\OpenaiProvider;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningAwareInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningConfigInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningSettingsResolver;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningState;
use Despi\Aiconnector\Main\Provider\WebSearch\PreSearchDialog;
use Despi\Aiconnector\Main\Provider\WebSearch\WebSearchConfigInterface;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class DeepseekProvider extends OpenaiProvider implements BalanceAwareInterface, ReasoningAwareInterface
{
    use ReasoningState;

    private const BASE_URL = 'https://api.deepseek.com';

    





    private const SUPPORTED_PARAMETERS = ['reasoning', 'reasoning_effort'];

    
    private const VISION_MODEL_PATTERN = '/^deepseek-(?:flash|v4-flash(?:-[a-z0-9.-]+)?)$/i';

    
    private const SEARCH_ENDPOINT = self::BASE_URL . '/v1/tools/search';

    
    public const QUERY_MAX_ATTEMPTS = 3;

    
    public const QUERY_MAX_TOKENS = 100;

    
    public const QUERY_TEMPERATURE = 0.2;

    
    public const SEARCH_REQUEST_COST = '0.00075';
    public const SEARCH_COST_CURRENCY = 'USD';

    protected function getDefaultEndpoint(): string
    {
        return self::BASE_URL . '/chat/completions';
    }

    protected function getModelsEndpoint(): string
    {
        return self::BASE_URL . '/models';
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
        return preg_match(self::VISION_MODEL_PATTERN, trim($model)) === 1;
    }

    protected function modelAcceptsImageInput(string $model): bool
    {
        return self::modelAcceptsImages($model);
    }

    






    public function classifyError(int $httpStatus): ProviderErrorScope
    {
        return match ($httpStatus) {
            401, 402 => ProviderErrorScope::QueueFatal,
            408, 429, 500, 502, 503, 504 => ProviderErrorScope::Retryable,
            400, 422 => ProviderErrorScope::StepFatal,
            default => ProviderErrorScope::StepFatal,
        };
    }

    


    public function getBalance(): ProviderBalance
    {
        $response = $this->httpGet(
            self::BASE_URL . '/user/balance',
            $this->getAuthHeaders(),
        );

        return self::parseBalanceResponse($response);
    }

    









    private static function parseBalanceResponse(array $response): ProviderBalance
    {
        $infos = [];
        if (is_array($response['balance_infos'] ?? null)) {
            foreach ($response['balance_infos'] as $info) {
                if (is_array($info)) {
                    $infos[] = $info;
                }
            }
        }

        $picked = $infos[0] ?? [];
        foreach ($infos as $info) {
            $total = self::toNullableFloat($info['total_balance'] ?? null);
            if ($total !== null && $total > 0.0) {
                $picked = $info;
                break;
            }
        }

        $total = self::toNullableFloat($picked['total_balance'] ?? null);
        $currency = is_string($picked['currency'] ?? null) ? $picked['currency'] : '';
        $available = ($response['is_available'] ?? null) === false ? 0.0 : ($total ?? 0.0);

        return new ProviderBalance(
            available: $available,
            currency: $currency,
            raw: $response,
            total: $total,
        );
    }

    


    private static function toNullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float)$value : null;
    }

    








    protected function parseModelsResponse(array $response): array
    {
        $models = [];
        foreach (parent::parseModelsResponse($response) as $model) {
            $models[] = new ModelInfo(
                id: $model->id,
                name: $model->name,
                ownedBy: $model->ownedBy,
                supportedParameters: self::SUPPORTED_PARAMETERS,
                supportsReasoning: true,
                reasoningControls: [ModelInfo::CONTROL_EFFORT],
                inputModalities: self::modelAcceptsImages($model->id)
                    ? [ModelInfo::MODALITY_TEXT, ModelInfo::MODALITY_IMAGE]
                    : [ModelInfo::MODALITY_TEXT],
                outputModalities: [ModelInfo::MODALITY_TEXT],
            );
        }

        return $models;
    }

    





    public function buildReasoningConfig(array $raw): ?ReasoningConfigInterface
    {
        return DeepseekReasoningConfig::fromNormalized(ReasoningSettingsResolver::normalize($raw));
    }

    






    protected function extractTokenUsage(array $response): TokenUsage
    {
        $usage = parent::extractTokenUsage($response);
        if ($usage->cachedTokens > 0) {
            return $usage;
        }

        $raw = $response['usage'] ?? null;
        if (is_array($raw) && is_numeric($raw['prompt_cache_hit_tokens'] ?? null)) {
            return new TokenUsage(
                $usage->promptTokens,
                $usage->completionTokens,
                (int)$raw['prompt_cache_hit_tokens'],
                $usage->reasoningTokens,
            );
        }

        return $usage;
    }

    






    public function buildWebSearchConfig(array $raw): ?WebSearchConfigInterface
    {
        return DeepseekWebSearchConfig::fromArray($raw);
    }

    






    public function chatMessages(array $messages, ?ChatOptions $options = null): ProviderResponse
    {
        
        $this->assertImageInputAccepted($messages, $options->modelOverride ?? '');
        if (!$this->isWebSearchEnabled() || $messages === []) {
            return parent::chatMessages($messages, $options);
        }

        $config = $this->webSearchConfig instanceof DeepseekWebSearchConfig
            ? $this->webSearchConfig
            : new DeepseekWebSearchConfig();

        return $this->chatWithWebSearch($messages, $options ?? new ChatOptions(), $config);
    }

    




    public static function classifySearchError(int $httpStatus): ?ProviderErrorScope
    {
        if ($httpStatus === 401 || $httpStatus === 402) {
            return ProviderErrorScope::QueueFatal;
        }
        if ($httpStatus === 408 || $httpStatus === 429 || $httpStatus >= 500) {
            return ProviderErrorScope::Retryable;
        }

        return null;
    }

    



    public static function buildSourcesBlock(string $query, DeepseekSearchResults $results): string
    {
        $parts = [LangMsg::get('DEEPSEEK_PROVIDER_SOURCES_HEADER', ['#QUERY#' => $query])];
        foreach ($results->items as $index => $item) {
            $parts[] = LangMsg::get('DEEPSEEK_PROVIDER_SOURCE_ITEM', [
                '#NUMBER#' => $index + 1,
                '#TITLE#' => $item['title'],
                '#URL#' => $item['url'],
                '#TEXT#' => $item['text'],
            ]);
        }

        return implode("\n\n", $parts);
    }

    






    private function chatWithWebSearch(array $messages, ChatOptions $options, DeepseekWebSearchConfig $config): ProviderResponse
    {
        $warnings = [];
        if ($config->droppedDomains !== []) {
            $warnings[] = LangMsg::get('DEEPSEEK_PROVIDER_DOMAINS_DROPPED', [
                '#DOMAINS#' => implode(', ', $config->droppedDomains),
            ]);
        }

        $formulated = $this->formulateSearchQuery($messages, $options, $config);
        if ($formulated['warning'] !== '') {
            $warnings[] = $formulated['warning'];
        }

        $query = $formulated['query'] !== '' ? $config->buildQuery($formulated['query']) : '';
        $results = DeepseekSearchResults::empty();
        $error = '';
        if ($query !== '') {
            [$results, $error] = $this->runSearch($formulated['query'], $config);
        }

        $generation = parent::chatMessages(
            $results->items !== [] ? PreSearchDialog::withSources($messages, self::buildSourcesBlock($query, $results)) : $messages,
            $options,
        );

        $requests = $results->total > 0 ? 1 : 0;
        $details = [
            'query' => $query,
            'query_attempts' => $formulated['attempts'],
            'query_tokens' => [
                'input' => $formulated['usage']->promptTokens,
                'output' => $formulated['usage']->completionTokens,
            ],
            'search_requests' => $requests,
            'search_cost' => $requests > 0 ? self::SEARCH_REQUEST_COST : '0',
            'search_cost_currency' => self::SEARCH_COST_CURRENCY,
            'results_total' => $results->total,
            'results_used' => count($results->items),
        ];
        if ($warnings !== []) {
            $details['warning'] = implode('; ', $warnings);
        }
        if ($error !== '') {
            $details['error'] = $error;
        }

        return new ProviderResponse(
            content: $generation->content,
            tokenUsage: $generation->tokenUsage->add($formulated['usage']),
            model: $generation->model,
            annotations: $results->annotations(),
            webSearchRequests: $requests,
            raw: $generation->raw,
            generationId: $generation->generationId,
            cost: $generation->cost,
            costCurrency: $generation->costCurrency,
            costDetails: array_merge($generation->costDetails, ['web_search' => $details]),
            outputMedia: $generation->outputMedia,
            jsonModeApplied: $generation->jsonModeApplied,
            finishReason: $generation->finishReason,
        );
    }

    












    private function formulateSearchQuery(array $messages, ChatOptions $options, DeepseekWebSearchConfig $config): array
    {
        $limit = $config->queryBudget();
        $task = LangMsg::get('DEEPSEEK_PROVIDER_QUERY_TASK', ['#TASK#' => PreSearchDialog::taskText($messages)]);
        $images = PreSearchDialog::taskImages($messages);
        $instruction = ChatMessage::system(LangMsg::get('DEEPSEEK_PROVIDER_QUERY_INSTRUCTION', ['#LIMIT#' => $limit]));
        $textDialog = [$instruction, ChatMessage::user($task)];
        $dialog = $images === []
            ? $textDialog
            : [
                $instruction,
                ChatMessage::userParts([
                    MessagePart::text($task),
                    MessagePart::text("\n\n" . LangMsg::get('DEEPSEEK_PROVIDER_QUERY_TASK_IMAGES')),
                    ...$images,
                ]),
            ];

        $formulated = PreSearchDialog::formulate(
            $dialog,
            $limit,
            self::QUERY_MAX_ATTEMPTS,
            fn(array $dialog): ProviderResponse => $this->requestQueryCompletion($dialog, $options),
            static fn(int $length, int $limit): string => LangMsg::get('DEEPSEEK_PROVIDER_QUERY_SHORTEN', [
                '#LENGTH#' => $length,
                '#LIMIT#' => $limit,
            ]),
            $textDialog,
        );

        $result = [
            'query' => $formulated['query'],
            'attempts' => $formulated['attempts'],
            'usage' => $formulated['usage'],
            'warning' => '',
        ];
        if ($formulated['truncatedFrom'] === '') {
            return $result;
        }

        $this->logWebSearchWarning(LangMsg::get('DEEPSEEK_PROVIDER_LOG_QUERY_TRUNCATED', [
            '#LIMIT#' => $limit,
            '#ATTEMPTS#' => $result['attempts'],
            '#QUERY#' => $result['query'],
            '#ANSWER#' => $formulated['truncatedFrom'],
        ]));
        $result['warning'] = LangMsg::get('DEEPSEEK_PROVIDER_QUERY_TRUNCATED', ['#LIMIT#' => $limit, '#ATTEMPTS#' => $result['attempts']]);

        return $result;
    }

    





    private function requestQueryCompletion(array $dialog, ChatOptions $options): ProviderResponse
    {
        $body = $this->buildChatBody($dialog, new ChatOptions(modelOverride: $options->modelOverride));
        unset($body['reasoning_effort']);
        $body = array_merge($body, (new DeepseekReasoningConfig(thinking: false))->toRequestFields());
        $body['max_tokens'] = self::QUERY_MAX_TOKENS;
        $body['temperature'] = self::QUERY_TEMPERATURE;

        return $this->parseChatResponse($this->httpPost($this->getChatEndpoint(), $body, $this->buildChatHeaders($options)));
    }

    






    private function runSearch(string $query, DeepseekWebSearchConfig $config): array
    {
        try {
            $response = $this->httpPost(self::SEARCH_ENDPOINT, $config->toSearchBody($query), $this->getAuthHeaders());
        } catch (ProviderException $e) {
            $scope = self::classifySearchError($e->httpStatus);
            if ($scope === null) {
                return [DeepseekSearchResults::empty(), $e->getMessage()];
            }

            throw new ProviderException(
                $e->httpStatus,
                LangMsg::get('DEEPSEEK_PROVIDER_SEARCH_FAILED', ['#MESSAGE#' => $e->providerMessage]),
                $scope,
                $e,
            );
        }

        return [DeepseekSearchResults::fromResponse($response, $config), ''];
    }

    


    protected function logWebSearchWarning(string $message): void
    {
        try {
            $logger = new Loger();
            $logger->addWarningMessage($message);
            $logger->exportLog(LangMsg::get('DEEPSEEK_PROVIDER_LOG_HEAD'));
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    



    protected function applyRequestBodyExtensions(array $body): array
    {
        $body = parent::applyRequestBodyExtensions($body);

        if ($this->isReasoningEnabled() && $this->reasoningConfig instanceof DeepseekReasoningConfig) {
            
            
            $body = array_merge($body, $this->reasoningConfig->toRequestFields());
        }

        return $body;
    }
}
