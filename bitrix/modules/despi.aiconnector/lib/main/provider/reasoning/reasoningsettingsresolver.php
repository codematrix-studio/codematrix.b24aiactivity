<?php


namespace Despi\Aiconnector\Main\Provider\Reasoning;

use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\ReasoningEffort;
use Despi\Aiconnector\Main\Enum\ReasoningMode;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;

class ReasoningSettingsResolver
{
    
    public const ALLOWED_SUMMARY = ['auto', 'concise', 'detailed'];

    
    public const ALLOWED_TYPE = ['adaptive', 'disabled'];

    
    public const ALLOWED_EFFORT_LEVEL = ['low', 'medium', 'high', 'max'];

    









    public static function resolveForStep(StepConfig $config): ?array
    {
        return match ($config->reasoningMode) {
            ReasoningMode::Off => ['enabled' => false],
            ReasoningMode::Custom => self::nullIfEmpty(self::normalize($config->reasoningConfig)),
            ReasoningMode::Inherit => self::resolveFromGlobalSettings(),
        };
    }

    








    private static function resolveFromGlobalSettings(): ?array
    {
        if (!GeneralSettings::isReasoningEnabled()) {
            return null;
        }

        $raw = ['enabled' => true];

        $effort = GeneralSettings::getReasoningEffort();
        if ($effort !== '') {
            $raw['effort'] = $effort;
        }

        $maxTokens = GeneralSettings::getReasoningMaxTokens();
        if ($maxTokens > 0) {
            $raw['maxTokens'] = $maxTokens;
        }

        if (GeneralSettings::isReasoningExclude()) {
            $raw['exclude'] = true;
        }

        return self::nullIfEmpty(self::normalize($raw));
    }

    







    public static function normalize(array $raw): array
    {
        $result = [];

        $effortRaw = $raw['effort'] ?? null;
        if (is_string($effortRaw)) {
            $effort = ReasoningEffort::tryFrom($effortRaw);
            if ($effort !== null) {
                $result['effort'] = $effort->value;
            }
        }

        $maxTokens = self::toPositiveInt($raw['maxTokens'] ?? null);
        if ($maxTokens !== null) {
            $result['maxTokens'] = $maxTokens;
        }

        if (array_key_exists('exclude', $raw)) {
            $exclude = self::toBool($raw['exclude']);
            if ($exclude !== null) {
                $result['exclude'] = $exclude;
            }
        }

        $summary = self::pickAllowed($raw['summary'] ?? null, self::ALLOWED_SUMMARY);
        if ($summary !== null) {
            $result['summary'] = $summary;
        }

        $type = self::pickAllowed($raw['type'] ?? null, self::ALLOWED_TYPE);
        if ($type !== null) {
            $result['type'] = $type;
        }

        $effortLevel = self::pickAllowed($raw['effortLevel'] ?? null, self::ALLOWED_EFFORT_LEVEL);
        if ($effortLevel !== null) {
            $result['effortLevel'] = $effortLevel;
        }

        if (array_key_exists('enabled', $raw)) {
            $enabled = self::toBool($raw['enabled']);
            if ($enabled !== null) {
                $result['enabled'] = $enabled;
            }
        }

        return $result;
    }

    



    private static function nullIfEmpty(array $value): ?array
    {
        return $value === [] ? null : $value;
    }

    


    private static function pickAllowed(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    private static function toPositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && $value !== '' && ctype_digit($value)) {
            $int = (int)$value;
            return $int > 0 ? $int : null;
        }
        return null;
    }

    private static function toBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['true', '1', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($normalized, ['false', '0', 'no', 'off', ''], true)) {
                return false;
            }
        }
        return null;
    }
}
