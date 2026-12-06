<?php


namespace Despi\Aiconnector\Main\Provider;

class ProviderInvalidResponseException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    


    public function isSuccessStatus(): bool
    {
        return $this->httpStatus >= 200 && $this->httpStatus < 300;
    }
}
