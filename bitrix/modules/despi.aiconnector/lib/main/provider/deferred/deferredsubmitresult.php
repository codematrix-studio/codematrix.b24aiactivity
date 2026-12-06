<?php


namespace Despi\Aiconnector\Main\Provider\Deferred;

use Despi\Aiconnector\Main\Dto\ProviderResponse;

final class DeferredSubmitResult
{
    private function __construct(
        public readonly ?ProviderResponse $response,
        public readonly ?DeferredOperation $operation,
    ) {}

    


    public static function ready(ProviderResponse $response): self
    {
        return new self($response, null);
    }

    


    public static function pending(DeferredOperation $operation): self
    {
        return new self(null, $operation);
    }

    


    public function isReady(): bool
    {
        return $this->response !== null;
    }

    


    public function isPending(): bool
    {
        return $this->operation !== null;
    }
}
