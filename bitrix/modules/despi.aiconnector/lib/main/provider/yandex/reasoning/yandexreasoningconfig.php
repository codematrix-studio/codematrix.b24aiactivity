<?php


namespace Despi\Aiconnector\Main\Provider\Yandex\Reasoning;

use Despi\Aiconnector\Main\Enum\ReasoningEffort;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningConfigInterface;

class YandexReasoningConfig implements ReasoningConfigInterface
{
    public const EFFORT_LOW = 'low';
    public const EFFORT_MEDIUM = 'medium';
    public const EFFORT_HIGH = 'high';

    


    public function __construct(
        public readonly ?string $effort = null,
    ) {}

    






    public static function fromNormalized(array $normalized): ?self
    {
        if ($normalized === []) {
            return null;
        }

        $effortRaw = $normalized['effort'] ?? null;
        $effort = is_string($effortRaw) ? ReasoningEffort::tryFrom($effortRaw) : null;

        
        if (($normalized['enabled'] ?? null) === false || $effort === null) {
            return new self();
        }

        return new self(self::mapEffort($effort));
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

    




    public function toRequestFields(): array
    {
        return $this->effort !== null ? ['reasoning_effort' => $this->effort] : [];
    }
}
