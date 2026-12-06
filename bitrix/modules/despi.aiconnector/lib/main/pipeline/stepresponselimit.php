<?php



namespace Despi\Aiconnector\Main\Pipeline;

use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\ReasoningMode;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningSettingsResolver;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;

final class StepResponseLimit
{
    
    public const KEY = 'response_max_tokens';

    
    private const TYPES_WITHOUT_BUDGET = ['adaptive', 'disabled'];

    




    public static function parseLimit(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '' || !is_numeric($value)) {
                return null;
            }
            $value = (int) $value;
        }
        if (is_float($value) && is_finite($value)) {
            $value = (int) $value;
        }
        if (!is_int($value) || $value <= 0) {
            return null;
        }

        return max(StepConfig::RESPONSE_MAX_TOKENS_MIN, min(StepConfig::RESPONSE_MAX_TOKENS_MAX, $value));
    }

    



    public static function inheritBudget(): ?int
    {
        if (!GeneralSettings::isReasoningEnabled()) {
            return null;
        }
        $maxTokens = GeneralSettings::getReasoningMaxTokens();

        return $maxTokens > 0 ? $maxTokens : null;
    }

    






    public static function reasoningBudget(mixed $reasoningMode, mixed $reasoningConfig, ?int $inheritBudget): ?int
    {
        $mode = is_string($reasoningMode) ? ReasoningMode::tryFrom(trim($reasoningMode)) : null;

        return match ($mode ?? ReasoningMode::Inherit) {
            ReasoningMode::Off => null,
            ReasoningMode::Custom => self::customBudget($reasoningConfig),
            ReasoningMode::Inherit => $inheritBudget !== null && $inheritBudget > 0 ? $inheritBudget : null,
        };
    }

    


    public static function isConflict(?int $limit, ?int $budget): bool
    {
        return $limit !== null && $budget !== null && $limit <= $budget;
    }

    






    public static function conflictOf(array $step, ?int $inheritBudget): ?array
    {
        $limit = self::parseLimit($step[self::KEY] ?? null);
        if ($limit === null) {
            return null;
        }
        $budget = self::reasoningBudget($step['reasoning_mode'] ?? null, $step['reasoning_config'] ?? null, $inheritBudget);
        if ($budget === null || !self::isConflict($limit, $budget)) {
            return null;
        }

        return ['limit' => $limit, 'budget' => $budget];
    }

    


    private static function customBudget(mixed $reasoningConfig): ?int
    {
        $config = self::decodeObject($reasoningConfig);
        $normalized = ReasoningSettingsResolver::normalize($config);
        $type = $normalized['type'] ?? null;
        if (is_string($type) && in_array($type, self::TYPES_WITHOUT_BUDGET, true)) {
            return null;
        }
        $maxTokens = $normalized['maxTokens'] ?? null;

        return is_int($maxTokens) && $maxTokens > 0 ? $maxTokens : null;
    }

    




    private static function decodeObject(mixed $value): array
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }
            try {
                $value = json_decode($trimmed, true, 16, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return [];
            }
        }
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $key => $item) {
            if (is_string($key)) {
                $result[$key] = $item;
            }
        }

        return $result;
    }
}
