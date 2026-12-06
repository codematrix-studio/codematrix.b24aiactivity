<?php


namespace Despi\Aiconnector\Main\Provider\Yandex;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageParams;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;
use Despi\Aiconnector\Main\Provider\Image\OpenaiImagesApi;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class YandexImageClient
{
    
    public const ENDPOINT_PATH = OpenaiImagesApi::GENERATIONS_PATH;

    
    public const MODEL_URI_SCHEME = 'art://';

    





    public const KNOWN_MODELS = ['aliceai-image-art-3.0'];

    
    public const PROMPT_MAX_LENGTH = 500;

    




    public const SIZES = ['1024x1024', '1536x1024', '1024x1536', 'auto'];

    public const DEFAULT_SIZE = 'auto';

    
    public const PRICE_PER_REQUEST = '2.23';

    public const PRICE_CURRENCY = 'RUB';

    




    public const MODERATION_CODES = OpenaiImagesApi::MODERATION_CODES;

    



    public static function isKnownImageModel(string $model): bool
    {
        $model = trim($model);
        if (str_starts_with($model, self::MODEL_URI_SCHEME)) {
            return true;
        }

        return in_array(self::baseName($model), self::KNOWN_MODELS, true);
    }

    


    public static function baseName(string $model): string
    {
        $model = trim($model);
        $slash = strpos($model, '/');

        return $slash === false ? $model : substr($model, 0, $slash);
    }

    




    public static function shortModelId(string $model, string $scheme = self::MODEL_URI_SCHEME): string
    {
        $model = trim($model);
        if (!str_starts_with($model, $scheme)) {
            return $model;
        }

        $rest = substr($model, strlen($scheme));
        $slash = strpos($rest, '/');

        return $slash === false ? '' : trim(substr($rest, $slash + 1));
    }

    


    public static function modelUri(string $folderId, string $model): string
    {
        $model = trim($model);
        if (str_starts_with($model, self::MODEL_URI_SCHEME)) {
            return $model;
        }

        return self::MODEL_URI_SCHEME . $folderId . '/' . ltrim($model, '/');
    }

    




    public static function describeParams(): array
    {
        return [
            new ImageParamDescriptor(
                key: ImageParams::KEY_SIZE,
                type: ImageParamDescriptor::TYPE_ENUM,
                values: self::SIZES,
                default: self::DEFAULT_SIZE,
            ),
        ];
    }

    







    public static function catalogParams(): array
    {
        $params = array_map(static fn(ImageParamDescriptor $d): array => $d->toArray(), self::describeParams());
        array_push($params, ...ImageParamDescriptor::singleOutputNoInputs());
        $params[] = (new ImageParamDescriptor(key: ImageParamDescriptor::KEY_PROMPT_MAX_LENGTH, type: ImageParamDescriptor::TYPE_INT, min: 1, max: self::PROMPT_MAX_LENGTH))->toArray();

        return $params;
    }

    


    public static function buildModelInfo(string $id, string $ownedBy = ''): ModelInfo
    {
        return new ModelInfo(
            id: $id,
            name: $id,
            ownedBy: $ownedBy,
            currency: self::PRICE_CURRENCY,
            inputModalities: [ModelInfo::MODALITY_TEXT],
            outputModalities: [ModelInfo::MODALITY_IMAGE],
            imagePrice: self::PRICE_PER_REQUEST,
            imageParams: self::catalogParams(),
        );
    }

    



    public static function composePrompt(ImageRequest $request): string
    {
        return ImageParamDescriptor::joinPrompt($request->systemPrompt, $request->prompt);
    }

    







    public static function buildRequestBody(ImageRequest $request, string $modelUri): array
    {
        if ($request->hasInputImages()) {
            throw new ProviderException(0, LangMsg::get('YANDEX_IMAGE_CLIENT_INPUT_IMAGES_UNSUPPORTED'), ProviderErrorScope::StepFatal);
        }

        $prompt = self::composePrompt($request);
        if ($prompt === '') {
            throw new ProviderException(0, LangMsg::get('YANDEX_IMAGE_CLIENT_PROMPT_EMPTY'), ProviderErrorScope::StepFatal);
        }

        $length = mb_strlen($prompt);
        if ($length > self::PROMPT_MAX_LENGTH) {
            throw new ProviderException(0, LangMsg::get('YANDEX_IMAGE_CLIENT_PROMPT_TOO_LONG', [
                '#LENGTH#' => (string)$length,
                '#LIMIT#' => (string)self::PROMPT_MAX_LENGTH,
            ]), ProviderErrorScope::StepFatal);
        }

        $size = strtolower(trim($request->params->size));

        return OpenaiImagesApi::buildBody($modelUri, $prompt, in_array($size, self::SIZES, true) ? $size : '');
    }

    








    public static function parseResponse(array $response, string $model): ProviderResponse
    {
        $media = OpenaiImagesApi::extractMedia($response);

        return OpenaiImagesApi::toProviderResponse(
            $response,
            self::shortModelId($model),
            $media,
            self::PRICE_PER_REQUEST,
            self::PRICE_CURRENCY,
        );
    }

    


    public static function detectMime(string $base64, string $outputFormat = ''): string
    {
        return OpenaiImagesApi::detectMime($base64, $outputFormat);
    }

    





    public static function moderationReason(array $errorBody): ?string
    {
        return OpenaiImagesApi::moderationReason($errorBody);
    }
}
