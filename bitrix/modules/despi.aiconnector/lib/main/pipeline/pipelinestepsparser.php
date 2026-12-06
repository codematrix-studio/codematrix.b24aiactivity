<?php



namespace Despi\Aiconnector\Main\Pipeline;

use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\ImageInputOverflow;
use Despi\Aiconnector\Main\Enum\ReasoningMode;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\ValidationFailAction;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Provider\Reasoning\StepResponseLimit;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\PipelineSettings;
use Despi\Aiconnector\Main\Settings\PipelineStepRows;

class PipelineStepsParser
{
    
    public const STATIC_IMAGES_KEY = PipelineStepRows::STATIC_IMAGES_KEY;

    
    public const CONVERT_IMAGES_KEY = 'convert_images';

    






    public static function parse(): array
    {
        return self::parseRaw(PipelineSettings::getPipelineSteps());
    }

    





    public static function parseWithRaw(): array
    {
        return self::parseRawWithRaw(PipelineSettings::getPipelineSteps());
    }

    









    public static function parseRaw(array $raw): array
    {
        $steps = [];
        foreach (self::parseRawWithRaw($raw) as $entry) {
            $steps[] = $entry['config'];
        }
        return $steps;
    }

    





    public static function parseRawWithRaw(array $raw): array
    {
        $rows = PipelineStepRows::extractRows($raw);

        $entries = [];
        $order = 0;
        foreach ($rows as $row) {
            $order++;

            if (array_key_exists('active', $row) && !PipelineStepRows::isActive($row['active'])) {
                continue;
            }

            $entries[] = [
                'config' => self::rowToStepConfig($row, $order),
                'raw' => $row,
            ];
        }

        return $entries;
    }

    





    public static function describeAllRows(array $raw): array
    {
        return PipelineStepRows::describeAllRows($raw);
    }

    





    public static function findInvalidPattern(array $raw): ?string
    {
        return PipelineStepRows::findInvalidPattern($raw);
    }

    




    private static function rowFlag(array $row, string $key): bool
    {
        return array_key_exists($key, $row) && PipelineStepRows::isActive($row[$key]);
    }

    


    private static function parseImageCount(mixed $raw): int
    {
        if (is_int($raw)) {
            $count = $raw;
        } elseif (is_string($raw) && is_numeric($raw)) {
            $count = (int)$raw;
        } else {
            $count = 1;
        }

        return max(1, $count);
    }

    


    private static function rowToStepConfig(array $row, int $order): StepConfig
    {
        $name = is_string($row['name'] ?? null)
            ? (string)$row['name']
            : LangMsg::get('PIPELINE_STEPS_PARSER_DEFAULT_NAME', ['#ORDER#' => (string)$order]);
        $prompt = is_string($row['user_prompt'] ?? null) ? (string)$row['user_prompt'] : '';
        $systemPrompt = is_string($row['system_prompt'] ?? null) ? (string)$row['system_prompt'] : '';
        $targetField = is_string($row['target_field'] ?? null) ? (string)$row['target_field'] : '';
        
        
        if (self::rowFlag($row, 'no_write')) {
            $targetField = '';
        }
        $model = is_string($row['model_override'] ?? null) ? (string)$row['model_override'] : '';

        $stepTypeRaw = is_string($row['step_type'] ?? null) ? (string)$row['step_type'] : StepType::Text->value;
        $stepType = StepType::tryFrom($stepTypeRaw) ?? StepType::Text;

        
        
        $writeModeRaw = is_string($row['write_mode'] ?? null) ? (string)$row['write_mode'] : WriteMode::Overwrite->value;
        $writeMode = WriteMode::tryFrom($writeModeRaw) ?? WriteMode::Overwrite;

        $isLegacyRequireApproval = $writeModeRaw === 'require_approval';
        $requiresModeration = $isLegacyRequireApproval
            || self::rowFlag($row, 'requires_moderation');

        $validationActionRaw = is_string($row['validation_action'] ?? null)
            ? (string)$row['validation_action']
            : ValidationFailAction::Error->value;
        $validationFailAction = ValidationFailAction::tryFrom($validationActionRaw) ?? ValidationFailAction::Error;

        $validators = PipelineStepRows::parseStepRules($row['validators_json'] ?? null);
        $postprocessors = PipelineStepRows::parseStepRules($row['postprocessors_json'] ?? null);

        $webSearch = self::rowFlag($row, 'web_search');
        $webSearchConfig = self::parseJsonObject($row['web_search_config'] ?? null);

        
        
        $reasoningModeRaw = is_string($row['reasoning_mode'] ?? null)
            ? (string)$row['reasoning_mode']
            : ReasoningMode::Inherit->value;
        $reasoningMode = ReasoningMode::tryFrom($reasoningModeRaw) ?? ReasoningMode::Inherit;
        $reasoningConfig = self::parseJsonObject($row['reasoning_config'] ?? null);

        $imageCount = self::parseImageCount($row['image_count'] ?? null);
        $imageParams = self::parseJsonObject($row['image_params_json'] ?? null);

        $targetTextType = TargetTextType::fromMixed($row['target_text_type'] ?? null);

        
        
        
        $connectionTimeout = self::parseInt($row['connection_timeout'] ?? null, null);
        $retryCount = self::parseInt(
            $row['retry_count'] ?? null,
            StepConfig::RETRY_COUNT_DEFAULT,
        ) ?? StepConfig::RETRY_COUNT_DEFAULT;

        
        $responseMaxTokens = StepResponseLimit::parseLimit($row[StepResponseLimit::KEY] ?? null);

        $staticImages = self::parseStaticImages($row[self::STATIC_IMAGES_KEY] ?? null);

        
        
        
        $convertImages = ($row[self::CONVERT_IMAGES_KEY] ?? null) !== null
            && self::rowFlag($row, self::CONVERT_IMAGES_KEY);

        return new StepConfig(
            order: $order,
            name: $name,
            type: $stepType,
            prompt: $prompt,
            targetField: $targetField,
            writeMode: $writeMode,
            validationFailAction: $validationFailAction,
            systemPrompt: $systemPrompt,
            model: $model,
            validators: $validators,
            postprocessors: $postprocessors,
            webSearch: $webSearch,
            webSearchConfig: $webSearchConfig,
            requiresModeration: $requiresModeration,
            imageCount: $imageCount,
            imageParams: $imageParams,
            targetTextType: $targetTextType,
            connectionTimeout: $connectionTimeout,
            retryCount: $retryCount,
            reasoningMode: $reasoningMode,
            reasoningConfig: $reasoningConfig,
            responseMaxTokens: $responseMaxTokens,
            staticImages: $staticImages,
            convertImages: $convertImages,
            imageInputOverflow: ImageInputOverflow::fromMixed($row[ImageInputOverflow::ROW_KEY] ?? null),
        );
    }

    







    public static function parseStaticImages(mixed $value): array
    {
        if (is_string($value)) {
            if (trim($value) === '') {
                return [];
            }
            try {
                $value = json_decode($value, true, 8, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return [];
            }
        }
        if (!is_array($value)) {
            return [];
        }

        $images = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }
            $rawId = $item['file_id'] ?? null;
            if (is_int($rawId)) {
                $fileId = $rawId;
            } elseif (is_string($rawId) && ctype_digit($rawId)) {
                $fileId = (int)$rawId;
            } else {
                continue;
            }
            if ($fileId <= 0) {
                continue;
            }
            $caption = is_string($item['caption'] ?? null) ? $item['caption'] : '';
            $images[] = [
                'file_id' => $fileId,
                'caption' => mb_substr($caption, 0, StepConfig::STATIC_IMAGE_CAPTION_MAX),
            ];
            if (count($images) >= StepConfig::STATIC_IMAGES_MAX) {
                break;
            }
        }

        return $images;
    }

    


    private static function parseInt(mixed $value, ?int $default): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int)$value;
        }
        return $default;
    }

    




    private static function parseJsonObject(mixed $json): array
    {
        if (!is_string($json) || $json === '') {
            return [];
        }

        try {
            $decoded = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        if (!is_array($decoded)) {
            return [];
        }

        $result = [];
        foreach ($decoded as $key => $value) {
            if (is_string($key)) {
                $result[$key] = $value;
            }
        }
        return $result;
    }
}
