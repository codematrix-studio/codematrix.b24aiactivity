<?php


namespace Despi\Aiconnector\Main\Provider\OpenAICompatible;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Enum\OpenaiCompatibleImageMode;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageParams;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;
use Despi\Aiconnector\Main\Provider\Image\OpenaiImagesApi;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class OpenaiCompatibleImageClient
{
    
    public const IMAGES_API_MAX_PER_CALL = 10;

    




    public const MAX_IMAGES_PER_STEP = 10;

    



    public const IMAGES_API_MAX_INPUTS = 1;

    
    public const EDIT_IMAGE_FIELD = 'image';

    
    public const RESERVED_EXTRA_KEYS = ['model', 'prompt', 'messages', 'image', 'mask'];

    
    private const MIME_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    
    public const RETRY_DROPPED_KEYS = ['n', 'response_format'];

    
    public const CHAT_MODALITIES = [ModelInfo::MODALITY_IMAGE, ModelInfo::MODALITY_TEXT];

    




    public static function isConfigured(OpenaiCompatibleImageMode $mode, ModelMaskList $masks): bool
    {
        return $mode !== OpenaiCompatibleImageMode::None && $masks->masks() !== [];
    }

    



    public static function isImageModel(OpenaiCompatibleImageMode $mode, ModelMaskList $masks, string $modelId): bool
    {
        return $mode !== OpenaiCompatibleImageMode::None && $masks->matches($modelId);
    }

    





    public static function catalogModel(ModelInfo $model, OpenaiCompatibleImageMode $mode): ModelInfo
    {
        if ($mode === OpenaiCompatibleImageMode::None) {
            return $model;
        }

        $chat = $mode === OpenaiCompatibleImageMode::Chat;
        $acceptsInputs = $chat || self::maxInputs($model->id) > 0;

        return new ModelInfo(
            id: $model->id,
            name: $model->name,
            ownedBy: $model->ownedBy,
            promptPrice: $model->promptPrice,
            completionPrice: $model->completionPrice,
            currency: $model->currency,
            supportedParameters: $model->supportedParameters,
            supportsReasoning: $model->supportsReasoning,
            reasoningControls: $model->reasoningControls,
            inputModalities: $acceptsInputs ? [ModelInfo::MODALITY_TEXT, ModelInfo::MODALITY_IMAGE] : [ModelInfo::MODALITY_TEXT],
            outputModalities: $chat ? self::CHAT_MODALITIES : [ModelInfo::MODALITY_IMAGE],
            imagePrice: $model->imagePrice,
            imageParams: self::catalogParams($mode, $model->id),
        );
    }

    



    public static function withoutImageOutput(ModelInfo $model): ModelInfo
    {
        if (!$model->outputsImage()) {
            return $model;
        }

        return new ModelInfo(
            id: $model->id,
            name: $model->name,
            ownedBy: $model->ownedBy,
            promptPrice: $model->promptPrice,
            completionPrice: $model->completionPrice,
            currency: $model->currency,
            supportedParameters: $model->supportedParameters,
            supportsReasoning: $model->supportsReasoning,
            reasoningControls: $model->reasoningControls,
            inputModalities: $model->inputModalities,
            outputModalities: array_values(array_diff($model->outputModalities, [ModelInfo::MODALITY_IMAGE])),
            imagePrice: '',
            imageParams: [],
        );
    }

    







    public static function catalogParams(OpenaiCompatibleImageMode $mode, string $modelId = ''): array
    {
        if ($mode === OpenaiCompatibleImageMode::None) {
            return [];
        }

        $params = array_map(static fn(ImageParamDescriptor $d): array => $d->toArray(), self::describeParams($mode, $modelId));
        $inputsMax = $mode === OpenaiCompatibleImageMode::Chat ? null : self::maxInputs($modelId);
        $params[] = (new ImageParamDescriptor(key: ImageParamDescriptor::KEY_INPUTS, type: ImageParamDescriptor::TYPE_INT, min: 0, max: $inputsMax))->toArray();
        $params[] = (new ImageParamDescriptor(key: ImageParamDescriptor::KEY_MAX_IMAGES, type: ImageParamDescriptor::TYPE_INT, min: 1, max: self::MAX_IMAGES_PER_STEP))->toArray();

        return $params;
    }

    






    public static function describeParams(OpenaiCompatibleImageMode $mode, string $modelId = ''): array
    {
        if ($mode !== OpenaiCompatibleImageMode::ImagesApi) {
            return [];
        }

        $family = OpenaiImageModels::family($modelId);
        if ($family !== null) {
            return OpenaiImageModels::describeParams($family);
        }

        return [new ImageParamDescriptor(key: ImageParams::KEY_SIZE, type: ImageParamDescriptor::TYPE_STRING)];
    }

    



    public static function stepCount(int $requested): int
    {
        return min(max(1, $requested), self::MAX_IMAGES_PER_STEP);
    }

    


    public static function maxPerCall(string $modelId): int
    {
        $family = OpenaiImageModels::family($modelId);

        return $family !== null ? OpenaiImageModels::maxPerCall($family) : self::IMAGES_API_MAX_PER_CALL;
    }

    


    public static function maxInputs(string $modelId): int
    {
        $family = OpenaiImageModels::family($modelId);

        return $family !== null ? OpenaiImageModels::maxInputs($family) : self::IMAGES_API_MAX_INPUTS;
    }

    







    public static function inputMimes(OpenaiCompatibleImageMode $mode, string $modelId): ?array
    {
        if ($mode !== OpenaiCompatibleImageMode::ImagesApi) {
            return null;
        }
        $family = OpenaiImageModels::family($modelId);

        return $family !== null ? OpenaiImageModels::inputMimes($family) : null;
    }

    





    public static function stepParams(ImageParams $params, string $modelId): array
    {
        $values = $params->toArray();
        $result = [];
        foreach (self::describeParams(OpenaiCompatibleImageMode::ImagesApi, $modelId) as $descriptor) {
            if (!array_key_exists($descriptor->key, $values)) {
                continue;
            }
            $value = $values[$descriptor->key];
            if ($descriptor->type === ImageParamDescriptor::TYPE_INT && is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
                $value = (int)trim($value);
            }
            $result[$descriptor->key] = $value;
        }

        return $result;
    }

    




    public static function requirePrompt(ImageRequest $request): string
    {
        $prompt = ImageParamDescriptor::joinPrompt($request->systemPrompt, $request->prompt);
        if ($prompt === '') {
            throw new ProviderException(0, LangMsg::get('OPENAI_COMPATIBLE_PROVIDER_IMAGE_PROMPT_EMPTY'), ProviderErrorScope::StepFatal);
        }

        return $prompt;
    }

    









    public static function imagesApiInput(ImageRequest $request, string $modelId = ''): ?array
    {
        $inputs = $request->inputImages();
        $count = count($inputs);
        $limit = self::maxInputs($modelId);
        if ($count > 0 && $limit === 0) {
            throw new ProviderException(
                0,
                LangMsg::get('PROVIDER_IMAGE_REFERENCES_MODEL_UNSUPPORTED', ['#MODEL#' => $modelId, '#COUNT#' => (string)$count]),
                ProviderErrorScope::StepFatal,
            );
        }
        if ($count > $limit) {
            throw new ProviderException(
                0,
                LangMsg::get('PROVIDER_IMAGE_INPUT_TOO_MANY', ['#COUNT#' => $count, '#LIMIT#' => $limit]),
                ProviderErrorScope::StepFatal,
            );
        }

        $image = $inputs[0] ?? null;
        if ($image === null) {
            return null;
        }

        $bytes = $image->isResolved() ? base64_decode($image->base64, true) : false;
        if (!is_string($bytes) || $bytes === '') {
            throw new ProviderException(0, LangMsg::get('OPENAI_COMPATIBLE_PROVIDER_IMAGE_INPUT_NOT_READY'), ProviderErrorScope::StepFatal);
        }

        return [$bytes, $image->mime];
    }

    









    public static function imagesBody(string $model, string $prompt, array $params, int $count, array $extra, bool $full = true): array
    {
        $size = $params[ImageParams::KEY_SIZE] ?? '';
        $family = OpenaiImageModels::family($model);
        $body = OpenaiImagesApi::buildBody(
            $model,
            $prompt,
            is_string($size) ? $size : '',
            $full ? max(1, $count) : 0,
            $full && ($family === null || OpenaiImageModels::sendsResponseFormat($family)) ? OpenaiImagesApi::RESPONSE_FORMAT_B64 : '',
        );

        unset($params[ImageParams::KEY_SIZE]);
        foreach (self::filterExtra($params, self::RETRY_DROPPED_KEYS) as $key => $value) {
            $body[$key] ??= $value;
        }

        return $body + self::filterExtra($extra, $full ? [] : self::RETRY_DROPPED_KEYS);
    }

    









    public static function editFields(string $model, string $prompt, array $params, int $count, array $extra, string $imageBytes, string $imageMime, bool $full = true): array
    {
        $fields = [];
        foreach (self::imagesBody($model, $prompt, $params, $count, $extra, $full) as $key => $value) {
            $text = self::formValue($value);
            if ($text !== null) {
                $fields[$key] = $text;
            }
        }

        $mime = strtolower(trim($imageMime));
        $fields[self::EDIT_IMAGE_FIELD] = [
            'content' => $imageBytes,
            'filename' => 'image.' . (self::MIME_EXTENSIONS[$mime] ?? 'png'),
            'contentType' => $mime !== '' ? $mime : 'application/octet-stream',
        ];

        return $fields;
    }

    


    private static function formValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_string($value) || is_int($value) || is_float($value)) {
            return (string)$value;
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($json) ? $json : null;
    }

    







    public static function chatBody(string $model, array $messages, array $extra): array
    {
        $body = ['model' => $model, 'messages' => $messages, 'modalities' => self::CHAT_MODALITIES];

        return $body + self::filterExtra($extra);
    }

    




    private static function filterExtra(array $extra, array $dropped = []): array
    {
        $result = [];
        foreach ($extra as $key => $value) {
            $key = (string)$key;
            if ($key === '' || in_array($key, self::RESERVED_EXTRA_KEYS, true) || in_array($key, $dropped, true)) {
                continue;
            }
            $result[$key] = $value;
        }

        return $result;
    }
}
