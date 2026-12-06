<?php


namespace Despi\Aiconnector\Core\Settings\Core\Validators;

use Despi\Aiconnector\Core\Settings\Core\SettingsTypes;

class ValueValidator
{
    
    public function validate(mixed $value, SettingsTypes $type): bool|int|float|string|array|\stdClass|null
    {
        switch ($type) {
            case SettingsTypes::BOOLEAN:
                return $this->validateBoolean($value);
            case SettingsTypes::INTEGER:
                return $this->validateInteger($value);
            case SettingsTypes::DOUBLE:
                return $this->validateDouble($value);
            case SettingsTypes::ARRAY:
                return $this->validateArray($value);
            case SettingsTypes::OBJECT:
                return $this->validateObject($value);
            case SettingsTypes::STRING:
            default:
                return $this->validateString($value);
        }
    }

    private function validateBoolean(mixed $value): bool
    {
        return is_string($value) ? $value === 'true' || $value === '1' : (bool)$value;
    }

    private function validateInteger(mixed $value): int
    {
        return is_scalar($value) || $value === null ? (int)$value : 0;
    }

    private function validateDouble(mixed $value): float
    {
        return is_scalar($value) || $value === null ? (float)$value : 0.0;
    }

    private function validateString(mixed $value): string
    {
        return is_scalar($value) || $value === null ? (string)$value : '';
    }

    
    private function validateArray(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private function validateObject(mixed $value): ?\stdClass
    {
        if(is_object($value)) {
            
            return $value;
        }
        return is_array($value) ? (object)$value : null;
    }
}
