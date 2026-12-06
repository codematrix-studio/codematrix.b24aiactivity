<?php


namespace Despi\Aiconnector\Main\Dto;

use Despi\Aiconnector\Main\Enum\ImageInputOverflow;
use Despi\Aiconnector\Main\Enum\ReasoningMode;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Enum\ValidationFailAction;

class StepConfig
{
    
    public const CONNECTION_TIMEOUT_MIN = 30;
    public const CONNECTION_TIMEOUT_MAX = 300;
    public const CONNECTION_TIMEOUT_DEFAULT = 60;

    





    public const IMAGE_CONNECTION_TIMEOUT_DEFAULT = 180;

    
    public const RETRY_COUNT_MIN = 1;
    public const RETRY_COUNT_MAX = 5;
    public const RETRY_COUNT_DEFAULT = 3;

    
    public const RESPONSE_MAX_TOKENS_MIN = 16;
    public const RESPONSE_MAX_TOKENS_MAX = 200000;

    




    public const STATIC_IMAGES_ROW_KEY = 'static_images_json';

    
    public const STATIC_IMAGES_MAX = 5;

    
    public const STATIC_IMAGE_CAPTION_MAX = 255;

    
    public readonly array $validators;

    
    public readonly array $postprocessors;

    






    public readonly array $webSearchConfig;

    







    public readonly array $reasoningConfig;

    





    public readonly array $imageParams;

    




    public readonly int $connectionTimeout;

    



    public readonly int $retryCount;

    




    public readonly ?int $responseMaxTokens;

    





    public readonly array $staticImages;

    







    public function __construct(
        public readonly int $order,
        public readonly string $name,
        public readonly StepType $type,
        public readonly string $prompt,
        public readonly string $targetField,
        public readonly WriteMode $writeMode = WriteMode::Overwrite,
        public readonly ValidationFailAction $validationFailAction = ValidationFailAction::Error,
        public readonly string $systemPrompt = '',
        public readonly string $model = '',
        array $validators = [],
        array $postprocessors = [],
        public readonly bool $webSearch = false,
        array $webSearchConfig = [],
        public readonly bool $requiresModeration = false,
        public readonly int $imageCount = 1,
        array $imageParams = [],
        public readonly TargetTextType $targetTextType = TargetTextType::Auto,
        ?int $connectionTimeout = null,
        int $retryCount = self::RETRY_COUNT_DEFAULT,
        public readonly ReasoningMode $reasoningMode = ReasoningMode::Inherit,
        array $reasoningConfig = [],
        ?int $responseMaxTokens = null,
        array $staticImages = [],
        public readonly bool $convertImages = false,
        public readonly ImageInputOverflow $imageInputOverflow = ImageInputOverflow::Skip,
    ) {
        $this->validators = $validators;
        $this->postprocessors = $postprocessors;
        $this->webSearchConfig = $webSearchConfig;
        $this->imageParams = $imageParams;
        $this->reasoningConfig = $reasoningConfig;
        $this->connectionTimeout = self::clamp(
            self::effectiveConnectionTimeout($type, $connectionTimeout),
            self::CONNECTION_TIMEOUT_MIN,
            self::CONNECTION_TIMEOUT_MAX,
        );
        $this->retryCount = self::clamp(
            $retryCount,
            self::RETRY_COUNT_MIN,
            self::RETRY_COUNT_MAX,
        );
        $this->responseMaxTokens = $responseMaxTokens === null || $responseMaxTokens <= 0
            ? null
            : self::clamp($responseMaxTokens, self::RESPONSE_MAX_TOKENS_MIN, self::RESPONSE_MAX_TOKENS_MAX);
        $this->staticImages = array_slice($staticImages, 0, self::STATIC_IMAGES_MAX);
    }

    



    public static function defaultConnectionTimeout(StepType $type): int
    {
        return $type === StepType::Image ? self::IMAGE_CONNECTION_TIMEOUT_DEFAULT : self::CONNECTION_TIMEOUT_DEFAULT;
    }

    





    public static function effectiveConnectionTimeout(StepType $type, ?int $connectionTimeout): int
    {
        if ($connectionTimeout === null
            || ($type === StepType::Image && $connectionTimeout === self::CONNECTION_TIMEOUT_DEFAULT)
        ) {
            return self::defaultConnectionTimeout($type);
        }

        return $connectionTimeout;
    }

    


    private static function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }

    


    public static function fromArray(array $data): self
    {
        return new self(
            order: $data['order'],
            name: $data['name'],
            type: StepType::from($data['type']),
            prompt: $data['prompt'],
            targetField: $data['target_field'],
            writeMode: isset($data['write_mode']) ? WriteMode::from($data['write_mode']) : WriteMode::Overwrite,
            validationFailAction: isset($data['validation_fail_action'])
                ? (ValidationFailAction::tryFrom($data['validation_fail_action']) ?? ValidationFailAction::Error)
                : ValidationFailAction::Error,
            systemPrompt: $data['system_prompt'] ?? '',
            model: $data['model'] ?? '',
            validators: $data['validators'] ?? [],
            postprocessors: $data['postprocessors'] ?? [],
            webSearch: $data['web_search'] ?? false,
            webSearchConfig: $data['web_search_config'] ?? [],
            requiresModeration: $data['requires_moderation'] ?? false,
            imageCount: $data['image_count'] ?? 1,
            imageParams: $data['image_params'] ?? [],
            targetTextType: TargetTextType::fromMixed($data['target_text_type'] ?? null),
            connectionTimeout: $data['connection_timeout'] ?? null,
            retryCount: $data['retry_count'] ?? self::RETRY_COUNT_DEFAULT,
            reasoningMode: isset($data['reasoning_mode'])
                ? (ReasoningMode::tryFrom($data['reasoning_mode']) ?? ReasoningMode::Inherit)
                : ReasoningMode::Inherit,
            reasoningConfig: $data['reasoning_config'] ?? [],
            responseMaxTokens: $data['response_max_tokens'] ?? null,
            staticImages: $data['static_images'] ?? [],
            convertImages: $data['convert_images'] ?? false,
            imageInputOverflow: ImageInputOverflow::fromMixed($data[ImageInputOverflow::ROW_KEY] ?? null),
        );
    }
}
