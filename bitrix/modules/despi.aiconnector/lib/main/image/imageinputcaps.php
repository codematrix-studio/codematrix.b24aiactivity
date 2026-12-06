<?php


namespace Despi\Aiconnector\Main\Image;

final class ImageInputCaps
{
    








    public function __construct(
        public readonly ?bool $accepts,
        public readonly ?int $max,
        public readonly array $mimes,
        public readonly bool $converts = false,
        public readonly ?int $min = null,
    ) {}

    
    public static function unknown(): self
    {
        return new self(null, null, []);
    }

    
    public static function none(): self
    {
        return new self(false, 0, []);
    }

    





    public function acceptedMimes(): array
    {
        if ($this->accepts === false) {
            return [];
        }

        return $this->mimes !== [] ? $this->mimes : ImageInputPreparer::ALLOWED_MIME;
    }

    



    public function withoutFormatLimit(): self
    {
        return new self($this->accepts, $this->max, [], true, $this->min);
    }
}
