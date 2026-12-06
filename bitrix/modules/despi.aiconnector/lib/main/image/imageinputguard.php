<?php


namespace Despi\Aiconnector\Main\Image;

use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ImageInput;
use Despi\Aiconnector\Main\Dto\MessagePart;
use Despi\Aiconnector\Main\Enum\ImageInputOverflow;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ImageInputGuard
{
    
    public const DETAIL_INPUTS_SENT = 'inputs_sent';
    public const DETAIL_INPUTS_TOTAL = 'inputs_total';

    








    public static function applyOverflow(array $parts, ImageInputCaps $caps, ImageInputOverflow $overflow): array
    {
        if ($overflow !== ImageInputOverflow::TakeFirst || $caps->accepts === false || $caps->max === null || $caps->max <= 0) {
            return $parts;
        }

        $kept = [];
        $images = 0;
        foreach ($parts as $part) {
            if ($part->type === MessagePart::TYPE_IMAGE && $part->image !== null) {
                if ($images >= $caps->max) {
                    continue;
                }
                $images++;
            }
            $kept[] = $part;
        }

        return $kept;
    }

    





    public static function inputsDetails(int $sent, int $total): array
    {
        return $sent < $total ? [self::DETAIL_INPUTS_SENT => $sent, self::DETAIL_INPUTS_TOTAL => $total] : [];
    }

    







    public static function assertRefs(array $refs, ImageInputCaps $caps, string $model): void
    {
        if ($caps->accepts !== false && $caps->min !== null && count($refs) < $caps->min) {
            throw new ImageInputRejectedException(LangMsg::get('IMAGE_INPUT_GUARD_TOO_FEW', [
                '#MODEL#' => $model,
                '#COUNT#' => count($refs),
                '#MIN#' => $caps->min,
            ]));
        }

        if ($refs === []) {
            return;
        }

        if ($caps->accepts === false) {
            throw new ImageInputRejectedException(LangMsg::get('IMAGE_INPUT_GUARD_NOT_ACCEPTED', ['#MODEL#' => $model]));
        }

        if ($caps->max !== null && count($refs) > $caps->max) {
            throw new ImageInputRejectedException(LangMsg::get('IMAGE_INPUT_GUARD_TOO_MANY', [
                '#MODEL#' => $model,
                '#COUNT#' => count($refs),
                '#LIMIT#' => $caps->max,
            ]));
        }

        $accepted = $caps->acceptedMimes();
        foreach ($refs as $ref) {
            $mime = self::refMime($ref);
            if ($mime === null || self::formatAccepted($ref, $mime, $accepted, $caps->converts)) {
                continue;
            }
            throw new ImageInputRejectedException(LangMsg::get('IMAGE_INPUT_GUARD_FORMAT_UNSUPPORTED', [
                '#SOURCE#' => $ref->label !== '' ? $ref->label : 'file:' . $ref->fileId,
                '#MODEL#' => $model,
                '#FORMAT#' => ImageInputPreparer::formatList([$mime]),
                '#FORMATS#' => ImageInputPreparer::formatList($accepted),
            ]), $ref->fileId);
        }
    }

    





    public static function images(array $messages): array
    {
        $images = [];
        foreach ($messages as $message) {
            foreach ($message->parts as $part) {
                if ($part->type === MessagePart::TYPE_IMAGE && $part->image !== null) {
                    $images[] = $part->image;
                }
            }
        }

        return $images;
    }

    





    public static function partImages(array $parts): array
    {
        $images = [];
        foreach ($parts as $part) {
            if ($part->type === MessagePart::TYPE_IMAGE && $part->image !== null) {
                $images[] = $part->image;
            }
        }

        return $images;
    }

    





    public static function assertProviderLimits(array $images, bool $providerAccepts, int $max): void
    {
        if (!$providerAccepts) {
            throw new ProviderException(0, LangMsg::get('PROVIDER_IMAGE_INPUT_NOT_SUPPORTED'), ProviderErrorScope::StepFatal);
        }

        if ($max > 0 && count($images) > $max) {
            throw new ProviderException(
                0,
                LangMsg::get('PROVIDER_IMAGE_INPUT_TOO_MANY', ['#COUNT#' => count($images), '#LIMIT#' => $max]),
                ProviderErrorScope::StepFatal,
            );
        }
    }

    


    public static function modelUnsupported(string $model): ProviderException
    {
        return new ProviderException(
            0,
            LangMsg::get('PROVIDER_IMAGE_INPUT_MODEL_UNSUPPORTED', ['#MODEL#' => $model]),
            ProviderErrorScope::StepFatal,
        );
    }

    







    public static function assertFormats(array $images, array $accepted): void
    {
        foreach ($images as $image) {
            if ($image->mime === '' || in_array($image->mime, $accepted, true)) {
                continue;
            }
            throw new ProviderException(
                0,
                LangMsg::get('PROVIDER_IMAGE_INPUT_FORMAT_UNSUPPORTED', [
                    '#SOURCE#' => $image->label !== '' ? $image->label : 'file:' . $image->fileId,
                    '#FORMAT#' => ImageInputPreparer::formatList([$image->mime]),
                    '#FORMATS#' => ImageInputPreparer::formatList($accepted),
                ]),
                ProviderErrorScope::StepFatal,
            );
        }
    }

    




    private static function refMime(ImageInput $ref): ?string
    {
        if ($ref->isResolved()) {
            $mime = ImageInputPreparer::normalizeMime($ref->mime);

            return $mime !== '' ? $mime : null;
        }
        if ($ref->fileId <= 0) {
            return null;
        }

        $file = \CFile::GetFileArray($ref->fileId);
        if (!is_array($file)) {
            return null;
        }

        return ImageInputPreparer::normalizeMime(is_string($file['CONTENT_TYPE'] ?? null) ? $file['CONTENT_TYPE'] : '');
    }

    








    private static function formatAccepted(ImageInput $ref, string $mime, array $accepted, bool $convert): bool
    {
        if ($ref->isResolved()) {
            return ImageInputPreparer::formatVerdict($mime, $accepted, false) === ImageInputPreparer::FORMAT_OK;
        }

        return ImageInputPreparer::formatVerdict($mime, $accepted, $convert) !== ImageInputPreparer::FORMAT_UNSUPPORTED;
    }
}
