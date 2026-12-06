<?php


namespace Despi\Aiconnector\Main\Pipeline;

final class ItemImagePreflightResult
{
    


    public function __construct(
        public readonly ?string $itemSkipReason = null,
        public readonly array $skippedSteps = [],
        public readonly int $itemSkipStep = 0,
    ) {
    }

    
    public static function clean(): self
    {
        return new self();
    }

    
    public static function itemSkip(int $order, string $reason): self
    {
        return new self($reason, [], $order);
    }

    public function isClean(): bool
    {
        return $this->itemSkipReason === null && $this->skippedSteps === [];
    }
}
