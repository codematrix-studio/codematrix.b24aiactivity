<?php


namespace Despi\Aiconnector\Main\Provider\Reasoning;

trait ReasoningState
{
    protected bool $reasoningEnabled = false;
    protected ?ReasoningConfigInterface $reasoningConfig = null;

    public function enableReasoning(?ReasoningConfigInterface $config = null): void
    {
        $this->reasoningEnabled = true;
        $this->reasoningConfig = $config;
    }

    public function disableReasoning(): void
    {
        $this->reasoningEnabled = false;
        $this->reasoningConfig = null;
    }

    public function isReasoningEnabled(): bool
    {
        return $this->reasoningEnabled;
    }
}
