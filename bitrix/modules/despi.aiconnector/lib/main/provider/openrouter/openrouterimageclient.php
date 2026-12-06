<?php


namespace Despi\Aiconnector\Main\Provider\Openrouter;

use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageParams;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class OpenrouterImageClient
{
    
    public const ENDPOINT = 'https://openrouter.ai/api/v1/images';

    
    public const MODELS_ENDPOINT = 'https://openrouter.ai/api/v1/images/models';

    
    public const MAX_COUNT = 10;

    
    public const MAX_INPUT_REFERENCES = 16;

    
    public const PARAM_COUNT = 'n';

    
    public const PARAM_INPUT_REFERENCES = 'input_references';

    
    public const FORMAT_SVG = 'svg';

    
    private const RESERVED_BODY_KEYS = [
        'model', 'prompt', self::PARAM_COUNT, self::PARAM_INPUT_REFERENCES, 'stream',
        ...ImageParamDescriptor::LIMIT_KEYS,
    ];

    
    private const TRUE_STRINGS = ['1', 'true', 'y', 'yes'];

    
    private const FALSE_STRINGS = ['0', 'false', 'n', 'no', ''];

    













    public static function buildRequestBody(ImageRequest $request, string $model, array $modelParams): array
    {
        $body = ['model' => $model, 'prompt' => ImageParamDescriptor::joinPrompt($request->systemPrompt, $request->prompt)];

        $references = self::inputReferences($request, $model, $modelParams);
        if ($references !== []) {
            $body[self::PARAM_INPUT_REFERENCES] = $references;
        }

        $count = self::outputCount($request->count, $modelParams);
        if ($count > 1) {
            $body[self::PARAM_COUNT] = $count;
        }

        return array_merge($body, self::stepParams($request->params, $modelParams));
    }

    




    public static function requireModel(string $model): string
    {
        if ($model === '') {
            throw new ProviderException(0, LangMsg::get('OPENROUTER_PROVIDER_IMAGE_MODEL_MISSING'), ProviderErrorScope::StepFatal);
        }

        return $model;
    }

    





    public static function outputCount(int $requested, array $modelParams): int
    {
        $limit = ImageParamDescriptor::outputLimit($modelParams) ?? self::MAX_COUNT;

        return max(1, min($requested, $limit, self::MAX_COUNT));
    }

    






    public static function inputLimit(array $modelParams): ?int
    {
        return $modelParams === [] ? null : ImageParamDescriptor::inputLimit($modelParams);
    }

    








    private static function inputReferences(ImageRequest $request, string $model, array $modelParams): array
    {
        $limit = self::inputLimit($modelParams);
        $count = count($request->inputImages());
        if ($count > 0 && $limit === 0) {
            throw new ProviderException(
                0,
                LangMsg::get('PROVIDER_IMAGE_REFERENCES_MODEL_UNSUPPORTED', ['#MODEL#' => $model, '#COUNT#' => (string)$count]),
                ProviderErrorScope::StepFatal,
            );
        }

        $references = [];
        foreach ($request->inputImages() as $image) {
            try {
                $references[] = ['type' => 'image_url', 'image_url' => ['url' => $image->toDataUrl()]];
            } catch (\LogicException $e) {
                throw new ProviderException(0, $e->getMessage(), ProviderErrorScope::StepFatal, $e);
            }
        }

        return $references;
    }

    






    private static function stepParams(ImageParams $params, array $modelParams): array
    {
        $types = [];
        foreach ($modelParams as $param) {
            $types[$param['key']] = $param['type'];
        }

        $result = [];
        foreach ($params->toArray() as $key => $value) {
            if (self::isSkippedParam($key, $value, $types)) {
                continue;
            }
            $result[$key] = self::coerce($value, $types[$key] ?? '');
        }

        return $result;
    }

    


    private static function isSkippedParam(string $key, mixed $value, array $types): bool
    {
        if (in_array($key, self::RESERVED_BODY_KEYS, true)) {
            return true;
        }
        if ($key === ImageParams::KEY_SIZE) {
            return !isset($types[ImageParams::KEY_SIZE]);
        }

        return $key === ImageParams::KEY_OUTPUT_FORMAT && is_string($value) && strtolower($value) === self::FORMAT_SVG;
    }

    



    private static function coerce(mixed $value, string $type): mixed
    {
        if ($type === ImageParamDescriptor::TYPE_INT && is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            return (int)trim($value);
        }
        if ($type === ImageParamDescriptor::TYPE_BOOL && (is_string($value) || is_int($value))) {
            return self::boolValue(strtolower(trim((string)$value))) ?? $value;
        }

        return $value;
    }

    private static function boolValue(string $normalized): ?bool
    {
        if (in_array($normalized, self::TRUE_STRINGS, true)) {
            return true;
        }

        return in_array($normalized, self::FALSE_STRINGS, true) ? false : null;
    }
}
