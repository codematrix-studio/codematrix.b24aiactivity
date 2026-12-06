<?php



namespace Despi\Aiconnector\Main\Prompt\StepAssistant;

use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Services\Module\LangMsg;




final class StepAssistantImagePrompt
{
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

    


    public function systemPrompt(): string
    {
        $schema = LangMsg::get('STEP_ASSISTANT_IMAGE_SYSTEM_SCHEMA', [
            '#NAME_MAX#' => (string) StepPatchSanitizer::NAME_MAX_LENGTH,
            '#WRITE_MODES#' => implode('|', array_map(static fn (WriteMode $mode): string => $mode->value, WriteMode::cases())),
            '#TIMEOUT_MIN#' => (string) StepConfig::CONNECTION_TIMEOUT_MIN,
            '#TIMEOUT_MAX#' => (string) StepConfig::CONNECTION_TIMEOUT_MAX,
            '#RETRY_MIN#' => (string) StepConfig::RETRY_COUNT_MIN,
            '#RETRY_MAX#' => (string) StepConfig::RETRY_COUNT_MAX,
            '#STATIC_MAX#' => (string) StepConfig::STATIC_IMAGES_MAX,
            '#ADVICE_SECTIONS#' => implode('|', StepAssistant::ADVICE_SECTIONS),
            '#ADVICE_LEVELS#' => implode('|', StepAssistant::ADVICE_LEVELS),
        ]);

        return LangMsg::get('STEP_ASSISTANT_IMAGE_SYSTEM_PROMPT')
            . "\n\n" . $schema
            . "\n\n" . LangMsg::get('STEP_ASSISTANT_IMAGE_SYSTEM_EXAMPLE_HEADER')
            . "\n" . json_encode($this->exampleAnswer(), self::JSON_FLAGS | JSON_THROW_ON_ERROR);
    }

    





    public function visionBlock(array $step, ?StepAssistantImageProfileInterface $profile): string
    {
        if ($profile === null || !StepPatchSanitizer::isTextStep($step)) {
            return '';
        }
        $model = is_string($step['model_override'] ?? null) ? $step['model_override'] : '';

        return LangMsg::get('STEP_ASSISTANT_BLOCK_VISION') . ' ' . LangMsg::get(match ($profile->acceptsImageInput($model)) {
            true => 'STEP_ASSISTANT_BLOCK_VISION_YES',
            false => 'STEP_ASSISTANT_BLOCK_VISION_NO',
            null => 'STEP_ASSISTANT_BLOCK_VISION_UNKNOWN',
        });
    }

    


    public function modelsBlock(?StepAssistantImageCatalog $catalog): string
    {
        if ($catalog === null) {
            return '';
        }

        $header = LangMsg::get('STEP_ASSISTANT_BLOCK_IMAGE_MODELS');
        if (!$catalog->supported) {
            return $header . "\n" . LangMsg::get('STEP_ASSISTANT_BLOCK_IMAGE_MODELS_UNSUPPORTED');
        }

        $lines = $catalog->models === null
            ? [LangMsg::get('STEP_ASSISTANT_BLOCK_IMAGE_MODELS_UNAVAILABLE')]
            : $this->modelLines($catalog);
        $lines[] = LangMsg::get('STEP_ASSISTANT_BLOCK_IMAGE_DEFAULT_MODEL') . ' '
            . ($catalog->defaultModel !== '' ? $catalog->defaultModel : LangMsg::get('STEP_ASSISTANT_BLOCK_IMAGE_DEFAULT_MODEL_EMPTY'));

        return $header . "\n" . implode("\n", $lines);
    }

    





    public function providerHintBlock(?StepAssistantImageCatalog $catalog, string $providerType): string
    {
        if ($catalog === null) {
            return '';
        }

        return match (ProviderType::tryFrom($providerType)) {
            ProviderType::OpenRouter => LangMsg::get('STEP_ASSISTANT_IMAGE_HINT_OPENROUTER_TIMEOUT'),
            ProviderType::GigaChat => LangMsg::get('STEP_ASSISTANT_IMAGE_HINT_GIGACHAT_PARAMS'),
            ProviderType::OpenAICompatible => LangMsg::get('STEP_ASSISTANT_IMAGE_HINT_OPENAI_COMPATIBLE'),
            default => '',
        };
    }

    




    private function modelLines(StepAssistantImageCatalog $catalog): array
    {
        $lines = [];
        foreach ($catalog->models ?? [] as $info) {
            $params = array_map(fn (array $param): string => $this->paramLine($param), StepAssistantImageCatalog::stepParams($info));
            $lines[] = LangMsg::get('STEP_ASSISTANT_BLOCK_IMAGE_MODEL_LINE', [
                '#ID#' => $info->id,
                '#NAME#' => $info->name !== '' ? $info->name : $info->id,
                '#PRICE#' => $info->imagePrice !== '' ? $info->imagePrice . ' ' . $info->currency : '-',
                '#INPUTS#' => (string) (StepAssistantImageCatalog::inputLimit($info) ?? '-'),
                '#OUTPUTS#' => (string) (StepAssistantImageCatalog::outputLimit($info) ?? '-'),
                '#PARAMS#' => $params !== [] ? implode('; ', $params) : '-',
            ]);
        }

        return $lines !== [] ? $lines : [LangMsg::get('STEP_ASSISTANT_BLOCK_IMAGE_MODELS_EMPTY')];
    }

    




    private function paramLine(array $param): string
    {
        $parts = [$param['key'], $param['values'] !== [] ? implode('|', $param['values']) : $param['type']];
        if ($param['min'] !== null || $param['max'] !== null) {
            $parts[] = ($param['min'] ?? '') . '-' . ($param['max'] ?? '');
        }
        if ($param['required']) {
            $parts[] = 'required';
        }
        $default = $param['default'];
        if ($default !== null && $default !== '') {
            $parts[] = 'default ' . (is_scalar($default) ? var_export($default, true) : (string) json_encode($default));
        }

        return str_replace("'", '', implode(' ', $parts));
    }

    




    private function exampleAnswer(): array
    {
        return [
            'reply' => LangMsg::get('STEP_ASSISTANT_IMAGE_EXAMPLE_REPLY'),
            'step_patch' => [
                'name' => LangMsg::get('STEP_ASSISTANT_IMAGE_EXAMPLE_NAME'),
                'user_prompt' => LangMsg::get('STEP_ASSISTANT_IMAGE_EXAMPLE_PROMPT'),
                'image_count' => 1,
                'image_params_json' => ['aspect_ratio' => '1:1'],
                'target_field' => 'PREVIEW_PICTURE',
                'write_mode' => WriteMode::Overwrite->value,
                'requires_moderation' => 1,
            ],
            'advice' => [
                [
                    'section' => 'request',
                    'level' => 'tip',
                    'text' => LangMsg::get('STEP_ASSISTANT_IMAGE_EXAMPLE_ADVICE'),
                    'add_context' => [['type' => 'image', 'key' => 'prop:42']],
                ],
            ],
            'questions' => [],
        ];
    }
}
