<?php


namespace Despi\Aiconnector\Main\Provider\Yandex\WebSearch;

use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\TokenUsage;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\WebSearch\PreSearchDialog;
use Despi\Aiconnector\Main\Provider\Yandex\Reasoning\YandexReasoningConfig;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class YandexPreSearch
{
    
    public const SEARCH_ENDPOINT = 'https://searchapi.api.cloud.yandex.net/v2/web/search';

    
    public const QUERY_MAX_ATTEMPTS = 3;

    
    public const QUERY_MAX_TOKENS = 100;

    



    public const QUERY_MAX_TOKENS_REASONING = 1000;

    
    public const QUERY_TEMPERATURE = 0.2;

    



    public const SEARCH_COST_DAY = '0.488';
    public const SEARCH_COST_NIGHT = '0.366';
    public const SEARCH_COST_CURRENCY = 'RUB';

    
    private const SEARCH_DAY_FROM_HOUR = 8;

    
    private const SEARCH_ACCESS_CODES = [401, 403];

    






    public function __construct(
        private readonly \Closure $complete,
        private readonly \Closure $generate,
        private readonly \Closure $search,
        private readonly \Closure $log,
        private readonly \Closure $cost,
    ) {}

    




    public static function classifySearchError(int $httpStatus): ?ProviderErrorScope
    {
        if (in_array($httpStatus, self::SEARCH_ACCESS_CODES, true)) {
            return ProviderErrorScope::StepFatal;
        }
        if ($httpStatus === 408 || $httpStatus === 429 || $httpStatus >= 500) {
            return ProviderErrorScope::Retryable;
        }

        return null;
    }

    



    public static function searchRequestCost(\DateTimeImmutable $at): string
    {
        $hour = (int)$at->setTimezone(new \DateTimeZone('Europe/Moscow'))->format('G');

        return $hour < self::SEARCH_DAY_FROM_HOUR ? self::SEARCH_COST_NIGHT : self::SEARCH_COST_DAY;
    }

    






    public static function queryFields(bool $reasoningModel): array
    {
        if (!$reasoningModel) {
            return ['max_tokens' => self::QUERY_MAX_TOKENS, 'temperature' => self::QUERY_TEMPERATURE];
        }

        return [
            'max_tokens' => self::QUERY_MAX_TOKENS_REASONING,
            'temperature' => self::QUERY_TEMPERATURE,
            'reasoning_effort' => YandexReasoningConfig::EFFORT_LOW,
        ];
    }

    



    public static function buildSourcesBlock(string $query, YandexSearchResults $results): string
    {
        $parts = [LangMsg::get('YANDEX_PRE_SEARCH_SOURCES_HEADER', ['#QUERY#' => $query])];
        foreach ($results->items as $index => $item) {
            $parts[] = LangMsg::get('YANDEX_PRE_SEARCH_SOURCE_ITEM', [
                '#NUMBER#' => $index + 1,
                '#TITLE#' => $item['title'],
                '#URL#' => $item['url'],
                '#TEXT#' => $item['text'],
            ]);
        }

        return implode("\n\n", $parts);
    }

    


    public function run(array $messages, YandexWebSearchConfig $config, string $folderId): ProviderResponse
    {
        $warnings = [];
        if ($config->droppedDomains !== []) {
            $warnings[] = LangMsg::get('YANDEX_PRE_SEARCH_DOMAINS_DROPPED', [
                '#DOMAINS#' => implode(', ', $config->droppedDomains),
            ]);
        }

        $formulated = $this->formulate($messages, $config);
        if ($formulated['warning'] !== '') {
            $warnings[] = $formulated['warning'];
        }

        $query = $formulated['query'] !== '' ? $config->buildQuery($formulated['query']) : '';
        [$results, $requests] = $query !== ''
            ? $this->runSearch($config->toSearchBody($formulated['query'], $folderId), $config->maxResults)
            : [YandexSearchResults::empty(), 0];

        $generation = ($this->generate)(
            $results->items !== [] ? PreSearchDialog::withSources($messages, self::buildSourcesBlock($query, $results)) : $messages,
        );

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
            costDetails: array_merge($generation->costDetails, [
                'web_search' => $this->details($query, $formulated, $requests, $results, $config, $warnings),
            ]),
            outputMedia: $generation->outputMedia,
            jsonModeApplied: $generation->jsonModeApplied,
            finishReason: $generation->finishReason,
        );
    }

    






    private function details(string $query, array $formulated, int $requests, YandexSearchResults $results, YandexWebSearchConfig $config, array $warnings): array
    {
        $details = [
            'query' => $query,
            'query_attempts' => $formulated['attempts'],
            'query_tokens' => [
                'input' => $formulated['usage']->promptTokens,
                'output' => $formulated['usage']->completionTokens,
            ],
            'search_requests' => $requests,
            'search_cost' => $requests > 0 ? ($this->cost)() : '0',
            'search_cost_currency' => self::SEARCH_COST_CURRENCY,
            'results_used' => count($results->items),
        ];
        $optional = [
            'region' => $config->region,
            'warning' => implode('; ', $warnings),
            'error' => $results->error,
        ];

        return array_merge($details, array_filter($optional, static fn(string $value): bool => $value !== ''));
    }

    







    private function formulate(array $messages, YandexWebSearchConfig $config): array
    {
        $limit = $config->queryBudget();
        $formulated = PreSearchDialog::formulate(
            [
                ChatMessage::system(LangMsg::get('YANDEX_PRE_SEARCH_QUERY_INSTRUCTION', ['#LIMIT#' => $limit])),
                ChatMessage::user(LangMsg::get('YANDEX_PRE_SEARCH_QUERY_TASK', ['#TASK#' => PreSearchDialog::taskText($messages)])),
            ],
            $limit,
            self::QUERY_MAX_ATTEMPTS,
            $this->complete,
            static fn(int $length, int $limit): string => LangMsg::get('YANDEX_PRE_SEARCH_QUERY_SHORTEN', [
                '#LENGTH#' => $length,
                '#LIMIT#' => $limit,
            ]),
        );

        $result = [
            'query' => $formulated['query'],
            'attempts' => $formulated['attempts'],
            'usage' => $formulated['usage'],
            'warning' => '',
        ];
        if ($formulated['query'] === '') {
            
            $result['warning'] = LangMsg::get('YANDEX_PRE_SEARCH_QUERY_EMPTY', ['#ATTEMPTS#' => $result['attempts']]);
            ($this->log)($result['warning']);

            return $result;
        }
        if ($formulated['truncatedFrom'] === '') {
            return $result;
        }

        ($this->log)(LangMsg::get('YANDEX_PRE_SEARCH_LOG_QUERY_TRUNCATED', [
            '#LIMIT#' => $limit,
            '#ATTEMPTS#' => $result['attempts'],
            '#QUERY#' => $result['query'],
            '#ANSWER#' => $formulated['truncatedFrom'],
        ]));
        $result['warning'] = LangMsg::get('YANDEX_PRE_SEARCH_QUERY_TRUNCATED', ['#LIMIT#' => $limit, '#ATTEMPTS#' => $result['attempts']]);

        return $result;
    }

    







    private function runSearch(array $body, int $limit): array
    {
        try {
            $response = ($this->search)($body);
        } catch (ProviderException $e) {
            $scope = self::classifySearchError($e->httpStatus);
            if ($scope === null) {
                return [YandexSearchResults::empty($e->getMessage()), 0];
            }

            throw self::searchError($e, $scope);
        }

        return [YandexSearchResults::fromResponse($response, $limit), 1];
    }

    



    private static function searchError(ProviderException $e, ProviderErrorScope $scope): ProviderException
    {
        $message = rtrim(trim($e->providerMessage), '. ');
        if ($scope !== ProviderErrorScope::StepFatal) {
            return new ProviderException($e->httpStatus, LangMsg::get('YANDEX_PRE_SEARCH_FAILED', ['#MESSAGE#' => $message]), $scope, $e);
        }

        $hint = LangMsg::get('YANDEX_PRE_SEARCH_ACCESS_HINT', ['#MESSAGE#' => $message]);
        
        return new ProviderException($e->httpStatus, $message === '' ? ltrim($hint, '. ') : $hint, $scope, $e);
    }
}
