<?php


namespace Despi\Aiconnector\Main\Pipeline\Validator;

use Despi\Aiconnector\Main\Enum\PipelineValidationCode;
use Despi\Aiconnector\Main\Enum\PipelineValidationSeverity;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Pipeline\PipelineStepsParser;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\PipelineStepRows;

final class TextStepImageInputRules
{
    







    public static function check(
        int $order,
        string $name,
        array $row,
        array $userRefs,
        PipelineValidationContext $context,
    ): array {
        return [
            ...self::checkProviderImageCount($order, $name, $row, $userRefs, $context),
            ...self::checkStaticImageFormats($order, $name, $row, $userRefs, $context),
        ];
    }

    






    public static function staticImageIds(array $row): array
    {
        $value = $row[PipelineStepRows::STATIC_IMAGES_KEY] ?? null;
        if (is_string($value)) {
            $value = trim($value) === '' ? [] : json_decode($value, true);
        }
        if (!is_array($value)) {
            return [];
        }

        $ids = [];
        foreach ($value as $item) {
            $id = is_array($item) ? ($item['file_id'] ?? null) : $item;
            if ((is_int($id) && $id > 0) || (is_string($id) && ctype_digit($id) && (int)$id > 0)) {
                $ids[] = (int)$id;
            }
        }

        return $ids;
    }

    













    private static function checkProviderImageCount(
        int $order,
        string $name,
        array $row,
        array $userRefs,
        PipelineValidationContext $context,
    ): array {
        $limit = $context->imageInputCaps(StepType::Text)->max;
        if ($limit === null || $limit <= 0) {
            return [];
        }

        $count = ImageInputCount::of($userRefs, $context);
        $overflow = ImageInputCount::overflow($row);

        $replace = ['#STEP#' => $order, '#NAME#' => $name, '#LIMIT#' => $limit, '#COUNT#' => $count->fixed];
        $issues = [];
        $verdict = $count->verdict($limit, $overflow);
        if ($verdict !== ImageInputCount::VERDICT_FITS) {
            $takeFirst = $verdict === ImageInputCount::VERDICT_TAKE_FIRST;
            $issues[] = self::issue(
                PipelineValidationCode::ProviderImageInputsExceeded,
                $order,
                $name,
                LangMsg::get(
                    $takeFirst ? 'PIPELINE_VALIDATOR_PROVIDER_IMAGE_INPUTS_TAKE_FIRST' : 'PIPELINE_VALIDATOR_PROVIDER_IMAGE_INPUTS_EXCEEDED',
                    $replace,
                ),
                $takeFirst ? ImageInputCount::VERDICT_TAKE_FIRST : null,
                $takeFirst ? PipelineValidationSeverity::Warning : PipelineValidationSeverity::Error,
            );
        }
        $may = $count->mayExceed($limit, $overflow);
        if ($may !== null) {
            $issues[] = self::issue(
                PipelineValidationCode::ProviderImageInputsMayExceed,
                $order,
                $name,
                $may === ImageInputCount::MAY_EXCEED_OPEN
                    ? LangMsg::get('PIPELINE_VALIDATOR_PROVIDER_IMAGE_INPUTS_MAY_EXCEED', $replace)
                    : LangMsg::get('PIPELINE_VALIDATOR_PROVIDER_IMAGE_INPUTS_MAY_EXCEED_CONDITIONAL', ['#COUNT#' => $count->fixed + $count->conditional] + $replace),
                $may,
                PipelineValidationSeverity::Warning,
            );
        }

        return $issues;
    }

    








    private static function checkStaticImageFormats(
        int $order,
        string $name,
        array $row,
        array $userRefs,
        PipelineValidationContext $context,
    ): array {
        $accepted = $context->providerInputImageMimes !== null
            ? $context->imageInputCaps(StepType::Text)->acceptedMimes()
            : null;
        $convert = array_key_exists(PipelineStepsParser::CONVERT_IMAGES_KEY, $row)
            && PipelineStepRows::isActive($row[PipelineStepsParser::CONVERT_IMAGES_KEY]);

        return StaticImageFormatRules::check($order, $name, $row, $userRefs, $context, $accepted, $convert);
    }

    private static function issue(
        PipelineValidationCode $code,
        int $order,
        string $name,
        string $message,
        ?string $reason = null,
        PipelineValidationSeverity $severity = PipelineValidationSeverity::Error,
    ): PipelineValidationIssue {
        return new PipelineValidationIssue(
            code: $code,
            stepOrder: $order,
            stepName: $name,
            message: $message,
            reason: $reason,
            severity: $severity,
        );
    }
}
