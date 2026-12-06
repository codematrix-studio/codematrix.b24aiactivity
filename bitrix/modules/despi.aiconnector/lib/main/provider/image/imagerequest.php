<?php


namespace Despi\Aiconnector\Main\Provider\Image;

use Despi\Aiconnector\Main\Dto\ImageInput;
use Despi\Aiconnector\Main\Dto\MessagePart;

final class ImageRequest
{
    
    public readonly array $parts;

    
    public readonly int $count;

    






    public function __construct(
        public readonly string $prompt,
        public readonly string $systemPrompt = '',
        array $parts = [],
        int $count = 1,
        public readonly ImageParams $params = new ImageParams(),
        public readonly string $model = '',
    ) {
        $this->parts = $parts;
        $this->count = max(1, $count);
    }

    




    public function inputImages(): array
    {
        $images = [];
        foreach ($this->parts as $part) {
            if ($part->type === MessagePart::TYPE_IMAGE && $part->image !== null) {
                $images[] = $part->image;
            }
        }

        return $images;
    }

    public function hasInputImages(): bool
    {
        return $this->inputImages() !== [];
    }

    




    public function withParts(array $parts): self
    {
        return new self(
            prompt: $this->prompt,
            systemPrompt: $this->systemPrompt,
            parts: $parts,
            count: $this->count,
            params: $this->params,
            model: $this->model,
        );
    }
}
