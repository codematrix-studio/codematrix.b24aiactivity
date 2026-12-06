<?php


namespace Despi\Aiconnector\Main\Image;

use Despi\Aiconnector\Main\Enum\ProviderErrorScope;

class ModuleFileException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ProviderErrorScope $scope = ProviderErrorScope::StepFatal,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    
    public static function fatal(string $message, ?\Throwable $previous = null): self
    {
        return new self($message, ProviderErrorScope::StepFatal, $previous);
    }

    
    public static function retryable(string $message, ?\Throwable $previous = null): self
    {
        return new self($message, ProviderErrorScope::Retryable, $previous);
    }
}
