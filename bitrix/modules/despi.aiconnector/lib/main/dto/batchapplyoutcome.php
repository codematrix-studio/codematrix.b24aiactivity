<?php


namespace Despi\Aiconnector\Main\Dto;

class BatchApplyOutcome
{
    



    public function __construct(
        public readonly array $successes,
        public readonly array $failures,
    ) {
    }

    public function totalRequested(): int
    {
        return count($this->successes) + count($this->failures);
    }

    public function successCount(): int
    {
        return count($this->successes);
    }

    public function failureCount(): int
    {
        return count($this->failures);
    }
}
