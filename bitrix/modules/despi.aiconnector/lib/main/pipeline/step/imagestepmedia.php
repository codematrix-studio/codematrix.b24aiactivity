<?php


namespace Despi\Aiconnector\Main\Pipeline\Step;

use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Provider\Image\ProviderFileSourceInterface;

final class ImageStepMedia
{
    
    public const KIND_IMAGE = 'image';

    




    public static function images(ProviderResponse $response, int $limit): array
    {
        $mediaList = [];
        foreach ($response->outputMedia as $media) {
            if (($media['kind'] ?? null) === self::KIND_IMAGE) {
                $mediaList[] = $media;
            }
            if (count($mediaList) >= $limit) {
                break;
            }
        }

        return $mediaList;
    }

    
    public static function hasImages(ProviderResponse $response): bool
    {
        foreach ($response->outputMedia as $media) {
            if (($media['kind'] ?? null) === self::KIND_IMAGE) {
                return true;
            }
        }

        return false;
    }

    






    public static function withSavedFiles(ProviderResponse $response, array $savedByPosition): ProviderResponse
    {
        if ($savedByPosition === []) {
            return $response;
        }

        $media = [];
        $position = 0;
        foreach ($response->outputMedia as $item) {
            if (($item['kind'] ?? null) === self::KIND_IMAGE) {
                if (isset($savedByPosition[$position])) {
                    $ref = $item[ProviderFileSourceInterface::MEDIA_KEY] ?? null;
                    $item = self::describeSaved($savedByPosition[$position], $item);
                    if (is_string($ref) && $ref !== '') {
                        
                        
                        $item[ProviderFileSourceInterface::MEDIA_KEY] = $ref;
                    }
                }
                $position++;
            }
            $media[] = $item;
        }

        return $response->withOutputMedia($media);
    }

    






    public static function describeSaved(int $fileId, array $media): array
    {
        $file = \CFile::GetFileArray($fileId);
        $file = is_array($file) ? $file : [];

        $mime = is_string($file['CONTENT_TYPE'] ?? null) && $file['CONTENT_TYPE'] !== ''
            ? $file['CONTENT_TYPE']
            : (is_string($media['mime'] ?? null) ? $media['mime'] : '');

        $descriptor = ['kind' => self::KIND_IMAGE, 'file_id' => $fileId, 'mime' => $mime];

        $width = is_numeric($file['WIDTH'] ?? null) ? (int)$file['WIDTH'] : 0;
        $height = is_numeric($file['HEIGHT'] ?? null) ? (int)$file['HEIGHT'] : 0;
        if ($width > 0) {
            $descriptor['width'] = $width;
        }
        if ($height > 0) {
            $descriptor['height'] = $height;
        }

        $revisedPrompt = $media['revised_prompt'] ?? null;
        if (is_string($revisedPrompt) && $revisedPrompt !== '') {
            $descriptor['revised_prompt'] = $revisedPrompt;
        }

        return $descriptor;
    }
}
