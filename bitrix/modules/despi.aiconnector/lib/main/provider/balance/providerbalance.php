<?php


namespace Despi\Aiconnector\Main\Provider\Balance;

class ProviderBalance
{
    





    public function __construct(
        public readonly float $available,
        public readonly string $currency,
        public readonly array $raw = [],
        public readonly ?float $total = null,
        public readonly ?float $reserved = null,
    ) {}

    


    public function isExhausted(): bool
    {
        return $this->available <= 0.0;
    }
}
