<?php


namespace Despi\Aiconnector\Main\Provider;

class ProviderTransportException extends \RuntimeException
{
    use PaidResponseTrait;

    




    public function __construct(
        string $message,
        public readonly bool $timeout = false,
        ?\Throwable $previous = null,
        public readonly bool $requestSent = false,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function isTimeout(): bool
    {
        return $this->timeout;
    }

    



    public function withRequestSent(): self
    {
        $copy = new self($this->getMessage(), $this->timeout, $this->getPrevious(), true);
        $copy->paidResponse = $this->paidResponse;

        return $copy;
    }
}
