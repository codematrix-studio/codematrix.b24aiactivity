<?php


namespace Despi\Aiconnector\Main\Provider\Openrouter\Reasoning;

use Despi\Aiconnector\Main\Enum\ReasoningEffort;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningConfigInterface;















class OpenrouterReasoningConfig implements ReasoningConfigInterface
{
    public function __construct(
        public readonly ?bool $enabled = null,
        public readonly ?ReasoningEffort $effort = null,
        public readonly ?int $maxTokens = null,
        public readonly ?bool $exclude = null,
    ) {}

    






    public function toRequestValue(): array
    {
        $value = [];

        if ($this->effort !== null) {
            $value['effort'] = $this->effort->value;
        } elseif ($this->maxTokens !== null) {
            $value['max_tokens'] = $this->maxTokens;
        }
        if ($this->exclude !== null) {
            $value['exclude'] = $this->exclude;
        }
        if ($this->enabled !== null) {
            $value['enabled'] = $this->enabled;
        }

        return $value;
    }

    


    public function isEmpty(): bool
    {
        return $this->toRequestValue() === [];
    }
}
