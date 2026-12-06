<?php


namespace Despi\Aiconnector\Main\Pipeline;

use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\RetryStrategy;

class RetryManager
{
    public function __construct(
        private readonly int $maxAttemptsTotal = 10,
        private readonly RetryStrategy $strategy = RetryStrategy::Exponential,
        private readonly int $baseDelaySeconds = 5,
    ) {}

    


    public static function fromArray(array $config): self
    {
        return new self(
            maxAttemptsTotal: $config['max_attempts_total'] ?? 10,
            strategy: isset($config['strategy']) ? RetryStrategy::from($config['strategy']) : RetryStrategy::Exponential,
            baseDelaySeconds: $config['base_delay_seconds'] ?? 5,
        );
    }

    






    public function canRetry(int $stepAttempts, int $totalAttempts, ?int $stepMaxAttempts = null): bool
    {
        $perStepLimit = $stepMaxAttempts !== null && $stepMaxAttempts > 0
            ? $stepMaxAttempts
            : StepConfig::RETRY_COUNT_DEFAULT;

        return $stepAttempts < $perStepLimit
            && $totalAttempts < $this->maxAttemptsTotal;
    }

    


    public function getDelay(int $attempt): int
    {
        return match ($this->strategy) {
            RetryStrategy::Fixed => $this->baseDelaySeconds,
            RetryStrategy::Exponential => $this->baseDelaySeconds * (2 ** ($attempt - 1)),
        };
    }

    public function getMaxAttemptsTotal(): int
    {
        return $this->maxAttemptsTotal;
    }

    public function getStrategy(): RetryStrategy
    {
        return $this->strategy;
    }

    public function getBaseDelaySeconds(): int
    {
        return $this->baseDelaySeconds;
    }
}
