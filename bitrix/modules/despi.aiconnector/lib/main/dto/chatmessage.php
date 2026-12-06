<?php


namespace Despi\Aiconnector\Main\Dto;

use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ChatMessage
{
    public const ROLE_SYSTEM = 'system';
    public const ROLE_USER = 'user';
    public const ROLE_ASSISTANT = 'assistant';

    



    public function __construct(
        public readonly string $role,
        public readonly string $content,
        public readonly array $parts = [],
    ) {}

    public static function system(string $content): self
    {
        return new self(self::ROLE_SYSTEM, $content);
    }

    public static function user(string $content): self
    {
        return new self(self::ROLE_USER, $content);
    }

    public static function assistant(string $content): self
    {
        return new self(self::ROLE_ASSISTANT, $content);
    }

    





    public static function userParts(array $parts): self
    {
        $text = '';
        foreach ($parts as $part) {
            $text .= $part->type === MessagePart::TYPE_IMAGE && $part->image !== null
                ? LangMsg::get('CHAT_MESSAGE_IMAGE_LABEL', ['#SOURCE#' => self::imageSource($part->image)])
                : $part->text;
        }

        return new self(self::ROLE_USER, $text, $parts);
    }

    public function hasImages(): bool
    {
        foreach ($this->parts as $part) {
            if ($part->type === MessagePart::TYPE_IMAGE) {
                return true;
            }
        }

        return false;
    }

    








    public function toArray(): array
    {
        if ($this->parts === []) {
            return ['role' => $this->role, 'content' => $this->content];
        }

        $content = [];
        $buffer = '';
        foreach ($this->parts as $part) {
            if ($part->type !== MessagePart::TYPE_IMAGE) {
                $buffer .= $part->text;
                continue;
            }
            if ($part->image === null) {
                continue;
            }
            self::flushText($content, $buffer);
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => $part->image->toDataUrl()]];
        }
        self::flushText($content, $buffer);

        return ['role' => $this->role, 'content' => $content !== [] ? $content : ''];
    }

    


    private static function flushText(array &$content, string &$buffer): void
    {
        if (trim($buffer) !== '') {
            $content[] = ['type' => 'text', 'text' => $buffer];
        }
        $buffer = '';
    }

    private static function imageSource(ImageInput $image): string
    {
        return $image->label !== '' ? $image->label : 'file:' . $image->fileId;
    }
}
