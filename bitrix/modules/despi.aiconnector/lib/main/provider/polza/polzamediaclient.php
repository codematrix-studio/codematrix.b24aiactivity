<?php


namespace Despi\Aiconnector\Main\Provider\Polza;

use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageParams;
use Despi\Aiconnector\Main\Provider\Image\ImageRawSanitizer;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class PolzaMediaClient
{
    
    public const ENDPOINT = 'https://polza.ai/api/v1/media';

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    
    public const POLL_INTERVAL = 5;

    




    public const PAYLOAD_INPUTS = 'inputs';

    
    private const RESERVED_INPUT_KEYS = ['prompt', 'callBackUrl', ...ImageParamDescriptor::LIMIT_KEYS];

    
    private const MIME_BY_EXTENSION = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    













    public static function buildRequestBody(ImageRequest $request, string $model, array $modelParams): array
    {
        self::assertInputsAccepted($request, $model, $modelParams);
        $input = ['prompt' => ImageParamDescriptor::joinPrompt($request->systemPrompt, $request->prompt)];

        $images = [];
        foreach ($request->inputImages() as $image) {
            try {
                $images[] = ['type' => 'base64', 'data' => $image->toDataUrl()];
            } catch (\LogicException $e) {
                throw new ProviderException(0, $e->getMessage(), ProviderErrorScope::StepFatal, $e);
            }
        }
        if ($images !== []) {
            $input[ImageParamDescriptor::KEY_INPUTS] = $images;
        }

        $known = [];
        foreach ($modelParams as $param) {
            $known[$param['key']] = $param;
        }

        $maxImages = $known[ImageParamDescriptor::KEY_MAX_IMAGES] ?? null;
        if ($request->count > 1 && $maxImages !== null) {
            $input[ImageParamDescriptor::KEY_MAX_IMAGES] = $maxImages['max'] !== null
                ? max(1, min($request->count, $maxImages['max']))
                : $request->count;
        }

        foreach ($request->params->toArray() as $key => $value) {
            if (in_array($key, self::RESERVED_INPUT_KEYS, true)) {
                continue;
            }
            if ($key === ImageParams::KEY_SIZE && !isset($known[ImageParams::KEY_SIZE])) {
                continue;
            }
            $input[$key] = $value;
        }

        
        
        foreach ($known as $key => $param) {
            if (!$param['required'] || in_array($key, self::RESERVED_INPUT_KEYS, true)) {
                continue;
            }
            if (self::isBlank($param['default']) || !self::isBlank($input[$key] ?? null)) {
                continue;
            }
            $input[$key] = $param['default'];
        }

        return ['model' => $model, 'async' => true, 'input' => $input];
    }

    






    public static function operationPayload(ImageRequest $request, array $modelParams): array
    {
        unset($modelParams);

        return ['kind' => 'image', 'count' => $request->count];
    }

    






    public static function inputsDetails(array $payload): array
    {
        $inputs = $payload[self::PAYLOAD_INPUTS] ?? null;
        if (!is_array($inputs) || !is_int($inputs['sent'] ?? null) || !is_int($inputs['total'] ?? null)) {
            return [];
        }

        return ['inputs_sent' => $inputs['sent'], 'inputs_total' => $inputs['total']];
    }

    






    public static function inputLimit(array $modelParams): ?int
    {
        return $modelParams === [] ? null : ImageParamDescriptor::inputLimit($modelParams);
    }

    






    public static function assertInputsAccepted(ImageRequest $request, string $model, array $modelParams): void
    {
        $count = count($request->inputImages());
        if ($count > 0 && self::inputLimit($modelParams) === 0) {
            throw new ProviderException(
                0,
                LangMsg::get('PROVIDER_IMAGE_REFERENCES_MODEL_UNSUPPORTED', ['#MODEL#' => $model, '#COUNT#' => (string)$count]),
                ProviderErrorScope::StepFatal,
            );
        }
    }

    


    private static function isBlank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    




    public static function statusOf(array $response): string
    {
        $status = $response['status'] ?? null;

        return is_string($status) ? strtolower(trim($status)) : '';
    }

    




    public static function operationId(array $response): string
    {
        $id = $response['id'] ?? null;
        if (is_int($id)) {
            return (string)$id;
        }

        return is_string($id) ? trim($id) : '';
    }

    







    public static function extractImages(array $response): array
    {
        $data = $response['data'] ?? null;
        if (is_string($data) || (is_array($data) && !array_is_list($data))) {
            $data = [$data];
        }
        if (!is_array($data)) {
            return [];
        }

        $media = [];
        foreach ($data as $item) {
            $url = is_string($item) ? $item : (is_array($item) && is_string($item['url'] ?? null) ? $item['url'] : '');
            $url = trim($url);
            if (!self::isHttpUrl($url)) {
                continue;
            }

            $entry = ['kind' => 'image', 'url' => $url, 'mime' => self::mimeByUrl($url)];
            if (is_array($item) && is_string($item['revised_prompt'] ?? null) && $item['revised_prompt'] !== '') {
                $entry['revised_prompt'] = $item['revised_prompt'];
            }
            $media[] = $entry;
        }

        return $media;
    }

    private static function isHttpUrl(string $url): bool
    {
        return preg_match('~^https?://[^\s/]+~i', $url) === 1;
    }

    


    public static function mimeByUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path)) {
            return '';
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return self::MIME_BY_EXTENSION[$extension] ?? '';
    }

    






    public static function normalizeCatalogParams(mixed $parameters): array
    {
        return PolzaCatalogParams::normalize($parameters);
    }
}
