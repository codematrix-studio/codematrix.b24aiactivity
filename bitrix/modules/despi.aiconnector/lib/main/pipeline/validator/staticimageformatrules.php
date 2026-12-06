<?php


namespace Despi\Aiconnector\Main\Pipeline\Validator;

use Despi\Aiconnector\Main\Enum\PipelineValidationCode;
use Despi\Aiconnector\Main\Enum\PipelineValidationSeverity;
use Despi\Aiconnector\Main\Image\ImageInputPreparer;
use Despi\Aiconnector\Main\Pipeline\Graph\StepRefExtractor;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class StaticImageFormatRules
{
    








    public static function check(
        int $order,
        string $name,
        array $row,
        array $userRefs,
        PipelineValidationContext $context,
        ?array $accepted,
        bool $convert,
    ): array {
        $known = $accepted !== null;
        $accepted ??= ImageInputPreparer::PREPARABLE_MIME;
        $fileIds = TextStepImageInputRules::staticImageIds($row);
        $issues = [];
        $checked = [];
        foreach ($userRefs as $ref) {
            if ($ref['source'] !== StepRefExtractor::IMAGE_SOURCE_STATIC || isset($checked[$ref['key']])) {
                continue;
            }
            $checked[$ref['key']] = true;
            $mime = self::staticMime($ref['key'], $fileIds, $context);
            if ($mime === null || $mime === '') {
                continue;
            }
            $verdict = ImageInputPreparer::formatVerdict($mime, $accepted, $convert);
            if ($verdict === ImageInputPreparer::FORMAT_OK || $verdict === ImageInputPreparer::FORMAT_CONVERT) {
                continue;
            }

            $issues[] = self::formatIssue($order, $name, $ref['key'], $mime, $known ? $accepted : null, $convert);
        }

        return $issues;
    }

    





    private static function staticMime(string $key, array $fileIds, PipelineValidationContext $context): ?string
    {
        $fileId = ctype_digit($key) ? ($fileIds[(int)$key - 1] ?? 0) : 0;

        return $fileId > 0 ? $context->fileMime($fileId) : null;
    }

    





    private static function formatIssue(int $order, string $name, string $key, string $mime, ?array $accepted, bool $convert): PipelineValidationIssue
    {
        $convertible = !$convert && $accepted !== null
            && ImageInputPreparer::formatVerdict($mime, $accepted, true) === ImageInputPreparer::FORMAT_CONVERT;

        return new PipelineValidationIssue(
            code: PipelineValidationCode::ImageInputFormatUnsupported,
            stepOrder: $order,
            stepName: $name,
            message: LangMsg::get(
                $convertible ? 'PIPELINE_VALIDATOR_IMAGE_INPUT_FORMAT_CONVERTIBLE' : 'PIPELINE_VALIDATOR_IMAGE_INPUT_FORMAT_UNSUPPORTED',
                [
                    '#STEP#' => $order,
                    '#NAME#' => $name,
                    '#KEY#' => $key,
                    '#FORMAT#' => ImageInputPreparer::formatList([$mime]),
                    '#FORMATS#' => ImageInputPreparer::formatList($accepted ?? ImageInputPreparer::PREPARABLE_MIME),
                ],
            ),
            reason: $key,
            severity: PipelineValidationSeverity::Error,
        );
    }
}
