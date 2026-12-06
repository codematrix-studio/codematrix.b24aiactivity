<?php


namespace Despi\Aiconnector\Main\Prompt;

use Despi\Aiconnector\Main\Dto\MessagePart;

final class RenderedPrompt
{
    




    public function __construct(
        public readonly string $text,
        public readonly array $parts,
        public readonly array $map,
    ) {}

    public function hasImages(): bool
    {
        foreach ($this->parts as $part) {
            if ($part->type === MessagePart::TYPE_IMAGE) {
                return true;
            }
        }

        return false;
    }
}
