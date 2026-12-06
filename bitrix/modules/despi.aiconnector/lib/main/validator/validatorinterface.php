<?php


namespace Despi\Aiconnector\Main\Validator;

use Despi\Aiconnector\Main\Dto\ValidationResult;

interface ValidatorInterface
{
    public function validate(string $content): ValidationResult;

    public function getName(): string;
}
