<?php


namespace Despi\Aiconnector\Main\Dto;

class ValidationResult
{
    public function __construct(
        public readonly bool $passed,
        public readonly string $validatorName,
        public readonly string $error = '',
    ) {}

    public static function success(string $validatorName): self
    {
        return new self(true, $validatorName);
    }

    public static function failure(string $validatorName, string $error): self
    {
        return new self(false, $validatorName, $error);
    }
}
