<?php


namespace Despi\Aiconnector\Main\Dto;

class TokenUsage
{
    public readonly int $total;

    public function __construct(
        public readonly int $promptTokens,
        public readonly int $completionTokens,
        public readonly int $cachedTokens = 0,
        public readonly int $reasoningTokens = 0,
    ) {
        $this->total = $this->promptTokens + $this->completionTokens;
    }

    public function add(self $other): self
    {
        return new self(
            $this->promptTokens + $other->promptTokens,
            $this->completionTokens + $other->completionTokens,
            $this->cachedTokens + $other->cachedTokens,
            $this->reasoningTokens + $other->reasoningTokens,
        );
    }

    
    public function toArray(): array
    {
        return [
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'total' => $this->total,
            'cached_tokens' => $this->cachedTokens,
            'reasoning_tokens' => $this->reasoningTokens,
        ];
    }
}
