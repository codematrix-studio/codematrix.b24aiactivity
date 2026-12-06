<?php


namespace Despi\Aiconnector\Main\Provider\Deferred;

use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;

final class DeferredPollResult
{
    





    private function __construct(
        public readonly DeferredPollStatus $status,
        public readonly ?int $retryAfterSeconds = null,
        public readonly ?ProviderResponse $response = null,
        public readonly string $error = '',
        public readonly ?ProviderErrorScope $scope = null,
    ) {}

    


    public static function pending(?int $retryAfterSeconds = null): self
    {
        if ($retryAfterSeconds !== null && $retryAfterSeconds < 0) {
            $retryAfterSeconds = null;
        }

        return new self(DeferredPollStatus::Pending, retryAfterSeconds: $retryAfterSeconds);
    }

    public static function ready(ProviderResponse $response): self
    {
        return new self(DeferredPollStatus::Ready, response: $response);
    }

    


    public static function transientError(string $error): self
    {
        return new self(DeferredPollStatus::TransientError, error: $error);
    }

    


    public static function failed(string $error, ProviderErrorScope $scope = ProviderErrorScope::StepFatal): self
    {
        return new self(DeferredPollStatus::Failed, error: $error, scope: $scope);
    }

    public function isPending(): bool
    {
        return $this->status === DeferredPollStatus::Pending;
    }

    


    public function isReady(): bool
    {
        return $this->status === DeferredPollStatus::Ready;
    }

    public function isTransientError(): bool
    {
        return $this->status === DeferredPollStatus::TransientError;
    }

    


    public function isFailed(): bool
    {
        return $this->status === DeferredPollStatus::Failed;
    }
}
