<?php



namespace Despi\Aiconnector\Main\StepPreset;

use Despi\Aiconnector\Main\Enum\ReasoningMode;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\ValidationFailAction;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Provider\Reasoning\StepResponseLimit;
use Despi\Aiconnector\Main\Services\Module\LangMsg;






final class StepPresetCustom
{
    public const NAME_MAX = 255;
    public const DESCRIPTION_MAX = 1000;
    public const TARGET_FIELD_MAX = 255;
    public const LIMIT = 100;

    
    private const FALSE_STRINGS = ['', '0', 'false', 'no', 'off', 'n'];

    






    public static function normalizeTemplate(array $step): array
    {
        $template = StepPresetRegistry::defaultTemplate();

        
        $stepType = is_string($step['step_type'] ?? null) ? trim($step['step_type']) : '';
        if ($stepType !== StepType::Text->value) {
            throw new StepPresetException(StepPresetException::TYPE_UNSUPPORTED);
        }

        $template['user_prompt'] = self::rawString($step['user_prompt'] ?? null);
        $template['system_prompt'] = self::rawString($step['system_prompt'] ?? null);
        $template['web_search'] = self::bool($step['web_search'] ?? false);
        $template['web_search_config'] = self::jsonObject($step['web_search_config'] ?? null);
        $template['postprocessors_json'] = self::jsonList($step['postprocessors_json'] ?? null);
        $template['validators_json'] = self::jsonList($step['validators_json'] ?? null);
        $template['validation_action'] = (ValidationFailAction::tryFrom(self::string($step['validation_action'] ?? null))
            ?? ValidationFailAction::Error)->value;

        $writeModeRaw = self::string($step['write_mode'] ?? null);
        $template['write_mode'] = (WriteMode::tryFrom($writeModeRaw) ?? WriteMode::Overwrite)->value;
        $template['target_text_type'] = (TargetTextType::tryFrom(self::string($step['target_text_type'] ?? null))
            ?? TargetTextType::Auto)->value;

        $template['model_override'] = self::string($step['model_override'] ?? null);
        $template['reasoning_mode'] = (ReasoningMode::tryFrom(self::string($step['reasoning_mode'] ?? null))
            ?? ReasoningMode::Inherit)->value;
        $template['reasoning_config'] = self::jsonObject($step['reasoning_config'] ?? null);
        
        $responseMaxTokens = StepResponseLimit::parseLimit($step[StepResponseLimit::KEY] ?? null);
        if ($responseMaxTokens !== null) {
            $template['response_max_tokens'] = $responseMaxTokens;
        }
        
        $template['requires_moderation'] = $writeModeRaw === 'require_approval'
            || self::bool($step['requires_moderation'] ?? false);
        $template['no_write'] = self::bool($step['no_write'] ?? false);

        return $template;
    }

    




    public static function targetField(array $step): string
    {
        if (self::bool($step['no_write'] ?? false)) {
            return '';
        }
        return mb_substr(self::string($step['target_field'] ?? null), 0, self::TARGET_FIELD_MAX);
    }

    


    public static function normalizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new StepPresetException(StepPresetException::NAME_EMPTY);
        }
        return mb_substr($name, 0, self::NAME_MAX);
    }

    public static function normalizeDescription(string $description): string
    {
        return mb_substr(trim($description), 0, self::DESCRIPTION_MAX);
    }

    




    public static function fromRow(array $row): ?StepPreset
    {
        $recordId = is_numeric($row['ID'] ?? null) ? (int)$row['ID'] : 0;
        $rawTemplate = $row['TEMPLATE'] ?? null;
        if ($recordId <= 0 || !is_string($rawTemplate)) {
            return null;
        }

        try {
            $decoded = json_decode($rawTemplate, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            return null;
        }

        try {
            $template = self::normalizeTemplate($decoded);
        } catch (StepPresetException) {
            return null;
        }

        
        $targetField = !($template['no_write'] ?? false) && is_string($row['TARGET_FIELD'] ?? null)
            ? trim($row['TARGET_FIELD'])
            : '';

        return new StepPreset(
            id: StepPreset::CUSTOM_ID_PREFIX . $recordId,
            name: is_string($row['NAME'] ?? null) ? $row['NAME'] : '',
            description: is_string($row['DESCRIPTION'] ?? null) ? $row['DESCRIPTION'] : '',
            chips: self::chips($template, $targetField),
            isBlank: false,
            sections: StepPresetRegistry::sectionsOf($template),
            template: $template,
            targetHint: self::targetHint($targetField),
            custom: true,
            recordId: $recordId,
        );
    }

    





    public static function chips(array $template, string $targetField): array
    {
        $chips = [];

        $model = $template['model_override'] ?? '';
        if ($model !== '') {
            $chips[] = self::chip('model', $model);
        }
        if ($template['web_search']) {
            $chips[] = self::chip('web_search', LangMsg::get('STEP_PRESET_CUSTOM_CHIP_WEB_SEARCH'), StepPreset::TONE_WARN);
        }
        $cleanup = self::countRules($template['postprocessors_json']);
        if ($cleanup > 0) {
            $chips[] = self::chip('cleanup', LangMsg::get('STEP_PRESET_CUSTOM_CHIP_CLEANUP', ['#COUNT#' => (string)$cleanup]));
        }
        $checks = self::countRules($template['validators_json']);
        if ($checks > 0) {
            $chips[] = self::chip('checks', LangMsg::get('STEP_PRESET_CUSTOM_CHIP_CHECKS', ['#COUNT#' => (string)$checks]));
        }
        if ($template['target_text_type'] === TargetTextType::Html->value) {
            $chips[] = self::chip('html', LangMsg::get('STEP_PRESET_CUSTOM_CHIP_HTML'));
        }
        if ($template['write_mode'] === WriteMode::OnlyIfEmpty->value) {
            $chips[] = self::chip('only_if_empty', LangMsg::get('STEP_PRESET_CUSTOM_CHIP_ONLY_IF_EMPTY'));
        }
        if ($template['requires_moderation'] ?? false) {
            $chips[] = self::chip('moderation', LangMsg::get('STEP_PRESET_CUSTOM_CHIP_MODERATION'));
        }
        if ($template['no_write'] ?? false) {
            $chips[] = self::chip('no_write', LangMsg::get('STEP_PRESET_CUSTOM_CHIP_NO_WRITE'));
        }
        if ($targetField !== '' && !($template['no_write'] ?? false)) {
            $chips[] = self::chip('target', $targetField, StepPreset::TONE_TARGET);
        }

        return $chips;
    }

    


    public static function targetHint(string $targetField): array
    {
        return [
            'ids' => $targetField !== '' ? [$targetField] : [],
            'places' => [],
            'types' => [],
            'html_only' => false,
        ];
    }

    


    private static function chip(string $code, string $label, string $tone = StepPreset::TONE_NEUTRAL): array
    {
        return ['code' => $code, 'label' => $label, 'tone' => $tone];
    }

    private static function countRules(string $json): int
    {
        $decoded = json_decode($json, true);
        return is_array($decoded) ? count($decoded) : 0;
    }

    
    private static function rawString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    
    private static function string(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        return '';
    }

    
    private static function bool(mixed $value): bool
    {
        if (is_string($value)) {
            return !in_array(strtolower(trim($value)), self::FALSE_STRINGS, true);
        }
        return (bool)$value;
    }

    
    private static function jsonList(mixed $value): string
    {
        $decoded = self::decode($value);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            return '[]';
        }
        return self::encode($decoded, '[]');
    }

    
    private static function jsonObject(mixed $value): string
    {
        $decoded = self::decode($value);
        if (!$decoded instanceof \stdClass) {
            return '{}';
        }
        return self::encode($decoded, '{}');
    }

    
    private static function decode(mixed $value): mixed
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return json_decode($value, false, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    private static function encode(mixed $value, string $fallback): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE);
        return is_string($json) ? $json : $fallback;
    }
}
