<?php


namespace Despi\Aiconnector\Main\Image;

class ImageFormatConverter
{
    
    public const JPEG_QUALITY = 90;

    
    private const DECODE_TYPES = [
        'image/jpeg' => IMG_JPG,
        'image/png' => IMG_PNG,
        'image/gif' => IMG_GIF,
        'image/webp' => IMG_WEBP,
        'image/bmp' => IMG_BMP,
    ];

    



    public static function canDecode(string $mime): bool
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagetypes')) {
            return false;
        }
        if ($mime === 'image/avif') {
            return defined('IMG_AVIF') && (imagetypes() & (int)constant('IMG_AVIF')) !== 0;
        }
        $bit = self::DECODE_TYPES[$mime] ?? 0;

        return $bit !== 0 && (imagetypes() & $bit) !== 0;
    }

    






    public static function targetFor(string $bytes, string $mime, array $targets): ?string
    {
        if (in_array($mime, $targets, true)) {
            return null;
        }

        $order = self::hasAlpha($bytes, $mime) ? ['image/png', 'image/jpeg'] : ['image/jpeg', 'image/png'];
        foreach ($order as $candidate) {
            if (in_array($candidate, $targets, true)) {
                return $candidate;
            }
        }

        return null;
    }

    




    public static function encode(string $bytes, string $target, int $maxSide = 0): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = $maxSide > 0 && max($sourceWidth, $sourceHeight) > $maxSide
            ? $maxSide / max($sourceWidth, $sourceHeight)
            : 1.0;
        $width = max(1, (int)round($sourceWidth * $scale));
        $height = max(1, (int)round($sourceHeight * $scale));
        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            imagedestroy($source);
            return null;
        }

        $jpeg = $target === 'image/jpeg';
        imagealphablending($canvas, false);
        $fill = $jpeg ? imagecolorallocate($canvas, 255, 255, 255) : imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, $fill === false ? 0 : $fill);
        imagealphablending($canvas, true);
        if ($scale < 1.0) {
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);
        } else {
            imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);
        }
        if (!$jpeg) {
            imagesavealpha($canvas, true);
        }

        ob_start();
        $ok = $jpeg ? imagejpeg($canvas, null, self::JPEG_QUALITY) : imagepng($canvas);
        $out = ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($source);

        return $ok && is_string($out) && $out !== '' ? $out : null;
    }

    



    private static function hasAlpha(string $bytes, string $mime): bool
    {
        if ($mime === 'image/webp') {
            return self::webpHasAlpha($bytes);
        }
        if ($mime === 'image/png') {
            $colorType = strlen($bytes) > 25 ? ord($bytes[25]) : 0;

            return $colorType === 4 || $colorType === 6 || str_contains($bytes, 'tRNS');
        }
        if ($mime === 'image/gif' && function_exists('imagecreatefromstring')) {
            $gd = @imagecreatefromstring($bytes);
            if ($gd === false) {
                return false;
            }
            $transparent = imagecolortransparent($gd) >= 0;
            imagedestroy($gd);

            return $transparent;
        }

        return false;
    }

    


    private static function webpHasAlpha(string $bytes): bool
    {
        $chunk = substr($bytes, 12, 4);
        if ($chunk === 'VP8X') {
            return strlen($bytes) > 20 && (ord($bytes[20]) & 0x10) !== 0;
        }
        if ($chunk === 'VP8L') {
            return strlen($bytes) > 24 && (ord($bytes[24]) & 0x10) !== 0;
        }

        return false;
    }
}
