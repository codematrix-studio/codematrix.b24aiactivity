<?php


namespace Despi\Aiconnector\Main\Provider\Openrouter;

use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\TokenUsage;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\Image\ImageModerationRefusal;
use Despi\Aiconnector\Main\Provider\Image\ImageRawSanitizer;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class OpenrouterImageResponse
{

    
    private const SVG_MIME = 'image/svg+xml';

    








    public static function extractImages(array $response): array
    {
        $data = $response['data'] ?? null;
        if (!is_array($data)) {
            return [];
        }
        if (!array_is_list($data)) {
            $data = [$data];
        }

        $media = [];
        foreach ($data as $item) {
            $entry = is_array($item) ? self::mediaEntry($item) : null;
            if ($entry !== null) {
                $media[] = $entry;
            }
        }

        return $media;
    }

    





    private static function mediaEntry(array $item): ?array
    {
        $mediaType = is_string($item['media_type'] ?? null) ? strtolower(trim($item['media_type'])) : '';
        if (str_contains($mediaType, OpenrouterImageClient::FORMAT_SVG)) {
            return null;
        }

        $entry = self::payloadEntry($item, $mediaType);
        if ($entry === null) {
            return null;
        }

        if (is_string($item['revised_prompt'] ?? null) && $item['revised_prompt'] !== '') {
            $entry['revised_prompt'] = $item['revised_prompt'];
        }

        return $entry;
    }

    



    private static function payloadEntry(array $item, string $mediaType): ?array
    {
        $base64 = is_string($item['b64_json'] ?? null) ? self::stripDataUri($item['b64_json']) : '';
        if ($base64 !== '') {
            $mime = self::detectMime($mediaType, $base64);

            return $mime === self::SVG_MIME ? null : ['kind' => 'image', 'base64' => $base64, 'mime' => $mime];
        }

        $url = is_string($item['url'] ?? null) ? trim($item['url']) : '';

        return preg_match('~^https?://[^\s/]+~i', $url) === 1
            ? ['kind' => 'image', 'url' => $url, 'mime' => $mediaType]
            : null;
    }

    



    public static function detectMime(string $mediaType, string $base64): string
    {
        $mediaType = strtolower(trim($mediaType));
        if (preg_match('~^image/[a-z0-9.+-]+$~', $mediaType) === 1) {
            return $mediaType === 'image/jpg' ? 'image/jpeg' : $mediaType;
        }

        return self::sniffMime(base64_decode(substr(preg_replace('/\s+/', '', $base64) ?? '', 0, 24), false));
    }

    private static function sniffMime(string $head): string
    {
        $text = ltrim($head);

        return match (true) {
            $head === '' => '',
            str_starts_with($head, "\x89PNG") => 'image/png',
            str_starts_with($head, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' => 'image/webp',
            str_starts_with($head, 'GIF87a'), str_starts_with($head, 'GIF89a') => 'image/gif',
            str_starts_with($text, '<svg'), str_starts_with($text, '<?xml') => self::SVG_MIME,
            default => '',
        };
    }

    
    private static function stripDataUri(string $value): string
    {
        $value = trim($value);
        if (preg_match('~^data:[^,]*;base64,~i', $value, $m) === 1) {
            return substr($value, strlen($m[0]));
        }

        return $value;
    }

    






    public static function bodyError(array $response): ?array
    {
        $error = $response['error'] ?? null;
        if (is_string($error) && trim($error) !== '') {
            return ['code' => '', 'message' => trim($error), 'moderation' => false];
        }
        if (!is_array($error) || $error === []) {
            return null;
        }

        $code = self::errorCode($error['code'] ?? '');
        $message = is_string($error['message'] ?? null) ? trim($error['message']) : '';
        $reasons = self::errorReasons($error['metadata'] ?? null);
        if ($reasons !== []) {
            $message = trim($message . ($message !== '' ? ': ' : '') . implode(', ', $reasons));
        }

        return ['code' => $code, 'message' => $message, 'moderation' => self::isModeration($code) || $reasons !== []];
    }

    


    private static function errorCode(mixed $code): string|int
    {
        if (is_string($code) && preg_match('/^\d+$/', $code) === 1) {
            return (int)$code;
        }

        return is_int($code) || is_string($code) ? $code : '';
    }

    




    private static function errorReasons(mixed $metadata): array
    {
        if (!is_array($metadata) || !is_array($metadata['reasons'] ?? null)) {
            return [];
        }

        $reasons = [];
        foreach ($metadata['reasons'] as $reason) {
            if (is_string($reason) && trim($reason) !== '') {
                $reasons[] = trim($reason);
            }
        }

        return $reasons;
    }

    private static function isModeration(string|int $code): bool
    {
        return $code === 403 || ImageModerationRefusal::isModerationCode($code);
    }

    







    public static function httpError(ProviderException $e, array $body = []): ProviderException
    {
        if ($e->httpStatus !== 400 && $e->httpStatus !== 403) {
            return $e;
        }
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $reasons = self::errorReasons($error['metadata'] ?? null);
        if ($reasons === []
            && !ImageModerationRefusal::isModerationCode($error['code'] ?? null)
            && !ImageModerationRefusal::isModerationCode($error['type'] ?? null)
        ) {
            
            return $e;
        }
        $parsed = self::bodyError($body);

        return ImageModerationRefusal::exception($parsed !== null && $parsed['message'] !== '' ? $parsed['message'] : $e->providerMessage, $e->httpStatus);
    }

    









    public static function assertNoBodyError(array $response, array $media, \Closure $classify): void
    {
        $error = $media === [] ? self::bodyError($response) : null;
        if ($error === null) {
            return;
        }
        if ($error['moderation']) {
            throw ImageModerationRefusal::exception($error['message']);
        }

        $message = LangMsg::get('OPENROUTER_PROVIDER_IMAGE_BODY_ERROR', [
            '#ERROR#' => $error['message'] !== '' ? $error['message'] : (string)$error['code'],
        ]);
        $scope = is_int($error['code']) && $error['code'] >= 400 ? $classify($error['code']) : ProviderErrorScope::Retryable;

        throw new ProviderException(0, $message, $scope);
    }

    







    public static function toProviderResponse(array $response, string $model, array $media, array $cost, TokenUsage $usage): ProviderResponse
    {
        
        $raw = ImageRawSanitizer::sanitize($response);
        $responseModel = $response['model'] ?? null;
        $id = $response['id'] ?? null;

        return new ProviderResponse(
            content: '',
            tokenUsage: $usage,
            model: is_string($responseModel) && $responseModel !== '' ? $responseModel : $model,
            raw: $raw,
            generationId: is_string($id) ? $id : '',
            cost: $cost['cost'],
            costCurrency: $cost['currency'],
            costDetails: $cost['details'],
            outputMedia: $media,
        );
    }

}
