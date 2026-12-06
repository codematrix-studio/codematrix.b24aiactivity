<?php


namespace Despi\Aiconnector\Main\Dto;

class ProviderResponse
{
    
    public const FINISH_REASON_LENGTH = 'length';

    
    public readonly array $raw;

    
    public readonly array $annotations;

    
    public readonly array $costDetails;

    
    public readonly array $outputMedia;

    







    public function __construct(
        public readonly string $content,
        public readonly TokenUsage $tokenUsage,
        public readonly string $model,
        array $annotations = [],
        public readonly int $webSearchRequests = 0,
        array $raw = [],
        public readonly string $generationId = '',
        public readonly string $cost = '',
        public readonly string $costCurrency = '',
        array $costDetails = [],
        array $outputMedia = [],
        public readonly bool $jsonModeApplied = false,
        public readonly string $finishReason = '',
    ) {
        $this->raw = $raw;
        $this->annotations = $annotations;
        $this->costDetails = $costDetails;
        $this->outputMedia = $outputMedia;
    }

    


    public function withContent(string $content): self
    {
        return new self(
            content: $content,
            tokenUsage: $this->tokenUsage,
            model: $this->model,
            annotations: $this->annotations,
            webSearchRequests: $this->webSearchRequests,
            raw: $this->raw,
            generationId: $this->generationId,
            cost: $this->cost,
            costCurrency: $this->costCurrency,
            costDetails: $this->costDetails,
            outputMedia: $this->outputMedia,
            jsonModeApplied: $this->jsonModeApplied,
            finishReason: $this->finishReason,
        );
    }

    


    public function withModel(string $model): self
    {
        return new self(
            content: $this->content,
            tokenUsage: $this->tokenUsage,
            model: $model,
            annotations: $this->annotations,
            webSearchRequests: $this->webSearchRequests,
            raw: $this->raw,
            generationId: $this->generationId,
            cost: $this->cost,
            costCurrency: $this->costCurrency,
            costDetails: $this->costDetails,
            outputMedia: $this->outputMedia,
            jsonModeApplied: $this->jsonModeApplied,
            finishReason: $this->finishReason,
        );
    }

    


    public function withJsonModeApplied(bool $applied): self
    {
        return new self(
            content: $this->content,
            tokenUsage: $this->tokenUsage,
            model: $this->model,
            annotations: $this->annotations,
            webSearchRequests: $this->webSearchRequests,
            raw: $this->raw,
            generationId: $this->generationId,
            cost: $this->cost,
            costCurrency: $this->costCurrency,
            costDetails: $this->costDetails,
            outputMedia: $this->outputMedia,
            jsonModeApplied: $applied,
            finishReason: $this->finishReason,
        );
    }

    




    public function withOutputMedia(array $outputMedia): self
    {
        return new self(
            content: $this->content,
            tokenUsage: $this->tokenUsage,
            model: $this->model,
            annotations: $this->annotations,
            webSearchRequests: $this->webSearchRequests,
            raw: $this->raw,
            generationId: $this->generationId,
            cost: $this->cost,
            costCurrency: $this->costCurrency,
            costDetails: $this->costDetails,
            outputMedia: $outputMedia,
            jsonModeApplied: $this->jsonModeApplied,
            finishReason: $this->finishReason,
        );
    }

    




    public function toArray(): array
    {
        return [
            'content' => $this->content,
            'token_usage' => $this->tokenUsage->toArray(),
            'model' => $this->model,
            'annotations' => $this->annotations,
            'web_search_requests' => $this->webSearchRequests,
            'raw' => $this->raw,
            'generation_id' => $this->generationId,
            'cost' => $this->cost,
            'cost_currency' => $this->costCurrency,
            'cost_details' => $this->costDetails,
            'output_media' => $this->outputMedia,
            'json_mode_applied' => $this->jsonModeApplied,
            'finish_reason' => $this->finishReason,
        ];
    }

    







    public static function fromArray(array $data): ?self
    {
        $content = $data['content'] ?? null;
        $model = $data['model'] ?? null;
        if (!is_string($content) || !is_string($model)) {
            return null;
        }

        $tokenUsage = self::tokenUsageFromArray($data['token_usage'] ?? null);
        if ($tokenUsage === null) {
            return null;
        }

        $annotations = self::readList($data, 'annotations');
        $outputMedia = self::readList($data, 'output_media');
        $raw = self::readMap($data, 'raw');
        $costDetails = self::readMap($data, 'cost_details');
        if ($annotations === null || $outputMedia === null || $raw === null || $costDetails === null) {
            return null;
        }

        $webSearchRequests = self::field($data, 'web_search_requests', 0);
        $jsonModeApplied = self::field($data, 'json_mode_applied', false);
        if (!is_int($webSearchRequests) || !is_bool($jsonModeApplied)) {
            return null;
        }

        $generationId = self::field($data, 'generation_id', '');
        $cost = self::field($data, 'cost', '');
        $costCurrency = self::field($data, 'cost_currency', '');
        $finishReason = self::field($data, 'finish_reason', '');
        if (!is_string($generationId) || !is_string($cost) || !is_string($costCurrency) || !is_string($finishReason)) {
            return null;
        }

        return new self(
            content: $content,
            tokenUsage: $tokenUsage,
            model: $model,
            annotations: $annotations,
            webSearchRequests: $webSearchRequests,
            raw: $raw,
            generationId: $generationId,
            cost: $cost,
            costCurrency: $costCurrency,
            costDetails: $costDetails,
            outputMedia: $outputMedia,
            jsonModeApplied: $jsonModeApplied,
            finishReason: $finishReason,
        );
    }

    





    private static function field(array $data, string $key, mixed $default): mixed
    {
        return array_key_exists($key, $data) ? $data[$key] : $default;
    }

    


    private static function tokenUsageFromArray(mixed $value): ?TokenUsage
    {
        if (!is_array($value)) {
            return null;
        }

        $promptTokens = $value['prompt_tokens'] ?? null;
        $completionTokens = $value['completion_tokens'] ?? null;
        $cachedTokens = self::field($value, 'cached_tokens', 0);
        $reasoningTokens = self::field($value, 'reasoning_tokens', 0);
        if (!is_int($promptTokens) || !is_int($completionTokens) || !is_int($cachedTokens) || !is_int($reasoningTokens)) {
            return null;
        }

        return new TokenUsage($promptTokens, $completionTokens, $cachedTokens, $reasoningTokens);
    }

    





    private static function readList(array $data, string $key): ?array
    {
        if (!array_key_exists($key, $data)) {
            return [];
        }
        $value = $data[$key];
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }
        foreach ($value as $item) {
            if (!is_array($item)) {
                return null;
            }
        }

        
        return $value;
    }

    





    private static function readMap(array $data, string $key): ?array
    {
        if (!array_key_exists($key, $data)) {
            return [];
        }
        $value = $data[$key];
        if (!is_array($value)) {
            return null;
        }

        
        return $value;
    }
}
