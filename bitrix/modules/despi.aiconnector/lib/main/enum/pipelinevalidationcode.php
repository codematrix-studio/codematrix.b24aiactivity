<?php


namespace Despi\Aiconnector\Main\Enum;

enum PipelineValidationCode: string
{
    case EmptyPrompt = 'empty_prompt';
    case InactiveDependency = 'inactive_dependency';
    case MissingDependency = 'missing_dependency';
    case VisionRequired = 'vision_required';
    case ModelModalitiesUnknown = 'model_modalities_unknown';
    case ModelCatalogUnavailable = 'model_catalog_unavailable';
    case ImageGenerationUnsupported = 'image_generation_unsupported';
    case ImageModelMissing = 'image_model_missing';
    case ImageModelNotImage = 'image_model_not_image';
    case TargetNotFile = 'target_not_file';
    case TargetIsFile = 'target_is_file';
    case AppendSingleTarget = 'append_single_target';
    case ImageCountSingleTarget = 'image_count_single_target';
    case ImageRefInvalid = 'image_ref_invalid';
    case ImageInSystemPrompt = 'image_in_system_prompt';
    case ImageEntityUnsupported = 'image_entity_unsupported';
    case ImageParamRequired = 'image_param_required';
    case ImageParamUnsupported = 'image_param_unsupported';
    case ProviderImageInputUnsupported = 'provider_image_input_unsupported';
    case ImageInputsUnsupported = 'image_inputs_unsupported';
    case ImageInputsExceeded = 'image_inputs_exceeded';
    case ImageInputsMayExceed = 'image_inputs_may_exceed';
    case ImagePromptTooLong = 'image_prompt_too_long';
    case ProviderImageInputsExceeded = 'provider_image_inputs_exceeded';
    case ProviderImageInputsMayExceed = 'provider_image_inputs_may_exceed';
    case ImageInputFormatUnsupported = 'image_input_format_unsupported';
    case ImageCountExceedsModel = 'image_count_exceeds_model';
    case ImageInputsTooFew = 'image_inputs_too_few';
    case TextModelNotText = 'text_model_not_text';
}
