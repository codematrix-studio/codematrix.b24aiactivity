<?php


namespace Despi\Aiconnector\Main\Validator;

use Despi\Aiconnector\Main\Dto\ValidationResult;

class ValidatorChain
{
    
    private array $validators = [];

    


    public function __construct(array $validators = [])
    {
        $this->validators = $validators;
    }

    public function add(ValidatorInterface $validator): self
    {
        $this->validators[] = $validator;
        return $this;
    }

    


    public function validateAll(string $content): array
    {
        $results = [];
        foreach ($this->validators as $validator) {
            $results[] = $validator->validate($content);
        }
        return $results;
    }

    public function validate(string $content): ValidationResult
    {
        foreach ($this->validators as $validator) {
            $result = $validator->validate($content);
            if (!$result->passed) {
                return $result;
            }
        }

        return ValidationResult::success('chain');
    }

    public function isEmpty(): bool
    {
        return empty($this->validators);
    }

    public function count(): int
    {
        return count($this->validators);
    }
}
