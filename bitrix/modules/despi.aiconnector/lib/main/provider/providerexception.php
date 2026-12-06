<?php


namespace Despi\Aiconnector\Main\Provider;

use Despi\Aiconnector\Main\Enum\ProviderErrorScope;

class ProviderException extends \RuntimeException
{
    use PaidResponseTrait;

    public function __construct(
        public readonly int $httpStatus,
        public readonly string $providerMessage,
        public readonly ProviderErrorScope $scope = ProviderErrorScope::StepFatal,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            $httpStatus === 0
                ? sprintf('API error: %s', $providerMessage)
                : sprintf('API error (HTTP %d): %s', $httpStatus, $providerMessage),
            $httpStatus,
            $previous,
        );
    }
}
