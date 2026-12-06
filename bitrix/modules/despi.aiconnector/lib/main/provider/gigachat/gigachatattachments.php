<?php


namespace Despi\Aiconnector\Main\Provider\Gigachat;

use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ImageInput;
use Despi\Aiconnector\Main\Dto\MessagePart;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class GigachatAttachments
{
    






    public static function images(array $messages): array
    {
        $images = [];
        foreach ($messages as $message) {
            foreach ($message->parts as $part) {
                if ($part->type === MessagePart::TYPE_IMAGE && $part->image !== null) {
                    $images[spl_object_id($part->image)] ??= $part->image;
                }
            }
        }

        return $images;
    }

    










    public static function splitByImage(array $messages): array
    {
        $result = [];
        foreach ($messages as $message) {
            if (self::imageCount($message) <= 1) {
                $result[] = $message;
                continue;
            }

            $segment = [];
            foreach ($message->parts as $part) {
                if ($part->type !== MessagePart::TYPE_IMAGE) {
                    $segment[] = $part;
                    continue;
                }
                if ($part->image === null) {
                    continue;
                }
                $segment[] = $part;
                $result[] = new ChatMessage($message->role, self::segmentText($segment), $segment);
                $segment = [];
            }

            $tail = trim(self::segmentText($segment));
            if ($tail !== '') {
                $result[] = new ChatMessage($message->role, $tail);
            }
        }

        return $result;
    }

    





    public static function uploadPart(ImageInput $image): array
    {
        $bytes = $image->isResolved() ? base64_decode($image->base64, true) : false;
        if (!is_string($bytes) || $bytes === '') {
            throw new \LogicException(LangMsg::get('IMAGE_INPUT_NOT_RESOLVED', ['#SOURCE#' => self::source($image)]));
        }

        return [
            'content' => $bytes,
            'filename' => 'image.' . self::fileExtension($image->mime),
            'contentType' => $image->mime,
        ];
    }

    


    public static function uploadedId(string $response): string
    {
        $decoded = json_decode($response, true);

        return is_array($decoded) && is_string($decoded['id'] ?? null) ? trim($decoded['id']) : '';
    }

    







    public static function serializeMessage(ChatMessage $m, array $attachmentIds): array
    {
        $text = '';
        $attachments = [];
        foreach ($m->parts as $part) {
            if ($part->type !== MessagePart::TYPE_IMAGE) {
                $text .= $part->text;
                continue;
            }
            if ($part->image === null) {
                continue;
            }
            $fileId = $attachmentIds[spl_object_id($part->image)] ?? null;
            if ($fileId === null) {
                throw new \LogicException(LangMsg::get('GIGACHAT_PROVIDER_ATTACHMENT_MISSING', [
                    '#SOURCE#' => self::source($part->image),
                ]));
            }
            $attachments[] = $fileId;
        }

        return ['role' => $m->role, 'content' => trim($text), 'attachments' => $attachments];
    }

    
    private static function imageCount(ChatMessage $message): int
    {
        $count = 0;
        foreach ($message->parts as $part) {
            if ($part->type === MessagePart::TYPE_IMAGE && $part->image !== null) {
                $count++;
            }
        }

        return $count;
    }

    




    private static function segmentText(array $parts): string
    {
        $text = '';
        foreach ($parts as $part) {
            if ($part->type !== MessagePart::TYPE_IMAGE) {
                $text .= $part->text;
            }
        }

        return $text;
    }

    
    private static function fileExtension(string $mime): string
    {
        return match ($mime) {
            'image/png' => 'png',
            'image/tiff' => 'tiff',
            'image/bmp' => 'bmp',
            default => 'jpg',
        };
    }

    
    private static function source(ImageInput $image): string
    {
        return $image->label !== '' ? $image->label : 'file:' . $image->fileId;
    }
}
