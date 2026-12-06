<?php


namespace Despi\Aiconnector\Main\Provider\Reasoning;

interface ReasoningAwareInterface
{
    




    public function enableReasoning(?ReasoningConfigInterface $config = null): void;

    public function disableReasoning(): void;

    public function isReasoningEnabled(): bool;

    







    public function buildReasoningConfig(array $raw): ?ReasoningConfigInterface;
}
