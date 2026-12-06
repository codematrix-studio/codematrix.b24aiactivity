<?php


namespace Despi\Aiconnector\Main\Pipeline\Validator;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Enum\PipelineValidationCode;
use Despi\Aiconnector\Main\Enum\PipelineValidationSeverity;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Pipeline\Graph\StepRefExtractor;
use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;
use Despi\Aiconnector\Main\Prompt\PromptImageData;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ImageStepModelRules
{
    
    public const REASON_POSSIBLE = 'possible';

    







    public static function check(
        int $order,
        string $name,
        string $model,
        array $row,
        array $userRefs,
        PipelineValidationContext $context,
    ): array {
        $issues = $userRefs !== [] ? self::checkImageInputs($order, $name, $model, $row, $userRefs, $context) : [];
        array_push($issues, ...self::checkStaticImageFormats($order, $name, $model, $row, $userRefs, $context));
        array_push($issues, ...self::checkInputMin($order, $name, $model, $userRefs, $context));
        $outputs = self::checkOutputCount($order, $name, $model, $row, $context);
        if ($outputs !== null) {
            $issues[] = $outputs;
        }
        array_push($issues, ...self::checkRequiredImageParams($order, $name, $model, $row, $context));
        array_push($issues, ...self::checkUnsupportedImageParams($order, $name, $model, $row, $context));
        $prompt = self::checkPromptLength($order, $name, $model, $row, $context);
        if ($prompt !== null) {
            $issues[] = $prompt;
        }

        return $issues;
    }

    







    private static function checkPromptLength(
        int $order,
        string $name,
        string $model,
        array $row,
        PipelineValidationContext $context,
    ): ?PipelineValidationIssue {
        if (!$context->hasCatalogSource()) {
            return null;
        }
        $info = $context->catalogModel($model);
        $limit = $info !== null ? ImageParamDescriptor::promptLimit($info->imageParams) : null;
        if ($limit === null) {
            return null;
        }

        $length = mb_strlen(ImageParamDescriptor::joinPrompt(
            self::staticText($row['system_prompt'] ?? null),
            self::staticText($row['user_prompt'] ?? null),
        ));
        if ($length <= $limit) {
            return null;
        }

        return new PipelineValidationIssue(
            PipelineValidationCode::ImagePromptTooLong,
            $order,
            $name,
            LangMsg::get('PIPELINE_VALIDATOR_IMAGE_PROMPT_TOO_LONG', [
                '#STEP#' => $order,
                '#NAME#' => $name,
                '#MODEL#' => $model,
                '#LENGTH#' => $length,
                '#LIMIT#' => $limit,
            ]),
            severity: PipelineValidationSeverity::Warning,
        );
    }

    


    private static function staticText(mixed $template): string
    {
        if (!is_string($template) || $template === '') {
            return '';
        }
        $text = StepRefExtractor::withoutConditionalBlocks($template);

        return preg_replace(ModernPlaceholderResolver::PATTERN, '', $text) ?? $text;
    }

    















    private static function checkImageInputs(
        int $order,
        string $name,
        string $model,
        array $row,
        array $userRefs,
        PipelineValidationContext $context,
    ): array {
        $caps = $context->imageInputCaps(StepType::Image, $model);
        $limit = $caps->accepts === false ? 0 : $caps->max;
        if ($limit === null) {
            return [];
        }

        $replace = ['#STEP#' => $order, '#NAME#' => $name, '#MODEL#' => $model, '#LIMIT#' => $limit];
        if ($limit === 0) {
            return [new PipelineValidationIssue(
                PipelineValidationCode::ImageInputsUnsupported,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_IMAGE_INPUTS_UNSUPPORTED', $replace),
            )];
        }

        $issues = [];
        $count = ImageInputCount::of($userRefs, $context);
        $overflow = ImageInputCount::overflow($row);
        $verdict = $count->verdict($limit, $overflow);
        if ($verdict !== ImageInputCount::VERDICT_FITS) {
            $takeFirst = $verdict === ImageInputCount::VERDICT_TAKE_FIRST;
            $issues[] = new PipelineValidationIssue(
                PipelineValidationCode::ImageInputsExceeded,
                $order,
                $name,
                LangMsg::get(
                    $takeFirst ? 'PIPELINE_VALIDATOR_IMAGE_INPUTS_TAKE_FIRST' : 'PIPELINE_VALIDATOR_IMAGE_INPUTS_EXCEEDED',
                    $replace + ['#COUNT#' => $count->fixed],
                ),
                reason: $takeFirst ? ImageInputCount::VERDICT_TAKE_FIRST : null,
                severity: $takeFirst ? PipelineValidationSeverity::Warning : PipelineValidationSeverity::Error,
            );
        }
        
        
        
        $may = $count->mayExceed($limit, $overflow);
        if ($may !== null) {
            $issues[] = new PipelineValidationIssue(
                PipelineValidationCode::ImageInputsMayExceed,
                $order,
                $name,
                $may === ImageInputCount::MAY_EXCEED_OPEN
                    ? LangMsg::get('PIPELINE_VALIDATOR_IMAGE_INPUTS_MAY_EXCEED', $replace)
                    : LangMsg::get('PIPELINE_VALIDATOR_IMAGE_INPUTS_MAY_EXCEED_CONDITIONAL', $replace + ['#COUNT#' => $count->fixed + $count->conditional]),
                reason: $may,
                severity: PipelineValidationSeverity::Warning,
            );
        }

        return $issues;
    }

    









    private static function checkInputMin(
        int $order,
        string $name,
        string $model,
        array $userRefs,
        PipelineValidationContext $context,
    ): array {
        $info = self::catalogInfo($model, $context);
        $min = $info !== null ? ImageParamDescriptor::inputMin($info->imageParams) : null;
        if ($info === null || $min === null || ImageParamDescriptor::inputLimit($info->imageParams) === 0) {
            return [];
        }

        $count = ImageInputCount::of($userRefs, $context);
        $possible = $count->fixed + $count->conditional + $count->open * PromptImageData::MAX_IMAGES_PER_PLACEHOLDER;
        if ($count->fixed >= $min) {
            return [];
        }
        $replace = ['#STEP#' => $order, '#NAME#' => $name, '#MODEL#' => $model, '#MIN#' => $min];
        if ($possible < $min) {
            return [new PipelineValidationIssue(
                PipelineValidationCode::ImageInputsTooFew,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_IMAGE_INPUTS_TOO_FEW', $replace + ['#COUNT#' => $possible]),
            )];
        }

        return [new PipelineValidationIssue(
            PipelineValidationCode::ImageInputsTooFew,
            $order,
            $name,
            LangMsg::get('PIPELINE_VALIDATOR_IMAGE_INPUTS_MAY_BE_TOO_FEW', $replace + ['#COUNT#' => $count->fixed]),
            reason: self::REASON_POSSIBLE,
            severity: PipelineValidationSeverity::Warning,
        )];
    }

    






    private static function checkOutputCount(
        int $order,
        string $name,
        string $model,
        array $row,
        PipelineValidationContext $context,
    ): ?PipelineValidationIssue {
        $info = self::catalogInfo($model, $context);
        $limit = $info !== null ? ImageParamDescriptor::outputLimit($info->imageParams) : null;
        $count = PipelineValidator::imageCount($row);
        if ($limit === null || $count <= $limit) {
            return null;
        }

        return new PipelineValidationIssue(
            PipelineValidationCode::ImageCountExceedsModel,
            $order,
            $name,
            LangMsg::get('PIPELINE_VALIDATOR_IMAGE_COUNT_EXCEEDS_MODEL', [
                '#STEP#' => $order,
                '#NAME#' => $name,
                '#MODEL#' => $model,
                '#COUNT#' => $count,
                '#LIMIT#' => $limit,
            ]),
            severity: PipelineValidationSeverity::Warning,
        );
    }

    


    private static function catalogInfo(string $model, PipelineValidationContext $context): ?ModelInfo
    {
        if (!$context->hasCatalogSource()) {
            return null;
        }

        return $context->catalogModel($model);
    }

    










    private static function checkStaticImageFormats(
        int $order,
        string $name,
        string $model,
        array $row,
        array $userRefs,
        PipelineValidationContext $context,
    ): array {
        $caps = $context->imageInputCaps(StepType::Image, $model);
        if ($caps->accepts === false) {
            return [];
        }
        $accepted = $context->providerType !== null ? $caps->acceptedMimes() : null;

        return StaticImageFormatRules::check($order, $name, $row, $userRefs, $context, $accepted, true);
    }

    










    private static function checkRequiredImageParams(
        int $order,
        string $name,
        string $model,
        array $row,
        PipelineValidationContext $context,
    ): array {
        if (!$context->hasCatalogSource()) {
            return [];
        }
        $info = $context->catalogModel($model);
        if ($info === null) {
            return [];
        }

        $values = self::stepImageParams($row);
        $issues = [];
        foreach ($info->imageParams as $param) {
            $key = $param['key'];
            if (
                !$param['required']
                || in_array($key, ImageParamDescriptor::LIMIT_KEYS, true)
                || !self::isBlankValue($param['default'])
                || !self::isBlankValue($values[$key] ?? null)
            ) {
                continue;
            }
            $issues[] = new PipelineValidationIssue(
                PipelineValidationCode::ImageParamRequired,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_IMAGE_PARAM_REQUIRED', [
                    '#STEP#' => $order,
                    '#NAME#' => $name,
                    '#MODEL#' => $model,
                    '#PARAM#' => $key,
                ]),
                reason: $key,
            );
        }

        return $issues;
    }

    










    private static function checkUnsupportedImageParams(
        int $order,
        string $name,
        string $model,
        array $row,
        PipelineValidationContext $context,
    ): array {
        $info = self::catalogInfo($model, $context);
        if ($info === null) {
            return [];
        }

        $values = self::stepImageParams($row);
        $issues = [];
        foreach (ImageParamDescriptor::describeStepParams($info->imageParams) as $descriptor) {
            $value = $values[$descriptor->key] ?? null;
            if ($descriptor->accepts($value)) {
                continue;
            }
            $issues[] = new PipelineValidationIssue(
                PipelineValidationCode::ImageParamUnsupported,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_IMAGE_PARAM_UNSUPPORTED', [
                    '#STEP#' => $order,
                    '#NAME#' => $name,
                    '#MODEL#' => $model,
                    '#PARAM#' => $descriptor->key,
                    '#VALUE#' => ImageParamDescriptor::valueText($value),
                    '#ALLOWED#' => $descriptor->allowedText(),
                ]),
                reason: $descriptor->key,
            );
        }

        return $issues;
    }

    






    private static function stepImageParams(array $row): array
    {
        $json = $row['image_params_json'] ?? null;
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

        $params = [];
        foreach ($decoded as $key => $value) {
            if (is_string($key)) {
                $params[$key] = $value;
            }
        }

        return $params;
    }

    


    private static function isBlankValue(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
