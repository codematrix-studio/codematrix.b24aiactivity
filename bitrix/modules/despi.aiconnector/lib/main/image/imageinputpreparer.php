<?php


namespace Despi\Aiconnector\Main\Image;

use Despi\Aiconnector\Main\Dto\ImageInput;
use Despi\Aiconnector\Main\Dto\MessagePart;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class ImageInputPreparer
{
    
    public const MAX_SIDE_PX = 1536;

    
    public const FALLBACK_SIDE_PX = 1024;

    
    public const MAX_ENCODED_BYTES = 4194304;

    
    public const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    




    public const PREPARABLE_MIME = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/tiff', 'image/avif'];

    
    public const FORMAT_OK = 'ok';
    
    public const FORMAT_CONVERT = 'convert';
    
    public const FORMAT_UNSUPPORTED = 'unsupported';
    
    public const FORMAT_UNREADABLE = 'unreadable';

    
    private const MIME_ALIASES = [
        'image/jpg' => 'image/jpeg',
        'image/pjpeg' => 'image/jpeg',
        'image/x-png' => 'image/png',
        'image/x-ms-bmp' => 'image/bmp',
        'image/x-bmp' => 'image/bmp',
        'image/tif' => 'image/tiff',
    ];

    
    public const CONVERT_JPEG_QUALITY = ImageFormatConverter::JPEG_QUALITY;

    




    private array $acceptedMimes = self::ALLOWED_MIME;

    
    private bool $convert = false;

    
    private const FORMAT_LABELS = [
        'image/jpeg' => 'JPEG',
        'image/png' => 'PNG',
        'image/webp' => 'WebP',
        'image/gif' => 'GIF',
        'image/tiff' => 'TIFF',
        'image/bmp' => 'BMP',
        'image/avif' => 'AVIF',
        'image/svg+xml' => 'SVG',
    ];

    




    public static function formatList(array $mimes): string
    {
        $labels = [];
        foreach ($mimes as $mime) {
            $mime = self::normalizeMime($mime);
            $subtype = explode('/', $mime)[1] ?? '';
            $labels[] = self::FORMAT_LABELS[$mime] ?? ($subtype !== '' ? strtoupper($subtype) : '?');
        }

        return implode(', ', array_values(array_unique($labels)));
    }

    








    public static function formatVerdict(string $mime, array $accepted, bool $convert): string
    {
        $mime = self::normalizeMime($mime);
        if (!in_array($mime, self::PREPARABLE_MIME, true)) {
            return self::FORMAT_UNREADABLE;
        }
        $accepted = array_map(static fn(string $m): string => self::normalizeMime($m), $accepted);
        if (in_array($mime, $accepted, true)) {
            return self::FORMAT_OK;
        }

        return $convert && self::canConvertTo($accepted) && ImageFormatConverter::canDecode($mime)
            ? self::FORMAT_CONVERT
            : self::FORMAT_UNSUPPORTED;
    }

    




    public static function canConvertTo(array $accepted): bool
    {
        return in_array('image/jpeg', $accepted, true) || in_array('image/png', $accepted, true);
    }

    







    public function forFormats(array $accepted, bool $convert): static
    {
        $copy = clone $this;
        $copy->acceptedMimes = array_values(array_unique(array_map(static fn(string $m): string => self::normalizeMime($m), $accepted)));
        $copy->convert = $convert;

        return $copy;
    }

    




    public function withConversionTo(array $targetMimes): static
    {
        return $this->forFormats($targetMimes, true);
    }

    






    public function resolve(ImageInput $ref): ImageInput
    {
        if ($ref->isResolved()) {
            return $ref;
        }

        $file = $ref->fileId > 0 ? $this->loadFile($ref->fileId) : null;
        if ($file === null) {
            throw $this->error('IMAGE_INPUT_PREPARER_FILE_NOT_FOUND', $ref);
        }

        $declaredMime = self::normalizeMime(is_string($file['CONTENT_TYPE'] ?? null) ? $file['CONTENT_TYPE'] : '');
        $image = $this->verdict($ref, $declaredMime) === self::FORMAT_CONVERT
            ? $this->convertedOriginal($ref, $file)
            : $this->preparedAsIs($ref, $file);

        return new ImageInput(
            fileId: $ref->fileId,
            mime: $image['mime'],
            base64: base64_encode($image['bytes']),
            width: $image['width'],
            height: $image['height'],
            label: $ref->label,
        );
    }

    






    public function resolveParts(array $parts): array
    {
        $resolved = [];
        foreach ($parts as $part) {
            $resolved[] = $part->type === MessagePart::TYPE_IMAGE && $part->image !== null
                ? MessagePart::image($this->resolve($part->image))
                : $part;
        }

        return $resolved;
    }

    





    private function verdict(ImageInput $ref, string $mime): string
    {
        $verdict = self::formatVerdict($mime, $this->acceptedMimes, $this->convert);
        if ($verdict === self::FORMAT_UNREADABLE) {
            throw $this->error('IMAGE_INPUT_PREPARER_MIME_NOT_ALLOWED', $ref, ['#MIME#' => $mime]);
        }
        if ($verdict === self::FORMAT_UNSUPPORTED) {
            throw $this->error('IMAGE_INPUT_PREPARER_FORMAT_UNSUPPORTED', $ref, [
                '#FORMAT#' => self::formatList([$mime]),
                '#FORMATS#' => self::formatList($this->acceptedMimes),
            ]);
        }

        return $verdict;
    }

    







    private function preparedAsIs(ImageInput $ref, array $file): array
    {
        $declaredSide = max(self::intValue($file['WIDTH'] ?? null), self::intValue($file['HEIGHT'] ?? null));
        $image = $declaredSide > self::MAX_SIDE_PX
            ? $this->scaled($ref, self::MAX_SIDE_PX)
            : $this->original($ref, $file);
        if (max($image['width'], $image['height']) > self::MAX_SIDE_PX) {
            
            $image = $this->scaled($ref, self::MAX_SIDE_PX);
        }
        $image = $this->conformed($ref, $image);

        if (self::encodedLength($image['bytes']) > $this->maxEncodedBytes()) {
            $image = $this->conformed($ref, $this->scaled($ref, self::FALLBACK_SIDE_PX));
            $this->assertEncodedFits($ref, $image);
        }

        return $image;
    }

    







    private function convertedOriginal(ImageInput $ref, array $file): array
    {
        $source = $this->original($ref, $file);
        if ($this->verdict($ref, $source['mime']) === self::FORMAT_OK) {
            
            return $this->preparedAsIs($ref, $file);
        }

        $image = $this->encodedTo($ref, $source, self::MAX_SIDE_PX);
        if (self::encodedLength($image['bytes']) > $this->maxEncodedBytes()) {
            $image = $this->encodedTo($ref, $source, self::FALLBACK_SIDE_PX);
            $this->assertEncodedFits($ref, $image);
        }

        return $image;
    }

    






    private function conformed(ImageInput $ref, array $image): array
    {
        if ($this->verdict($ref, $image['mime']) === self::FORMAT_OK) {
            return $image;
        }

        return $this->encodedTo($ref, $image, 0);
    }

    






    private function encodedTo(ImageInput $ref, array $image, int $maxSide): array
    {
        $target = ImageFormatConverter::targetFor($image['bytes'], $image['mime'], $this->acceptedMimes);
        $bytes = $target !== null ? ImageFormatConverter::encode($image['bytes'], $target, $maxSide) : null;
        $info = $bytes !== null ? @getimagesizefromstring($bytes) : false;
        if ($target === null || $bytes === null || $info === false) {
            throw $this->error('IMAGE_INPUT_PREPARER_CONVERT_FAILED', $ref, [
                '#FORMAT#' => self::formatList([$image['mime']]),
                '#TARGET#' => self::formatList([$target ?? 'image/jpeg']),
            ]);
        }

        return ['bytes' => $bytes, 'mime' => $target, 'width' => $info[0], 'height' => $info[1]];
    }

    




    private function assertEncodedFits(ImageInput $ref, array $image): void
    {
        $limit = $this->maxEncodedBytes();
        $encoded = self::encodedLength($image['bytes']);
        if ($encoded > $limit) {
            throw $this->error('IMAGE_INPUT_PREPARER_TOO_LARGE', $ref, [
                '#SIZE#' => self::FALLBACK_SIDE_PX,
                '#BYTES#' => $encoded,
                '#LIMIT#' => $limit,
            ]);
        }
    }

    




    protected function loadFile(int $fileId): ?array
    {
        $file = \CFile::GetFileArray($fileId);

        return is_array($file) && ($file['FILE_NAME'] ?? '') !== '' ? $file : null;
    }

    


    protected function resizeSource(int $fileId, int $side): ?string
    {
        $resized = \CFile::ResizeImageGet(
            $fileId,
            ['width' => $side, 'height' => $side],
            BX_RESIZE_IMAGE_PROPORTIONAL,
            true,
        );
        $src = is_array($resized) ? ($resized['src'] ?? null) : null;

        return is_string($src) && $src !== '' ? $src : null;
    }

    



    protected function readSource(string $src): ?string
    {
        if ($src === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $src) === 1) {
            $copy = \CFile::MakeFileArray($src);
            $path = is_array($copy) && is_string($copy['tmp_name'] ?? null) ? $copy['tmp_name'] : '';

            return self::readFile($path);
        }

        $root = rtrim((string)\Bitrix\Main\Application::getDocumentRoot(), '/\\');
        $io = \CBXVirtualIo::GetInstance();
        foreach (array_unique([$src, rawurldecode($src)]) as $candidate) {
            $physical = $io->GetPhysicalName($root . $candidate);
            $bytes = self::readFile($physical);
            if ($bytes !== null) {
                return $bytes;
            }
        }

        return null;
    }

    


    protected function maxEncodedBytes(): int
    {
        return self::MAX_ENCODED_BYTES;
    }

    





    private function original(ImageInput $ref, array $file): array
    {
        $local = '';
        if (self::intValue($file['HANDLER_ID'] ?? null) === 0) {
            $subdir = is_string($file['SUBDIR'] ?? null) ? $file['SUBDIR'] : '';
            $name = is_string($file['FILE_NAME'] ?? null) ? $file['FILE_NAME'] : '';
            $uploadDir = \COption::GetOptionString('main', 'upload_dir', 'upload');
            $local = '/' . (is_string($uploadDir) ? $uploadDir : 'upload') . '/' . $subdir . '/' . $name;
        }

        $bytes = $local !== '' ? $this->readSource($local) : null;
        if ($bytes === null) {
            $bytes = $this->readSource(is_string($file['SRC'] ?? null) ? $file['SRC'] : '');
        }
        if ($bytes === null) {
            throw $this->error('IMAGE_INPUT_PREPARER_READ_FAILED', $ref);
        }

        return $this->inspect($ref, $bytes);
    }

    




    private function scaled(ImageInput $ref, int $side): array
    {
        $src = $this->resizeSource($ref->fileId, $side);
        if ($src === null) {
            throw $this->error('IMAGE_INPUT_PREPARER_RESIZE_FAILED', $ref, ['#SIZE#' => $side]);
        }

        $bytes = $this->readSource($src);
        if ($bytes === null) {
            throw $this->error('IMAGE_INPUT_PREPARER_READ_FAILED', $ref);
        }

        $image = $this->inspect($ref, $bytes);
        if (max($image['width'], $image['height']) > $side) {
            throw $this->error('IMAGE_INPUT_PREPARER_RESIZE_FAILED', $ref, ['#SIZE#' => $side]);
        }

        return $image;
    }

    




    private function inspect(ImageInput $ref, string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false) {
            throw $this->error('IMAGE_INPUT_PREPARER_READ_FAILED', $ref);
        }

        $mime = self::normalizeMime($info['mime']);
        if (!in_array($mime, self::PREPARABLE_MIME, true)) {
            throw $this->error('IMAGE_INPUT_PREPARER_MIME_NOT_ALLOWED', $ref, ['#MIME#' => $mime]);
        }

        return ['bytes' => $bytes, 'mime' => $mime, 'width' => $info[0], 'height' => $info[1]];
    }

    private static function readFile(string $path): ?string
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $bytes = file_get_contents($path);

        return is_string($bytes) && $bytes !== '' ? $bytes : null;
    }

    public static function normalizeMime(string $mime): string
    {
        $mime = strtolower(trim(explode(';', $mime)[0]));

        return self::MIME_ALIASES[$mime] ?? $mime;
    }

    private static function encodedLength(string $bytes): int
    {
        return 4 * intdiv(strlen($bytes) + 2, 3);
    }

    private static function intValue(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }

    


    private function error(string $phrase, ImageInput $ref, array $replace = []): ImageInputException
    {
        return new ImageInputException(
            LangMsg::get($phrase, $replace + [
                '#FILE_ID#' => $ref->fileId,
                '#SOURCE#' => $ref->label !== '' ? $ref->label : 'file:' . $ref->fileId,
            ]),
            $ref->fileId,
        );
    }
}
