<?php



namespace Despi\Aiconnector\Main\Prompt\StepAssistant;

use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;
use Despi\Aiconnector\Main\Provider\Reasoning\StepResponseLimit;
use Despi\Aiconnector\Main\Services\Module\LangMsg;




final class StepAssistantWarnings
{
    
    private const IMAGE_ISSUE_SECTIONS = [
        'image_generation_unsupported' => 'model',
        'image_model_missing' => 'model',
        'image_model_not_image' => 'model',
        'image_param_required' => 'model',
        'image_inputs_unsupported' => 'model',
        'image_inputs_exceeded' => 'model',
        'image_inputs_may_exceed' => 'model',
        'image_prompt_too_long' => 'request',
        'image_ref_invalid' => 'request',
        'image_in_system_prompt' => 'request',
        'target_not_file' => 'write',
        'append_single_target' => 'write',
        'image_count_single_target' => 'write',
        'image_entity_unsupported' => 'profile',
    ];

    
    private const TEXT_IMAGE_ISSUE_SECTIONS = [
        'vision_required' => 'model',
        'provider_image_input_unsupported' => 'profile',
        'image_ref_invalid' => 'request',
        'image_in_system_prompt' => 'request',
    ];

    
    private const IMAGE_TOKEN = '/\{\{\s*image\s*:/i';

    







    public function stepAdvice(array $step, array $patch, StepAssistantContext $context, string $providerType, ?StepAssistantImageProfileInterface $profile): array
    {
        if (!StepPatchSanitizer::isTextStep($step)) {
            return $profile !== null ? $this->imageStepAdvice($step, $patch, $context, $profile) : [];
        }
        $advice = $this->textStepAdvice($step, $patch, $providerType);

        return $profile !== null ? [...$advice, ...$this->textStepImageAdvice($step, $patch, $context, $profile)] : $advice;
    }

    






    public static function usesImages(array $step, StepAssistantContext $context): bool
    {
        return !StepPatchSanitizer::isTextStep($step)
            || in_array(ModernPlaceholderResolver::TYPE_IMAGE, array_column($context->placeholders, 'type'), true)
            || self::hasImageTokens($step)
            || self::hasImageStepRefs($step, $context)
            || self::selectsImageStep($context);
    }

    


    private static function selectsImageStep(StepAssistantContext $context): bool
    {
        $imageOrders = $context->imageStepOrders();
        foreach ($context->placeholders as $item) {
            if ($item['type'] === ModernPlaceholderResolver::TYPE_STEP && in_array((int) $item['key'], $imageOrders, true)) {
                return true;
            }
        }

        return false;
    }

    





    public static function hasImageStepRefs(array $step, StepAssistantContext $context): bool
    {
        $imageOrders = $context->imageStepOrders();
        if ($imageOrders === []) {
            return false;
        }
        foreach (['user_prompt', 'system_prompt'] as $key) {
            $text = $step[$key] ?? null;
            if (!is_string($text) || preg_match_all(ModernPlaceholderResolver::PATTERN, $text, $matches, PREG_SET_ORDER) === false) {
                continue;
            }
            foreach ($matches as $match) {
                if (
                    strtolower($match[1]) === ModernPlaceholderResolver::TYPE_STEP
                    && ctype_digit($match[2])
                    && in_array((int) $match[2], $imageOrders, true)
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    






    public function textStepAdvice(array $step, array $patch, string $providerType): array
    {
        $warning = $this->responseLimitAdvice($step, $patch, $providerType, StepResponseLimit::inheritBudget());

        return $warning !== null ? [$warning] : [];
    }

    








    public function responseLimitAdvice(array $step, array $patch, string $providerType, ?int $inheritBudget): ?array
    {
        if (ProviderType::tryFrom($providerType) !== ProviderType::Polza || !StepPatchSanitizer::isTextStep($step)) {
            return null;
        }
        $conflict = StepResponseLimit::conflictOf(array_replace($step, $patch), $inheritBudget);
        if ($conflict === null) {
            return null;
        }

        return [
            'section' => 'model',
            'level' => 'warning',
            'text' => LangMsg::get('STEP_ASSISTANT_ADVICE_RESPONSE_LIMIT_CONFLICT', [
                '#LIMIT#' => (string) $conflict['limit'],
                '#BUDGET#' => (string) $conflict['budget'],
            ]),
            'add_context' => [],
        ];
    }

    







    public function imageStepAdvice(array $step, array $patch, StepAssistantContext $context, StepAssistantImageProfileInterface $profile): array
    {
        if ($patch === []) {
            return [];
        }

        return $this->validatorAdvice(array_replace($step, $patch), StepType::Image, self::IMAGE_ISSUE_SECTIONS, $context, $profile);
    }

    








    public function textStepImageAdvice(array $step, array $patch, StepAssistantContext $context, StepAssistantImageProfileInterface $profile): array
    {
        $row = array_replace($step, $patch);
        if ($patch === [] || (!self::hasImageTokens($row) && !self::hasImageStepRefs($row, $context))) {
            return [];
        }

        return $this->validatorAdvice($row, StepType::Text, self::TEXT_IMAGE_ISSUE_SECTIONS, $context, $profile);
    }

    




    public static function hasImageTokens(array $step): bool
    {
        foreach (['user_prompt', 'system_prompt'] as $key) {
            if (is_string($step[$key] ?? null) && preg_match(self::IMAGE_TOKEN, $step[$key]) === 1) {
                return true;
            }
        }

        return false;
    }

    









    private function validatorAdvice(array $row, StepType $type, array $sections, StepAssistantContext $context, StepAssistantImageProfileInterface $profile): array
    {
        $order = 1 + max([0, ...array_column($context->previousSteps, 'order')]);
        $imageOrders = $context->imageStepOrders();
        $rows = [];
        for ($n = 1; $n < $order; $n++) {
            $rows[] = in_array($n, $imageOrders, true)
                ? ['user_prompt' => '-', 'step_type' => StepType::Image->value]
                : ['user_prompt' => '-'];
        }
        $row = array_replace($row, ['step_type' => $type->value, 'active' => 'Y']);
        $rows[] = array_filter($row, static fn (mixed $key): bool => is_string($key), ARRAY_FILTER_USE_KEY);

        $advice = [];
        foreach ($profile->stepIssues($rows) as $issue) {
            $section = $sections[$issue['code']] ?? null;
            if ($issue['step'] === $order && $section !== null) {
                $advice[] = [
                    'section' => $section,
                    'level' => 'warning',
                    'text' => mb_substr(trim($issue['message']), 0, StepAssistant::TEXT_MAX_LENGTH),
                    'add_context' => [],
                ];
            }
        }

        return array_slice($advice, 0, StepAssistant::MAX_ADVICE);
    }

    






    public static function merge(array $advice, array $warnings, int $max): array
    {
        return [...array_slice($advice, 0, max(0, $max - count($warnings))), ...$warnings];
    }
}
