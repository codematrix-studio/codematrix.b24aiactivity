<?php


namespace Despi\Aiconnector\Main\Dto;

use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ImageInput
{
    




    public function __construct(
        public readonly int $fileId = 0,
        public readonly string $mime = '',
        public readonly string $base64 = '',
        public readonly int $width = 0,
        public readonly int $height = 0,
        public readonly string $label = '',
    ) {}

    


    public static function ref(int $fileId, string $label): self
    {
        return new self(fileId: $fileId, label: $label);
    }

    public function isResolved(): bool
    {
        return $this->base64 !== '';
    }

    




    public function toDataUrl(): string
    {
        if (!$this->isResolved()) {
            throw new \LogicException(LangMsg::get('IMAGE_INPUT_NOT_RESOLVED', [
                '#SOURCE#' => $this->label !== '' ? $this->label : 'file:' . $this->fileId,
            ]));
        }

        return 'data:' . $this->mime . ';base64,' . $this->base64;
    }
}
