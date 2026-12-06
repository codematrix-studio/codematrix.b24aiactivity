<?php


namespace Despi\Aiconnector\Main\Dto;

final class MessagePart
{
    public const TYPE_TEXT = 'text';
    public const TYPE_IMAGE = 'image';

    


    private function __construct(
        public readonly string $type,
        public readonly string $text,
        public readonly ?ImageInput $image,
    ) {}

    public static function text(string $text): self
    {
        return new self(self::TYPE_TEXT, $text, null);
    }

    public static function image(ImageInput $image): self
    {
        return new self(self::TYPE_IMAGE, '', $image);
    }
}
