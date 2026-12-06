<?php


namespace Despi\Aiconnector\Main\Provider\Image;

use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\TokenUsage;

final class OpenaiImagesApi
{
    
    public const GENERATIONS_PATH = '/images/generations';

    
    public const EDITS_PATH = '/images/edits';

    
    public const RESPONSE_FORMAT_B64 = 'b64_json';

    




    public const MODERATION_CODES = ImageModerationRefusal::MODERATION_CODES;

    
    private const FORMAT_MIME = [
        'png' => 'image/png',
        'jpeg' => 'image/jpeg',
        'jpg' => 'image/jpeg',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
    ];

    





    public static function buildBody(string $model, string $prompt, string $size = '', int $count = 0, string $responseFormat = ''): array
    {
        $body = ['model' => $model, 'prompt' => $prompt];

        $size = trim($size);
        if ($size !== '') {
            $body['size'] = $size;
        }
        if ($count > 0) {
            $body['n'] = $count;
        }
        $responseFormat = trim($responseFormat);
        if ($responseFormat !== '') {
            $body['response_format'] = $responseFormat;
        }

        return $body;
    }

    







    public static function extractMedia(array $response): array
    {
        $format = is_string($response['output_format'] ?? null) ? $response['output_format'] : '';
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        $media = [];
        foreach ($data as $item) {
            $entry = is_array($item) ? self::mediaItem($item, $format) : null;
            if ($entry !== null) {
                $media[] = $entry;
            }
        }

        return $media;
    }

    




    public static function tokenUsage(array $response): TokenUsage
    {
        $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];

        return new TokenUsage(
            is_numeric($usage['input_tokens'] ?? null) ? (int)$usage['input_tokens'] : 0,
            is_numeric($usage['output_tokens'] ?? null) ? (int)$usage['output_tokens'] : 0,
        );
    }

    





    public static function toProviderResponse(array $response, string $model, array $media, string $cost = '', string $costCurrency = ''): ProviderResponse
    {
        
        $raw = ImageRawSanitizer::sanitize($response);

        return new ProviderResponse(
            content: '',
            tokenUsage: self::tokenUsage($response),
            model: $model,
            raw: $raw,
            cost: $cost,
            costCurrency: $costCurrency,
            outputMedia: $media,
        );
    }

    


    public static function mimeForFormat(string $outputFormat): string
    {
        return self::FORMAT_MIME[strtolower(trim($outputFormat))] ?? '';
    }

    




    public static function detectMime(string $base64, string $outputFormat = ''): string
    {
        $clean = (string)preg_replace('/\s+/', '', $base64);
        if (str_starts_with($clean, 'data:')) {
            $comma = strpos($clean, ',');
            $clean = $comma === false ? '' : substr($clean, $comma + 1);
        }

        $head = base64_decode(substr($clean, 0, 16), true);
        if (is_string($head)) {
            if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
                return 'image/png';
            }
            if (str_starts_with($head, "\xFF\xD8\xFF")) {
                return 'image/jpeg';
            }
            if (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') {
                return 'image/webp';
            }
            if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) {
                return 'image/gif';
            }
        }

        return self::mimeForFormat($outputFormat);
    }

    






    public static function moderationReason(array $errorBody): ?string
    {
        $error = $errorBody['error'] ?? null;
        if (!is_array($error)) {
            return null;
        }

        foreach (['code', 'type'] as $field) {
            if (ImageModerationRefusal::isModerationCode($error[$field] ?? null)) {
                return is_string($error['message'] ?? null) ? trim($error['message']) : '';
            }
        }

        return null;
    }

    



    private static function mediaItem(array $item, string $format): ?array
    {
        $base64 = is_string($item['b64_json'] ?? null) ? trim($item['b64_json']) : '';
        $url = is_string($item['url'] ?? null) ? trim($item['url']) : '';

        if ($base64 !== '') {
            $entry = ['kind' => 'image', 'mime' => self::detectMime($base64, $format), 'base64' => $base64];
        } elseif (preg_match('~^https?://~i', $url) === 1) {
            $entry = ['kind' => 'image', 'mime' => self::mimeForFormat($format), 'url' => $url];
        } else {
            return null;
        }

        $revised = is_string($item['revised_prompt'] ?? null) ? trim($item['revised_prompt']) : '';
        if ($revised !== '') {
            $entry['revised_prompt'] = $revised;
        }

        return $entry;
    }
}
