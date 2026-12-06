<?php


namespace Despi\Aiconnector\Main\Image;

class ImageInputRejectedException extends \RuntimeException
{
    


    public function __construct(
        string $message,
        public readonly int $fileId = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
