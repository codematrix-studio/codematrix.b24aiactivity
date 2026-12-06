<?php


namespace Despi\Aiconnector\Main\Provider\Deepseek\Reasoning;

use Despi\Aiconnector\Main\Enum\ReasoningEffort;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningConfigInterface;

class DeepseekReasoningConfig implements ReasoningConfigInterface
{
    public const THINKING_ENABLED = 'enabled';
    public const THINKING_DISABLED = 'disabled';

    public const EFFORT_LOW = 'low';
    public const EFFORT_HIGH = 'high';
    public const EFFORT_MAX = 'max';

    



    public function __construct(
        public readonly bool $thinking,
        public readonly ?string $effort = null,
    ) {}

    






    public static function fromNormalized(array $normalized): ?self
    {
        if ($normalized === []) {
            return null;
        }

        $effortRaw = $normalized['effort'] ?? null;
        $effort = is_string($effortRaw) ? ReasoningEffort::tryFrom($effortRaw) : null;

        if (($normalized['enabled'] ?? null) === false || $effort === ReasoningEffort::None) {
            return new self(thinking: false);
        }

        return new self(
            thinking: true,
            effort: $effort !== null ? self::mapEffort($effort) : null,
        );
    }

    




    public static function mapEffort(ReasoningEffort $effort): ?string
    {
        return match ($effort) {
            ReasoningEffort::Minimal, ReasoningEffort::Low => self::EFFORT_LOW,
            ReasoningEffort::Medium, ReasoningEffort::High, ReasoningEffort::Xhigh => self::EFFORT_HIGH,
            ReasoningEffort::Max => self::EFFORT_MAX,
            ReasoningEffort::None => null,
        };
    }

    





    public function toRequestFields(): array
    {
        $fields = [
            'thinking' => ['type' => $this->thinking ? self::THINKING_ENABLED : self::THINKING_DISABLED],
        ];

        if ($this->thinking && $this->effort !== null) {
            $fields['reasoning_effort'] = $this->effort;
        }

        return $fields;
    }
}
