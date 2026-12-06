<?php


namespace Despi\Aiconnector\Main\Provider\OpenAICompatible\Reasoning;

use Despi\Aiconnector\Main\Enum\OpenaiCompatibleReasoningFormat;
use Despi\Aiconnector\Main\Enum\ReasoningEffort;
use Despi\Aiconnector\Main\Provider\Openrouter\Reasoning\OpenrouterReasoningConfig;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningConfigInterface;

class OpenaiCompatibleReasoningConfig implements ReasoningConfigInterface
{
    public const FIELD_REASONING_EFFORT = 'reasoning_effort';
    public const FIELD_REASONING = 'reasoning';
    public const FIELD_CHAT_TEMPLATE_KWARGS = 'chat_template_kwargs';
    public const KWARG_ENABLE_THINKING = 'enable_thinking';

    public const EFFORT_LOW = 'low';
    public const EFFORT_MEDIUM = 'medium';
    public const EFFORT_HIGH = 'high';

    public function __construct(
        public readonly OpenaiCompatibleReasoningFormat $format,
        public readonly ?bool $enabled = null,
        public readonly ?ReasoningEffort $effort = null,
        public readonly ?int $maxTokens = null,
        public readonly ?bool $exclude = null,
    ) {}

    






    public static function fromNormalized(OpenaiCompatibleReasoningFormat $format, array $normalized): ?self
    {
        if ($format === OpenaiCompatibleReasoningFormat::None || $normalized === []) {
            return null;
        }

        $effortRaw = $normalized['effort'] ?? null;
        $maxTokens = $normalized['maxTokens'] ?? null;
        $exclude = $normalized['exclude'] ?? null;
        $enabled = $normalized['enabled'] ?? null;

        $config = new self(
            format: $format,
            enabled: is_bool($enabled) ? $enabled : null,
            effort: is_string($effortRaw) ? ReasoningEffort::tryFrom($effortRaw) : null,
            maxTokens: is_int($maxTokens) ? $maxTokens : null,
            exclude: is_bool($exclude) ? $exclude : null,
        );

        return $config->toRequestFields() === [] ? null : $config;
    }

    




    public function toRequestFields(): array
    {
        return match ($this->format) {
            OpenaiCompatibleReasoningFormat::None => [],
            OpenaiCompatibleReasoningFormat::ReasoningEffort => $this->reasoningEffortFields(),
            OpenaiCompatibleReasoningFormat::ReasoningObject => $this->reasoningObjectFields(),
            OpenaiCompatibleReasoningFormat::EnableThinking => [
                self::FIELD_CHAT_TEMPLATE_KWARGS => [self::KWARG_ENABLE_THINKING => $this->enabled !== false],
            ],
        };
    }

    




    public static function mapEffort(ReasoningEffort $effort): ?string
    {
        return match ($effort) {
            ReasoningEffort::Minimal, ReasoningEffort::Low => self::EFFORT_LOW,
            ReasoningEffort::Medium => self::EFFORT_MEDIUM,
            ReasoningEffort::High, ReasoningEffort::Xhigh, ReasoningEffort::Max => self::EFFORT_HIGH,
            ReasoningEffort::None => null,
        };
    }

    





    private function reasoningEffortFields(): array
    {
        if ($this->effort === null || $this->enabled === false) {
            return [];
        }

        $effort = self::mapEffort($this->effort);

        return $effort !== null ? [self::FIELD_REASONING_EFFORT => $effort] : [];
    }

    





    private function reasoningObjectFields(): array
    {
        $value = (new OpenrouterReasoningConfig(
            enabled: $this->enabled,
            effort: $this->effort,
            maxTokens: $this->maxTokens,
            exclude: $this->exclude,
        ))->toRequestValue();

        return $value === [] ? [] : [self::FIELD_REASONING => $value];
    }
}
