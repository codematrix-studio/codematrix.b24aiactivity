<?php


namespace Despi\Aiconnector\Main\Provider\Polza\Reasoning;

use Despi\Aiconnector\Main\Enum\ReasoningEffort;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningConfigInterface;

class PolzaReasoningConfig implements ReasoningConfigInterface
{
    
    public const TYPE_ADAPTIVE = 'adaptive';

    public function __construct(
        public readonly ?bool $enabled = null,
        public readonly ?ReasoningEffort $effort = null,
        public readonly ?string $effortLevel = null,
        public readonly ?int $maxTokens = null,
        public readonly ?bool $exclude = null,
        public readonly ?string $summary = null,
        public readonly ?string $type = null,
    ) {}

    















    public function toRequestValue(bool $effortSupported = false): array
    {
        $isAdaptive = $this->type === self::TYPE_ADAPTIVE;

        $value = [];

        $effort = $isAdaptive ? null : $this->effort;
        $maxTokens = $isAdaptive ? null : $this->maxTokens;
        if ($effort !== null && $maxTokens !== null) {
            if ($effortSupported) {
                $maxTokens = null;
            } else {
                $effort = null;
            }
        }

        if ($effort !== null) {
            $value['effort'] = $effort->value;
        }
        if ($maxTokens !== null) {
            $value['max_tokens'] = $maxTokens;
        }
        if ($this->effortLevel !== null) {
            $value['effort_level'] = $this->effortLevel;
        }
        if ($this->exclude !== null) {
            $value['exclude'] = $this->exclude;
        }
        if ($this->summary !== null) {
            $value['summary'] = $this->summary;
        }
        if ($this->type !== null) {
            $value['type'] = $this->type;
        }
        if ($this->enabled !== null) {
            $value['enabled'] = $this->enabled;
        }

        return $value;
    }

    



    public function needsEffortChoice(): bool
    {
        return $this->type !== self::TYPE_ADAPTIVE && $this->effort !== null && $this->maxTokens !== null;
    }

    


    public function isEmpty(): bool
    {
        return $this->toRequestValue() === [];
    }
}
