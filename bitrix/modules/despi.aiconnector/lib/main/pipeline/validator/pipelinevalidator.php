<?php


namespace Despi\Aiconnector\Main\Pipeline\Validator;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\PipelineValidationCode;
use Despi\Aiconnector\Main\Enum\PipelineValidationSeverity;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Iblock\Element\StandardFields;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Pipeline\Graph\StepRefExtractor;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\PipelineSettings;
use Despi\Aiconnector\Main\Settings\PipelineStepRows;

class PipelineValidator
{
    
    public const REASON_ABSENT = 'absent';
    
    public const REASON_SELF = 'self';
    
    public const REASON_FORWARD = 'forward';

    
    public const REASON_EMPTY = 'empty';
    
    public const REASON_NOT_IN_CATALOG = 'not_in_catalog';

    
    public const REASON_FIELD = 'field';
    public const REASON_PROP = 'prop';
    public const REASON_STATIC = 'static';

    


    public static function validateProfile(): PipelineValidationReport
    {
        return self::validateRaw(PipelineSettings::getPipelineSteps(), PipelineValidationContext::fromProfile());
    }

    





    public static function validateRaw(array $raw, ?PipelineValidationContext $context = null): PipelineValidationReport
    {
        $context ??= PipelineValidationContext::none();
        $rows = PipelineStepRows::describeAllRows($raw);

        $activeByOrder = [];
        $typeByOrder = [];
        $imageCountByOrder = [];
        $imageModelByOrder = [];
        $usesImages = false;
        foreach ($rows as $described) {
            $activeByOrder[$described['order']] = $described['active'];
            $typeByOrder[$described['order']] = self::stepType($described['row']);
            $imageCountByOrder[$described['order']] = self::imageCount($described['row']);
            $imageModelByOrder[$described['order']] = self::modelOverride($described['row']);
            if ($described['active'] && self::rowUsesImages($described['row'], $typeByOrder[$described['order']])) {
                $usesImages = true;
            }
        }

        $issues = [];

        foreach ($rows as $described) {
            if (!$described['active']) {
                continue;
            }

            $order = $described['order'];
            $row = $described['row'];
            $name = self::resolveStepName($row, $order);

            $userPrompt = is_string($row['user_prompt'] ?? null) ? (string)$row['user_prompt'] : '';

            if (trim($userPrompt) === '') {
                $issues[] = new PipelineValidationIssue(
                    code: PipelineValidationCode::EmptyPrompt,
                    stepOrder: $order,
                    stepName: $name,
                    message: LangMsg::get('PIPELINE_VALIDATOR_EMPTY_PROMPT', [
                        '#STEP#' => $order,
                        '#NAME#' => $name,
                    ]),
                );
            }

            foreach (StepRefExtractor::fromRow($row) as $dependsOn) {
                $issue = self::checkDependency($order, $name, $dependsOn, $activeByOrder);
                if ($issue !== null) {
                    $issues[] = $issue;
                }
            }

            $outputs = static fn(int $source): int => self::stepOutputCount(
                $imageCountByOrder[$source] ?? 1,
                $imageModelByOrder[$source] ?? '',
                $context,
            );
            foreach (self::checkImages($order, $name, $row, $typeByOrder, $outputs, $context, $usesImages) as $issue) {
                $issues[] = $issue;
            }
        }

        return new PipelineValidationReport($issues);
    }

    





    private static function checkDependency(
        int $order,
        string $name,
        int $dependsOn,
        array $activeByOrder,
    ): ?PipelineValidationIssue {
        $replace = [
            '#STEP#' => $order,
            '#NAME#' => $name,
            '#DEP#' => $dependsOn,
        ];

        if (!array_key_exists($dependsOn, $activeByOrder)) {
            return new PipelineValidationIssue(
                code: PipelineValidationCode::MissingDependency,
                stepOrder: $order,
                stepName: $name,
                message: LangMsg::get('PIPELINE_VALIDATOR_MISSING_DEPENDENCY', $replace),
                dependsOnOrder: $dependsOn,
                reason: self::REASON_ABSENT,
            );
        }

        if ($dependsOn === $order) {
            return new PipelineValidationIssue(
                code: PipelineValidationCode::MissingDependency,
                stepOrder: $order,
                stepName: $name,
                message: LangMsg::get('PIPELINE_VALIDATOR_SELF_DEPENDENCY', $replace),
                dependsOnOrder: $dependsOn,
                reason: self::REASON_SELF,
            );
        }

        if ($dependsOn > $order) {
            return new PipelineValidationIssue(
                code: PipelineValidationCode::MissingDependency,
                stepOrder: $order,
                stepName: $name,
                message: LangMsg::get('PIPELINE_VALIDATOR_FORWARD_DEPENDENCY', $replace),
                dependsOnOrder: $dependsOn,
                reason: self::REASON_FORWARD,
            );
        }

        if (!$activeByOrder[$dependsOn]) {
            return new PipelineValidationIssue(
                code: PipelineValidationCode::InactiveDependency,
                stepOrder: $order,
                stepName: $name,
                message: LangMsg::get('PIPELINE_VALIDATOR_INACTIVE_DEPENDENCY', $replace),
                dependsOnOrder: $dependsOn,
            );
        }

        return null;
    }

    








    private static function checkImages(
        int $order,
        string $name,
        array $row,
        array $typeByOrder,
        \Closure $outputs,
        PipelineValidationContext $context,
        bool $usesImages,
    ): array {
        $issues = [];
        $stepType = $typeByOrder[$order] ?? StepType::Text;
        $isImageStep = $stepType === StepType::Image;

        $hasPlaceholders = false;
        $userImages = false;
        $systemImages = false;
        $checkedRefs = [];
        
        $userRefs = [];
        foreach (StepRefExtractor::imageRefsFromRow($row) as $ref) {
            $refCount = 1;
            if ($ref['source'] === StepRefExtractor::IMAGE_SOURCE_STEP) {
                $dependsOn = (int)$ref['key'];
                
                if ($dependsOn >= $order || ($typeByOrder[$dependsOn] ?? null) !== StepType::Image) {
                    continue;
                }
                $refCount = $outputs($dependsOn);
            } else {
                $hasPlaceholders = true;
                $hash = $ref['source'] . ':' . $ref['key'];
                if (!isset($checkedRefs[$hash])) {
                    $checkedRefs[$hash] = true;
                    $invalid = self::checkImageRef($order, $name, $ref['source'], $ref['key'], $row, $context);
                    if ($invalid !== null) {
                        $issues[] = $invalid;
                    }
                }
            }

            if ($ref['prompt'] === 'system_prompt') {
                $systemImages = true;
            } else {
                $userImages = true;
                $userRefs[] = ['source' => $ref['source'], 'key' => $ref['key'], 'count' => $refCount, 'conditional' => $ref['conditional']];
            }
        }

        $replace = ['#STEP#' => $order, '#NAME#' => $name];

        if (
            $context->entityType !== null
            && $context->entityType !== EntityType::IblockElement
            && ($isImageStep || $hasPlaceholders)
        ) {
            array_unshift($issues, self::issue(
                PipelineValidationCode::ImageEntityUnsupported,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_IMAGE_ENTITY_UNSUPPORTED', $replace),
            ));
        }

        if ($systemImages) {
            $issues[] = self::issue(
                PipelineValidationCode::ImageInSystemPrompt,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_IMAGE_IN_SYSTEM_PROMPT', $replace),
                severity: PipelineValidationSeverity::Warning,
            );
        }

        $model = self::modelOverride($row);
        $target = self::targetField($row);
        $catalogWarned = false;

        if (!$isImageStep) {
            $notText = $model !== '' ? self::checkTextModelOutput($order, $name, $model, $context) : null;
            if ($notText !== null) {
                $issues[] = $notText;
            }
            if ($userImages && $context->providerAcceptsImages === false) {
                
                $issues[] = self::issue(
                    PipelineValidationCode::ProviderImageInputUnsupported,
                    $order,
                    $name,
                    LangMsg::get('PIPELINE_VALIDATOR_PROVIDER_IMAGE_INPUT_UNSUPPORTED', $replace),
                );
            } elseif ($userImages) {
                $textModel = $model !== '' ? $model : (string)$context->defaultTextModel;
                if ($textModel !== '') {
                    foreach (self::checkModel($order, $name, $textModel, false, $context, $catalogWarned) as $issue) {
                        $issues[] = $issue;
                    }
                }
                array_push($issues, ...TextStepImageInputRules::check($order, $name, $row, $userRefs, $context));
            }

            if ($target !== '') {
                $descriptor = self::textTargetFile($target, $context, $usesImages);
                if ($descriptor !== null) {
                    $issues[] = self::issue(
                        PipelineValidationCode::TargetIsFile,
                        $order,
                        $name,
                        LangMsg::get('PIPELINE_VALIDATOR_TARGET_IS_FILE', $replace + ['#FIELD#' => $descriptor]),
                    );
                }
            }

            return $issues;
        }

        $supported = self::checkImageGeneration($order, $name, $context, $catalogWarned, $issues);

        if ($supported) {
            $imageModel = $model !== '' ? $model : $context->defaultImageModel;
            if ($imageModel === '') {
                $issues[] = self::issue(
                    PipelineValidationCode::ImageModelMissing,
                    $order,
                    $name,
                    LangMsg::get('PIPELINE_VALIDATOR_IMAGE_MODEL_MISSING', $replace),
                );
            } elseif ($imageModel !== null) {
                array_push(
                    $issues,
                    ...(self::checkImageModelByConfig($order, $name, $imageModel, $context)
                        ?? self::checkModel($order, $name, $imageModel, true, $context, $catalogWarned)),
                    ...ImageStepModelRules::check($order, $name, $imageModel, $row, $userRefs, $context),
                );
            }
        }

        if ($target !== '') {
            foreach (self::checkImageTarget($order, $name, $target, $row, $context) as $issue) {
                $issues[] = $issue;
            }
        }

        return $issues;
    }

    





    private static function checkTextModelOutput(
        int $order,
        string $name,
        string $model,
        PipelineValidationContext $context,
    ): ?PipelineValidationIssue {
        if (!$context->hasCatalogSource()) {
            return null;
        }
        $info = $context->catalogModel($model);
        if ($info === null || $info->outputModalities === [] || in_array(ModelInfo::MODALITY_TEXT, $info->outputModalities, true)) {
            return null;
        }

        return self::issue(
            PipelineValidationCode::TextModelNotText,
            $order,
            $name,
            LangMsg::get('PIPELINE_VALIDATOR_TEXT_MODEL_NOT_TEXT', ['#STEP#' => $order, '#NAME#' => $name, '#MODEL#' => $model]),
        );
    }

    





    private static function stepOutputCount(int $count, string $model, PipelineValidationContext $context): int
    {
        $model = $model !== '' ? $model : (string)$context->defaultImageModel;
        if ($count <= 1 || $model === '' || !$context->hasCatalogSource()) {
            return $count;
        }
        $info = $context->catalogModel($model);
        $limit = $info !== null ? ImageParamDescriptor::outputLimit($info->imageParams) : null;

        return $limit !== null ? min($count, $limit) : $count;
    }

    




    private static function modelOverride(array $row): string
    {
        return is_string($row['model_override'] ?? null) ? trim((string)$row['model_override']) : '';
    }

    







    private static function checkImageGeneration(
        int $order,
        string $name,
        PipelineValidationContext $context,
        bool &$catalogWarned,
        array &$issues,
    ): bool {
        if ($context->providerType === null) {
            return true;
        }

        $unsupported = !$context->providerGeneratesImages;
        if (!$unsupported && $context->imageByConfig()) {
            
            
            $unsupported = !$context->imageGenerationByConfig;
        } elseif (!$unsupported && $context->hasCatalogSource()) {
            $catalog = $context->catalog();
            if ($catalog === null) {
                $issues[] = self::catalogUnavailable($order, $name);
                $catalogWarned = true;
            } else {
                $unsupported = !self::catalogHasImageModel($catalog);
                
                
                if ($unsupported && $context->catalogUnknown()) {
                    $unsupported = false;
                    $issues[] = self::catalogUnavailable($order, $name);
                    $catalogWarned = true;
                }
            }
        }

        if ($unsupported) {
            $issues[] = self::issue(
                PipelineValidationCode::ImageGenerationUnsupported,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_IMAGE_GENERATION_UNSUPPORTED', ['#STEP#' => $order, '#NAME#' => $name]),
            );
        }

        return !$unsupported;
    }

    




    private static function catalogHasImageModel(array $catalog): bool
    {
        foreach ($catalog as $info) {
            if ($info->outputsImage()) {
                return true;
            }
        }

        return false;
    }

    






    private static function checkImageModelByConfig(int $order, string $name, string $model, PipelineValidationContext $context): ?array
    {
        $byConfig = $context->imageModelByConfig($model);
        if ($byConfig === null) {
            return null;
        }

        return $byConfig ? [] : [self::issue(
            PipelineValidationCode::ImageModelNotImage,
            $order,
            $name,
            LangMsg::get('PIPELINE_VALIDATOR_IMAGE_MODEL_NOT_IMAGE', ['#STEP#' => $order, '#NAME#' => $name, '#MODEL#' => $model]),
        )];
    }

    







    private static function checkModel(
        int $order,
        string $name,
        string $model,
        bool $forImage,
        PipelineValidationContext $context,
        bool &$catalogWarned,
    ): array {
        if (!$context->hasCatalogSource()) {
            return [];
        }

        $replace = ['#STEP#' => $order, '#NAME#' => $name, '#MODEL#' => $model];
        $catalog = $context->catalog();
        if ($catalog === null) {
            if ($catalogWarned) {
                return [];
            }
            $catalogWarned = true;

            return [self::catalogUnavailable($order, $name)];
        }

        $info = $context->catalogModel($model);
        
        
        if ($forImage && ($info === null || !$info->outputsImage()) && $context->catalogUnknown()) {
            if ($catalogWarned) {
                return [];
            }
            $catalogWarned = true;

            return [self::catalogUnavailable($order, $name)];
        }
        if ($info === null) {
            return [self::issue(
                PipelineValidationCode::ModelModalitiesUnknown,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_MODEL_NOT_IN_CATALOG', $replace),
                self::REASON_NOT_IN_CATALOG,
                PipelineValidationSeverity::Warning,
            )];
        }

        $modalities = $forImage ? $info->outputModalities : $info->inputModalities;
        if ($modalities === []) {
            return [self::issue(
                PipelineValidationCode::ModelModalitiesUnknown,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_MODEL_MODALITIES_EMPTY', $replace),
                self::REASON_EMPTY,
                PipelineValidationSeverity::Warning,
            )];
        }

        if (in_array(ModelInfo::MODALITY_IMAGE, $modalities, true)) {
            return [];
        }

        return [$forImage
            ? self::issue(
                PipelineValidationCode::ImageModelNotImage,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_IMAGE_MODEL_NOT_IMAGE', $replace),
            )
            : self::issue(
                PipelineValidationCode::VisionRequired,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_VISION_REQUIRED', $replace),
            )];
    }

    






    private static function checkImageTarget(
        int $order,
        string $name,
        string $target,
        array $row,
        PipelineValidationContext $context,
    ): array {
        $descriptor = ($context->fields() ?? [])[$target] ?? null;
        if ($descriptor === null) {
            return [];
        }

        $replace = ['#STEP#' => $order, '#NAME#' => $name, '#FIELD#' => self::fieldLabel($descriptor)];

        if (!$descriptor->isFile) {
            return [self::issue(
                PipelineValidationCode::TargetNotFile,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_TARGET_NOT_FILE', $replace),
            )];
        }

        if ($descriptor->multiple) {
            return [];
        }

        if (self::writeMode($row) === WriteMode::Append) {
            return [self::issue(
                PipelineValidationCode::AppendSingleTarget,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_APPEND_SINGLE_TARGET', $replace),
            )];
        }

        $count = self::imageCount($row);
        if ($count > 1) {
            return [self::issue(
                PipelineValidationCode::ImageCountSingleTarget,
                $order,
                $name,
                LangMsg::get('PIPELINE_VALIDATOR_IMAGE_COUNT_SINGLE_TARGET', $replace + ['#COUNT#' => $count]),
                severity: PipelineValidationSeverity::Warning,
            )];
        }

        return [];
    }

    




    private static function textTargetFile(string $target, PipelineValidationContext $context, bool $usesImages): ?string
    {
        $fields = $usesImages ? $context->fields() : null;
        if ($fields !== null) {
            $descriptor = $fields[$target] ?? null;

            return $descriptor !== null && $descriptor->isFile ? self::fieldLabel($descriptor) : null;
        }

        return $context->entityType === EntityType::IblockElement && StandardFields::isFile($target) ? $target : null;
    }

    





    private static function checkImageRef(
        int $order,
        string $name,
        string $source,
        string $key,
        array $row,
        PipelineValidationContext $context,
    ): ?PipelineValidationIssue {
        if ($source === StepRefExtractor::IMAGE_SOURCE_STATIC) {
            $count = self::staticImageCount($row);
            $valid = ctype_digit($key) && (int)$key >= 1 && (int)$key <= $count;

            return $valid ? null : self::imageRefInvalid($order, $name, self::REASON_STATIC, $key);
        }

        if ($source === StepRefExtractor::IMAGE_SOURCE_PROP) {
            if (!ctype_digit($key)) {
                return self::imageRefInvalid($order, $name, self::REASON_PROP, $key);
            }
            $fields = $context->fields();
            if ($fields === null) {
                return null;
            }
            $descriptor = $fields[$key] ?? null;
            $valid = $descriptor !== null && $descriptor->isAttribute && $descriptor->isFile;

            return $valid ? null : self::imageRefInvalid($order, $name, self::REASON_PROP, $key);
        }

        $fields = $context->fields();
        if ($fields === null) {
            return null;
        }
        $descriptor = $fields[$key] ?? null;
        $valid = $descriptor !== null && !$descriptor->isAttribute && $descriptor->isFile;

        return $valid ? null : self::imageRefInvalid($order, $name, self::REASON_FIELD, $key);
    }

    private static function imageRefInvalid(int $order, string $name, string $reason, string $key): PipelineValidationIssue
    {
        $phrase = match ($reason) {
            self::REASON_PROP => 'PIPELINE_VALIDATOR_IMAGE_REF_INVALID_PROP',
            self::REASON_STATIC => 'PIPELINE_VALIDATOR_IMAGE_REF_INVALID_STATIC',
            default => 'PIPELINE_VALIDATOR_IMAGE_REF_INVALID_FIELD',
        };

        return self::issue(
            PipelineValidationCode::ImageRefInvalid,
            $order,
            $name,
            LangMsg::get($phrase, ['#STEP#' => $order, '#NAME#' => $name, '#KEY#' => $key]),
            $reason,
        );
    }

    private static function catalogUnavailable(int $order, string $name): PipelineValidationIssue
    {
        return self::issue(
            PipelineValidationCode::ModelCatalogUnavailable,
            $order,
            $name,
            LangMsg::get('PIPELINE_VALIDATOR_MODEL_CATALOG_UNAVAILABLE', ['#STEP#' => $order, '#NAME#' => $name]),
            severity: PipelineValidationSeverity::Warning,
        );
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

    




    private static function rowUsesImages(array $row, StepType $type): bool
    {
        if ($type === StepType::Image) {
            return true;
        }
        foreach (StepRefExtractor::imageRefsFromRow($row) as $ref) {
            if ($ref['source'] !== StepRefExtractor::IMAGE_SOURCE_STEP) {
                return true;
            }
        }

        return false;
    }

    




    private static function stepType(array $row): StepType
    {
        $raw = is_string($row['step_type'] ?? null) ? (string)$row['step_type'] : StepType::Text->value;

        return StepType::tryFrom($raw) ?? StepType::Text;
    }

    




    private static function targetField(array $row): string
    {
        if (array_key_exists('no_write', $row) && PipelineStepRows::isActive($row['no_write'])) {
            return '';
        }

        return is_string($row['target_field'] ?? null) ? (string)$row['target_field'] : '';
    }

    




    private static function writeMode(array $row): WriteMode
    {
        $raw = is_string($row['write_mode'] ?? null) ? (string)$row['write_mode'] : WriteMode::Overwrite->value;

        return WriteMode::tryFrom($raw) ?? WriteMode::Overwrite;
    }

    




    public static function imageCount(array $row): int
    {
        $raw = $row['image_count'] ?? null;
        if (is_int($raw)) {
            $count = $raw;
        } elseif (is_string($raw) && is_numeric($raw)) {
            $count = (int)$raw;
        } else {
            $count = 1;
        }

        return max(1, $count);
    }

    





    private static function staticImageCount(array $row): int
    {
        return count(TextStepImageInputRules::staticImageIds($row));
    }

    private static function fieldLabel(FieldDescriptor $descriptor): string
    {
        $label = trim($descriptor->name);

        return $label !== '' ? $label : $descriptor->id;
    }

    


    private static function resolveStepName(array $row, int $order): string
    {
        $name = is_string($row['name'] ?? null) ? trim((string)$row['name']) : '';
        if ($name !== '') {
            return $name;
        }

        return LangMsg::get('PIPELINE_STEPS_PARSER_DEFAULT_NAME', ['#ORDER#' => (string)$order]);
    }
}
