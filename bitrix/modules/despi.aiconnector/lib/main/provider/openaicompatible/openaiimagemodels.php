<?php


namespace Despi\Aiconnector\Main\Provider\OpenAICompatible;

use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageParams;

final class OpenaiImageModels
{
    public const FAMILY_GPT_IMAGE = 'gpt-image';
    public const FAMILY_DALL_E_3 = 'dall-e-3';
    public const FAMILY_DALL_E_2 = 'dall-e-2';

    public const KEY_BACKGROUND = 'background';
    public const KEY_OUTPUT_COMPRESSION = 'output_compression';
    public const KEY_STYLE = 'style';

    
    private const PATTERNS = [
        self::FAMILY_GPT_IMAGE => '~(?:^|/)(?:chat)?gpt-image~i',
        self::FAMILY_DALL_E_3 => '~(?:^|/)dall-e-3~i',
        self::FAMILY_DALL_E_2 => '~(?:^|/)dall-e-2~i',
    ];

    


    public static function family(string $modelId): ?string
    {
        $modelId = trim($modelId);
        foreach (self::PATTERNS as $family => $pattern) {
            if (preg_match($pattern, $modelId) === 1) {
                return $family;
            }
        }

        return null;
    }

    




    public static function describeParams(string $family): array
    {
        return match ($family) {
            self::FAMILY_GPT_IMAGE => [
                new ImageParamDescriptor(ImageParams::KEY_SIZE, ImageParamDescriptor::TYPE_ENUM, ['auto', '1024x1024', '1536x1024', '1024x1536']),
                new ImageParamDescriptor(ImageParams::KEY_QUALITY, ImageParamDescriptor::TYPE_ENUM, ['auto', 'low', 'medium', 'high']),
                new ImageParamDescriptor(self::KEY_BACKGROUND, ImageParamDescriptor::TYPE_ENUM, ['auto', 'transparent', 'opaque']),
                new ImageParamDescriptor(ImageParams::KEY_OUTPUT_FORMAT, ImageParamDescriptor::TYPE_ENUM, ['png', 'jpeg', 'webp']),
                new ImageParamDescriptor(self::KEY_OUTPUT_COMPRESSION, ImageParamDescriptor::TYPE_INT, min: 0, max: 100),
            ],
            self::FAMILY_DALL_E_3 => [
                new ImageParamDescriptor(ImageParams::KEY_SIZE, ImageParamDescriptor::TYPE_ENUM, ['1024x1024', '1792x1024', '1024x1792']),
                new ImageParamDescriptor(ImageParams::KEY_QUALITY, ImageParamDescriptor::TYPE_ENUM, ['standard', 'hd']),
                new ImageParamDescriptor(self::KEY_STYLE, ImageParamDescriptor::TYPE_ENUM, ['vivid', 'natural']),
            ],
            self::FAMILY_DALL_E_2 => [
                new ImageParamDescriptor(ImageParams::KEY_SIZE, ImageParamDescriptor::TYPE_ENUM, ['256x256', '512x512', '1024x1024']),
            ],
            default => [],
        };
    }

    


    public static function maxPerCall(string $family): int
    {
        return $family === self::FAMILY_DALL_E_3 ? 1 : OpenaiCompatibleImageClient::IMAGES_API_MAX_PER_CALL;
    }

    



    public static function maxInputs(string $family): int
    {
        return $family === self::FAMILY_DALL_E_3 ? 0 : OpenaiCompatibleImageClient::IMAGES_API_MAX_INPUTS;
    }

    






    public static function inputMimes(string $family): array
    {
        return match ($family) {
            self::FAMILY_GPT_IMAGE => ['image/png', 'image/jpeg', 'image/webp'],
            self::FAMILY_DALL_E_2 => ['image/png'],
            default => [],
        };
    }

    


    public static function sendsResponseFormat(string $family): bool
    {
        return $family !== self::FAMILY_GPT_IMAGE;
    }
}
